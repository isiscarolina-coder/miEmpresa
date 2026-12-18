<?php
header("Content-Type: application/json; charset=UTF-8");

$host = getenv("DB_HOST") ?: "gateway01.us-east-1.prod.aws.tidbcloud.com";
$user = getenv("DB_USER") ?: "4Asq3bxQtZ3iP3r.root";
$pass = getenv("DB_PASS") ?: "";
$db   = getenv("DB_NAME") ?: "test";
$port = intval(getenv("DB_PORT") ?: 4000);

$conexion = mysqli_init();
if (!$conexion) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Fallo al inicializar mysqli"]);
    exit;
}

$ca_cert = "/etc/ssl/certs/ca-certificates.crt";
mysqli_ssl_set($conexion, NULL, NULL, $ca_cert, NULL, NULL);

if (!mysqli_real_connect($conexion, $host, $user, $pass, $db, $port, NULL, MYSQLI_CLIENT_SSL)) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Fallo conexión: " . mysqli_connect_error()]);
    exit;
}

$conexion->set_charset("utf8mb4");

// Leer JSON del body (POST) o query string (GET)
$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);

$idAdmin = 0;
if (is_array($data) && isset($data["idAdmin"])) {
    $idAdmin = intval($data["idAdmin"]);
} elseif (isset($_GET["idAdmin"])) {
    $idAdmin = intval($_GET["idAdmin"]);
}

if ($idAdmin <= 0) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "ID de empresario no proporcionado"]);
    $conexion->close();
    exit;
}
