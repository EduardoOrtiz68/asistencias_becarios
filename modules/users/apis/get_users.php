<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
usersMethod('GET','usuarios.administrar');
try{
    $pdo=getConnection();
    $pdo->beginTransaction();
    $users=$pdo->query('SELECT user_id,nombre_usuario,id_rol,activo,es_superadmin,creado_en FROM users ORDER BY nombre_usuario')->fetchAll(PDO::FETCH_ASSOC);
    $roles=$pdo->query('SELECT id_rol,nombre,descripcion FROM roles ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC);
    $roleMap=[];$userMap=[];
    foreach($pdo->query('SELECT id_rol,codigo FROM roles_permisos') as $r)$roleMap[$r['id_rol']][]=$r['codigo'];
    foreach($pdo->query('SELECT user_id,codigo,permitido FROM usuarios_permisos') as $u)$userMap[$u['user_id']][$u['codigo']]=(int)$u['permitido'];
    foreach($roles as &$r)$r['permisos']=$roleMap[$r['id_rol']]??[];unset($r);
    foreach($users as &$u)$u['excepciones']=(object)($userMap[$u['user_id']]??[]);unset($u);
    $catalog=usersCatalog($pdo);
    $audit=$pdo->query('SELECT actor_nombre,accion,objetivo,detalle,creado_en FROM auditoria_usuarios ORDER BY id_auditoria DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
    foreach($audit as &$a)$a['detalle']=json_decode($a['detalle'],true);unset($a);
    $pdo->commit();
    answerBackend('success','Datos cargados.','',['usuarios'=>$users,'roles'=>$roles,'permisos'=>$catalog,'auditoria'=>$audit,'mi_id'=>aclCurrent()['user_id']],200);
}catch(Throwable $e){usersFailure($pdo??null,$e);}
