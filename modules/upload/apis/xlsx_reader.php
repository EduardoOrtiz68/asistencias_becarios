<?php
declare(strict_types=1);

// Lector acotado XLSX (Office Open XML), sin extraer el ZIP ni evaluar fórmulas.
// No admite .xls/.xlsm, enlaces externos ni variantes de cabeceras ajenas a la plantilla.
const UPLOAD_ROWS_MAX=1000;
const UPLOAD_XML_MAX=16*1024*1024;
function xlsxXml(ZipArchive $zip,string $entry,bool $optional=false):?DOMDocument {
    $stat=$zip->statName($entry);
    if($stat===false&&$optional)return null;
    if(!$stat||$stat['size']<1||$stat['size']>UPLOAD_XML_MAX)throw new InvalidArgumentException('El Excel contiene una sección inválida o demasiado grande.');
    $xml=$zip->getFromName($entry,UPLOAD_XML_MAX+1);
    if(!is_string($xml)||strlen($xml)!==(int)$stat['size']||stripos($xml,'<!DOCTYPE')!==false||stripos($xml,'<!ENTITY')!==false)
        throw new InvalidArgumentException('Contenido XML no permitido.');
    $doc=new DOMDocument();
    $doc->resolveExternals=false;$doc->substituteEntities=false;
    if(!@$doc->loadXML($xml,LIBXML_NONET|LIBXML_COMPACT))throw new InvalidArgumentException('XML inválido en el Excel.');
    if($doc->doctype!==null)throw new InvalidArgumentException('DOCTYPE no permitido.');
    return $doc;
}
function xlsxNodes(DOMNode $node,string $name):DOMNodeList {
    if($node instanceof DOMDocument)return $node->getElementsByTagNameNS('*',$name);
    if($node instanceof DOMElement)return $node->getElementsByTagNameNS('*',$name);
    throw new InvalidArgumentException('Nodo Excel inválido.');
}
function xlsxText(DOMElement $node):string {
    $text='';
    foreach(xlsxNodes($node,'t') as $part){
        // Evitar anotaciones fonéticas.
        if($part->parentNode instanceof DOMElement && $part->parentNode->localName==='rPh')continue;
        $text.=$part->textContent;
    }
    return $text;
}
function xlsxRead(string $path):array {
    if(!class_exists('ZipArchive')||!class_exists('DOMDocument'))throw new RuntimeException('Habilita zip y dom en PHP.');
    $zip=new ZipArchive();
    if($zip->open($path,ZipArchive::RDONLY)!==true)throw new InvalidArgumentException('El archivo no es un XLSX válido.');
    try{
        if($zip->numFiles>1500)throw new InvalidArgumentException('Demasiadas partes en el Excel.');
        $total=0;
        for($i=0;$i<$zip->numFiles;$i++){
            $st=$zip->statIndex($i);$total+=(int)($st['size']??0);
            if($total>64*1024*1024)throw new InvalidArgumentException('El Excel descomprimido excede el límite.');
        }
        $workbook=xlsxXml($zip,'xl/workbook.xml');
        $rels=xlsxXml($zip,'xl/_rels/workbook.xml.rels');
        $sharedDoc=xlsxXml($zip,'xl/sharedStrings.xml',true);$shared=[];
        if($sharedDoc){
            foreach(xlsxNodes($sharedDoc,'si') as $item){
                if(count($shared)>=50000)throw new InvalidArgumentException('Demasiados textos en el Excel.');
                $shared[]=xlsxText($item);
            }
        }
        $sheets=xlsxNodes($workbook,'sheet');
        $sheet=null;
        foreach($sheets as $candidate){
            if($candidate->getAttribute('name')==='Control Practicantes'){$sheet=$candidate;break;}
        }
        if($sheet===null&&$sheets->length===1)$sheet=$sheets->item(0);
        if(!$sheet)throw new InvalidArgumentException('No se encontró la hoja Control Practicantes.');
        $rid=$sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id');
        if($rid==='')$rid=$sheet->getAttributeNS('http://purl.oclc.org/ooxml/officeDocument/relationships','id');
        $entry=null;
        foreach(xlsxNodes($rels,'Relationship') as $rel){
            if($rel->getAttribute('Id')!==$rid)continue;
            if($rel->getAttribute('TargetMode')==='External'||!preg_match('~/worksheet$~',$rel->getAttribute('Type')))throw new InvalidArgumentException('Hoja inválida.');
            $target=$rel->getAttribute('Target');
            $entry=strpos($target,'/')===0?ltrim($target,'/'):'xl/'.$target;
            if(!preg_match('~^xl/worksheets/[A-Za-z0-9_.-]+\.xml$~D',$entry))throw new InvalidArgumentException('Ruta de hoja no permitida.');
            break;
        }
        if(!$entry)throw new InvalidArgumentException('Hoja no disponible.');
        $doc=xlsxXml($zip,$entry);
        $props=xlsxNodes($workbook,'workbookPr')->item(0);
        $date1904=$props instanceof DOMElement&&in_array(strtolower($props->getAttribute('date1904')),['1','true'],true);
        $rows=[];$prev=0;
        foreach(xlsxNodes($doc,'row') as $r){
            $raw=$r->getAttribute('r');
            if(!preg_match('/^[1-9][0-9]{0,6}$/D',$raw))throw new InvalidArgumentException('Fila de Excel inválida.');
            $index=(int)$raw;
            if($index<=$prev)throw new InvalidArgumentException('Filas duplicadas o desordenadas.');
            $prev=$index;
            $cells=[];
            foreach(xlsxNodes($r,'c') as $cell){
                $ref=$cell->getAttribute('r');
                if(!preg_match('/^([A-Q])([1-9][0-9]*)$/D',$ref,$m))continue;
                if((int)$m[2]!==$index)throw new InvalidArgumentException('Referencia de celda inválida.');
                $col=$m[1];if(isset($cells[$col]))throw new InvalidArgumentException('Celda duplicada.');
                $formula=xlsxNodes($cell,'f')->length>0;
                $type=$cell->getAttribute('t');$v=xlsxNodes($cell,'v')->item(0);$value=$v?$v->textContent:'';
                if($type==='s'){
                    if(!ctype_digit($value)||!array_key_exists((int)$value,$shared))throw new InvalidArgumentException('Texto compartido inválido.');
                    $value=$shared[(int)$value];
                }elseif($type==='inlineStr'){
                    $is=xlsxNodes($cell,'is')->item(0);$value=$is instanceof DOMElement?xlsxText($is):'';
                }
                $cells[$col]=['value'=>$value,'type'=>$type,'formula'=>$formula];
            }
            // Solo conservar filas con datos o fórmulas en A:Q, no filas de formato vacío.
            if(array_filter($cells,static function($c){return trim($c['value'])!==''||$c['formula'];})){
                $rows[$index]=$cells;
                if(count($rows)>UPLOAD_ROWS_MAX+4)throw new InvalidArgumentException('Máximo 1000 filas de datos por importación.');
            }
        }
        return ['rows'=>$rows,'date1904'=>$date1904,'sheet'=>$sheet->getAttribute('name')];
    }finally{$zip->close();}
}
