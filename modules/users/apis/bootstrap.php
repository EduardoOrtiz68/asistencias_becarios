<?php
declare(strict_types=1);
require_once __DIR__.'/../../../config/permissions.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function usersError(string $message,string $code='INVALID_DATA',int $status=422):void {
    answerBackend('error',$message,$code,[],$status);exit;
}
function usersMethod(string $method,string $permission):void {
    requirePermission($permission);
    if(($_SERVER['REQUEST_METHOD']??'')!==$method){
        header('Allow: '.$method);usersError('Método no permitido.','METHOD_NOT_ALLOWED',405);
    }
}
function usersBody():array {
    $raw=file_get_contents('php://input',false,null,0,100000);
    $data=json_decode($raw?:'',true);
    if(!is_array($data))usersError('Datos inválidos.');
    $token=$data['csrf_token']??null;
    if(!is_string($token)||!verifyCsrfToken($token))usersError('Token de seguridad inválido.','INVALID_CSRF_TOKEN',403);
    return $data;
}
function usersId($v,bool $optional=false):?int {
    if($optional&&($v===null||$v===''))return null;
    $id=(is_string($v)||is_int($v))?filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):false;
    if($id===false)throw new InvalidArgumentException('Identificador inválido.');
    return $id;
}
function usersText($value,int $max,bool $required=true):string {
    if(!is_string($value))throw new InvalidArgumentException('Formato inválido.');
    $value=trim($value);
    if(($required&&$value==='')||mb_strlen($value)>$max)throw new InvalidArgumentException('Completa los campos correctamente.');
    return $value;
}
function usersFlag($value):int {
    if(!in_array($value,[0,1,'0','1'],true))throw new InvalidArgumentException('Estado inválido.');
    return (int)$value;
}
function usersCatalog(PDO $pdo):array {
    return $pdo->query('SELECT codigo,grupo,nombre,reservado FROM permisos ORDER BY grupo,codigo')->fetchAll(PDO::FETCH_ASSOC);
}
function usersPermissions(PDO $pdo,$input,bool $overrides):array {
    if(!is_array($input)||count($input)>300)throw new InvalidArgumentException('Permisos inválidos.');
    $catalog=[];
    foreach(usersCatalog($pdo) as $p)if(!(int)$p['reservado'])$catalog[$p['codigo']]=true;
    $result=[];
    foreach($input as $key=>$value){
        $code=$overrides?$key:$value;
        if(!is_string($code)||!isset($catalog[$code]))throw new InvalidArgumentException('Permiso desconocido o reservado.');
        $result[$code]=$overrides?usersFlag($value):1;
    }
    return $result;
}
function usersAudit(PDO $pdo,string $action,string $target,array $detail):void {
    $actor=aclCurrent();
    $stmt=$pdo->prepare('INSERT INTO auditoria_usuarios(actor_id,actor_nombre,accion,objetivo,detalle) VALUES(?,?,?,?,?)');
    $stmt->execute([$actor['user_id'],$actor['nombre_usuario'],$action,$target,json_encode($detail,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
}
function usersFailure(?PDO $pdo,Throwable $e):void {
    if($pdo&&$pdo->inTransaction())$pdo->rollBack();
    if($e instanceof InvalidArgumentException)usersError($e->getMessage());
    if($e instanceof PDOException&&(int)($e->errorInfo[1]??0)===1062)usersError('El nombre ya está registrado.','DUPLICATE_NAME',409);
    error_log('[users] '.$e->getMessage());
    usersError('No se pudo completar la operación.','USERS_ERROR',500);
}
