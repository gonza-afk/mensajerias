<?php
// Inicia la sesion para recordar al usuario autenticado durante la navegacion.
session_start();

// Indica que todas las respuestas de este archivo seran JSON.
header("Content-Type: application/json; charset=utf-8");

// Carga la conexion reutilizable a la base de datos.
require_once "conexion.php";

// Lee la accion enviada desde JavaScript para saber que operacion ejecutar.
$accion = $_POST["accion"] ?? $_GET["accion"] ?? "";

// Envia una respuesta JSON estandar y termina la ejecucion.
function responder($ok, $mensaje = "", $datos = [])
{
    echo json_encode(["ok" => $ok, "mensaje" => $mensaje, "datos" => $datos], JSON_UNESCAPED_UNICODE);
    exit;
}

// Limpia textos recibidos para evitar espacios innecesarios.
function texto($clave)
{
    return trim($_POST[$clave] ?? "");
}

// Verifica que exista una sesion activa antes de permitir acciones privadas.
function usuarioActual()
{
    if (empty($_SESSION["usuario_id"])) {
        responder(false, "Debes iniciar sesion para continuar.");
    }

    return (int) $_SESSION["usuario_id"];
}

// Devuelve los dos ids en orden ascendente para no duplicar conversaciones.
function ordenarUsuarios($a, $b)
{
    return $a < $b ? [$a, $b] : [$b, $a];
}

// Registra una cuenta nueva con nombre, correo y contrasena cifrada.
if ($accion === "registro") {
    $nombre = texto("nombre");
    $correo = strtolower(texto("correo"));
    $clave = texto("clave");

    if ($nombre === "" || !filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($clave) < 6) {
        responder(false, "Ingresa nombre, correo valido y una clave de minimo 6 caracteres.");
    }

    $hash = password_hash($clave, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO usuarios_chat (nombre, correo, password_hash) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $nombre, $correo, $hash);

    if (!$stmt->execute()) {
        responder(false, "No se pudo crear la cuenta. Verifica si el correo ya existe.");
    }

    $_SESSION["usuario_id"] = $stmt->insert_id;
    $_SESSION["usuario_nombre"] = $nombre;
    $_SESSION["usuario_correo"] = $correo;
    responder(true, "Cuenta creada correctamente.", ["id" => $stmt->insert_id, "nombre" => $nombre, "correo" => $correo]);
}

// Inicia sesion verificando el correo y la contrasena cifrada.
if ($accion === "login") {
    $correo = strtolower(texto("correo"));
    $clave = texto("clave");

    $stmt = $conn->prepare("SELECT id, nombre, correo, password_hash FROM usuarios_chat WHERE correo = ?");
    $stmt->bind_param("s", $correo);
    $stmt->execute();
    $usuario = $stmt->get_result()->fetch_assoc();

    if (!$usuario || !password_verify($clave, $usuario["password_hash"])) {
        responder(false, "Correo o contrasena incorrectos.");
    }

    $_SESSION["usuario_id"] = (int) $usuario["id"];
    $_SESSION["usuario_nombre"] = $usuario["nombre"];
    $_SESSION["usuario_correo"] = $usuario["correo"];
    responder(true, "Sesion iniciada.", ["id" => $usuario["id"], "nombre" => $usuario["nombre"], "correo" => $usuario["correo"]]);
}

// Cierra la sesion actual.
if ($accion === "logout") {
    session_destroy();
    responder(true, "Sesion cerrada.");
}

// Devuelve la informacion basica de la sesion activa.
if ($accion === "sesion") {
    if (empty($_SESSION["usuario_id"])) {
        responder(true, "", ["autenticado" => false]);
    }

    responder(true, "", [
        "autenticado" => true,
        "id" => (int) $_SESSION["usuario_id"],
        "nombre" => $_SESSION["usuario_nombre"],
        "correo" => $_SESSION["usuario_correo"]
    ]);
}

// Busca usuarios por correo para iniciar un chat sin escribir destinatarios manuales en cada mensaje.
if ($accion === "buscar_usuario") {
    $actual = usuarioActual();
    $correo = "%" . strtolower(texto("correo")) . "%";

    $stmt = $conn->prepare("SELECT id, nombre, correo FROM usuarios_chat WHERE correo LIKE ? AND id <> ? ORDER BY nombre LIMIT 8");
    $stmt->bind_param("si", $correo, $actual);
    $stmt->execute();
    responder(true, "", $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
}

// Crea o recupera una conversacion entre el usuario actual y otro usuario.
if ($accion === "crear_chat") {
    $actual = usuarioActual();
    $otro = (int) ($_POST["usuario_id"] ?? 0);

    if ($otro <= 0 || $otro === $actual) {
        responder(false, "Selecciona un usuario valido.");
    }

    [$u1, $u2] = ordenarUsuarios($actual, $otro);
    $stmt = $conn->prepare("INSERT IGNORE INTO conversaciones (usuario_uno_id, usuario_dos_id) VALUES (?, ?)");
    $stmt->bind_param("ii", $u1, $u2);
    $stmt->execute();

    $stmt = $conn->prepare("SELECT id FROM conversaciones WHERE usuario_uno_id = ? AND usuario_dos_id = ?");
    $stmt->bind_param("ii", $u1, $u2);
    $stmt->execute();
    $chat = $stmt->get_result()->fetch_assoc();

    responder(true, "Chat listo.", ["conversacion_id" => (int) $chat["id"]]);
}

// Lista los chats del usuario con ultimo mensaje y contador de mensajes no leidos.
if ($accion === "listar_chats") {
    $actual = usuarioActual();

    $sql = "SELECT c.id,
            CASE WHEN c.usuario_uno_id = ? THEN u2.nombre ELSE u1.nombre END AS nombre,
            CASE WHEN c.usuario_uno_id = ? THEN u2.correo ELSE u1.correo END AS correo,
            COALESCE((SELECT contenido FROM mensajes m WHERE m.conversacion_id = c.id ORDER BY m.creado_en DESC LIMIT 1), 'Sin mensajes aun') AS ultimo_mensaje,
            COALESCE((SELECT creado_en FROM mensajes m WHERE m.conversacion_id = c.id ORDER BY m.creado_en DESC LIMIT 1), c.creado_en) AS fecha,
            (SELECT COUNT(*) FROM mensajes m WHERE m.conversacion_id = c.id AND m.remitente_id <> ? AND m.leido = 0) AS no_leidos
        FROM conversaciones c
        INNER JOIN usuarios_chat u1 ON u1.id = c.usuario_uno_id
        INNER JOIN usuarios_chat u2 ON u2.id = c.usuario_dos_id
        WHERE c.usuario_uno_id = ? OR c.usuario_dos_id = ?
        ORDER BY fecha DESC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iiiii", $actual, $actual, $actual, $actual, $actual);
    $stmt->execute();
    responder(true, "", $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
}

// Lee el historial de mensajes de una conversacion y marca como leidos los mensajes recibidos.
if ($accion === "leer_mensajes") {
    $actual = usuarioActual();
    $chatId = (int) ($_GET["conversacion_id"] ?? 0);

    $stmt = $conn->prepare("SELECT id FROM conversaciones WHERE id = ? AND (usuario_uno_id = ? OR usuario_dos_id = ?)");
    $stmt->bind_param("iii", $chatId, $actual, $actual);
    $stmt->execute();

    if (!$stmt->get_result()->fetch_assoc()) {
        responder(false, "No tienes acceso a este chat.");
    }

    $stmt = $conn->prepare("UPDATE mensajes SET leido = 1 WHERE conversacion_id = ? AND remitente_id <> ?");
    $stmt->bind_param("ii", $chatId, $actual);
    $stmt->execute();

    $stmt = $conn->prepare("SELECT m.id, m.contenido, m.remitente_id, m.creado_en, u.nombre, u.correo
        FROM mensajes m
        INNER JOIN usuarios_chat u ON u.id = m.remitente_id
        WHERE m.conversacion_id = ?
        ORDER BY m.creado_en ASC");
    $stmt->bind_param("i", $chatId);
    $stmt->execute();
    responder(true, "", $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
}

// Crea un mensaje nuevo dentro de una conversacion existente.
if ($accion === "crear_mensaje") {
    $actual = usuarioActual();
    $chatId = (int) ($_POST["conversacion_id"] ?? 0);
    $contenido = texto("contenido");

    if ($contenido === "") {
        responder(false, "Escribe un mensaje antes de enviarlo.");
    }

    $stmt = $conn->prepare("SELECT id FROM conversaciones WHERE id = ? AND (usuario_uno_id = ? OR usuario_dos_id = ?)");
    $stmt->bind_param("iii", $chatId, $actual, $actual);
    $stmt->execute();

    if (!$stmt->get_result()->fetch_assoc()) {
        responder(false, "No tienes acceso a este chat.");
    }

    $stmt = $conn->prepare("INSERT INTO mensajes (conversacion_id, remitente_id, contenido) VALUES (?, ?, ?)");
    $stmt->bind_param("iis", $chatId, $actual, $contenido);
    $stmt->execute();

    $stmt = $conn->prepare("UPDATE conversaciones SET actualizado_en = CURRENT_TIMESTAMP WHERE id = ?");
    $stmt->bind_param("i", $chatId);
    $stmt->execute();
    responder(true, "Mensaje enviado.");
}

// Actualiza el contenido de un mensaje propio.
if ($accion === "actualizar_mensaje") {
    $actual = usuarioActual();
    $mensajeId = (int) ($_POST["mensaje_id"] ?? 0);
    $contenido = texto("contenido");

    if ($contenido === "") {
        responder(false, "El mensaje no puede quedar vacio.");
    }

    $stmt = $conn->prepare("UPDATE mensajes SET contenido = ? WHERE id = ? AND remitente_id = ?");
    $stmt->bind_param("sii", $contenido, $mensajeId, $actual);
    $stmt->execute();
    responder($stmt->affected_rows > 0, $stmt->affected_rows > 0 ? "Mensaje actualizado." : "Solo puedes editar tus propios mensajes.");
}

// Elimina un mensaje propio del historial.
if ($accion === "eliminar_mensaje") {
    $actual = usuarioActual();
    $mensajeId = (int) ($_POST["mensaje_id"] ?? 0);

    $stmt = $conn->prepare("DELETE FROM mensajes WHERE id = ? AND remitente_id = ?");
    $stmt->bind_param("ii", $mensajeId, $actual);
    $stmt->execute();
    responder($stmt->affected_rows > 0, $stmt->affected_rows > 0 ? "Mensaje eliminado." : "Solo puedes eliminar tus propios mensajes.");
}

// Elimina una conversacion completa para ambos participantes.
if ($accion === "eliminar_chat") {
    $actual = usuarioActual();
    $chatId = (int) ($_POST["conversacion_id"] ?? 0);

    $stmt = $conn->prepare("DELETE FROM conversaciones WHERE id = ? AND (usuario_uno_id = ? OR usuario_dos_id = ?)");
    $stmt->bind_param("iii", $chatId, $actual, $actual);
    $stmt->execute();
    responder($stmt->affected_rows > 0, $stmt->affected_rows > 0 ? "Chat eliminado." : "No se pudo eliminar el chat.");
}

// Responde cuando la accion no coincide con ninguna operacion disponible.
responder(false, "Accion no valida.");
?>
