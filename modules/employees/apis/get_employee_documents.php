<?php
declare(strict_types=1);
require_once __DIR__ . '/document_common.php';
requireMethod('GET');
requirePermission('documentos.ver');
$canSeeSignature=hasPermission('firmas.ver') && ($_GET['solo_documentos']??'0')!=='1';
$id=formId($_GET['id_empleado'] ?? null);
$pdo=null;
try {
    $pdo=getConnection();
    $pdo->beginTransaction();
    $employee=documentLockEmployee($pdo,$id);
    $stmt=$pdo->prepare('SELECT * FROM archivos_empleados WHERE Id_Empleado = :id ORDER BY Creado_En DESC, Id_Archivo DESC');
    $stmt->execute(['id'=>$id]);
    $files=array_map('documentOutput',$stmt->fetchAll(PDO::FETCH_ASSOC));
    $signature=!$canSeeSignature || $employee['Firma_JSON'] === null ? null : json_decode($employee['Firma_JSON'],true);
    $flags=[];
    foreach (employeeDocumentColumns() as $type=>$column) $flags[$type]=(int)$employee[$column];
    $pdo->commit();
    answerBackend('success','Documentos obtenidos.','',['archivos'=>$files,'estados'=>$flags,'firma'=>$signature,'firma_existente'=>$canSeeSignature && $employee['Firma_JSON'] !== null],200);
} catch (Throwable $error) {
    error_log('[employees/documents/list] '.$error->getMessage());
    formError('No se pudo consultar la ficha documental.','DOCUMENT_LIST_ERROR',500,$pdo);
}
