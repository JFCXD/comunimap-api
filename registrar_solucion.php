<?php
// DEFENSA: Recibe datos y archivos multipart desde Android, verifica al administrador y transfiere el cierre a Laravel para reutilizar su almacenamiento y lógica.
// Registro documentado desde Android. Reutiliza autenticación y almacenamiento existentes.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// DEFENSA: Establece el estado HTTP y devuelve el resultado como JSON.
function cmRespuestaSolucion(int $codigo, array $datos): void {
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
// DEFENSA: Devuelve una respuesta de error del proceso de cierre.
function cmErrorSolucion(int $codigo, string $mensaje): void {
    cmRespuestaSolucion($codigo, ['success'=>false,'message'=>$mensaje]);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    cmErrorSolucion(405, 'Método no permitido.');
}
require_once __DIR__.'/conexion.php';
require_once __DIR__.'/autenticacion_api.php';

// DEFENSA: Valida el archivo recibido y prepara su transferencia mediante cURL.
function cmArchivoSolucion(array $archivo, bool $foto): CURLFile {
    $ruta = $archivo['tmp_name'] ?? '';
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
        !is_string($ruta) || !is_uploaded_file($ruta) ||
        filesize($ruta) < 1 || filesize($ruta) > 6*1024*1024) {
        cmErrorSolucion(422, 'Cada archivo debe ser válido y pesar como máximo 6 MB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($ruta);
    $tipos = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!$foto) $tipos['application/pdf'] = 'pdf';
    if (!isset($tipos[$mime]) || ($mime !== 'application/pdf' && @getimagesize($ruta) === false)) {
        cmErrorSolucion(422, 'Formato de evidencia no permitido.');
    }
    $nombre = basename(str_replace(chr(92), '/', (string)($archivo['name'] ?? 'archivo')));
    $nombre = preg_replace('/[[:cntrl:]]/', '', $nombre);
    $nombre = mb_substr(pathinfo($nombre, PATHINFO_FILENAME), 0, 150);
    return new CURLFile($ruta, $mime, ($nombre ?: 'archivo').'.'.$tipos[$mime]);
}
try {
    $admin = cmExigirAdministrador($conn);
    $id = filter_var($_POST['idReporte'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $tipo = $_POST['tipo'] ?? '';
    $explicacion = $_POST['explicacion'] ?? '';
    $responsable = $_POST['responsable'] ?? '';
    $ids = $_POST['idsReportes'] ?? null;
    if (!$id || !in_array($tipo, ['individual','grupo'], true) ||
        !is_string($explicacion) || !is_string($responsable) || !is_array($ids) || !$ids) {
        cmErrorSolucion(422, 'Completa los datos de la solución.');
    }
    $explicacion = trim($explicacion);
    $responsable = trim($responsable);
    if (mb_strlen($explicacion)<15 || mb_strlen($explicacion)>10000 || mb_strlen($responsable)>180) {
        cmErrorSolucion(422, 'La explicación debe tener entre 15 y 10000 caracteres y el responsable hasta 180.');
    }
    $integrantes = [];
    foreach ($ids as $valor) {
        $rid = filter_var($valor, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$rid || in_array($rid, $integrantes, true)) cmErrorSolucion(422, 'Identificadores de reportes inválidos.');
        $integrantes[] = $rid;
    }
    if (!in_array($id, $integrantes, true) || ($tipo === 'individual' && count($integrantes)!==1) ||
        ($tipo === 'grupo' && count($integrantes)<2)) {
        cmErrorSolucion(422, 'Los integrantes no corresponden al tipo de solución.');
    }
    if (!isset($_FILES['foto_despues']) || !is_array($_FILES['foto_despues'])) {
        cmErrorSolucion(422, 'La fotografía posterior es obligatoria.');
    }
    $partes = [
        'tipo'=>$tipo, 'idAdministrador'=>(string)$admin,
        'explicacion'=>$explicacion, 'responsable'=>$responsable,
        'foto_despues'=>cmArchivoSolucion($_FILES['foto_despues'], true),
    ];
    foreach ($integrantes as $i=>$rid) $partes["idsReportes[$i]"] = (string)$rid;
    if (isset($_FILES['anexos'])) {
        $a = $_FILES['anexos'];
        if (!is_array($a['name'] ?? null) || count($a['name'])>5) {
            cmErrorSolucion(422, 'Puedes adjuntar hasta cinco anexos.');
        }
        foreach ($a['name'] as $i=>$nombre) {
            $partes["anexos[$i]"] = cmArchivoSolucion([
                'name'=>$nombre,'tmp_name'=>$a['tmp_name'][$i] ?? '',
                'error'=>$a['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            ], false);
        }
    }
    $secreto = getenv('COMUNIMAP_IMAGE_UPLOAD_SECRET');
    if (!is_string($secreto) || strlen($secreto)<32) {
        cmErrorSolucion(503, 'El servicio de almacenamiento no está disponible.');
    }
    $curl = curl_init('https://comunimap-production.up.railway.app/api/reportes/'.$id.'/solucion');
    if ($curl === false) throw new RuntimeException('No se pudo conectar con Laravel.');
    curl_setopt_array($curl, [
        CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_CONNECTTIMEOUT=>10, CURLOPT_TIMEOUT=>180,
        CURLOPT_HTTPHEADER=>['Accept: application/json','X-Comunimap-Image-Secret: '.$secreto],
        CURLOPT_POSTFIELDS=>$partes,
    ]);
    $respuesta = curl_exec($curl);
    $codigo = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $datos = is_string($respuesta) ? json_decode($respuesta, true) : null;
    if ($codigo>=200 && $codigo<300 && is_array($datos) && ($datos['success'] ?? false)===true) {
        cmRespuestaSolucion(201, $datos);
    }
    if ($codigo>=400 && $codigo<500 && is_array($datos)) {
        cmRespuestaSolucion($codigo, ['success'=>false,
            'message'=>$datos['message'] ?? 'No se pudo registrar la solución.',
            'errors'=>$datos['errors'] ?? new stdClass()]);
    }
    cmErrorSolucion(502, 'No se pudo confirmar el registro. Actualiza los reportes antes de volver a intentarlo.');
} catch (Throwable $e) {
    error_log('ComuniMap registrar_solucion: '.$e->getMessage());
    cmErrorSolucion(500, 'No se pudo registrar la solución.');
}
