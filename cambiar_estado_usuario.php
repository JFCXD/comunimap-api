<?php
// DEFENSA: Actualiza el estado de la cuenta y comprueba mayoría de edad cuando se pretende activarla.

// =====================================================
// API - CAMBIAR ESTADO DE USUARIO
// =====================================================

header('Content-Type: application/json; charset=utf-8');

// Solo permitimos POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'Método no permitido'
    ]);

    exit;
}

// Incluimos la conexión
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/edad_usuario.php';

// Leemos el JSON
$datos = json_decode(file_get_contents('php://input'), true);

// Validamos
if (
    empty($datos['idUsuario']) ||
    empty($datos['estado'])
) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Faltan datos obligatorios'
    ]);

    exit;
}

// Datos
$idUsuario = (int) $datos['idUsuario'];
$estado = trim($datos['estado']);

if (strcasecmp($estado, 'Activo') === 0) {
    $consultaEdad = $conn->prepare('SELECT estado, fechaNacimiento FROM usuarios WHERE idUsuario = ? LIMIT 1');
$consultaEdad->bind_param('i', $idUsuario);
$consultaEdad->execute();
$usuarioEdad = $consultaEdad->get_result()->fetch_assoc();
$consultaEdad->close();
    if ($usuarioEdad && strcasecmp($usuarioEdad['estado'], 'Activo') !== 0 && !cmUsuarioMayorDeEdad($usuarioEdad['fechaNacimiento'])) {
    http_response_code(422);
    echo json_encode(['success'=>false,'message'=>'Debes tener al menos 18 años cumplidos.'], JSON_UNESCAPED_UNICODE);
    $conn->close();
    exit;
    }
}

// Actualizamos
$stmt = $conn->prepare("
    UPDATE usuarios
    SET estado = ?
    WHERE idUsuario = ?
");

// Asignamos valores
$stmt->bind_param(
    'si',
    $estado,
    $idUsuario
);

// Ejecutamos
if (!$stmt->execute()) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Error al cambiar estado'
    ]);

    exit;
}

// Respondemos
echo json_encode([
    'success' => true,
    'message' => 'Estado del usuario actualizado correctamente'
], JSON_UNESCAPED_UNICODE);

// Cerramos recursos
$stmt->close();
$conn->close();
