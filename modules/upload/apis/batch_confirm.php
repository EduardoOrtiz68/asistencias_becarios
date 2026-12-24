<?php
declare(strict_types=1);
require_once __DIR__.'/batch_bootstrap.php';
require_once __DIR__.'/batch_logic.php';
require_once __DIR__.'/batch_db.php';
batchPost();
$data=json_decode(file_get_contents('php://input'),true);
if(!is_array($data)||!is_string($data['tipo']??null))batchError('Datos inválidos.');
$kind=$data['tipo'];batchRequire($kind);batchCsrf($data['csrf_token']??null);
$p=$_SESSION['upload_batch_preview'][$kind]??null;
if(!is_array($p)||!is_string($data['token']??null)||!hash_equals($p['token'],$data['token'])||$p['actor']!==(int)$_SESSION['user_id']||$p['vence']<time())
    batchError('Vista previa inválida o expirada. Analiza el archivo de nuevo.','INVALID_PREVIEW',409);
unset($_SESSION['upload_batch_preview'][$kind]);
try{
    $result=batchConfirm(getConnection(),$p,aclCurrent());
    answerBackend('success','Importación completada.','',$result,200);
}catch(InvalidArgumentException $e){batchError($e->getMessage(),'BATCH_CHANGED',409);}
catch(Throwable $e){error_log('[upload/batch/confirm] '.$e->getMessage());batchError('No fue posible confirmar. Revisa el log y vuelve a analizar el Excel.','BATCH_CONFIRM_ERROR',500);}
