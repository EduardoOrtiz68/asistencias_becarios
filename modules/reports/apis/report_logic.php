<?php
declare(strict_types=1);

function reportMonth($value, DateTimeImmutable $now): array
{
    if (!is_string($value) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $value) || (int)substr($value,0,4)<1000) {
        throw new InvalidArgumentException('Selecciona un mes válido.');
    }
    $start = new DateTimeImmutable($value.'-01 00:00:00', $now->getTimezone());
    if ($start > $now) throw new InvalidArgumentException('No se puede generar un reporte de un mes futuro.');
    $end = $start->modify('+1 month');
    return [$start,$start->modify('+15 days'),$end];
}

function reportId($value): int
{
    $id = (is_int($value) || is_string($value)) ? filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) : false;
    if ($id===false) throw new InvalidArgumentException('Identificador inválido.');
    return $id;
}

// Firma de la captura anterior: solo puntos normalizados versión 1.
// No aceptar HTML, SVG, imágenes remotas ni código provisto por el cliente.
function reportSignature($json): ?array
{
    if (!is_string($json) || strlen($json)>1000000) return null;
    $sig=json_decode($json,true);
    if (!is_array($sig) || ($sig['version']??null)!==1 || !is_array($sig['trazos']??null)
        || count($sig['trazos'])<1 || count($sig['trazos'])>200) return null;
    $result=[];$total=0;$movement=false;
    foreach ($sig['trazos'] as $stroke) {
        if (!is_array($stroke)||!$stroke) return null;
        $points=[];
        foreach ($stroke as $point) {
            if (!is_array($point)) return null;
            $x=$point['x']??null;$y=$point['y']??null;
            if ((!is_float($x)&&!is_int($x))||(!is_float($y)&&!is_int($y))||
                !is_finite((float)$x)||!is_finite((float)$y)||$x<0||$x>1||$y<0||$y>1||++$total>10000) return null;
            $p=[(float)$x,(float)$y];
            if ($points&&$points[count($points)-1]!==$p) $movement=true;
            $points[]=$p;
        }
        $result[]=$points;
    }
    return $movement ? $result : null;
}

// Se unen intervalos antes de sumar, para no duplicar horas solapadas.
function reportUnionSeconds(array $intervals): int
{
    usort($intervals,static function(array $a,array $b):int{return $a[0]<=>$b[0];});
    $seconds=0;$end=null;
    foreach($intervals as [$a,$b]){
        if($b<=$a)continue;
        $seconds+=max(0,$b-max($a,$end??$a));
        $end=max($end??$b,$b);
    }
    return $seconds;
}

function reportSqlDate($value, DateTimeZone $zone): ?DateTimeImmutable
{
    if (!is_string($value)) return null;
    $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,$zone);
    return $date && $date->format('Y-m-d H:i:s')===$value ? $date : null;
}

// Una entrada sin salida se muestra, pero no acumula horas. Las jornadas que
// cruzan medianoche conservan sus horas reales de entrada y salida en cada fecha
// que cubren, y su duración se reparte por día y quincena.
function reportBuildDays(array $records, DateTimeImmutable $start, DateTimeImmutable $mid, DateTimeImmutable $end, DateTimeImmutable $now, bool $showEmpty): array
{
    $zone=$start->getTimezone();
    $cutoff=min($now,$end);
    $days=[];
    for($day=$start;$day<$end;$day=$day->modify('+1 day')){
        $key=$day->format('Y-m-d');
        $days[$key]=['fecha'=>$key,'dia_semana'=>(int)$day->format('N'),'registros'=>[],'intervalos'=>[],
            'segundos'=>0,'estado'=>$day>$now?'futuro':'sin_registro'];
    }
    foreach($records as $row){
        $arrival=reportSqlDate($row['Fecha_Llegada'],$zone);
        if(!$arrival||$arrival>=$end||$arrival>$now)continue;
        $departure=reportSqlDate($row['Fecha_Salida'],$zone);
        $open=$row['Fecha_Salida']===null;
        $valid=!$open&&$departure!==null&&$departure>=$arrival&&$departure<=$now;
        $state=$open?'sin_salida':(!$valid?'invalido':($row['Llegada_A_Tiempo']===null?'sin_evaluar':((int)$row['Llegada_A_Tiempo']===1?'a_tiempo':'retardo')));
        $record=['id_llegada'=>(string)$row['Id_Llegada'],'entrada'=>$row['Fecha_Llegada'],'salida'=>$row['Fecha_Salida'],'estado'=>$state];
        if(!$valid||$departure==$arrival){
            $key=$arrival->format('Y-m-d');
            if(isset($days[$key]))$days[$key]['registros'][]=$record;
            continue;
        }
        $a=max($arrival,$start);$b=min($departure,$cutoff);
        if($b<=$a)continue;
        for($day=$a->setTime(0,0);$day<$b;$day=$day->modify('+1 day')){
            $key=$day->format('Y-m-d');
            $partStart=max($a,$day);$partEnd=min($b,$day->modify('+1 day'));
            if($partEnd<=$partStart||!isset($days[$key]))continue;
            $days[$key]['registros'][]=$record;
            $days[$key]['intervalos'][]=[$partStart->getTimestamp(),$partEnd->getTimestamp()];
        }
    }
    $q1=0;$q2=0;$present=0;$worked=0;$openIds=[];$invalidIds=[];
    $midKey=$mid->format('Y-m-d');
    $output=[];
    foreach($days as $key=>$day){
        $seconds=reportUnionSeconds($day['intervalos']);
        unset($day['intervalos']);
        $day['segundos']=$seconds;
        if($day['registros']){
            $present++;
            $day['estado']='registrado';
            foreach($day['registros'] as $record){
                if($record['estado']==='sin_salida')$openIds[$record['id_llegada']]=true;
                if($record['estado']==='invalido')$invalidIds[$record['id_llegada']]=true;
            }
        }
        if($seconds>0)$worked++;
        if($key<$midKey)$q1+=$seconds;else $q2+=$seconds;
        if($showEmpty||$day['registros'])$output[]=$day;
    }
    return ['dias'=>$output,'totales'=>['primera_quincena'=>$q1,'segunda_quincena'=>$q2,'mes'=>$q1+$q2,
        'dias_con_registro'=>$present,'dias_con_horas'=>$worked,'entradas_sin_salida'=>count($openIds),'registros_invalidos'=>count($invalidIds)]];
}
