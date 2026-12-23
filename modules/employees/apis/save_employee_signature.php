<?php
declare(strict_types=1);
require_once __DIR__ . '/document_common.php';
requirePermission('firmas.editar');
$data=formBody();
$id=formId($data['id_empleado'] ?? null);
if (!array_key_exists('firma',$data)) formError('Falta la firma.','INVALID_SIGNATURE',422);
try {
    $signature=validateEmployeeSignature($data['firma']);
    $json=$signature===null?null:json_encode($signature,JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    formError('Firma inválida: '.$error->getMessage(),'INVALID_SIGNATURE',422);
}
$pdo=null;
try {
    $pdo=getConnection();
    $pdo->beginTransaction();
    documentLockEmployee($pdo,$id);
    $stmt=$pdo->prepare('UPDATE Empleados SET Firma_JSON=:signature WHERE Id_Empleado=:id');
    $stmt->execute(['signature'=>$json,'id'=>$id]);
    $pdo->commit();
    answerBackend('success',$signature===null?'Firma eliminada.':'Firma guardada correctamente.','',['firma'=>$signature],200);
} catch (Throwable $error) {
    error_log('[employees/signature] '.$error->getMessage());
    formError('No se pudo guardar la firma.','SIGNATURE_SAVE_ERROR',500,$pdo);
}
