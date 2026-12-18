<?php
header("Content-Type: application/json; charset=UTF-8");

$host = "gateway01.us-east-1.prod.aws.tidbcloud.com";
$user = "4Asq3bxQtZ3iP3r.root";
$pass = "Kt7JQCCjn0CTWYAx";
$db   = "test";
$port = 4000;

// 1. Inicializar el objeto
$conexion = mysqli_init();
if (!$conexion) {
    http_response_code(500);
    die(json_encode(["status" => "error", "message" => "Fallo al inicializar mysqli"]));
}

// 2. Configurar SSL
$ca_cert = "/etc/ssl/certs/ca-certificates.crt";
mysqli_ssl_set($conexion, NULL, NULL, $ca_cert, NULL, NULL);

// 3. Conexión
$resultado = mysqli_real_connect($conexion, $host, $user, $pass, $db, $port, NULL, MYSQLI_CLIENT_SSL);

if (!$resultado) {
    http_response_code(500);
    die(json_encode([
        "status" => "error",
        "message" => "Fallo conexión: " . mysqli_connect_error()
    ]));
}

$conexion->set_charset("utf8mb4");

// 4. Lógica de eliminación en cascada (transaccional)
$idAdmin = isset($_GET['idAdmin']) ? intval($_GET['idAdmin']) : 0;

if ($idAdmin <= 0) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "ID de empresario (idAdmin) no proporcionado"]);
    $conexion->close();
    exit;
}

try {
    // Verificar que el empresario exista
    $stmtCheck = $conexion->prepare("SELECT idusuarioMaestro FROM usuariomaestro WHERE idusuarioMaestro = ?");
    if (!$stmtCheck) {
        throw new Exception("Error al preparar verificación: " . $conexion->error);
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

    // Iniciar transacción
    $conexion->begin_transaction();

    // Paso 1: Borrar ventas de todos los usuarios (operadores) asociados al empresario
    // Ajusta 'idUsuario' / 'idusuarioMaestro' si tus columnas tienen otro nombre
    $sqlVentas = "DELETE FROM venta
                  WHERE idUsuario IN (
                      SELECT idUsuario FROM usuario WHERE idusuarioMaestro = ?
                  )";
    $stmtVentas = $conexion->prepare($sqlVentas);
    if (!$stmtVentas) {
        throw new Exception("Error al preparar borrado de ventas: " . $conexion->error);
    }
    $stmtVentas->bind_param("i", $idAdmin);
    if (!$stmtVentas->execute()) {
        throw new Exception("Error al borrar ventas: " . $stmtVentas->error);
    }
    $ventasEliminadas = $stmtVentas->affected_rows;
    $stmtVentas->close();

    // Paso 2: Borrar usuarios (operadores) del empresario
    $sqlUsuarios = "DELETE FROM usuario WHERE idusuarioMaestro = ?";
    $stmtUsuarios = $conexion->prepare($sqlUsuarios);
    if (!$stmtUsuarios) {
        throw new Exception("Error al preparar borrado de usuarios: " . $conexion->error);
    }
    $stmtUsuarios->bind_param("i", $idAdmin);
    if (!$stmtUsuarios->execute()) {
        throw new Exception("Error al borrar usuarios: " . $stmtUsuarios->error);
    }
    $usuariosEliminados = $stmtUsuarios->affected_rows;
    $stmtUsuarios->close();

    // Paso 3: Borrar el empresario
    $sqlAdmin = "DELETE FROM usuariomaestro WHERE idusuarioMaestro = ?";
    $stmtAdmin = $conexion->prepare($sqlAdmin);
    if (!$stmtAdmin) {
        throw new Exception("Error al preparar borrado de empresario: " . $conexion->error);
    }
    $stmtAdmin->bind_param("i", $idAdmin);
    if (!$stmtAdmin->execute()) {
        throw new Exception("Error al borrar empresario: " . $stmtAdmin->error);
    }
    $adminEliminado = $stmtAdmin->affected_rows;
    $stmtAdmin->close();

    // Confirmar todo
    $conexion->commit();

    echo json_encode([
        "status" => "success",
        "message" => "Empresario y sus relaciones eliminados correctamente",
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
        "message" => "Transacción revertida: " . $e->getMessage()
    ]);
}

$conexion->close();
?>
