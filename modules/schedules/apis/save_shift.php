<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/weekly_hours.php';

$data = scheduleBody();
$rawId = $data['id_turno'] ?? '';
$id = $rawId === '' ? null : scheduleInt($rawId, 'id_turno');
$nombre = $data['nombre'] ?? '';
if (!is_string($nombre) || trim($nombre) === '' || mb_strlen(trim($nombre)) > 100) {
    scheduleError('Escribe un nombre de máximo 100 caracteres.', 'INVALID_NAME');
}
$nombre = trim($nombre);
$tolerance = scheduleInt($data['tolerancia'] ?? null, 'tolerancia', 0, 255);
$active = scheduleInt($data['activo'] ?? null, 'activo', 0, 1);
$columns = ['Nombre' => $nombre, 'Tolerancia_Min_Default' => $tolerance, 'Activo' => $active];
$first = null;
foreach (['Lun', 'Mar', 'Mie', 'Jue', 'Vie', 'Sab', 'Dom'] as $day) {
    $key = strtolower($day);
    $enabled = scheduleInt($data[$key . '_activo'] ?? null, $key, 0, 1);
    $entry = null;
    $exit = null;
    if ($enabled === 1) {
        $entry = scheduleTime($data[$key . '_entrada'] ?? null);
        $exit = scheduleTime($data[$key . '_salida'] ?? null);
        if ($entry === $exit) scheduleError('Entrada y salida deben ser distintas: ' . $day, 'INVALID_HOURS');
        if ($first === null) $first = [$entry, $exit];
    }
    $columns[$day . '_Entrada'] = $entry;
    $columns[$day . '_Salida'] = $exit;
}
if ($first === null) scheduleError('Habilita al menos un día de trabajo.', 'NO_WORK_DAYS');
// Las columnas generales siguen NOT NULL: se guardan las horas del primer día laborable.
$columns['Hora_Entrada'] = $first[0];
$columns['Hora_Salida'] = $first[1];

$pdo = null;
try {
    $pdo = getConnection();
    $pdo->beginTransaction();
    $names = array_keys($columns);
    if ($id === null) {
        $stmt = $pdo->prepare('INSERT INTO Turnos (' . implode(', ', $names) .
            ') VALUES (:' . implode(', :', $names) . ')');
        $stmt->execute($columns);
        $id = (int)$pdo->lastInsertId();
        $status = 201;
    } else {
        $stmt = $pdo->prepare('SELECT * FROM Turnos WHERE Id_Turno = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $old = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$old) scheduleError('Turno no encontrado.', 'SHIFT_NOT_FOUND', 404, $pdo);
        $stmt = $pdo->prepare('SELECT 1 FROM Asignacion_Turnos WHERE Id_Turno = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() !== false &&
            (weeklyHours($old) !== weeklyHours($columns) || (int)$old['Tolerancia_Min_Default'] !== $tolerance)) {
            scheduleError('El turno ya tiene asignaciones. Crea un turno nuevo y cambia la asignación para conservar el historial.', 'SHIFT_IN_USE', 409, $pdo);
        }
        $sets = array_map(static function ($col) { return $col . ' = :' . $col; }, $names);
        $stmt = $pdo->prepare('UPDATE Turnos SET ' . implode(', ', $sets) . ' WHERE Id_Turno = :id');
        $stmt->execute($columns + ['id' => $id]);
        $status = 200;
    }
    $pdo->commit();
    answerBackend('success', 'Turno guardado correctamente.', '', ['id_turno' => $id], $status);
    exit;
} catch (Throwable $error) {
    if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) {
        scheduleError('Ya existe un turno con ese nombre.', 'DUPLICATE_SHIFT', 409, $pdo);
    }
    error_log('[schedules/save_shift] ' . $error->getMessage());
    scheduleError('No se pudo guardar el turno.', 'SAVE_SHIFT_ERROR', 500, $pdo);
}
