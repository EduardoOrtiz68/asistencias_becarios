<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/weekly_hours.php';
requireMethod('GET');

try {
    $pdo = getConnection();

    $turnos = $pdo->query("
        SELECT Turnos.*, Id_Turno AS id_turno, Nombre AS nombre,
               Hora_Entrada AS hora_entrada, Hora_Salida AS hora_salida,
               Tolerancia_Min_Default AS tolerancia, Activo AS activo
        FROM Turnos ORDER BY Nombre ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($turnos as &$turno) {
        $turno['dias'] = weeklyHours($turno);
        $turno = array_intersect_key($turno, array_flip(['id_turno', 'nombre', 'hora_entrada', 'hora_salida', 'tolerancia', 'activo', 'dias']));
    }
    unset($turno);

    $empleados = $pdo->query("
        SELECT Id_Empleado AS id_empleado, Clave AS clave,
               Nombre_Empleado AS nombre, Activo AS activo
        FROM Empleados ORDER BY Nombre_Empleado ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $asignaciones = $pdo->query("
        SELECT A.Id_Asignacion AS id_asignacion, A.Id_Empleado AS id_empleado,
               A.Id_Turno AS id_turno, E.Nombre_Empleado AS empleado,
               E.Clave AS clave, T.Nombre AS turno,
               T.Hora_Entrada AS hora_entrada, T.Hora_Salida AS hora_salida,
               A.Fecha_Inicio AS fecha_inicio, A.Fecha_Fin AS fecha_fin
        FROM Asignacion_Turnos A
        INNER JOIN Empleados E ON E.Id_Empleado = A.Id_Empleado
        INNER JOIN Turnos T ON T.Id_Turno = A.Id_Turno
        ORDER BY A.Fecha_Inicio DESC, A.Id_Asignacion DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    answerBackend('success', 'Horarios obtenidos.', '', [
        'turnos' => $turnos,
        'empleados' => $empleados,
        'asignaciones' => $asignaciones,
        'hoy' => (new DateTimeImmutable('now'))->format('Y-m-d')
    ], 200);
} catch (Throwable $error) {
    error_log($error->getMessage());
    scheduleError('No se pudieron cargar los horarios.', 'GET_SCHEDULES_ERROR', 500);
}
