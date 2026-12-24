<?php
declare(strict_types=1);
require_once __DIR__.'/batch_bootstrap.php';
require_once __DIR__.'/batch_xlsx.php';
require_once __DIR__.'/batch_logic.php';
require_once __DIR__.'/batch_db.php';
batchPost();
$kind=$_POST['tipo']??'';
if(!is_string($kind)||!in_array($kind,['horarios','asistencias'],true))batchError('Selecciona una importación válida.');
batchRequire($kind);batchCsrf($_POST['csrf_token']??null);
unset($_SESSION['upload_batch_preview'][$kind]);
foreach(['zip','dom','mbstring','pdo_mysql'] as $ext)if(!extension_loaded($ext))batchError('Falta la extensión PHP '.$ext.'.','MISSING_EXTENSION',500);
$file=$_FILES['excel']??null;
if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['name']??null)||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))batchError('Selecciona un Excel válido.');
if(strtolower(pathinfo($file['name'],PATHINFO_EXTENSION))!=='xlsx')batchError('Solo se admite XLSX.');
$size=filesize($file['tmp_name']);if($size===false||$size<1||$size>5*1024*1024)batchError('Máximo 5 MB.');
$stage='opciones';
try{
    $opts=[];
    if($kind==='horarios'){
        $mode=$_POST['inicio_modo']??'';$endMode=$_POST['fin_modo']??'';
        if(!in_array($mode,['ingreso','fija'],true)||!in_array($endMode,['termino','fija','sin_fin'],true))throw new InvalidArgumentException('Selecciona la vigencia de las asignaciones.');
        $opts=['inicio_modo'=>$mode,'fin_modo'=>$endMode,'inicio'=>$mode==='fija'?batchDate(is_string($_POST['inicio']??null)?$_POST['inicio']:''):null,'fin'=>$endMode==='fija'?batchDate(is_string($_POST['fin']??null)?$_POST['fin']:''):null];
    }
    $stage='lectura Excel';$book=batchReadXlsx($file['tmp_name']);
    $stage='validación filas';$raw=batchParse($book,$kind);
    $stage='consultas de base de datos';$result=batchClassify(getConnection(),$raw,$kind,$opts);
    $token=null;
    if(!$result['resumen']['errores']&&$result['resumen']['nuevos']>0){
        $token=bin2hex(random_bytes(32));
        $_SESSION['upload_batch_preview'][$kind]=['token'=>$token,'actor'=>(int)$_SESSION['user_id'],'vence'=>time()+900,'tipo'=>$kind,'raw'=>$raw,'opciones'=>$opts,'fingerprint'=>batchFingerprint($result)];
    }
    $result['token']=$token;$result['hojas']=count($book['sheets']);
    answerBackend('success',!$raw?'El archivo no contiene filas de datos.':'Vista previa lista.','',$result,200);
}catch(InvalidArgumentException $e){batchError($e->getMessage(),'INVALID_EXCEL');}
catch(Throwable $e){error_log('[upload/batch] '.$stage.' '.$e->getMessage());batchError('Error en '.$stage.'. Consulta el log de PHP.','BATCH_PREVIEW_ERROR',500);}
