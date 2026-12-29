<?php
declare(strict_types=1);

function batchCatalog(PDO $pdo,string $kind):array {
    $sql=$kind==='empleado'?'SELECT Id_Empleado AS id,Nombre_Empleado AS nombre,Activo,Fecha_Ingreso,Fecha_Termino FROM Empleados':'SELECT Id_Turno AS id,Nombre AS nombre,Activo FROM Turnos';
    $map=[];
    foreach($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row)$map[batchNorm($row['nombre'])][]=$row;
    return $map;
}
function batchMatch(array $map,string $name,string $kind):array {
    $matches=$map[batchNorm($name)]??[];
    if(!$matches)throw new InvalidArgumentException($kind.' no encontrado. Revisa el nombre completo.');
    if(count($matches)!==1)throw new InvalidArgumentException($kind.' ambiguo: existen varios con ese nombre.');
    return $matches[0];
}
function batchLockEmployees(PDO $pdo,array $rows,array $map):void {
    $ids=[];
    foreach($rows as $r){
        if(!isset($r['nombre']))continue;
        $matches=$map[batchNorm($r['nombre'])]??[];
        if(count($matches)===1)$ids[(int)$matches[0]['id']]=$matches[0];
    }
    ksort($ids,SORT_NUMERIC);
    $stmt=$pdo->prepare('SELECT Id_Empleado AS id,Nombre_Empleado AS nombre,Activo,Fecha_Ingreso,Fecha_Termino FROM Empleados WHERE Id_Empleado=? FOR UPDATE');
    foreach($ids as $id=>$expected){
        $stmt->execute([$id]);$current=$stmt->fetch(PDO::FETCH_ASSOC);$stmt->closeCursor();
        if(!$current||$current!=$expected)throw new InvalidArgumentException('Cambió un empleado durante la importación. Analiza nuevamente.');
    }
}
function batchClassify(PDO $pdo,array $raw,string $kind,array $opts,bool $lock=false):array {
    $employees=batchCatalog($pdo,'empleado');$turns=$kind==='horarios'?batchCatalog($pdo,'turno'):[];
    if($lock)batchLockEmployees($pdo,$raw,$employees);
    $summary=['nuevos'=>0,'omitidos'=>0,'errores'=>0];$out=[];$plans=[];
    $now=new DateTimeImmutable('now');
    foreach($raw as $r){
        $r['accion']='error';
        if(!$r['errores']&&$kind==='asistencias'&&($r['entrada']??null)===null){
            $r['accion']='omitir';
        }elseif(!$r['errores']){
            try{
                $emp=batchMatch($employees,$r['nombre'],'Empleado');
                $id=(int)$emp['id'];$r['id_empleado']=$id;$r['nombre_bd']=$emp['nombre'];
                if($kind==='horarios'){
                    $turn=batchMatch($turns,$r['horario'],'Horario');
                    $r['id_turno']=(int)$turn['id'];$r['horario_bd']=$turn['nombre'];
                    $start=$opts['inicio_modo']==='ingreso'?$emp['Fecha_Ingreso']:$opts['inicio'];
                    if(!$start)throw new InvalidArgumentException('Empleado sin fecha de ingreso. Indica una fecha inicial fija.');
                    $end=$opts['fin_modo']==='termino'?$emp['Fecha_Termino']:$opts['fin'];
                    if($end!==null&&$end<$start)throw new InvalidArgumentException('Fecha fin anterior al inicio.');
                    $r['fecha_inicio']=$start;$r['fecha_fin']=$end;
                    $stmt=$pdo->prepare('SELECT Id_Turno,Fecha_Inicio,Fecha_Fin FROM Asignacion_Turnos WHERE Id_Empleado=:id AND (:fin IS NULL OR Fecha_Inicio<=:fin2) AND (Fecha_Fin IS NULL OR Fecha_Fin>=:inicio)'.($lock?' FOR UPDATE':''));
                    $stmt->execute(['id'=>$id,'fin'=>$end,'fin2'=>$end,'inicio'=>$start]);$existing=$stmt->fetchAll(PDO::FETCH_ASSOC);
                    if(count($existing)===1&&(int)$existing[0]['Id_Turno']===$r['id_turno']&&$existing[0]['Fecha_Inicio']<=$start&&($existing[0]['Fecha_Fin']===null||($end!==null&&$existing[0]['Fecha_Fin']>=$end))){
                        $r['accion']='omitir';$r['advertencias'][]='El horario ya cubre el período solicitado.';
                    }elseif($existing)throw new InvalidArgumentException('El período se solapa con una asignación existente. Ajusta el horario anterior manualmente.');
                    else{
                        if((int)$emp['Activo']!==1)throw new InvalidArgumentException('Empleado inactivo. No se crea una asignación nueva.');
                        if((int)$turn['Activo']!==1)throw new InvalidArgumentException('El horario está inactivo.');
                        if($lock){
                            $s=$pdo->prepare('SELECT Nombre,Activo FROM Turnos WHERE Id_Turno=? FOR UPDATE');$s->execute([$r['id_turno']]);$currentTurn=$s->fetch(PDO::FETCH_ASSOC);
                            if(!$currentTurn||(int)$currentTurn['Activo']!==1||$currentTurn['Nombre']!==$turn['nombre'])throw new InvalidArgumentException('El horario dejó de estar activo.');
                        }
                        $r['accion']='crear';
                    }
                }else{
                    $stmt=$pdo->prepare('SELECT T.* FROM Asignacion_Turnos A JOIN Turnos T ON T.Id_Turno=A.Id_Turno WHERE A.Id_Empleado=:id AND A.Fecha_Inicio<=:fecha AND (A.Fecha_Fin IS NULL OR A.Fecha_Fin>=:fecha2) LIMIT 2'.($lock?' FOR UPDATE':''));
                    $stmt->execute(['id'=>$id,'fecha'=>$r['fecha'],'fecha2'=>$r['fecha']]);$shifts=$stmt->fetchAll(PDO::FETCH_ASSOC);
                    if(count($shifts)!==1)throw new InvalidArgumentException(!$shifts?'No tiene horario asignado para esta fecha.':'Hay horarios solapados en esta fecha.');
                    $shift=$shifts[0];$r['id_turno']=(int)$shift['Id_Turno'];$r['horario_bd']=$shift['Nombre'];
                    $r+=batchAttendanceValues($r,$shift,$now);
                    if($r['descanso'])$r['advertencias'][]='Día de descanso: se registran horas, puntualidad sin evaluar.';
                    $day=$r['fecha'].' 00:00:00';$next=(new DateTimeImmutable($r['fecha']))->modify('+1 day')->format('Y-m-d').' 00:00:00';
                    // Las entradas abiertas son puntos conocidos, no intervalos infinitos.
                    $params=['id'=>$id,'dia'=>$day,'siguiente'=>$next,'entrada'=>$r['fecha_llegada']];
                    if($r['fecha_salida']===null){
                        $overlap='Fecha_Llegada<=:punto AND Fecha_Salida>:entrada';
                        $params['punto']=$r['fecha_llegada'];
                    }else{
                        $overlap='(Fecha_Llegada<:salida AND Fecha_Salida>:entrada) OR (Fecha_Salida IS NULL AND Fecha_Llegada>=:entrada_abierta AND Fecha_Llegada<:salida_abierta)';
                        $params['salida']=$r['fecha_salida'];
                        $params['entrada_abierta']=$r['fecha_llegada'];
                        $params['salida_abierta']=$r['fecha_salida'];
                    }
                    $stmt=$pdo->prepare('SELECT Fecha_Llegada,Fecha_Salida FROM Llegadas WHERE Id_Empleado=:id AND ((Fecha_Llegada>=:dia AND Fecha_Llegada<:siguiente) OR ('.$overlap.'))'.($lock?' FOR UPDATE':''));
                    $stmt->execute($params);$existing=$stmt->fetchAll(PDO::FETCH_ASSOC);
                    $same=false;foreach($existing as $old)if($old['Fecha_Llegada']===$r['fecha_llegada']&&$old['Fecha_Salida']===$r['fecha_salida'])$same=true;
                    if($same){$r['accion']='omitir';$r['advertencias'][]='Ya existe la misma entrada y salida; se conserva el registro anterior.';}
                    elseif($existing)throw new InvalidArgumentException('Ya existe otra asistencia ese día o un intervalo solapado. No se sustituye automáticamente.');
                    else{
                        foreach($plans[$id]??[] as $p)if(batchIntervalsConflict($p[0],$p[1],$r['fecha_llegada'],$r['fecha_salida']))throw new InvalidArgumentException('Esta jornada se solapa con otra fila del Excel.');
                        $plans[$id][]=[$r['fecha_llegada'],$r['fecha_salida']];
                        $r['accion']='crear';
                    }
                }
            }catch(InvalidArgumentException $e){$r['errores'][]=$e->getMessage();}
        }
        if($r['errores'])$r['accion']='error';
        $summary[$r['accion']==='crear'?'nuevos':($r['accion']==='omitir'?'omitidos':'errores')]++;
        $out[]=$r;
    }
    return ['filas'=>$out,'resumen'=>$summary];
}
function batchFingerprint(array $result):string {
    $key=[];
    foreach($result['filas'] as $r)$key[]=[
        $r['accion'],$r['id_empleado']??null,$r['id_turno']??null,$r['fecha_inicio']??null,$r['fecha_fin']??null,
        $r['fecha_llegada']??null,$r['fecha_salida']??null,$r['puntual']??null,$r['tolerancia']??null,$r['descanso']??null
    ];
    return hash('sha256',json_encode($key,JSON_THROW_ON_ERROR));
}
function batchConfirm(PDO $pdo,array $preview,array $actor):array {
    $pdo->beginTransaction();
    try{
        $result=batchClassify($pdo,$preview['raw'],$preview['tipo'],$preview['opciones'],true);
        if($result['resumen']['errores']||!hash_equals($preview['fingerprint'],batchFingerprint($result)))throw new InvalidArgumentException('La información cambió después de la vista previa. Analiza nuevamente.');
        $count=0;
        if($preview['tipo']==='horarios'){
            $stmt=$pdo->prepare('INSERT INTO Asignacion_Turnos(Id_Empleado,Id_Turno,Fecha_Inicio,Fecha_Fin) VALUES(?,?,?,?)');
            foreach($result['filas'] as $r)if($r['accion']==='crear'){$stmt->execute([$r['id_empleado'],$r['id_turno'],$r['fecha_inicio'],$r['fecha_fin']]);$count++;}
        }else{
            $stmt=$pdo->prepare('INSERT INTO Llegadas(Id_Empleado,Id_Turno,Id_Punto,Fecha_Llegada,Fecha_Salida,Llegada_A_Tiempo,Minutos_Tolerancia_Dados) VALUES(?,?,NULL,?,?,?,?)');
            $audit=$pdo->prepare('INSERT INTO Auditoria_Asistencias(Id_Llegada,Modificado_Por,Campo_Modificado,Valor_Anterior,Valor_Nuevo,Comentario) VALUES(?,?,\'Importacion\',NULL,?,?)');
            $who=$actor['nombre_usuario'].' (#'.$actor['user_id'].')';
            foreach($result['filas'] as $r)if($r['accion']==='crear'){
                $stmt->execute([$r['id_empleado'],$r['id_turno'],$r['fecha_llegada'],$r['fecha_salida'],$r['puntual'],$r['tolerancia']]);
                $newId=$pdo->lastInsertId();
                $audit->execute([$newId,$who,$r['fecha_llegada'].' / '.($r['fecha_salida']??'Sin salida'),'Alta histórica por importación Excel. Hoja '.$r['hoja'].', fila '.$r['fila'].'.']);
                $count++;
            }
        }
        $pdo->commit();
        return ['creados'=>$count,'omitidos'=>$result['resumen']['omitidos']];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
