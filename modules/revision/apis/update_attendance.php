<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/weekly_hours.php';

requireMethod('POST');

// Responder y revertir la modificación si existe una transacción.
function adjustmentError(string $message, string $code, int $status = 422, ?PDO $pdo = null): void
{
    if ($pdo !== null && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    reviewError($message, $code, $status);
}

// Aceptar datetime-local o DATETIME SQL, sin conversiones de zona horaria.
function adjustmentDate($value, bool $nullable, string $field, DateTimeZone $zone): ?string
{
    if ($nullable && ($value === null || $value === '')) {
        return null;
    }
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/D', $value)) {
        adjustmentError('Fecha u hora inválida: ' . $field, 'INVALID_DATETIME');
    }
    $value = str_replace('T', ' ', $value);
    if (strlen($value) === 16) {
        $value .= ':00';
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, $zone);
    if ($date === false || $date->format('Y-m-d H:i:s') !== $value || (int)$date->format('Y') < 1000) {
        adjustmentError('Fecha u hora inválida: ' . $field, 'INVALID_DATETIME');
    }
    return $value;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    adjustmentError('Datos inválidos.', 'INVALID_DATA', 400);
}

$token = $data['csrf_token'] ?? null;
if (!is_string($token) || !verifyCsrfToken($token)) {
    adjustmentError('Token de seguridad inválido.', 'INVALID_CSRF', 403);
}

$id = reviewInt($data['id_llegada'] ?? null, 'id_llegada');
$idEmployee = reviewInt($data['id_empleado'] ?? null, 'id_empleado');
$reason = $data['motivo'] ?? null;
if (!is_string($reason) || trim($reason) === '' || mb_strlen(trim($reason)) > 2000) {
    adjustmentError('Escribe el motivo del ajuste (máximo 2000 caracteres).', 'REASON_REQUIRED');
}
$reason = trim($reason);

foreach (['entrada', 'salida', 'entrada_original', 'salida_original'] as $key) {
    if (!array_key_exists($key, $data)) {
        adjustmentError('Faltan datos para verificar el registro original.', 'MISSING_FIELDS');
    }
}

$zone = new DateTimeZone(date_default_timezone_get());
$entry = adjustmentDate($data['entrada'], false, 'entrada', $zone);
$exit = adjustmentDate($data['salida'], true, 'salida', $zone);
$originalEntry = adjustmentDate($data['entrada_original'], false, 'entrada original', $zone);
$originalExit = adjustmentDate($data['salida_original'], true, 'salida original', $zone);
$now = (new DateTimeImmutable('now', $zone))->format('Y-m-d H:i:s');

if ($exit !== null && $exit < $entry) {
    adjustmentError('La salida no puede ser anterior a la entrada.', 'INVALID_RANGE');
}
if ($entry > $now || ($exit !== null && $exit > $now)) {
    adjustmentError('No se pueden registrar fechas futuras.', 'FUTURE_DATETIME');
}

// El responsable se obtiene del servidor, nunca del JSON.
$actorId = filter_var(
    $_SESSION['user_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
if ($actorId === false) {
    adjustmentError('No se pudo identificar al usuario de la sesión.', 'INVALID_SESSION', 403);
}

$pdo = null;
try {
    $pdo = getConnection();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT nombre_usuario FROM users WHERE user_id = :id");
    $stmt->execute([':id' => $actorId]);
    $username = $stmt->fetchColumn();
    if ($username === false) {
        adjustmentError('La cuenta de acceso ya no existe.', 'INVALID_SESSION', 403, $pdo);
    }
    $actor = $username . ' (#' . $actorId . ')';

    // Bloquear el empleado antes del registro, igual que el reloj checador.
    $stmt = $pdo->prepare("SELECT Id_Empleado FROM Empleados WHERE Id_Empleado = :id FOR UPDATE");
    $stmt->execute([':id' => $idEmployee]);
    if ($stmt->fetchColumn() === false) {
        adjustmentError('El empleado no existe.', 'EMPLOYEE_NOT_FOUND', 404, $pdo);
    }

    $stmt = $pdo->prepare("
        SELECT Id_Llegada, Fecha_Llegada, Fecha_Salida, Id_Turno,
               Llegada_A_Tiempo, Minutos_Tolerancia_Dados
        FROM Llegadas
        WHERE Id_Llegada = :id AND Id_Empleado = :empleado
        FOR UPDATE
    ");
    $stmt->execute([':id' => $id, ':empleado' => $idEmployee]);
    $old = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$old) {
        adjustmentError('El registro no existe para ese empleado.', 'ATTENDANCE_NOT_FOUND', 404, $pdo);
    }

    if ($old['Fecha_Llegada'] !== $originalEntry || $old['Fecha_Salida'] !== $originalExit) {
        adjustmentError('Otra persona modificó el registro. Actualiza el historial y vuelve a intentarlo.', 'STALE_ATTENDANCE', 409, $pdo);
    }
    // El cierre semanal se comprueba en el servidor con el registro bloqueado.
    $nowLocked = new DateTimeImmutable('now', $zone);
    $weekStart = $nowLocked->setTime(0, 0, 0)->modify('monday this week');
    $weekEnd = $weekStart->modify('+7 days');
    $startSQL = $weekStart->format('Y-m-d H:i:s');
    $endSQL = $weekEnd->format('Y-m-d H:i:s');

    if ($old['Fecha_Llegada'] < $startSQL || $old['Fecha_Llegada'] >= $endSQL) {
        adjustmentError('Esta asistencia pertenece a una semana cerrada.', 'ATTENDANCE_LOCKED', 403, $pdo);
    }
    if ($entry < $startSQL || $entry >= $endSQL) {
        adjustmentError('La nueva entrada debe pertenecer a la semana actual.', 'INVALID_WEEK', 422, $pdo);
    }

    // Obtener el turno asignado para la fecha corregida, no el de hoy.
    $date = substr($entry, 0, 10);
    $stmt = $pdo->prepare("
        SELECT T.*
        FROM Asignacion_Turnos AT
        INNER JOIN Turnos T ON T.Id_Turno = AT.Id_Turno
        WHERE AT.Id_Empleado = :id
        AND AT.Fecha_Inicio <= :inicio
        AND (AT.Fecha_Fin IS NULL OR AT.Fecha_Fin >= :fin)
        ORDER BY AT.Fecha_Inicio DESC, AT.Id_Asignacion DESC
        LIMIT 2
    ");
    $stmt->execute([':id' => $idEmployee, ':inicio' => $date, ':fin' => $date]);
    $shifts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($shifts) > 1) {
        adjustmentError('Hay más de un turno asignado para esa fecha. Revisa los horarios.', 'OVERLAPPING_SHIFTS', 409, $pdo);
    }

    $shift = $shifts[0] ?? null;
    $shiftId = null;
    $tolerance = 0;
    $onTime = null;
    if ($shift !== null) {
        $shiftId = (int)$shift['Id_Turno'];
        $hours = hoursForDate($shift, new DateTimeImmutable($date, $zone));
        if ($hours['entrada'] !== null) {
            $tolerance = (int)$shift['Tolerancia_Min_Default'];
            $scheduled = new DateTimeImmutable($date . ' ' . $hours['entrada'], $zone);
            $limit = $scheduled->modify('+' . $tolerance . ' minutes');
            $onTime = $entry <= $limit->format('Y-m-d H:i:s') ? 1 : 0;
        }
    }

    // Permitir corregir una puntualidad obsoleta aunque las horas no cambien.
    $oldShift = $old['Id_Turno'] === null ? null : (int)$old['Id_Turno'];
    $oldOnTime = $old['Llegada_A_Tiempo'] === null ? null : (int)$old['Llegada_A_Tiempo'];
    $fields = [
        'Fecha_Llegada' => [$old['Fecha_Llegada'], $entry],
        'Fecha_Salida' => [$old['Fecha_Salida'], $exit],
        'Id_Turno' => [$oldShift, $shiftId],
        'Minutos_Tolerancia_Dados' => [(int)$old['Minutos_Tolerancia_Dados'], $tolerance],
        'Llegada_A_Tiempo' => [$oldOnTime, $onTime]
    ];
    $changes = [];
    foreach ($fields as $field => [$before, $after]) {
        if ($before !== $after) {
            $changes[] = [
                $field,
                $before === null ? null : (string)$before,
                $after === null ? null : (string)$after
            ];
        }
    }
    if (count($changes) === 0) {
        adjustmentError('No hay cambios que guardar. La puntualidad ya es correcta.', 'NO_CHANGES', 422, $pdo);
    }

    $stmt = $pdo->prepare("
        UPDATE Llegadas SET Fecha_Llegada = :entrada,
            Fecha_Salida = :salida, Id_Turno = :turno,
            Llegada_A_Tiempo = :puntualidad,
            Minutos_Tolerancia_Dados = :tolerancia
        WHERE Id_Llegada = :id AND Id_Empleado = :empleado
    ");
    $stmt->execute([
        ':entrada' => $entry, ':salida' => $exit, ':turno' => $shiftId,
        ':puntualidad' => $onTime, ':tolerancia' => $tolerance,
        ':id' => $id, ':empleado' => $idEmployee
    ]);

    $stmtAudit = $pdo->prepare("
        INSERT INTO Auditoria_Asistencias (
            Id_Llegada, Modificado_Por, Campo_Modificado,
            Valor_Anterior, Valor_Nuevo, Comentario
        ) VALUES (
            :id, :actor, :campo, :anterior, :nuevo, :motivo
        )
    ");
    foreach ($changes as [$field, $before, $after]) {
        $stmtAudit->execute([
            ':id' => $id, ':actor' => $actor, ':campo' => $field,
            ':anterior' => $before, ':nuevo' => $after, ':motivo' => $reason
        ]);
    }

    $pdo->commit();

    answerBackend('success', 'Asistencia actualizada y ajuste registrado en auditoría.', '', [
        'id_llegada' => (string)$id, 'id_empleado' => $idEmployee,
        'campos_modificados' => count($changes)
    ], 200);
    exit;
} catch (Throwable $error) {
    error_log('[revision/update_attendance] ' . $error->getMessage());
    adjustmentError('No se pudo guardar el ajuste.', 'UPDATE_ATTENDANCE_ERROR', 500, $pdo);
}
