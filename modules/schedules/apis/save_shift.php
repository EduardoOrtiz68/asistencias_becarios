<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

$data = scheduleBody();
$rawId = $data['id_turno'] ?? '';
$id = $rawId === '' ? null : scheduleInt($rawId, 'id_turno');
$nombre = $data['nombre'] ?? '';
if (!is_string($nombre) || trim($nombre) === '' || mb_strlen(trim($nombre)) > 60) {
    scheduleError('Escribe un nombre de máximo 60 caracteres.', 'INVALID_NAME');
}
$nombre = trim($nombre);
$entrada = scheduleTime($data['hora_entrada'] ?? null);
$salida = scheduleTime($data['hora_salida'] ?? null);
if ($entrada === $salida) {
    scheduleError('La hora de entrada y salida deben ser diferentes.', 'INVALID_HOURS');
}
$tolerancia = scheduleInt($data['tolerancia'] ?? null, 'tolerancia', 0, 255);
$activo = scheduleInt($data['activo'] ?? null, 'activo', 0, 1);

$pdo = null;
try {
    $pdo = getConnection();
    $pdo->beginTransaction();
    $params = [
        ':nombre' => $nombre, ':entrada' => $entrada, ':salida' => $salida,
        ':tolerancia' => $tolerancia, ':activo' => $activo
    ];

    if ($id === null) {
        $stmt = $pdo->prepare("
            INSERT INTO Turnos (Nombre, Hora_Entrada, Hora_Salida,
                Minutos_Tolerancia_Default, Activo)
            VALUES (:nombre, :entrada, :salida, :tolerancia, :activo)
        ");
        $stmt->execute($params);
        $id = (int) $pdo->lastInsertId();
        $message = 'Turno registrado correctamente.';
        $status = 201;
    } else {
        $stmt = $pdo->prepare("SELECT Id_Turno FROM Turnos WHERE Id_Turno = :id FOR UPDATE");
        $stmt->execute([':id' => $id]);
        if ($stmt->fetchColumn() === false) {
            scheduleError('El turno no existe.', 'SHIFT_NOT_FOUND', 404, $pdo);
        }

        // Conserva el horario histórico: si se ha asignado, no cambies sus horas/tolerancia.
        $stmt = $pdo->prepare("
            SELECT 1 FROM Asignacion_Turnos WHERE Id_Turno = :id LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        if ($stmt->fetchColumn() !== false) {
            $stmt = $pdo->prepare("
                SELECT Hora_Entrada, Hora_Salida, Minutos_Tolerancia_Default
                FROM Turnos WHERE Id_Turno = :id
            ");
            $stmt->execute([':id' => $id]);
            $old = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($old['Hora_Entrada'] !== $entrada || $old['Hora_Salida'] !== $salida
                || (int)$old['Minutos_Tolerancia_Default'] !== $tolerancia) {
                scheduleError('El turno ya tiene historial. Crea uno nuevo para cambiar horas o tolerancia.', 'SHIFT_IN_USE', 409, $pdo);
            }
        }

        $params[':id'] = $id;
        $stmt = $pdo->prepare("
            UPDATE Turnos SET Nombre = :nombre, Hora_Entrada = :entrada,
                Hora_Salida = :salida, Minutos_Tolerancia_Default = :tolerancia,
                Activo = :activo WHERE Id_Turno = :id
        ");
        $stmt->execute($params);
        $message = 'Turno actualizado correctamente.';
        $status = 200;
    }
    $pdo->commit();
    answerBackend('success', $message, '', ['id_turno' => $id], $status);
} catch (PDOException $error) {
    if ((int)($error->errorInfo[1] ?? 0) === 1062) {
        scheduleError('Ya existe un turno con ese nombre.', 'DUPLICATE_SHIFT', 409, $pdo);
    }
    error_log($error->getMessage());
    scheduleError('No se pudo guardar el turno.', 'SAVE_SHIFT_ERROR', 500, $pdo);
} catch (Throwable $error) {
    error_log($error->getMessage());
    scheduleError('No se pudo guardar el turno.', 'SAVE_SHIFT_ERROR', 500, $pdo);
}
