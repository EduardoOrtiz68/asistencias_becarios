<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
usersMethod('POST','usuarios.administrar');
$data=usersBody();
$pdo=null;
try{
    $id=usersId($data['user_id']??null);
    $active=usersFlag($data['activo']??null);
    $pdo=getConnection();
    $pdo->beginTransaction();
    $stmt=$pdo->prepare('SELECT nombre_usuario,activo,es_superadmin FROM users WHERE user_id=? FOR UPDATE');
    $stmt->execute([$id]);$user=$stmt->fetch(PDO::FETCH_ASSOC);
    if(!$user)throw new InvalidArgumentException('El usuario no existe.');
    if((int)$user['es_superadmin']===1)throw new InvalidArgumentException('La cuenta superadministradora está protegida.');
    if((int)$user['activo']!==$active){
        $pdo->prepare('UPDATE users SET activo=?,auth_version=auth_version+1 WHERE user_id=?')->execute([$active,$id]);
        usersAudit($pdo,$active?'USUARIO_ACTIVADO':'USUARIO_DESACTIVADO','usuario:'.$id,[
            'nombre_usuario'=>$user['nombre_usuario'],'antes'=>['activo'=>(int)$user['activo']],'despues'=>['activo'=>$active]
        ]);
    }
    $pdo->commit();
    answerBackend('success',$active?'Usuario activado.':'Usuario desactivado.','',[],200);
}catch(Throwable $e){usersFailure($pdo,$e);}
