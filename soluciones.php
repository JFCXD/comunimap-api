<?php
// DEFENSA: Consulta las soluciones documentadas vinculadas a reportes; la consulta se limita según el rol del usuario autenticado.
// Consulta de soluciones documentadas existentes. No modifica datos.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/autenticacion_api.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

try {
    $idUsuario = cmExigirUsuarioActivo($conn);
    $rolStmt = $conn->prepare('SELECT rol FROM usuarios WHERE idUsuario = ? LIMIT 1');
    $rolStmt->bind_param('i', $idUsuario);
    $rolStmt->execute();
    $cuenta = $rolStmt->get_result()->fetch_assoc();
    $rolStmt->close();
    $admin = ($cuenta['rol'] ?? '') === 'Administrador';

    // El vecino solo recibe vínculos de sus propios reportes.
    // El administrador recibe todos los vínculos para agrupar por solucion_id.
    $sql = "SELECT sr.reporte_id, s.id AS solucion_id, s.explicacion,
                   s.responsable, s.foto_despues, s.anexos, s.created_at
            FROM solucion_reporte sr
            INNER JOIN soluciones_documentadas s ON s.id = sr.solucion_id
            INNER JOIN reportes r ON r.idReporte = sr.reporte_id
            WHERE LOWER(TRIM(r.estado)) IN ('solucionado', 'resuelto')";
    if (!$admin) {
        $sql .= ' AND r.idUsuario = ?';
    }
    $sql .= ' ORDER BY s.id DESC, sr.reporte_id ASC';
    $stmt = $conn->prepare($sql);
    if (!$admin) {
        $stmt->bind_param('i', $idUsuario);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    // Las rutas son relativas al disco public de Laravel, no al servidor API.
    $urlPublica = static function ($ruta): ?string {
        if (!is_string($ruta) || !preg_match('~^soluciones/(?:anexos/)?[A-Za-z0-9_.-]+$~D', $ruta)) {
            return null;
        }
        if (in_array(basename($ruta), ['.', '..'], true)) {
            return null;
        }
        return 'https://comunimap-production.up.railway.app/storage/' . $ruta;
    };
    $soluciones = [];
    while ($fila = $result->fetch_assoc()) {
        $anexos = [];
        $archivos = json_decode($fila['anexos'] ?? '[]', true);
        if (is_array($archivos)) {
            foreach ($archivos as $archivo) {
                if (!is_array($archivo)) continue;
                $url = $urlPublica($archivo['ruta'] ?? null);
                if ($url !== null) {
                    $anexos[] = [
                        'nombre' => (string)($archivo['nombre'] ?? 'Anexo'),
                        'url' => $url
                    ];
                }
            }
        }
        $soluciones[] = [
            'idReporte' => (string)$fila['reporte_id'],
            'idSolucion' => (string)$fila['solucion_id'],
            'explicacion' => (string)$fila['explicacion'],
            'responsable' => $fila['responsable'],
            'fotoDespuesUrl' => $urlPublica($fila['foto_despues']),
            'anexos' => $anexos,
            'fechaSolucion' => $fila['created_at']
        ];
    }
    $stmt->close();
    echo json_encode(['success' => true, 'soluciones' => $soluciones], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    error_log('ComuniMap soluciones.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudieron consultar las soluciones']);
}
