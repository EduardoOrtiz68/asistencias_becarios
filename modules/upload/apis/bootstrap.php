<?php
declare(strict_types=1);
require_once __DIR__.'/../../../config/permissions.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
requirePermissions(['upload.importar','empleados.ver','empleados.crear','departamentos.gestionar','sucursales.gestionar','documentos.estado']);
function importError(string $message,string $code='IMPORT_ERROR',int $status=422):void {
    answerBackend('error',$message,$code,[],$status);exit;
}
function importPost():void {
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){
        header('Allow: POST');importError('Método no permitido.','METHOD_NOT_ALLOWED',405);
    }
}
function importCsrf($token):void {
    if(!is_string($token)||!verifyCsrfToken($token))importError('Token de seguridad inválido.','INVALID_CSRF_TOKEN',403);
}
