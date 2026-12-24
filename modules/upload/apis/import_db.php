<?php
declare(strict_types=1);

function importEmployeeNames(PDO $pdo):array {
    $names=[];
    foreach($pdo->query('SELECT Nombre_Empleado FROM Empleados') as $e){
        $key=importNormalize($e['Nombre_Empleado']);
        $names[$key]=($names[$key]??0)+1;
    }
    return $names;
}
function importFindCatalog(PDO $pdo,string $type,string $name):?array {
    if($type==='area')$sql='SELECT Id_Area AS id, Nombre AS nombre, 1 AS activo FROM Areas WHERE Nombre=:nombre LIMIT 1';
    elseif($type==='sucursal')$sql='SELECT Id_Sucursal AS id, Nombre AS nombre, Activo AS activo FROM Sucursales WHERE Nombre=:nombre LIMIT 1';
    else throw new LogicException('Catálogo inválido.');
    $stmt=$pdo->prepare($sql);$stmt->execute(['nombre'=>$name]);
    $row=$stmt->fetch(PDO::FETCH_ASSOC);return $row?:null;
}
function importClassify(PDO $pdo,array $rows):array {
    $names=importEmployeeNames($pdo);
    $summary=['nuevos'=>0,'existentes'=>0,'errores'=>0,'areas_nuevas'=>0,'sucursales_nuevas'=>0];
    $areas=[];$branches=[];
    foreach($rows as &$r){
        if($r['errores']){$r['accion']='error';$summary['errores']++;continue;}
        $key=importNormalize($r['nombre']);
        if(isset($names[$key])){
            $r['accion']='omitir';$summary['existentes']++;
            $r['advertencias'][]=$names[$key]>1?'Hay varios empleados con este nombre. No se modificará ninguno.':'Ya existe un empleado con este nombre; no se modificarán sus datos.';
            continue;
        }
        $area=importFindCatalog($pdo,'area',$r['area']);
        $branch=importFindCatalog($pdo,'sucursal',$r['sucursal']);
        if($branch&&(int)$branch['activo']!==1){
            $r['accion']='error';$r['errores'][]='La sucursal existe, pero está inactiva. Actívala antes de importar.';$summary['errores']++;continue;
        }
        $r['accion']='crear';$summary['nuevos']++;
        $r['crear_area']=$area===null;
        $r['crear_sucursal']=$branch===null;
        if(!$area)$areas[importNormalize($r['area'])]=true;
        if(!$branch)$branches[importNormalize($r['sucursal'])]=true;
    }
    unset($r);
    $summary['areas_nuevas']=count($areas);$summary['sucursales_nuevas']=count($branches);
    return ['filas'=>$rows,'resumen'=>$summary];
}

function importEnsureCatalog(PDO $pdo,string $type,string $name,array &$summary):int {
    $row=importFindCatalog($pdo,$type,$name);
    if($row){
        if((int)$row['activo']!==1)throw new RuntimeException('Una sucursal fue desactivada. Revisa la vista previa.');
        return (int)$row['id'];
    }
    $sql=$type==='area'?'INSERT INTO Areas(Nombre) VALUES(?)':'INSERT INTO Sucursales(Nombre,Activo) VALUES(?,1)';
    try{
        $pdo->prepare($sql)->execute([$name]);$id=(int)$pdo->lastInsertId();
        $summary[$type==='area'?'areas_creadas':'sucursales_creadas']++;
        return $id;
    }catch(PDOException $e){
        if((int)($e->errorInfo[1]??0)!==1062)throw $e;
        $row=importFindCatalog($pdo,$type,$name);
        if(!$row||(int)$row['activo']!==1)throw $e;
        return (int)$row['id'];
    }
}

function importCommitRows(PDO $pdo,array $rows):array {
    $lock=$pdo->query("SELECT GET_LOCK(CONCAT('practicantes:',MD5(DATABASE())),10)")->fetchColumn();
    if((int)$lock!==1)throw new RuntimeException('Ya hay otra importación en curso.');
    try{
        // Reconsultar bajo el bloqueo para evitar duplicados entre importaciones simultáneas.
        $pdo->beginTransaction();
        $names=importEmployeeNames($pdo);
        $summary=['creados'=>0,'omitidos'=>0,'areas_creadas'=>0,'sucursales_creadas'=>0];
        $results=[];
        $stmt=$pdo->prepare('INSERT INTO Empleados
            (Clave,Nombre_Empleado,Id_Area,Id_Sucursal,Email,Institucion,Escolaridad,Fecha_Ingreso,Fecha_Termino,Horas_Requeridas,
             Expediente_Entregado,Seguro_Medico_Entregado,Carta_Escolar_Entregada,Observaciones,Activo)
            VALUES (:clave,:nombre,:area,:sucursal,NULL,:institucion,:escolaridad,:ingreso,:termino,:horas,:expediente,:seguro,:carta,:observaciones,1)');
        foreach($rows as $r){
            if($r['errores'])throw new RuntimeException('La vista previa contiene errores. Corrige el Excel.');
            $key=importNormalize($r['nombre']);
            if(isset($names[$key])||$r['accion']==='omitir'){
                $summary['omitidos']++;
                $results[]=['fila'=>$r['fila'],'nombre'=>$r['nombre'],'accion'=>'omitido','clave'=>null];continue;
            }
            if($r['accion']!=='crear')throw new RuntimeException('Estado de fila inválido.');
            $area=importEnsureCatalog($pdo,'area',$r['area'],$summary);
            $branch=importEnsureCatalog($pdo,'sucursal',$r['sucursal'],$summary);
            $code='PRA-'.strtoupper(bin2hex(random_bytes(10)));
            $stmt->execute(['clave'=>$code,'nombre'=>$r['nombre'],'area'=>$area,'sucursal'=>$branch,
                'institucion'=>$r['institucion'],'escolaridad'=>$r['escolaridad'],'ingreso'=>$r['fecha_ingreso'],
                'termino'=>$r['fecha_termino'],'horas'=>$r['horas_requeridas'],'expediente'=>$r['expediente'],
                'seguro'=>$r['seguro'],'carta'=>$r['carta'],'observaciones'=>$r['observaciones']]);
            $names[$key]=1;$summary['creados']++;
            $results[]=['fila'=>$r['fila'],'nombre'=>$r['nombre'],'accion'=>'creado','clave'=>$code];
        }
        $pdo->commit();
        return ['resumen'=>$summary,'filas'=>$results];
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        throw $e;
    }finally{
        try{$pdo->query("SELECT RELEASE_LOCK(CONCAT('practicantes:',MD5(DATABASE())))")->closeCursor();}
        catch(Throwable $e){error_log('[upload] No se pudo liberar bloqueo de importación.');}
    }
}
