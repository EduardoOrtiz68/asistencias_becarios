<?php
declare(strict_types=1);

function batchNorm(string $s):string {
    $s=mb_strtolower(trim(preg_replace('/[\p{Z}\s]+/u',' ',$s)??''),'UTF-8');
    return strtr($s,['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
}
function batchCell(array $row,string $col):string {
    $v=$row[$col]??null;
    if(!$v)return '';
    if($v['formula']||in_array($v['type'],['e','b'],true))throw new InvalidArgumentException('Columna '.$col.': usa valores, no fórmulas ni errores.');
    return preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u','',$v['value'])??'';
}
function batchDate(string $s,bool $date1904=false):string {
    $s=trim($s);
    if(preg_match('/^\d+(?:\.0+)?$/D',$s)){
        $n=(float)$s;
        if($n<($date1904?0:1)||$n>2958465||(!$date1904&&$n===60.0))throw new InvalidArgumentException('Fecha Excel inválida.');
        $base=$date1904?'1904-01-01':($n<60?'1899-12-31':'1899-12-30');
        $out=(new DateTimeImmutable($base,new DateTimeZone('UTC')))->modify('+'.(int)$n.' days')->format('Y-m-d');
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$out))throw new InvalidArgumentException('Fecha fuera de rango.');
        return $out;
    }
    if(preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:T00:00:00(?:\.0+)?Z?)?$/iD',$s,$m)){
        [$y,$mo,$d]=[(int)$m[1],(int)$m[2],(int)$m[3]];
    }elseif(preg_match('~^(\d{1,2})[/-](\d{1,2})[/-](\d{2}|\d{4})$~D',$s,$m)){
        [$d,$mo,$y]=[(int)$m[1],(int)$m[2],(int)$m[3]+(strlen($m[3])===2?2000:0)];
    }else throw new InvalidArgumentException('Fecha inválida. Usa DD/MM/AAAA o fecha de Excel.');
    if($y<1000||!checkdate($mo,$d,$y))throw new InvalidArgumentException('Fecha inválida.');
    return sprintf('%04d-%02d-%02d',$y,$mo,$d);
}
function batchTime(string $s):string {
    if($s!==' '&&$s!==''&&is_numeric($s)){
        $v=(float)$s;
        if(!is_finite($v)||$v<0||$v>=1)throw new InvalidArgumentException('Hora numérica fuera del rango de un día.');
        $seconds=(int)round($v*86400);
        if($seconds>=86400)throw new InvalidArgumentException('Hora inválida.');
        return sprintf('%02d:%02d:%02d',intdiv($seconds,3600),intdiv($seconds%3600,60),$seconds%60);
    }
    if(!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/D',$s,$m))throw new InvalidArgumentException('Hora inválida o vacía. Usa HH:MM o HH:MM:SS.');
    $h=(int)$m[1];$min=(int)$m[2];$sec=(int)($m[3]??0);
    if($h>23||$min>59||$sec>59)throw new InvalidArgumentException('Hora fuera de rango.');
    return sprintf('%02d:%02d:%02d',$h,$min,$sec);
}
// Una celda sin marca no es una hora inválida. El 0 de Excel sí es medianoche.
function batchOptionalTime(string $s):?string {
    if(in_array(batchNorm($s),['','n/a','na','-','sin registro'],true))return null;
    return batchTime($s);
}
function batchIntervalsConflict(string $a,?string $b,string $c,?string $d):bool {
    if($b===null&&$d===null)return $a===$c;
    if($b===null)return $c<=$a&&$a<$d;
    if($d===null)return $a<=$c&&$c<$b;
    return $a<$d&&$c<$b;
}
function batchName(string $name,int $length=120):string {
    if($name===''||mb_strlen($name,'UTF-8')>$length||preg_match('/[\x00-\x1F\x7F]/',$name))throw new InvalidArgumentException('Nombre vacío o inválido.');
    return $name;
}
function batchParse(array $book,string $kind):array {
    $out=[];$seen=[];
    foreach($book['sheets'] as $sheet){
        $rows=$sheet['rows'];$name=$sheet['name'];
        if(!$rows)continue;
        $keys=array_keys($rows);$first=$keys[0];
        if($kind==='horarios'){
            if(batchNorm(batchCell($rows[$first],'A'))!=='empleado'||batchNorm(batchCell($rows[$first],'B'))!=='horario')
                throw new InvalidArgumentException('Hoja '.$name.': la primera fila debe contener EMPLEADO y HORARIO.');
            $start=$first;
            $employee=null;
        }else{
            $employee=batchName(batchCell($rows[$first],'A'));
            if(!isset($keys[1]))throw new InvalidArgumentException('Hoja '.$name.': faltan los encabezados de asistencia.');
            $start=$keys[1];$hdr=$rows[$start];
            if(batchNorm(batchCell($hdr,'A'))!=='dia'||batchNorm(batchCell($hdr,'B'))!=='hora de entrada'||batchNorm(batchCell($hdr,'C'))!=='hora de salida')
                throw new InvalidArgumentException('Hoja '.$name.': después del nombre se esperan Día, Hora de entrada y Hora de salida.');
        }
        foreach($rows as $n=>$cells){
            if($n<=$start)continue;
            $r=['hoja'=>$name,'fila'=>$n,'nombre'=>$employee??'','errores'=>[],'advertencias'=>[]];
            try{
                $b=batchCell($cells,'B');$c=batchCell($cells,'C');
                if($kind==='horarios'){
                    $a=batchCell($cells,'A');
                    if($a===''&&$b===''&&$c==='')continue;
                    $r['nombre']=batchName($a);$r['horario']=batchName($b,100);
                    $key=batchNorm($r['nombre']);
                }else{
                    $r['entrada']=batchOptionalTime($b);
                    $r['salida']=batchOptionalTime($c);

                    // Día sin ninguna marca: ignorar por completo.
                    // No se agrega a la vista previa, errores, omitidos ni duplicados.
                    if($r['entrada']===null&&$r['salida']===null)continue;

                    $r['fecha']=batchDate(batchCell($cells,'A'),$book['date1904']);
                    if($r['entrada']===null){
                        $r['advertencias'][]='Sin hora de entrada: se omite la fila para no inventar una llegada.';
                        $key=null;
                    }else{
                        if($r['salida']===null)$r['advertencias'][]='Sin salida: se guardará una asistencia abierta, sin horas trabajadas calculables.';
                        $key=batchNorm($employee).'|'.$r['fecha'];
                    }
                }
                if($key!==null){
                    if(isset($seen[$key]))throw new InvalidArgumentException('Registro duplicado dentro del archivo. Primera aparición: '.$seen[$key].'.');
                    $seen[$key]=$name.' fila '.$n;
                }
            }catch(InvalidArgumentException $e){$r['errores'][]=$e->getMessage();}
            $out[]=$r;
            if(count($out)>3000)throw new InvalidArgumentException('Máximo 3000 registros por archivo.');
        }
    }
    return $out;
}
function batchHours(array $shift,string $day):array {
    $days=['Lun','Mar','Mie','Jue','Vie','Sab','Dom'];$legacy=true;
    foreach($days as $prefix)if(($shift[$prefix.'_Entrada']??null)!==null||($shift[$prefix.'_Salida']??null)!==null)$legacy=false;
    $p=$days[(int)(new DateTimeImmutable($day))->format('N')-1];
    $entry=$legacy?$shift['Hora_Entrada']:($shift[$p.'_Entrada']??null);
    $exit=$legacy?$shift['Hora_Salida']:($shift[$p.'_Salida']??null);
    if(($entry===null)!==($exit===null))throw new InvalidArgumentException('El turno tiene un horario semanal incompleto.');
    return [$entry,$exit];
}
function batchAttendanceValues(array $r,array $shift,DateTimeImmutable $now):array {
    [$entry,$exit]=batchHours($shift,$r['fecha']);
    $zone=$now->getTimezone();
    if(($r['entrada']??null)===null)throw new InvalidArgumentException('No se puede crear una asistencia sin entrada.');
    $arrival=new DateTimeImmutable($r['fecha'].' '.$r['entrada'],$zone);
    $departure=($r['salida']??null)===null?null:new DateTimeImmutable($r['fecha'].' '.$r['salida'],$zone);
    if($departure!==null&&$departure<$arrival){
        if($entry===null||$exit>=$entry)throw new InvalidArgumentException('La salida es anterior a la entrada y el horario no es nocturno.');
        $departure=$departure->modify('+1 day');
    }
    if($arrival>$now||($departure!==null&&$departure>$now))throw new InvalidArgumentException('No se admiten asistencias futuras.');
    if($departure!==null&&$departure<=$arrival)throw new InvalidArgumentException('La salida debe ser posterior a la entrada.');
    $tol=$entry===null?0:(int)$shift['Tolerancia_Min_Default'];
    $punctual=$entry===null?null:($arrival<=(new DateTimeImmutable($r['fecha'].' '.$entry,$zone))->modify('+'.$tol.' minutes')?1:0);
    return ['fecha_llegada'=>$arrival->format('Y-m-d H:i:s'),'fecha_salida'=>$departure===null?null:$departure->format('Y-m-d H:i:s'),
        'puntual'=>$punctual,'tolerancia'=>$tol,'descanso'=>$entry===null];
}
