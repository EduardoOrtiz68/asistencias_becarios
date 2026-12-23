<?php
declare(strict_types=1);
require_once __DIR__ . '/document_common.php';
requirePermission('documentos.estado');
$data=formBody();
$id=formId($data['id_empleado']??null);
$type=$data['tipo']??null;
$value=formFlag($data['entregado']??null);
try { employeeDocumentColumn($type); }
catch(InvalidArgumentException $e){formError($e->getMessage(),'INVALID_DOCUMENT',422);}
$pdo=null;
try{
    $pdo=getConnection();
    $pdo->beginTransaction();
    documentLockEmployee($pdo,$id);
    if($value===0){
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM archivos_empleados WHERE Id_Empleado=:id AND Tipo=:tipo');
        $stmt->execute(['id'=>$id,'tipo'=>$type]);
        if((int)$stmt->fetchColumn()>0)formError('Primero elimina todos los archivos de este tipo.','DOCUMENTS_MUST_BE_DELETED',409,$pdo);
    }
    documentSetFlag($pdo,$id,$type,$value);
    $pdo->commit();
    answerBackend('success','Estado de documentación actualizado.','',['tipo'=>$type,'entregado'=>$value],200);
}catch(Throwable $e){
    error_log('[documents/status] '.$e->getMessage());
    formError('No se pudo actualizar el estado del documento.','DOCUMENT_STATUS_ERROR',500,$pdo);
}
