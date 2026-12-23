<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
usersMethod('POST','usuarios.administrar');
$data=usersBody();
$pdo=null;
try{
    $id=usersId($data['user_id']??null,true);
    $name=usersText($data['nombre_usuario']??null,30);
    $role=usersId($data['id_rol']??null);
    $active=usersFlag($data['activo']??null);
    $password=$data['password']??'';
    if(!is_string($password)||(($id===null||$password!=='')&&(strlen($password)<12||strlen($password)>72||strpos($password,"\0")!==false)))
        throw new InvalidArgumentException('La contraseña debe tener entre 12 y 72 bytes.');
    $hash=$password!==''?password_hash($password,PASSWORD_DEFAULT):null;
    $pdo=getConnection();
    $pdo->beginTransaction();
    $overrides=usersPermissions($pdo,$data['excepciones']??null,true);
    $stmt=$pdo->prepare('SELECT id_rol FROM roles WHERE id_rol=? FOR UPDATE');
    $stmt->execute([$role]);
    if(!$stmt->fetchColumn())throw new InvalidArgumentException('El rol no existe.');
    $before=null;
    if($id!==null){
        $stmt=$pdo->prepare('SELECT user_id,nombre_usuario,id_rol,activo,es_superadmin FROM users WHERE user_id=? FOR UPDATE');
        $stmt->execute([$id]);$before=$stmt->fetch(PDO::FETCH_ASSOC);
        if(!$before)throw new InvalidArgumentException('El usuario no existe.');
        if((int)$before['es_superadmin']===1)throw new InvalidArgumentException('La cuenta superadministradora está protegida; no puede editarse desde este formulario.');
        $stmt=$pdo->prepare('SELECT codigo,permitido FROM usuarios_permisos WHERE user_id=?');
        $stmt->execute([$id]);$before['excepciones']=$stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $invalidate=$hash!==null||(int)$before['activo']!==$active;
        $sql='UPDATE users SET nombre_usuario=?,id_rol=?,activo=?,auth_version=auth_version+?';
        $params=[$name,$role,$active,$invalidate?1:0];
        if($hash!==null){$sql.=',password=?';$params[]=$hash;}
        $sql.=' WHERE user_id=?';$params[]=$id;
        $pdo->prepare($sql)->execute($params);
    }else{
        $pdo->prepare('INSERT INTO users(nombre_usuario,password,id_rol,activo) VALUES(?,?,?,?)')->execute([$name,$hash,$role,$active]);
        $id=(int)$pdo->lastInsertId();
    }
    $pdo->prepare('DELETE FROM usuarios_permisos WHERE user_id=?')->execute([$id]);
    $stmt=$pdo->prepare('INSERT INTO usuarios_permisos(user_id,codigo,permitido) VALUES(?,?,?)');
    foreach($overrides as $code=>$value)$stmt->execute([$id,$code,$value]);
    usersAudit($pdo,$before?'USUARIO_EDITADO':'USUARIO_CREADO','usuario:'.$id,['antes'=>$before,
        'despues'=>['nombre_usuario'=>$name,'id_rol'=>$role,'activo'=>$active,'excepciones'=>$overrides],'password_actualizada'=>$hash!==null]);
    $pdo->commit();
    answerBackend('success','Usuario guardado correctamente.','',['user_id'=>$id],200);
}catch(Throwable $e){usersFailure($pdo,$e);}
