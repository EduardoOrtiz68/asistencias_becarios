<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/db.php';
require_once __DIR__.'/response.php';

require_once __DIR__.'/permissions_logic.php';

function aclLoad(PDO $pdo,int $id):?array {
    // Una única consulta: las cuentas y sus permisos se comprueban juntos.
    $stmt = $pdo->prepare("
        SELECT
            u.user_id,
            u.nombre_usuario,
            u.activo,
            u.es_superadmin,
            u.auth_version,
            u.id_rol,
            p.codigo,
            p.reservado,
            rp.codigo AS permiso_rol,
            up.permitido
        FROM users u
        CROSS JOIN permisos p
        LEFT JOIN roles_permisos rp
            ON rp.id_rol = u.id_rol
            AND rp.codigo = p.codigo
        LEFT JOIN usuarios_permisos up
            ON up.user_id = u.user_id
            AND up.codigo = p.codigo
        WHERE u.user_id = :id
    ");

    $stmt->execute(['id' => $id]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if(!$rows||(int)$rows[0]['activo']!==1)return null;
    $first=$rows[0];$catalog=[];$role=[];$overrides=[];
    foreach($rows as $r){
        $catalog[]=['codigo'=>$r['codigo'],'reservado'=>$r['reservado']];
        if($r['permiso_rol']!==null)$role[]=$r['codigo'];
        if($r['permitido']!==null)$overrides[$r['codigo']]=(int)$r['permitido'];
    }
    return ['user_id'=>(int)$first['user_id'],'nombre_usuario'=>$first['nombre_usuario'],
        'id_rol'=>$first['id_rol']===null?null:(int)$first['id_rol'],
        'es_superadmin'=>(int)$first['es_superadmin']===1,'auth_version'=>(int)$first['auth_version'],
        'permisos'=>aclResolve($catalog,$role,$overrides,(int)$first['es_superadmin']===1)];
}

function aclStore(array $data):void {
    $_SESSION['user_id']=$data['user_id'];
    $_SESSION['nombre_usuario']=$data['nombre_usuario'];
    $_SESSION['id_rol']=$data['id_rol'];
    $_SESSION['es_superadmin']=$data['es_superadmin'];
    $_SESSION['auth_version']=$data['auth_version'];
    $_SESSION['permisos']=array_keys($data['permisos']);
}

/** Llamar después de verificar password_verify, con la versión del SELECT de login. */
function aclStartSession(PDO $pdo,int $id,int $expectedVersion):bool {
    $data=aclLoad($pdo,$id);
    if(!$data||$data['auth_version']!==$expectedVersion)return false;
    session_regenerate_id(true);
    aclStore($data);
    $_SESSION['id_empleado']=null;
    return true;
}

function aclClear():void {
    foreach(['user_id','nombre_usuario','id_empleado','id_rol','es_superadmin','auth_version','permisos'] as $key)unset($_SESSION[$key]);
}

/** Actualiza la caché de sesión una vez por petición, nunca confía en permisos antiguos. */
function aclCurrent():?array {
    static $checked=false,$data=null;
    if($checked)return $data;
    $id=filter_var($_SESSION['user_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $version=$_SESSION['auth_version']??null;
    if($id===false||!is_int($version)){aclClear();$checked=true;return null;}
    $fresh=aclLoad(getConnection(),$id);
    if(!$fresh||$fresh['auth_version']!==$version){aclClear();$checked=true;return null;}
    aclStore($fresh);
    $data=$fresh;$checked=true;
    return $data;
}

function hasPermission(string $permission):bool {
    try{$user=aclCurrent();return $user!==null&&isset($user['permisos'][$permission]);}
    catch(Throwable $e){error_log('[acl] '.$e->getMessage());return false;}
}

function aclAbort(string $message,string $code,int $status,string $mode):void {
    if($mode==='page'){
        http_response_code($status);
        header('Cache-Control: no-store');
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Acceso restringido</title><h1>Acceso restringido</h1><p>'.
            htmlspecialchars($message,ENT_QUOTES,'UTF-8').'</p><p><a href="/registros/login.php">Ir al inicio de sesión</a></p></html>';
    }else{
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        answerBackend('error',$message,$code,[],$status);
    }
    exit;
}

/** $mode='api' devuelve JSON; $mode='page' devuelve una página HTML. */
function requirePermission(string $permission,string $mode='api'):void {
    requirePermissions([$permission],$mode);
}

/** Requiere TODOS los permisos; [] solo comprueba cuenta y sesión vigentes. */
function requirePermissions(array $permissions,string $mode='api'):void {
    try{$user=aclCurrent();}
    catch(Throwable $e){
        error_log('[acl] '.$e->getMessage());
        aclAbort('No se pudieron verificar tus permisos. Intenta nuevamente.','PERMISSION_CHECK_ERROR',503,$mode);
    }
    if(!$user)aclAbort('Debes iniciar sesión nuevamente.','UNAUTHORIZED',401,$mode);
    foreach($permissions as $permission){
        if(!isset($user['permisos'][$permission])){
            aclAbort('No tienes los permisos necesarios para realizar esta acción.','FORBIDDEN',403,$mode);
        }
    }
}
