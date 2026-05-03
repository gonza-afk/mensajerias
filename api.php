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

// Define el tamano maximo permitido para adjuntos: 1GB.
function maximoAdjunto()
{
    return 1024 * 1024 * 1024;
}

// Comprueba si el usuario actual pertenece a una conversacion visible o reiniciada.
function validarAccesoChat($conn, $chatId, $usuarioId)
{
    $stmt = $conn->prepare("SELECT c.id
        FROM conversaciones c
        LEFT JOIN hidden_conversations co ON co.conversacion_id = c.id AND co.usuario_id = ?
        WHERE c.id = ? AND (c.usuario_uno_id = ? OR c.usuario_dos_id = ?)
        AND (co.id IS NULL OR co.reactivado_en IS NOT NULL)");
    $stmt->bind_param("iiii", $usuarioId, $chatId, $usuarioId, $usuarioId);
    $stmt->execute();
    return (bool) $stmt->get_result()->fetch_assoc();
}

// Comprueba pertenencia al chat aunque el usuario lo haya ocultado de su lista.
function perteneceAlChat($conn, $chatId, $usuarioId)
{
    $stmt = $conn->prepare("SELECT id FROM conversaciones WHERE id = ? AND (usuario_uno_id = ? OR usuario_dos_id = ?)");
    $stmt->bind_param("iii", $chatId, $usuarioId, $usuarioId);
    $stmt->execute();
    return (bool) $stmt->get_result()->fetch_assoc();
}

// Reactiva un chat para un usuario marcando desde cuando inicia su nuevo historial local.
function mostrarChatParaUsuario($conn, $chatId, $usuarioId)
{
    $stmt = $conn->prepare("UPDATE hidden_conversations
        SET reactivado_en = CURRENT_TIMESTAMP,
            visible_desde_mensaje_id = (SELECT COALESCE(MAX(m.id), 0) FROM mensajes m WHERE m.conversacion_id = ?)
        WHERE conversacion_id = ? AND usuario_id = ?");
    $stmt->bind_param("iii", $chatId, $chatId, $usuarioId);
    $stmt->execute();
}

// Devuelve los participantes de una conversacion para reactivar el chat cuando llega un mensaje nuevo.
function participantesChat($conn, $chatId)
{
    $stmt = $conn->prepare("SELECT usuario_uno_id, usuario_dos_id FROM conversaciones WHERE id = ?");
    $stmt->bind_param("i", $chatId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Convierte el tipo MIME en una categoria simple para decidir la previsualizacion.
function tipoArchivo($mime)
{
    if (str_starts_with($mime, "image/")) {
        return "imagen";
    }

    if (str_starts_with($mime, "video/")) {
        return "video";
    }

    if (str_starts_with($mime, "audio/")) {
        return "audio";
    }

    return "archivo";
}

// Procesa el archivo adjunto, valida su tamano y lo guarda con un nombre unico.
function guardarAdjunto()
{
    if (empty($_FILES["archivo"]) || $_FILES["archivo"]["error"] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $archivo = $_FILES["archivo"];

    if ($archivo["error"] !== UPLOAD_ERR_OK) {
        responder(false, "No se pudo subir el archivo. Revisa el tamano permitido por PHP.");
    }

    if ($archivo["size"] > maximoAdjunto()) {
        responder(false, "El archivo supera el limite maximo de 1GB.");
    }

    $directorio = __DIR__ . DIRECTORY_SEPARATOR . "uploads";
    if (!is_dir($directorio) && !mkdir($directorio, 0775, true)) {
        responder(false, "No se pudo crear la carpeta de adjuntos.");
    }

    $nombreOriginal = basename($archivo["name"]);
    $extension = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
    $nombreSeguro = bin2hex(random_bytes(16)) . ($extension ? "." . $extension : "");
    $rutaFisica = $directorio . DIRECTORY_SEPARATOR . $nombreSeguro;
    $rutaRelativa = "uploads/" . $nombreSeguro;
    $mime = mime_content_type($archivo["tmp_name"]) ?: "application/octet-stream";

    if (!move_uploaded_file($archivo["tmp_name"], $rutaFisica)) {
        responder(false, "No se pudo guardar el archivo en el servidor.");
    }

    return [
        "nombre" => $nombreOriginal,
        "ruta" => $rutaRelativa,
        "mime" => $mime,
        "tipo" => tipoArchivo($mime),
        "tamano" => (int) $archivo["size"]
    ];
}

// Elimina del disco los archivos asociados a los mensajes indicados.
function eliminarArchivosFisicos($conn, $whereSql, $tipos, ...$valores)
{
    $stmt = $conn->prepare("SELECT archivo_ruta FROM mensajes WHERE archivo_ruta IS NOT NULL AND " . $whereSql);
    if ($tipos !== "") {
        $stmt->bind_param($tipos, ...$valores);
    }
    $stmt->execute();
    $archivos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    foreach ($archivos as $archivo) {
        $ruta = __DIR__ . DIRECTORY_SEPARATOR . $archivo["archivo_ruta"];
        if (is_file($ruta)) {
            unlink($ruta);
        }
    }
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
    mostrarChatParaUsuario($conn, (int) $chat["id"], $actual);

    responder(true, "Chat listo.", ["conversacion_id" => (int) $chat["id"]]);
}

// Lista los chats del usuario con ultimo mensaje y contador de mensajes no leidos.
if ($accion === "listar_chats") {
    $actual = usuarioActual();

    $sql = "SELECT c.id,
            CASE WHEN c.usuario_uno_id = ? THEN u2.id ELSE u1.id END AS usuario_id,
            CASE WHEN c.usuario_uno_id = ? THEN u2.nombre ELSE u1.nombre END AS nombre,
            CASE WHEN c.usuario_uno_id = ? THEN u2.correo ELSE u1.correo END AS correo,
            CASE WHEN co.id IS NOT NULL AND co.reactivado_en IS NULL THEN 1 ELSE 0 END AS borrado_local,
            CASE
                WHEN co.id IS NOT NULL AND co.reactivado_en IS NULL THEN 'Chat eliminado. Toca para iniciar de nuevo.'
                ELSE COALESCE((SELECT CASE
                    WHEN m.contenido IS NOT NULL AND m.contenido <> '' THEN m.contenido
                    WHEN m.archivo_nombre IS NOT NULL THEN CONCAT('[Adjunto] ', m.archivo_nombre)
                    ELSE 'Sin mensajes aun'
                END FROM mensajes m
                WHERE m.conversacion_id = c.id AND (co.id IS NULL OR m.id > COALESCE(co.visible_desde_mensaje_id, 0))
                ORDER BY m.creado_en DESC, m.id DESC LIMIT 1), 'Sin mensajes aun')
            END AS ultimo_mensaje,
            CASE
                WHEN co.id IS NOT NULL AND co.reactivado_en IS NULL THEN co.ocultado_en
                ELSE COALESCE((SELECT creado_en FROM mensajes m
                    WHERE m.conversacion_id = c.id AND (co.id IS NULL OR m.id > COALESCE(co.visible_desde_mensaje_id, 0))
                    ORDER BY m.creado_en DESC, m.id DESC LIMIT 1), COALESCE(co.reactivado_en, c.creado_en))
            END AS fecha,
            CASE
                WHEN co.id IS NOT NULL AND co.reactivado_en IS NULL THEN 0
                ELSE (SELECT COUNT(*) FROM mensajes m
                    WHERE m.conversacion_id = c.id AND m.remitente_id <> ? AND m.leido = 0
                    AND (co.id IS NULL OR m.id > COALESCE(co.visible_desde_mensaje_id, 0)))
            END AS no_leidos
        FROM conversaciones c
        INNER JOIN usuarios_chat u1 ON u1.id = c.usuario_uno_id
        INNER JOIN usuarios_chat u2 ON u2.id = c.usuario_dos_id
        LEFT JOIN hidden_conversations co ON co.conversacion_id = c.id AND co.usuario_id = ?
        WHERE c.usuario_uno_id = ? OR c.usuario_dos_id = ?
        ORDER BY fecha DESC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iiiiiii", $actual, $actual, $actual, $actual, $actual, $actual, $actual);
    $stmt->execute();
    responder(true, "", $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
}

// Lee el historial de mensajes de una conversacion y marca como leidos los mensajes recibidos.
if ($accion === "leer_mensajes") {
    $actual = usuarioActual();
    $chatId = (int) ($_GET["conversacion_id"] ?? 0);

    if (!validarAccesoChat($conn, $chatId, $actual)) {
        responder(false, "No tienes acceso a este chat.");
    }

    $stmt = $conn->prepare("UPDATE mensajes m
        LEFT JOIN hidden_conversations co ON co.conversacion_id = m.conversacion_id AND co.usuario_id = ?
        SET m.leido = 1
        WHERE m.conversacion_id = ? AND m.remitente_id <> ?
        AND (co.id IS NULL OR m.id > COALESCE(co.visible_desde_mensaje_id, 0))");
    $stmt->bind_param("iii", $actual, $chatId, $actual);
    $stmt->execute();

    $stmt = $conn->prepare("SELECT m.id, m.contenido, m.remitente_id, m.creado_en, m.actualizado_en,
            m.archivo_nombre, m.archivo_ruta, m.archivo_mime, m.archivo_tipo, m.archivo_tamano,
            u.nombre, u.correo
        FROM mensajes m
        INNER JOIN usuarios_chat u ON u.id = m.remitente_id
        LEFT JOIN hidden_conversations co ON co.conversacion_id = m.conversacion_id AND co.usuario_id = ?
        WHERE m.conversacion_id = ? AND (co.id IS NULL OR m.id > COALESCE(co.visible_desde_mensaje_id, 0))
        ORDER BY m.creado_en ASC");
    $stmt->bind_param("ii", $actual, $chatId);
    $stmt->execute();
    responder(true, "", $stmt->get_result()->fetch_all(MYSQLI_ASSOC));
}

// Crea un mensaje nuevo dentro de una conversacion existente.
if ($accion === "crear_mensaje") {
    $actual = usuarioActual();
    $chatId = (int) ($_POST["conversacion_id"] ?? 0);
    $contenido = texto("contenido");
    $adjunto = guardarAdjunto();

    if ($contenido === "" && !$adjunto) {
        responder(false, "Escribe un mensaje o adjunta un archivo antes de enviarlo.");
    }

    if (!validarAccesoChat($conn, $chatId, $actual)) {
        if ($adjunto && is_file(__DIR__ . DIRECTORY_SEPARATOR . $adjunto["ruta"])) {
            unlink(__DIR__ . DIRECTORY_SEPARATOR . $adjunto["ruta"]);
        }
        responder(false, "No tienes acceso a este chat.");
    }

    $archivoNombre = $adjunto["nombre"] ?? null;
    $archivoRuta = $adjunto["ruta"] ?? null;
    $archivoMime = $adjunto["mime"] ?? null;
    $archivoTipo = $adjunto["tipo"] ?? null;
    $archivoTamano = $adjunto["tamano"] ?? null;

    $stmt = $conn->prepare("INSERT INTO mensajes
        (conversacion_id, remitente_id, contenido, archivo_nombre, archivo_ruta, archivo_mime, archivo_tipo, archivo_tamano)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iisssssi", $chatId, $actual, $contenido, $archivoNombre, $archivoRuta, $archivoMime, $archivoTipo, $archivoTamano);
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

    $stmt = $conn->prepare("SELECT archivo_ruta FROM mensajes WHERE id = ? AND remitente_id = ?");
    $stmt->bind_param("ii", $mensajeId, $actual);
    $stmt->execute();
    $mensaje = $stmt->get_result()->fetch_assoc();

    if (!$mensaje) {
        responder(false, "Solo puedes editar tus propios mensajes.");
    }

    if ($contenido === "" && empty($mensaje["archivo_ruta"])) {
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

    eliminarArchivosFisicos($conn, "id = ? AND remitente_id = ?", "ii", $mensajeId, $actual);

    $stmt = $conn->prepare("DELETE FROM mensajes WHERE id = ? AND remitente_id = ?");
    $stmt->bind_param("ii", $mensajeId, $actual);
    $stmt->execute();
    responder($stmt->affected_rows > 0, $stmt->affected_rows > 0 ? "Mensaje eliminado." : "Solo puedes eliminar tus propios mensajes.");
}

// Oculta una conversacion solo para el usuario actual sin borrarla para la otra cuenta.
if ($accion === "eliminar_chat") {
    $actual = usuarioActual();
    $chatId = (int) ($_POST["conversacion_id"] ?? 0);

    if (!perteneceAlChat($conn, $chatId, $actual)) {
        responder(false, "No tienes acceso a este chat.");
    }

    $stmt = $conn->prepare("INSERT INTO hidden_conversations
        (conversacion_id, usuario_id, ocultado_en, reactivado_en, visible_desde_mensaje_id)
        VALUES (?, ?, CURRENT_TIMESTAMP, NULL, (SELECT COALESCE(MAX(m.id), 0) FROM mensajes m WHERE m.conversacion_id = ?))
        ON DUPLICATE KEY UPDATE
            ocultado_en = CURRENT_TIMESTAMP,
            reactivado_en = NULL,
            visible_desde_mensaje_id = (SELECT COALESCE(MAX(m2.id), 0) FROM mensajes m2 WHERE m2.conversacion_id = ?)");
    $stmt->bind_param("iiii", $chatId, $actual, $chatId, $chatId);
    $stmt->execute();
    responder(true, "Chat eliminado de tu cuenta.");
}

// Responde cuando la accion no coincide con ninguna operacion disponible.
responder(false, "Accion no valida.");
?>


