<?php
declare(strict_types=1);

function importNormalize(string $value): string
{
    // Eliminar espacios especiales y repetidos.
    $value = preg_replace(
        '/[\p{Z}\s]+/u',
        ' ',
        $value
    );

    $value = trim($value ?? '');

    $value = mb_strtolower($value, 'UTF-8');

    return strtr($value, [
        'á' => 'a',
        'é' => 'e',
        'í' => 'i',
        'ó' => 'o',
        'ú' => 'u',
        'ü' => 'u',
        'ñ' => 'n'
    ]);
}
function importCell(array $cells,string $col):string {
    $c=$cells[$col]??null;
    if(!$c)return '';
    if($c['formula']||in_array($c['type'],['e','b'],true))throw new InvalidArgumentException('Columna '.$col.': utiliza un valor, no fórmula, booleano ni error.');
    $v=$c['value'];
    if(!mb_check_encoding($v,'UTF-8')||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v))throw new InvalidArgumentException('Columna '.$col.': texto inválido.');
    return trim($v);
}
function importText(array $cells,string $col,int $max,bool $required=false):?string {
    $v=importCell($cells,$col);
    if($required&&$v==='')throw new InvalidArgumentException('Columna '.$col.': campo obligatorio.');
    if(mb_strlen($v,'UTF-8')>$max)throw new InvalidArgumentException('Columna '.$col.': excede '.$max.' caracteres.');
    return $v===''?null:$v;
}
function importDate(
    string $value,
    bool $date1904
): ?string {

    $value = importNormalize($value);

    if (in_array($value, [
        '',
        'n/a',
        'na',
        'no aplica',
        '-'
    ], true)) {
        return null;
    }

    // FECHAS NUMÉRICAS DE EXCEL.
    if (preg_match('/^\d+(?:\.0+)?$/D', $value)) {

        $serial = (float) $value;

        if (
            $serial < ($date1904 ? 0 : 1) ||
            $serial > 2958465 ||
            (!$date1904 && $serial === 60.0)
        ) {
            throw new InvalidArgumentException(
                'Fecha de Excel inválida.'
            );
        }

        $base = $date1904
            ? '1904-01-01'
            : ($serial < 60
                ? '1899-12-31'
                : '1899-12-30');

        $date = new DateTimeImmutable(
            $base,
            new DateTimeZone('UTC')
        );

        $result = $date
            ->modify('+' . (int) $serial . ' days')
            ->format('Y-m-d');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $result)) {
            throw new InvalidArgumentException(
                'Fecha fuera del rango permitido.'
            );
        }

        return $result;
    }

    // FORMATO AAAA-MM-DD.
    if (preg_match(
        '/^(\d{4})-(\d{1,2})-(\d{1,2})(?:t00:00:00(?:\.0+)?z?)?$/D',
        $value,
        $matches
    )) {

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];

    // FORMATOS DD/MM/AAAA Y DD/MM/AA.
    } elseif (preg_match(
        '~^(\d{1,2})[/-](\d{1,2})[/-](\d{2}|\d{4})$~D',
        $value,
        $matches
    )) {

        $day = (int) $matches[1];
        $month = (int) $matches[2];
        $year = (int) $matches[3];

        // Interpretar 26 como 2026, 27 como 2027, etc.
        if (strlen($matches[3]) === 2) {
            $year += 2000;
        }

    } else {

        throw new InvalidArgumentException(
            'Formato de fecha inválido: ' . $value
        );

    }

    if (
        $year < 1000 ||
        !checkdate($month, $day, $year)
    ) {
        throw new InvalidArgumentException(
            'Fecha inválida: ' . $value
        );
    }

    return sprintf(
        '%04d-%02d-%02d',
        $year,
        $month,
        $day
    );
}
function importHours(string $v): ?string
{
    $v = importNormalize($v);

    // Permitir valores vacíos o no aplicables.
    if (in_array($v, [
        '',
        'n/a',
        'na',
        'no aplica',
        '-'
    ], true)) {
        return null;
    }

    $v = str_replace(',', '.', $v);

    // Permitir hasta 99,999.99 horas.
    if (!preg_match('/^\d{1,5}(?:\.\d{1,2})?$/D', $v)) {
        throw new InvalidArgumentException(
            'Las horas requeridas deben estar entre 0 y 99999.99.'
        );
    }

    return number_format((float) $v, 2, '.', '');
}
function importFlag(string $v,string $label,array &$warnings):int {
    $v=importNormalize($v);
    if(in_array($v,['completo','completado'],true))return 1;
    if($v==='pendiente')return 0;
    if($v===''||$v==='no aplica'){
        $warnings[]=$label.': '.($v===''?'vacío':'No aplica').' se guarda como no entregado (0).';
        return 0;
    }
    throw new InvalidArgumentException($label.': usa Pendiente, Completo, Completado o No aplica.');
}
function importParse(array $book):array {
    $headers=['A'=>'no.','B'=>'practicante','C'=>'institucion','D'=>'escolaridad','E'=>'sucursal','F'=>'area','G'=>'fecha ingreso','H'=>'fecha termino','I'=>'horas requeridas','N'=>'expediente','O'=>'seguro vigente','P'=>'carta escolar','Q'=>'observaciones'];
    foreach($headers as $col=>$name){
        if(importNormalize(importCell($book['rows'][4]??[],$col))!==$name)throw new InvalidArgumentException('La fila 4 no coincide con la plantilla: columna '.$col.' ('.$name.').');
    }
    $result=[];
    $seen=[];
    foreach($book['rows'] as $n=>$cells){
        if($n<=4)continue;
        // No importar fórmulas de horas acumuladas, avance o horario; tampoco el resumen S:U.
        $meaningful=false;
        foreach(array_keys($headers) as $c){
            if($c==='A')continue;
            $cell=$cells[$c]??null;
            if($cell&&(trim($cell['value'])!==''||$cell['formula'])){$meaningful=true;break;}
        }
        if(!$meaningful)continue;
        $r=['fila'=>$n,'nombre'=>trim($cells['B']['value']??''),'advertencias'=>[],'errores'=>[]];
        try{
            $r['nombre']=importText($cells,'B',120,true);
            $r['institucion']=importText($cells,'C',150);
            $r['escolaridad']=importText($cells,'D',100);
            $r['sucursal']=importText($cells,'E',100,true);
            $r['area']=importText($cells,'F',60,true);
            $r['fecha_ingreso']=importDate(importCell($cells,'G'),$book['date1904']);
            $r['fecha_termino']=importDate(importCell($cells,'H'),$book['date1904']);
            if($r['fecha_ingreso']&&$r['fecha_termino']&&$r['fecha_termino']<$r['fecha_ingreso'])throw new InvalidArgumentException('La fecha de término es anterior a ingreso.');
            $r['horas_requeridas']=importHours(importCell($cells,'I'));
            $r['expediente']=importFlag(importCell($cells,'N'),'Expediente',$r['advertencias']);
            $r['seguro']=importFlag(importCell($cells,'O'),'Seguro médico',$r['advertencias']);
            $r['carta']=importFlag(importCell($cells,'P'),'Carta escolar',$r['advertencias']);
            $r['observaciones']=importText($cells,'Q',10000);
            $key=importNormalize($r['nombre']);
            if(isset($seen[$key]))$r['errores'][]='Nombre repetido en el Excel (fila '.$seen[$key].'). Corrige o separa homónimos.';
            else $seen[$key]=$n;
        }catch(InvalidArgumentException $e){$r['errores'][]=$e->getMessage();}
        $result[]=$r;
        if(count($result)>1000)throw new InvalidArgumentException('Máximo 1000 practicantes.');
    }
    return $result;
}
