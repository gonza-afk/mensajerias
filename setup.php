<?php
// Define los datos de conexion para poder crear la base si todavia no existe.
$Servidor = "localhost";
$Usuario = "root";
$password = "";
$BaseDeDatos = "usuarios";

// Desactiva excepciones automaticas para mostrar errores faciles de entender.
mysqli_report(MYSQLI_REPORT_OFF);

// Se conecta primero al servidor MySQL sin seleccionar base de datos.
$admin = new mysqli($Servidor, $Usuario, $password);

// Verifica que MySQL este disponible antes de continuar con la instalacion.
if ($admin->connect_error) {
    die("No se pudo conectar al servidor MySQL: " . $admin->connect_error);
}

// Crea la base de datos requerida por el archivo conexion.php.
if (!$admin->query("CREATE DATABASE IF NOT EXISTS `$BaseDeDatos` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    die("No se pudo crear la base de datos: " . $admin->error);
}

// Cierra la conexion administrativa antes de usar la conexion normal del sistema.
$admin->close();

// Carga la conexion principal a la base de datos.
require_once "conexion.php";

// Guarda las consultas SQL necesarias para crear las tablas del sistema.
$consultas = [
    "CREATE TABLE IF NOT EXISTS usuarios_chat (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL,
        correo VARCHAR(160) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS conversaciones (
        id INT AUTO_INCREMENT PRIMARY KEY,
        usuario_uno_id INT NOT NULL,
        usuario_dos_id INT NOT NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY conversacion_unica (usuario_uno_id, usuario_dos_id),
        FOREIGN KEY (usuario_uno_id) REFERENCES usuarios_chat(id) ON DELETE CASCADE,
        FOREIGN KEY (usuario_dos_id) REFERENCES usuarios_chat(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS mensajes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        conversacion_id INT NOT NULL,
        remitente_id INT NOT NULL,
        contenido TEXT NOT NULL,
        leido TINYINT(1) DEFAULT 0,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (conversacion_id) REFERENCES conversaciones(id) ON DELETE CASCADE,
        FOREIGN KEY (remitente_id) REFERENCES usuarios_chat(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
];

// Ejecuta cada consulta y detiene el proceso si existe un error.
foreach ($consultas as $sql) {
    if (!$conn->query($sql)) {
        die("Error creando tablas: " . $conn->error);
    }
}

// Entrega una respuesta simple para confirmar que el sistema quedo instalado.
echo "Base de datos preparada correctamente. Ya puedes abrir index.php";

// Cierra la conexion despues de finalizar la instalacion.
$conn->close();
?>
