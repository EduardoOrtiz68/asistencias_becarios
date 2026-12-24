<?php
declare(strict_types=1);
require_once __DIR__.'/../../../config/permissions.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function batchError(string $msg,string $code='BATCH_ERROR',int $status=422):void {
    answerBackend('error',$msg,$code,[],$status);exit;
}
function batchRequire(string $kind,string $mode='api'):void {
    if($kind==='horarios')requirePermissions(['upload.horarios','empleados.ver','horarios.ver','horarios.asignar'],$mode);
    elseif($kind==='asistencias')requirePermissions(['upload.asistencias','empleados.ver','asistencias.ver'],$mode);
    else batchError('Tipo de importación inválido.');
}
function batchPost():void {
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');batchError('Método no permitido.','METHOD_NOT_ALLOWED',405);}
}
function batchCsrf($token):void {
    if(!is_string($token)||!verifyCsrfToken($token))batchError('Token de seguridad inválido.','INVALID_CSRF_TOKEN',403);
}
