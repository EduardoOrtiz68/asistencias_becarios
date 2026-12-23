<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/dashboard_logic.php';

$pdo = null;
try {
    $pdo = getConnection();
    $now = new DateTimeImmutable('now');
    $today = $now->format('Y-m-d');
    $sqlNow = $now->format('Y-m-d H:i:s');
    $zone = $now->getTimezone();
    $pdo->beginTransaction();

    $employees = $pdo->query("
        SELECT E.Id_Empleado AS id_empleado, E.Clave AS clave,
               E.Nombre_Empleado AS nombre, E.Activo AS activo,
               E.Horas_Requeridas AS horas_requeridas,
               E.Expediente_Entregado AS expediente,
               E.Seguro_Medico_Entregado AS seguro,
               E.Carta_Escolar_Entregada AS carta,
               E.Observaciones AS observaciones,
               E.Institucion AS institucion, E.Escolaridad AS escolaridad,
               E.Id_Area AS id_area, A.Nombre AS area,
               E.Id_Sucursal AS id_sucursal, S.Nombre AS sucursal
        FROM Empleados E
        LEFT JOIN Areas A ON A.Id_Area = E.Id_Area
        LEFT JOIN Sucursales S ON S.Id_Sucursal = E.Id_Sucursal
        ORDER BY E.Nombre_Empleado, E.Id_Empleado
    ")->fetchAll(PDO::FETCH_ASSOC);

    // La meta pertenece al empleado, no al turno. Acumular todo su historial
    // cerrado y evitar duplicados por intervalos superpuestos.
    $stmt = $pdo->prepare("
        SELECT Id_Empleado, Fecha_Llegada, Fecha_Salida
        FROM Llegadas
        WHERE Fecha_Salida IS NOT NULL
          AND Fecha_Salida >= Fecha_Llegada
          AND Fecha_Salida <= :ahora
        ORDER BY Id_Empleado, Fecha_Llegada, Fecha_Salida
    ");
    $stmt->execute(['ahora' => $sqlNow]);
    $totals = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $id = (int)$row['Id_Empleado'];
        if (!isset($totals[$id])) $totals[$id] = [];
        $start = (new DateTimeImmutable($row['Fecha_Llegada'], $zone))->getTimestamp();
        $end = (new DateTimeImmutable($row['Fecha_Salida'], $zone))->getTimestamp();
        dashboardAddInterval($totals[$id], $start, $end);
    }
    $stmt->closeCursor();

    $stmt = $pdo->prepare("
        SELECT Id_Empleado, COUNT(*) AS pendientes
        FROM Llegadas
        WHERE Fecha_Salida IS NULL AND Fecha_Llegada <= :ahora
        GROUP BY Id_Empleado
    ");
    $stmt->execute(['ahora' => $sqlNow]);
    $open = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $open[(int)$row['Id_Empleado']] = (int)$row['pendientes'];
    }
    $stmt->closeCursor();

    // Los datos de ingreso y fin son aproximaciones basadas en asignaciones,
    // no fechas contractuales. No se inventa el ingreso usando Creado_En.
    $stmt = $pdo->prepare("
        SELECT T.*, A.Id_Empleado AS empleado_id, A.Id_Asignacion AS asignacion_id,
               A.Fecha_Inicio AS fecha_inicio, A.Fecha_Fin AS fecha_fin
        FROM Asignacion_Turnos A
        INNER JOIN Turnos T ON T.Id_Turno = A.Id_Turno
        ORDER BY A.Id_Empleado, A.Fecha_Inicio, A.Id_Asignacion
    ");
    $stmt->execute();
    $periods = [];
    $schedules = [];
    $currentCount = [];
    $priority = ['vigente' => 3, 'proximo' => 2, 'finalizado' => 1];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $id = (int)$row['empleado_id'];
        // Orden ascendente: conservar inicio más antiguo y fin de la última asignación.
        if (!isset($periods[$id])) $periods[$id] = ['ingreso' => $row['fecha_inicio'], 'termina' => null];
        $periods[$id]['termina'] = $row['fecha_fin'];

        $state = dashboardAssignmentState($row, $today);
        if ($state === 'vigente') $currentCount[$id] = ($currentCount[$id] ?? 0) + 1;
        $previous = $schedules[$id] ?? null;
        // Si hay varios futuros, elegir el primero; si hay varios pasados o
        // vigentes, elegir el más reciente. Marcar los solapamientos vigentes.
        if ($previous === null || $priority[$state] > $priority[$previous['estado']]
            || ($state === $previous['estado'] && $state !== 'proximo')) {
            $schedules[$id] = [
                'id_turno' => (int)$row['Id_Turno'], 'nombre' => $row['Nombre'],
                'estado' => $state, 'activo' => (int)$row['Activo'],
                'fecha_inicio' => $row['fecha_inicio'], 'fecha_fin' => $row['fecha_fin'],
                'dias' => dashboardWeeklyHours($row)
            ];
        }
    }
    $stmt->closeCursor();
    foreach ($employees as &$employee) {
        $id = (int)$employee['id_empleado'];
        $employee = array_merge($employee, dashboardProgress($employee['horas_requeridas'], $totals[$id]['seconds'] ?? 0));
        $employee['fecha_ingreso'] = $periods[$id]['ingreso'] ?? null;
        $employee['fecha_termina'] = $periods[$id]['termina'] ?? null;
        $employee['tiene_asignacion'] = isset($periods[$id]);
        $employee['horario'] = $schedules[$id] ?? null;
        $employee['horarios_solapados'] = ($currentCount[$id] ?? 0) > 1;
        $employee['entradas_abiertas'] = $open[$id] ?? 0;
        foreach (['activo', 'expediente', 'seguro', 'carta'] as $field) {
            $employee[$field] = (int)$employee[$field];
        }
    }
    unset($employee);
    $pdo->commit();
    answerBackend('success', 'Dashboard actualizado.', '', [
        'employees' => $employees, 'hoy' => $today, 'actualizado' => $sqlNow
    ], 200);
    exit;
} catch (Throwable $error) {
    if ($pdo !== null && $pdo->inTransaction()) $pdo->rollBack();
    error_log('[dashboard/get_dashboard] ' . $error->getMessage());
    answerBackend('error', 'No se pudieron cargar los datos del Dashboard.', 'GET_DASHBOARD_ERROR', [], 500);
    exit;
}
