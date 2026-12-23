<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
docRequireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
docCheckCsrf();
$id=filter_input(INPUT_POST,'empleado',FILTER_VALIDATE_INT);
$program=(string)($_POST['programa'] ?? '');
if (!$id || !in_array($program,['PRACTICAS','RESIDENCIA'],true)) { http_response_code(400); exit('Datos incorrectos.'); }
$birth=trim((string)($_POST['nacimiento'] ?? ''));
$start=trim((string)($_POST['ingreso'] ?? ''));
foreach ([$birth,$start] as $date) {
    if ($date !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date) || !($dt=DateTimeImmutable::createFromFormat('!Y-m-d',$date)) || $dt->format('Y-m-d')!==$date)) { http_response_code(400); exit('Fecha inválida.'); }
}
$university=trim((string)($_POST['universidad'] ?? ''));
$state=trim((string)($_POST['estado'] ?? ''));
$position=trim((string)($_POST['puesto'] ?? ''));
if (mb_strlen($university)>160 || mb_strlen($state)>100 || mb_strlen($position)>100) { http_response_code(400); exit('Campo demasiado largo.'); }
$check=$pdo->prepare('SELECT Id_Empleado FROM Empleados WHERE Id_Empleado=?'); $check->execute([$id]);
if (!$check->fetchColumn()) { http_response_code(404); exit('Empleado no encontrado.'); }
$stmt=$pdo->prepare('INSERT INTO Documentacion_Perfiles (Id_Empleado,Fecha_Nacimiento,Universidad,Estado_Trabajo,Fecha_Ingreso,Tipo_Programa,Puesto) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE Fecha_Nacimiento=VALUES(Fecha_Nacimiento),Universidad=VALUES(Universidad),Estado_Trabajo=VALUES(Estado_Trabajo),Fecha_Ingreso=VALUES(Fecha_Ingreso),Tipo_Programa=VALUES(Tipo_Programa),Puesto=VALUES(Puesto)');
$stmt->execute([$id,$birth?:null,$university?:null,$state?:null,$start?:null,$program,$position?:null]);
header('Location: index.php?empleado='.$id.'&ok=1'); exit;
