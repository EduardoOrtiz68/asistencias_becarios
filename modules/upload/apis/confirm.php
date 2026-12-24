<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/import_logic.php';
require_once __DIR__.'/import_db.php';
importPost();
$data=json_decode(file_get_contents('php://input'),true);
if(!is_array($data))importError('Datos inválidos.','INVALID_DATA');
importCsrf($data['csrf_token']??null);
$preview=$_SESSION['practicantes_import_preview']??null;
$token=$data['token']??null;
if(!is_array($preview)||!is_string($token)||!hash_equals($preview['token'],$token)||
    $preview['expira']<time()||$preview['actor']!==(int)$_SESSION['user_id']){
    importError('La vista previa expiró o no coincide. Analiza el archivo nuevamente.','INVALID_PREVIEW',409);
}
unset($_SESSION['practicantes_import_preview']);
try{
    $result=importCommitRows(getConnection(),$preview['filas']);
    answerBackend('success','Importación completada.','',$result,200);
}catch(Throwable $e){
    error_log('[upload/confirm] '.get_class($e).' código '.(string)$e->getCode());
    importError('No se pudo confirmar la importación. Si hubo un error antes de confirmar la transacción, los cambios se revirtieron. Analiza otra vez el Excel para comprobar qué se importó.','IMPORT_FAILED',409);
}
