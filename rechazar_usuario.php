<?php
// DEFENSA: Comprueba el permiso administrativo y elimina únicamente una solicitud inactiva de vecino que no tenga reportes asociados.
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405); echo json_encode(['success'=>false,'message'=>'Método no permitido']); exit;
}
require_once __DIR__.'/conexion.php';
require_once __DIR__.'/autenticacion_api.php';
try {
    cmExigirAdministrador($conn);
    $datos = json_decode(file_get_contents('php://input'), true);
    $id = filter_var($datos['idUsuario'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$id) {
        http_response_code(422); echo json_encode(['success'=>false,'message'=>'Usuario inválido']); exit;
    }
    $stmt = $conn->prepare("DELETE FROM usuarios WHERE idUsuario=? AND rol='Usuario' AND estado='Inactivo' AND NOT EXISTS (SELECT 1 FROM reportes WHERE reportes.idUsuario=usuarios.idUsuario)");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $ok = $stmt->affected_rows === 1;
    $stmt->close();
    http_response_code($ok ? 200 : 409);
    echo json_encode(['success'=>$ok,'message'=>$ok?'Solicitud rechazada correctamente.':'Solo se pueden rechazar solicitudes pendientes sin reportes asociados.'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(409);
    echo json_encode(['success'=>false,'message'=>'No se pudo rechazar la solicitud. Comprueba los datos relacionados.'], JSON_UNESCAPED_UNICODE);
}
