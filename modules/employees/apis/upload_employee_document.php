<?php
declare(strict_types=1);
require_once __DIR__ . '/document_common.php';
requireMethod('POST');
if (!is_string($_POST['csrf_token'] ?? null) || !verifyCsrfToken($_POST['csrf_token'])) {
    formError('Token de seguridad inválido o tamaño de petición excedido.','INVALID_CSRF_TOKEN',403);
}
$id=formId($_POST['id_empleado'] ?? null);
$type=$_POST['tipo'] ?? null;
try {
    employeeDocumentColumn($type);
    $info=employeeUploadInfo(is_array($_FILES['archivo'] ?? null) ? $_FILES['archivo'] : []);
} catch (InvalidArgumentException $error) {
    formError($error->getMessage(),'INVALID_DOCUMENT',422);
} catch (Throwable $error) {
    error_log('[employees/documents/validation] '.$error->getMessage());
    formError('No se pudo validar el archivo. Comprueba las extensiones de PHP.','DOCUMENT_VALIDATION_ERROR',500);
}
$pdo=null; $path=null; $moved=false;
try {
    $pdo=getConnection();
    $pdo->beginTransaction();
    documentLockEmployee($pdo,$id);
    $relative=$id.'/'.bin2hex(random_bytes(20)).'.'.$info['extension'];
    $path=employeeStoragePath($relative,true);
    if (file_exists($path) || !move_uploaded_file($_FILES['archivo']['tmp_name'],$path)) {
        throw new RuntimeException('No se pudo almacenar el archivo.');
    }
    $moved=true;
    $stmt=$pdo->prepare('INSERT INTO archivos_empleados (Id_Empleado,Tipo,Nombre_Original,Ruta,Mime,Tamano_Bytes) VALUES (:id,:type,:name,:path,:mime,:size)');
    $stmt->execute(['id'=>$id,'type'=>$type,'name'=>$info['name'],'path'=>$relative,'mime'=>$info['mime'],'size'=>$info['size']]);
    $fileId=$pdo->lastInsertId();
    documentSetFlag($pdo,$id,$type,1);
    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo !== null && $pdo->inTransaction()) $pdo->rollBack();
    if ($moved && $path !== null && !@unlink($path)) error_log('[employees/documents/upload] Archivo privado pendiente de limpieza: '.$path);
    error_log('[employees/documents/upload] '.$error->getMessage());
    formError('No se pudo guardar el documento. Revisa la configuración del almacenamiento.','DOCUMENT_UPLOAD_ERROR',500);
}
answerBackend('success','Documento subido correctamente.','',['id_archivo'=>$fileId,'tipo'=>$type,'entregado'=>1],201);
