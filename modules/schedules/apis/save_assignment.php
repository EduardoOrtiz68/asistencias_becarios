<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

$data = scheduleBody();
$rawId = $data['id_asignacion'] ?? '';
$id = $rawId === '' ? null : scheduleInt($rawId, 'id_asignacion');
$employee = scheduleInt($data['id_empleado'] ?? null, 'id_empleado');
$shift = scheduleInt($data['id_turno'] ?? null, 'id_turno');
$start = scheduleDate($data['fecha_inicio'] ?? null, 'fecha_inicio');
$end = $data['fecha_fin'] ?? '';
$end = $end === '' ? null : scheduleDate($end, 'fecha_fin');
if ($end !== null && $end < $start) {
    scheduleError('La fecha fin no puede ser anterior al inicio.', 'INVALID_DATE_RANGE');
}

$pdo = null;
try {
    $pdo = getConnection();
    $pdo->beginTransaction();

    // Serializa asignaciones del mismo empleado para impedir solapamientos.
    $stmt = $pdo->prepare("SELECT Activo FROM Empleados WHERE Id_Empleado = :id FOR UPDATE");
    $stmt->execute([':id' => $employee]);
    $activeEmployee = $stmt->fetchColumn();
    if ($activeEmployee === false) {
        scheduleError('El empleado no existe.', 'EMPLOYEE_NOT_FOUND', 404, $pdo);
    }

    $old = null;
    if ($id !== null) {
        $stmt = $pdo->prepare("
            SELECT Id_Empleado, Id_Turno, Fecha_Inicio, Fecha_Fin
            FROM Asignacion_Turnos WHERE Id_Asignacion = :id FOR UPDATE
        ");
        $stmt->execute([':id' => $id]);
        $old = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$old || (int)$old['Id_Empleado'] !== $employee) {
            scheduleError('Asignación no encontrada para ese empleado.', 'ASSIGNMENT_NOT_FOUND', 404, $pdo);
        }
    }
    if ($old === null && (int)$activeEmployee !== 1) {
        scheduleError('No se pueden asignar horarios a empleados inactivos.', 'EMPLOYEE_INACTIVE', 409, $pdo);
    }

    // Una asignación que ya comenzó conserva su turno y fecha inicial.
    $today = (new DateTimeImmutable('now'))->format('Y-m-d');
    if ($old !== null && $old['Fecha_Inicio'] <= $today &&
        ((int)$old['Id_Turno'] !== $shift || $old['Fecha_Inicio'] !== $start)) {
        scheduleError('La asignación ya comenzó. Finalízala y crea otra para cambiar el turno.', 'ASSIGNMENT_STARTED', 409, $pdo);
    }

    $stmt = $pdo->prepare("SELECT Activo FROM Turnos WHERE Id_Turno = :id FOR UPDATE");
    $stmt->execute([':id' => $shift]);
    $activeShift = $stmt->fetchColumn();
    if ($activeShift === false || ((int)$activeShift !== 1 &&
        ($old === null || (int)$old['Id_Turno'] !== $shift))) {
        scheduleError('Selecciona un turno activo.', 'INVALID_SHIFT', 422, $pdo);
    }

    $sql = "
        SELECT Id_Asignacion FROM Asignacion_Turnos
        WHERE Id_Empleado = :empleado
        AND (:fin IS NULL OR Fecha_Inicio <= :fin_limite)
        AND (Fecha_Fin IS NULL OR Fecha_Fin >= :inicio)
    ";
    $params = [':empleado' => $employee, ':fin' => $end, ':fin_limite' => $end, ':inicio' => $start];
    if ($id !== null) {
        $sql .= " AND Id_Asignacion <> :id";
        $params[':id'] = $id;
    }
    $stmt = $pdo->prepare($sql . " LIMIT 1");
    $stmt->execute($params);
    if ($stmt->fetchColumn() !== false) {
        scheduleError('El empleado ya tiene un horario dentro de esas fechas. Finaliza o ajusta el anterior.', 'OVERLAPPING_ASSIGNMENT', 409, $pdo);
    }

    if ($id === null) {
        $stmt = $pdo->prepare("
            INSERT INTO Asignacion_Turnos (Id_Empleado, Id_Turno, Fecha_Inicio, Fecha_Fin)
            VALUES (:empleado, :turno, :inicio, :fin)
        ");
        $stmt->execute([':empleado' => $employee, ':turno' => $shift, ':inicio' => $start, ':fin' => $end]);
        $id = (int)$pdo->lastInsertId();
        $message = 'Horario asignado correctamente.';
        $status = 201;
    } else {
        $stmt = $pdo->prepare("
            UPDATE Asignacion_Turnos SET Id_Turno = :turno,
                Fecha_Inicio = :inicio, Fecha_Fin = :fin
            WHERE Id_Asignacion = :id
        ");
        $stmt->execute([':turno' => $shift, ':inicio' => $start, ':fin' => $end, ':id' => $id]);
        $message = 'Asignación actualizada correctamente.';
        $status = 200;
    }
    $pdo->commit();
    answerBackend('success', $message, '', ['id_asignacion' => $id], $status);
} catch (Throwable $error) {
    error_log($error->getMessage());
    scheduleError('No se pudo guardar la asignación.', 'SAVE_ASSIGNMENT_ERROR', 500, $pdo);
}
