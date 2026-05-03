<?php
// Desactiva excepciones automaticas de mysqli para manejar errores con mensajes controlados.
mysqli_report(MYSQLI_REPORT_OFF);

// Define los datos principales para conectarse al servidor MySQL de XAMPP.
$Servidor = "localhost";
$Usuario = "root";
$password = "";
$BaseDeDatos = "usuarios";

// Crea la conexion con la base de datos usando mysqli.
$conn = @new mysqli($Servidor, $Usuario, $password, $BaseDeDatos);

// Verifica si ocurrio algun error al intentar conectar.
if ($conn->connect_error) {
    if (basename($_SERVER["SCRIPT_FILENAME"]) === "api.php") {
        http_response_code(500);
        echo json_encode(["ok" => false, "mensaje" => "No se pudo conectar a MySQL. Activa MySQL en XAMPP y vuelve a intentar."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    die("Conexion fallida: " . $conn->connect_error);
}

// Configura la conexion para trabajar correctamente con acentos y caracteres especiales.
$conn->set_charset("utf8mb4");

// Si este archivo se abre directamente en el navegador, muestra el estado de la conexion.
if (basename($_SERVER["SCRIPT_FILENAME"]) === basename(__FILE__)) {
    echo "Conexion exitosa";
    $conn->close();
}
?>

