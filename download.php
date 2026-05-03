<?php
// Inicia sesion para validar que solo participantes del chat puedan descargar adjuntos.
session_start();

// Carga la conexion principal de la base de datos.
require_once "conexion.php";

// Detiene la descarga si el usuario no ha iniciado sesion.
if (empty($_SESSION["usuario_id"])) {
    http_response_code(403);
    exit("Acceso denegado.");
}

// Obtiene el mensaje solicitado desde el enlace de descarga o previsualizacion.
$usuarioId = (int) $_SESSION["usuario_id"];
$mensajeId = (int) ($_GET["mensaje_id"] ?? 0);

// Busca el archivo y confirma que pertenezca a una conversacion del usuario actual.
$stmt = $conn->prepare("SELECT m.archivo_nombre, m.archivo_ruta, m.archivo_mime
    FROM mensajes m
    INNER JOIN conversaciones c ON c.id = m.conversacion_id
    LEFT JOIN hidden_conversations co ON co.conversacion_id = c.id AND co.usuario_id = ?
    WHERE m.id = ? AND (c.usuario_uno_id = ? OR c.usuario_dos_id = ?)
    AND (co.id IS NULL OR (co.reactivado_en IS NOT NULL AND m.id > COALESCE(co.visible_desde_mensaje_id, 0)))");
$stmt->bind_param("iiii", $usuarioId, $mensajeId, $usuarioId, $usuarioId);
$stmt->execute();
$archivo = $stmt->get_result()->fetch_assoc();

// Rechaza la peticion si el archivo no existe o no pertenece al usuario.
if (!$archivo || empty($archivo["archivo_ruta"]) || !is_file(__DIR__ . "/" . $archivo["archivo_ruta"])) {
    http_response_code(404);
    exit("Archivo no encontrado.");
}

// Prepara encabezados para mostrar o descargar el archivo de forma segura.
$ruta = __DIR__ . "/" . $archivo["archivo_ruta"];
$nombre = basename($archivo["archivo_nombre"]);
$mime = $archivo["archivo_mime"] ?: "application/octet-stream";
$disposicion = isset($_GET["preview"]) ? "inline" : "attachment";

header("Content-Type: " . $mime);
header("Content-Length: " . filesize($ruta));
header("Content-Disposition: " . $disposicion . "; filename=\"" . addslashes($nombre) . "\"");
header("X-Content-Type-Options: nosniff");
readfile($ruta);
exit;
?>
