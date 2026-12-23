<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
usersMethod('POST','roles.administrar');
$data=usersBody();
$pdo=null;
try{
    $id=usersId($data['id_rol']??null,true);
    $name=usersText($data['nombre']??null,60);
    $description=usersText($data['descripcion']??'',255,false);
    $pdo=getConnection();
    $pdo->beginTransaction();
    $perms=usersPermissions($pdo,$data['permisos']??null,false);
    $before=null;
    if($id!==null){
        $stmt=$pdo->prepare('SELECT id_rol,nombre,descripcion FROM roles WHERE id_rol=? FOR UPDATE');
        $stmt->execute([$id]);$before=$stmt->fetch(PDO::FETCH_ASSOC);
        if(!$before)throw new InvalidArgumentException('El rol no existe.');
        $stmt=$pdo->prepare('SELECT codigo FROM roles_permisos WHERE id_rol=?');
        $stmt->execute([$id]);$before['permisos']=$stmt->fetchAll(PDO::FETCH_COLUMN);
        $pdo->prepare('UPDATE roles SET nombre=?,descripcion=? WHERE id_rol=?')->execute([$name,$description,$id]);
    }else{
        $pdo->prepare('INSERT INTO roles(nombre,descripcion) VALUES(?,?)')->execute([$name,$description]);
        $id=(int)$pdo->lastInsertId();
    }
    $pdo->prepare('DELETE FROM roles_permisos WHERE id_rol=?')->execute([$id]);
    $stmt=$pdo->prepare('INSERT INTO roles_permisos(id_rol,codigo) VALUES(?,?)');
    foreach($perms as $code=>$_)$stmt->execute([$id,$code]);
    usersAudit($pdo,$before?'ROL_EDITADO':'ROL_CREADO','rol:'.$id,['antes'=>$before,'despues'=>['nombre'=>$name,'descripcion'=>$description,'permisos'=>array_keys($perms)]]);
    $pdo->commit();
    answerBackend('success','Rol guardado correctamente.','',['id_rol'=>$id],200);
}catch(Throwable $e){usersFailure($pdo,$e);}
