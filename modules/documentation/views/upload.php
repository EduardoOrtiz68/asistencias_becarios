<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
$user=docRequireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
docCheckCsrf();
$id=filter_input(INPUT_POST,'empleado',FILTER_VALIDATE_INT);
$type=(string)($_POST['tipo']??'');
if (!$id || !isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) { http_response_code(400); exit('Archivo no válido.'); }
$stmt=$pdo->prepare('SELECT Tipo_Programa FROM Documentacion_Perfiles WHERE Id_Empleado=?'); $stmt->execute([$id]); $program=$stmt->fetchColumn();
if (!$program || !array_key_exists($type,docTypes($program))) { http_response_code(400); exit('Tipo de documento no permitido.'); }
$file=$_FILES['archivo'];
if ($file['size'] <= 0 || $file['size'] > 5*1024*1024) { http_response_code(400); exit('El archivo debe medir entre 1 byte y 5 MB.'); }
$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
$allowed=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'];
if (!isset($allowed[$mime])) { http_response_code(400); exit('Solo PDF, JPG o PNG.'); }
$contents=file_get_contents($file['tmp_name']);
if ($contents===false) { http_response_code(500); exit('Error leyendo el archivo.'); }
$name=basename((string)$file['name']);
$stmt=$pdo->prepare('INSERT INTO Documentacion_Archivos (Id_Empleado,Tipo,Nombre_Archivo,Mime,Tamano,Contenido,Subido_Por) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE Nombre_Archivo=VALUES(Nombre_Archivo),Mime=VALUES(Mime),Tamano=VALUES(Tamano),Contenido=VALUES(Contenido),Subido_Por=VALUES(Subido_Por),Creado_En=CURRENT_TIMESTAMP');
$stmt->bindValue(1,$id,PDO::PARAM_INT); $stmt->bindValue(2,$type); $stmt->bindValue(3,$name); $stmt->bindValue(4,$mime); $stmt->bindValue(5,$file['size'],PDO::PARAM_INT); $stmt->bindValue(6,$contents,PDO::PARAM_LOB); $stmt->bindValue(7,$user['id'] ?: null,$user['id'] ? PDO::PARAM_INT : PDO::PARAM_NULL); $stmt->execute();
header('Location: index.php?empleado='.$id.'&ok=1'); exit;
