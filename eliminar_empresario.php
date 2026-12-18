<?php
ini_set('display_errors', '0');
error_reporting(E_ALL);
header("Content-Type: application/json; charset=UTF-8");

register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) {
            http_response_code(500);
            header("Content-Type: application/json; charset=UTF-8");
        }
        echo json_encode([
            "status" => "error",
            "message" => "Fallo fatal en el servidor: " . $err['message']
        ]);
    }
});

$host = getenv("DB_HOST") ?: "gateway01.us-east-1.prod.aws.tidbcloud.com";
$user = getenv("DB_USER") ?: "4Asq3bxQtZ3iP3r.root";
$pass = getenv("DB_PASS") ?: "";
$db   = getenv("DB_NAME") ?: "test";
$port = intval(getenv("DB_PORT") ?: 4000);

if ($pass === "") {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Falta configurar DB_PASS en el servidor"]);
    exit;
}

$conexion = mysqli_init();
if (!$conexion) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Fallo al inicializar mysqli"]);
    exit;
}

$ca_cert = "/etc/ssl/certs/ca-certificates.crt";
if (file_exists($ca_cert)) {
    mysqli_ssl_set($conexion, NULL, NULL, $ca_cert, NULL, NULL);
}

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
} elseif (isset($_POST["idAdmin"])) {
    $idAdmin = intval($_POST["idAdmin"]);
} elseif (isset($_GET["idAdmin"])) {
    $idAdmin = intval($_GET["idAdmin"]);
}

if ($idAdmin <= 0) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "ID de empresario no proporcionado"]);
    $conexion->close();
    exit;
}

try {
    $stmtCheck = $conexion->prepare("SELECT idusuarioMaestro FROM usuariomaestro WHERE idusuarioMaestro = ?");
    if (!$stmtCheck) {
        throw new Exception("Error al verificar empresario: " . $conexion->error);
    }
    $stmtCheck->bind_param("i", $idAdmin);
    $stmtCheck->execute();
    $resCheck = $stmtCheck->get_result();
    if ($resCheck->num_rows === 0) {
        $stmtCheck->close();
        http_response_code(404);
        echo json_encode(["status" => "error", "message" => "Empresario no encontrado"]);
        $conexion->close();
        exit;
    }
    $stmtCheck->close();

    $conexion->begin_transaction();

    $sqlVentas = "DELETE FROM venta WHERE idUsuario IN (SELECT idUsuario FROM usuario WHERE idusuarioMaestro = ?)";
    $stmtVentas = $conexion->prepare($sqlVentas);
    if (!$stmtVentas) {
        throw new Exception("Error al preparar borrado de ventas: " . $conexion->error);
    }
    $stmtVentas->bind_param("i", $idAdmin);
    $stmtVentas->execute();
    $ventasEliminadas = $stmtVentas->affected_rows;
    $stmtVentas->close();

    $sqlUsuarios = "DELETE FROM usuario WHERE idusuarioMaestro = ?";
    $stmtUsuarios = $conexion->prepare($sqlUsuarios);
    if (!$stmtUsuarios) {
        throw new Exception("Error al preparar borrado de usuarios: " . $conexion->error);
    }
    $stmtUsuarios->bind_param("i", $idAdmin);
    $stmtUsuarios->execute();
    $usuariosEliminados = $stmtUsuarios->affected_rows;
    $stmtUsuarios->close();

    $sqlAdmin = "DELETE FROM usuariomaestro WHERE idusuarioMaestro = ?";
    $stmtAdmin = $conexion->prepare($sqlAdmin);
    if (!$stmtAdmin) {
        throw new Exception("Error al preparar borrado de empresario: " . $conexion->error);
    }
    $stmtAdmin->bind_param("i", $idAdmin);
    $stmtAdmin->execute();
    $adminEliminado = $stmtAdmin->affected_rows;
    $stmtAdmin->close();

    $conexion->commit();

    echo json_encode([
        "status" => "success",
        "message" => "Empresario eliminado correctamente",
        "eliminados" => [
            "ventas" => $ventasEliminadas,
            "usuarios" => $usuariosEliminados,
            "empresario" => $adminEliminado
        ]
    ]);
} catch (Throwable $e) {
    $conexion->rollback();
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "No se pudo completar la eliminación: " . $e->getMessage()
    ]);
}

$conexion->close();
