<?php
declare(strict_types=1);
/** API de importación XLS, CSV y consultas controladas. */
require_once __DIR__ . '/../../../config/auth.php';
require_once __DIR__ . '/../../../config/db.php';
requireAuth();
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function token(): string {
    return $_SESSION['import_csrf'] ??= bin2hex(random_bytes(32));
}
function safePost(): void {
    if (!hash_equals(token(), (string)($_POST['csrf'] ?? ''))) respond(['ok'=>false,'error'=>'Token inválido.'],403);
}
function normalizeHeader(string $value): string {
    $value = mb_strtolower(trim($value), 'UTF-8');
    $value = strtr($value, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n']);
    return preg_replace('/[^a-z0-9]+/u','_', $value) ?: '';
}
function field(array $row, array $aliases): ?string {
    foreach ($aliases as $alias) if (isset($row[$alias]) && trim((string)$row[$alias]) !== '') return trim((string)$row[$alias]);
    return null;
}
function sqlDate(?string $value): ?string {
    if ($value === null) return null;
    $value = trim($value);
    foreach (['Y-m-d','d/m/Y','d-m-Y','m/d/Y'] as $format) {
        $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
        if ($date && $date->format($format) === $value) return $date->format('Y-m-d');
    }
    // Excel puede convertir fechas a seriales numéricos.
    if (ctype_digit($value) && (int)$value > 20000 && (int)$value < 100000) {
        return (new DateTimeImmutable('1899-12-30'))->modify('+'.(int)$value.' days')->format('Y-m-d');
    }
    throw new RuntimeException('Fecha inválida: '.$value);
}
function mapped(array $row): array {
    $hours = field($row,['horas_pendientes','horas_por_cumplir']);
    if ($hours !== null) {
        $hours = str_replace(',','.', $hours);
        if (!is_numeric($hours) || (float)$hours < 0 || (float)$hours > 100000) throw new RuntimeException('Horas pendientes inválidas.');
        $hours = round((float)$hours,2);
    }
    $exp = field($row,['expediente','expediente_completo','estado_expediente']);
    $exp = $exp === null ? null : normalizeHeader($exp);
    $done = match($exp) {
        null => null,
        'completado','completo','si','1','true' => 1,
        'incompleto','pendiente','no','0','false' => 0,
        default => throw new RuntimeException('Estado de expediente inválido.'),
    };
    $start = sqlDate(field($row,['fecha_ingreso','fecha_de_ingreso']));
    $end = sqlDate(field($row,['fecha_termino','fecha_de_termino','fecha_fin']));
    if ($start && $end && $end < $start) throw new RuntimeException('La fecha de término es anterior al ingreso.');
    return [
        'clave'=>field($row,['clave','clave_empleado','id_empleado']),
        'nombre'=>field($row,['nombre','nombre_empleado','practicante']),
        'ingreso'=>$start,'termino'=>$end,'horas'=>$hours,'expediente'=>$done,
    ];
}
try {
    $pdo = getConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $uid = (int)($_SESSION['user_id'] ?? 0);
    $check = $pdo->prepare('SELECT nombre_usuario FROM users WHERE user_id=? LIMIT 1');
    $check->execute([$uid]);
    if ($check->fetchColumn() !== 'admin') respond(['ok'=>false,'error'=>'Solo el administrador puede utilizar esta herramienta.'],403);
    $action = (string)($_GET['action'] ?? '');
    if ($action === 'token') respond(['ok'=>true,'csrf'=>token()]);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['ok'=>false,'error'=>'Método no permitido.'],405);
    safePost();

    if ($action === 'preview') {
        if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Selecciona un archivo XLS válido.');
        $f = $_FILES['archivo'];
        if ($f['size'] <= 0 || $f['size'] > 5*1024*1024 || strtolower(pathinfo($f['name'],PATHINFO_EXTENSION)) !== 'xls') throw new RuntimeException('Solo se aceptan archivos .xls de hasta 5 MB.');
        // Verifica la firma OLE Compound File del formato XLS clásico.
        $signature = file_get_contents($f['tmp_name'], false, null, 0, 8);
        if ($signature !== hex2bin('D0CF11E0A1B11AE1')) throw new RuntimeException('El archivo no es un XLS binario válido.');
        // PhpSpreadsheet permite leer el formato binario Excel 97-2003 (.xls).
        $autoload = __DIR__ . '/../../../vendor/autoload.php';
        if (!is_file($autoload)) throw new RuntimeException('Falta PhpSpreadsheet. Ejecuta composer require phpoffice/phpspreadsheet en la raíz del proyecto.');
        require_once $autoload;
        $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xls();
        $reader->setReadDataOnly(true);
        $book = $reader->load($f['tmp_name']);
        $sheet = $book->getActiveSheet();
        $rows = $sheet->toArray(null, false, true, false);
        $book->disconnectWorksheets();
        if (count($rows) < 2 || count($rows) > 5001) throw new RuntimeException('El archivo debe tener encabezados y entre 1 y 5000 filas de datos.');
        $headers = array_map(fn($v)=>trim((string)$v), array_shift($rows));
        if (count($headers) > 60 || in_array('', $headers, true)) throw new RuntimeException('Encabezados vacíos o más de 60 columnas.');
        $normalized = array_map('normalizeHeader',$headers);
        if (count(array_unique($normalized)) !== count($normalized)) throw new RuntimeException('Hay encabezados duplicados después de normalizarlos.');
        $records=[];
        foreach ($rows as $values) {
            if (!array_filter($values, fn($v)=>$v !== null && trim((string)$v) !== '')) continue;
            $record=[];
            foreach ($normalized as $i=>$key) $record[$key]=trim((string)($values[$i] ?? ''));
            mapped($record); // valida antes de guardar
            $records[]=$record;
        }
        if (!$records) throw new RuntimeException('No hay registros para importar.');
        $dir = sys_get_temp_dir() . '/bravo_import';
        if (!is_dir($dir) && !mkdir($dir,0700,true)) throw new RuntimeException('No se pudo crear el directorio temporal.');
        $key=bin2hex(random_bytes(16));
        $path=$dir.'/'.$key.'.csv';
        $handle=fopen($path,'wb');
        if (!$handle) throw new RuntimeException('No se pudo crear el CSV temporal.');
        fputcsv($handle,$normalized);
        foreach ($records as $record) fputcsv($handle,array_values($record));
        fclose($handle);
        if (!empty($_SESSION['import_pending']['path'])) @unlink($_SESSION['import_pending']['path']);
        $_SESSION['import_pending']=['path'=>$path,'key'=>$key,'headers'=>$normalized,'name'=>basename($f['name']),'count'=>count($records),'time'=>time()];
        respond(['ok'=>true,'headers'=>$headers,'rows'=>array_slice(array_map(fn($r)=>array_values($r),$records),0,20),'count'=>count($records)]);
    }

    if ($action === 'import') {
        $pending=$_SESSION['import_pending'] ?? null;
        if (!$pending || time()-$pending['time'] > 1800 || !is_file($pending['path'])) throw new RuntimeException('La vista previa expiró. Vuelve a subir el XLS.');
        $fh=fopen($pending['path'],'rb');
        if (!$fh) throw new RuntimeException('No se pudo abrir el CSV temporal.');
        $headers=fgetcsv($fh);
        if ($headers !== $pending['headers']) throw new RuntimeException('Encabezados inconsistentes.');
        $pdo->beginTransaction();
        try {
            $lot=$pdo->prepare('INSERT INTO Importacion_Lotes (Nombre_Archivo,Encabezados_JSON,Total_Filas) VALUES (?,?,?)');
            $lot->execute([$pending['name'],json_encode($headers,JSON_UNESCAPED_UNICODE),$pending['count']]);
            $lotId=(int)$pdo->lastInsertId();
            $lookup=$pdo->prepare('SELECT Id_Empleado FROM Empleados WHERE Clave=? LIMIT 1');
            $insert=$pdo->prepare('INSERT INTO Importacion_Registros (Id_Lote,Numero_Fila,Id_Empleado,Clave_Empleado,Nombre,Fecha_Ingreso,Fecha_Termino,Horas_Pendientes,Expediente_Completo,Datos_JSON) VALUES (?,?,?,?,?,?,?,?,?,?)');
            $number=0;
            while (($values=fgetcsv($fh))!==false) {
                $number++;
                $row=array_combine($headers,$values);
                if ($row===false) throw new RuntimeException('CSV inconsistente.');
                $m=mapped($row);
                $employeeId=null;
                if ($m['clave']) { $lookup->execute([$m['clave']]); $found=$lookup->fetchColumn(); $employeeId=$found ? (int)$found : null; }
                $insert->execute([$lotId,$number,$employeeId,$m['clave'],$m['nombre'],$m['ingreso'],$m['termino'],$m['horas'],$m['expediente'],json_encode($row,JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
            }
            if ($number !== $pending['count']) throw new RuntimeException('Número de filas inconsistente.');
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
        fclose($fh); @unlink($pending['path']); unset($_SESSION['import_pending']);
        respond(['ok'=>true,'message'=>'Se importaron '.$number.' registros.','lote'=>$lotId]);
    }

    if ($action === 'query') {
        $sql=trim((string)($_POST['sql'] ?? ''));
        // Solo SELECT simple de la tabla de importaciones. Sin JOIN, UNION, comentarios ni subconsultas.
        $pattern='/^SELECT\s+(\*|[A-Za-z_][A-Za-z0-9_]*(?:\s*,\s*[A-Za-z_][A-Za-z0-9_]*)*)\s+FROM\s+Importacion_Registros(?:\s+WHERE\s+(Id_Lote|Id_Empleado|Expediente_Completo)\s*=\s*(\d+))?(?:\s+LIMIT\s+(\d+))?\s*;?$/i';
        if (!preg_match($pattern,$sql,$match)) throw new RuntimeException('Consulta no permitida. Usa SELECT sobre Importacion_Registros con WHERE opcional y LIMIT.');
        $allowed=['Id_Registro','Id_Lote','Numero_Fila','Id_Empleado','Clave_Empleado','Nombre','Fecha_Ingreso','Fecha_Termino','Horas_Pendientes','Expediente_Completo','Creado_En'];
        $cols=trim($match[1])==='*' ? $allowed : array_map('trim',explode(',',$match[1]));
        foreach ($cols as $col) if (!in_array($col,$allowed,true)) throw new RuntimeException('Columna no permitida: '.$col);
        $limit=isset($match[4]) && $match[4]!=='' ? min(100,max(1,(int)$match[4])) : 20;
        $query='SELECT '.implode(', ',$cols).' FROM Importacion_Registros';
        $params=[];
        if (!empty($match[2])) { $query.=' WHERE '.$match[2].' = ?'; $params[]=(int)$match[3]; }
        $query.=' ORDER BY Id_Registro DESC LIMIT '.$limit;
        $stmt=$pdo->prepare($query); $stmt->execute($params);
        respond(['ok'=>true,'columns'=>$cols,'rows'=>$stmt->fetchAll(PDO::FETCH_ASSOC)]);
    }
    respond(['ok'=>false,'error'=>'Acción desconocida.'],404);
} catch (Throwable $e) {
    error_log('Importación XLS: '.$e->getMessage());
    respond(['ok'=>false,'error'=>$e instanceof RuntimeException ? $e->getMessage() : 'No se pudo completar la operación. Revisa el registro del servidor.'],400);
}
