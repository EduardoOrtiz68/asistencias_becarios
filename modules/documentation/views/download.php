<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
docRequireAdmin();
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if (!$id) { http_response_code(400); exit; }
$stmt=$pdo->prepare('SELECT Nombre_Archivo,Mime,Contenido FROM Documentacion_Archivos WHERE Id_Documento=?'); $stmt->execute([$id]); $doc=$stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) { http_response_code(404); exit('No encontrado.'); }
$filename=preg_replace('/[^a-zA-Z0-9._-]/','_',basename($doc['Nombre_Archivo']));
header('Content-Type: '.$doc['Mime']); header('X-Content-Type-Options: nosniff'); header('Content-Disposition: attachment; filename="'.$filename.'"'); header('Cache-Control: no-store'); echo $doc['Contenido'];
