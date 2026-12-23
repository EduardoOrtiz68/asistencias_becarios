<?php
declare(strict_types=1);
require_once __DIR__ . '/document_common.php';
requireMethod('GET');
$fileId=formId($_GET['id_archivo'] ?? null);
$id=formId($_GET['id_empleado'] ?? null);
$mode=$_GET['modo'] ?? 'ver';
if (!in_array($mode,['ver','descargar'],true)) formError('Modo inválido.','INVALID_MODE',422);
try {
    $pdo=getConnection();
    $stmt=$pdo->prepare('SELECT Nombre_Original,Ruta,Mime FROM archivos_empleados WHERE Id_Archivo=:file AND Id_Empleado=:id');
    $stmt->execute(['file'=>$fileId,'id'=>$id]);
    $file=$stmt->fetch(PDO::FETCH_ASSOC);
    if (!$file) formError('Archivo no encontrado.','DOCUMENT_NOT_FOUND',404);
    if (!in_array($file['Mime'],['application/pdf','image/png','image/jpeg'],true)) formError('Formato no permitido.','INVALID_MIME',415);
    $path=employeeStoragePath($file['Ruta']);
    if (!is_file($path) || !is_readable($path)) formError('Archivo no disponible.','DOCUMENT_NOT_FOUND',404);
    $stream=fopen($path,'rb');
    if ($stream===false) formError('Archivo no disponible.','DOCUMENT_NOT_FOUND',404);
    $extensions=['application/pdf'=>'pdf','image/png'=>'png','image/jpeg'=>'jpg'];
    $base=pathinfo($file['Nombre_Original'],PATHINFO_FILENAME) ?: 'documento';
    $name=$base.'.'.$extensions[$file['Mime']];
    $fallback=preg_replace('/[^a-zA-Z0-9._-]/','_', $name) ?: 'documento';
    $disposition=$mode==='descargar'?'attachment':'inline';
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    header('Content-Type: '.$file['Mime']);
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('Content-Security-Policy: default-src \'none\'; frame-ancestors \'none\'');
    header('Referrer-Policy: no-referrer');
    header('Content-Disposition: '.$disposition.'; filename="'.$fallback.'"; filename*=UTF-8\'\''.rawurlencode($name));
    $stat=fstat($stream);
    if ($stat!==false) header('Content-Length: '.(string)$stat['size']);
    fpassthru($stream);
    fclose($stream);
    exit;
} catch (Throwable $error) {
    error_log('[employees/documents/read] '.$error->getMessage());
    if (!headers_sent()) formError('No se pudo abrir el archivo.','DOCUMENT_READ_ERROR',500);
    exit;
}
