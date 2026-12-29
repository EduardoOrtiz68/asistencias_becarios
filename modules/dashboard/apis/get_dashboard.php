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
               E.Email AS email, E.Fecha_Ingreso AS fecha_ingreso,
               E.Fecha_Termino AS fecha_termina,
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

        $start = (
            new DateTimeImmutable($row['Fecha_Llegada'], $zone)
        )->getTimestamp();

        $end = (
            new DateTimeImmutable($row['Fecha_Salida'], $zone)
        )->getTimestamp();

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


    // Las fechas de ingreso/término vienen de Empleados.
    // Los turnos tienen su propia vigencia.

    $stmt = $pdo->prepare("
        SELECT T.*, A.Id_Empleado AS empleado_id,
               A.Id_Asignacion AS asignacion_id,
               A.Fecha_Inicio AS fecha_inicio,
               A.Fecha_Fin AS fecha_fin
        FROM Asignacion_Turnos A
        INNER JOIN Turnos T ON T.Id_Turno = A.Id_Turno
        ORDER BY A.Id_Empleado, A.Fecha_Inicio, A.Id_Asignacion
    ");

    $stmt->execute();

    $schedules = [];
    $currentCount = [];

    $priority = [
        'vigente' => 3,
        'proximo' => 2,
        'finalizado' => 1
    ];

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

        $id = (int)$row['empleado_id'];

        $state = dashboardAssignmentState($row, $today);

        if ($state === 'vigente') {

            $currentCount[$id] = ($currentCount[$id] ?? 0) + 1;

        }

        $previous = $schedules[$id] ?? null;

        // Si hay varios futuros, elegir el primero; si hay varios pasados o
        // vigentes, elegir el más reciente. Marcar los solapamientos vigentes.

        if (
            $previous === null ||
            $priority[$state] > $priority[$previous['estado']] ||
            ($state === $previous['estado'] && $state !== 'proximo')
        ) {

            $schedules[$id] = [
                'id_turno' => (int)$row['Id_Turno'],
                'nombre' => $row['Nombre'],
                'estado' => $state,
                'activo' => (int)$row['Activo'],
                'fecha_inicio' => $row['fecha_inicio'],
                'fecha_fin' => $row['fecha_fin'],
                'dias' => dashboardWeeklyHours($row)
            ];

        }

    }

    $stmt->closeCursor();


    // Solo metadatos: nunca consultar la firma ni exponer rutas privadas
    // al Dashboard.

    $canViewDocs = hasPermission('documentos.ver');

    $capabilities = [
        'ver' => $canViewDocs,
        'subir' => hasPermission('documentos.subir'),
        'descargar' => hasPermission('documentos.descargar'),
        'eliminar' => hasPermission('documentos.eliminar'),
        'estado' => hasPermission('documentos.estado'),
        'editar_empleado' => hasPermission('empleados.editar'),
        'ver_asistencias' => hasPermission('asistencias.ver')
    ];

    $files = [];
    $counts = [];

    $stmt = $pdo->query("
        SELECT
            Id_Archivo,
            Id_Empleado,
            Tipo,
            Nombre_Original
        FROM archivos_empleados
        ORDER BY Creado_En DESC, Id_Archivo DESC
    ");

    while ($file = $stmt->fetch(PDO::FETCH_ASSOC)) {

        $eid = (int)$file['Id_Empleado'];
        $kind = $file['Tipo'];

        $counts[$eid][$kind] = ($counts[$eid][$kind] ?? 0) + 1;

        if (!$canViewDocs) continue;

        $files[$eid][$kind][] = [
            'id_archivo' => (string)$file['Id_Archivo'],
            'nombre' => $file['Nombre_Original']
        ];

    }

    $stmt->closeCursor();


    foreach ($employees as &$employee) {

        $id = (int)$employee['id_empleado'];

        $employee = array_merge(
            $employee,
            dashboardProgress(
                $employee['horas_requeridas'],
                $totals[$id]['seconds'] ?? 0
            )
        );

        $employee['tiene_asignacion'] = isset($schedules[$id]);

        $employee['horario'] = $schedules[$id] ?? null;

        $employee['horarios_solapados'] = (
            $currentCount[$id] ?? 0
        ) > 1;

        $employee['entradas_abiertas'] = $open[$id] ?? 0;

        $employee['conteos_documentos'] = $counts[$id] ?? (object)[];

        $employee['archivos'] = [
            'EXPEDIENTE' => $files[$id]['EXPEDIENTE'] ?? [],
            'SEGURO_MEDICO' => $files[$id]['SEGURO_MEDICO'] ?? [],
            'CARTA_ESCOLAR' => $files[$id]['CARTA_ESCOLAR'] ?? []
        ];

        foreach (['activo', 'expediente', 'seguro', 'carta'] as $field) {

            $employee[$field] = (int)$employee[$field];

        }

    }

    unset($employee);


    // Catálogos completos, incluso áreas/sucursales
    // que todavía no tienen empleados.

    $areas = $pdo->query("
        SELECT
            Id_Area AS id_area,
            Nombre AS nombre
        FROM Areas
        ORDER BY Nombre
    ")->fetchAll(PDO::FETCH_ASSOC);


    $branches = $pdo->query("
        SELECT
            Id_Sucursal AS id_sucursal,
            Nombre AS nombre,
            Activo AS activo
        FROM Sucursales
        ORDER BY Nombre
    ")->fetchAll(PDO::FETCH_ASSOC);


    $pdo->commit();


    answerBackend(
        'success',
        'Dashboard actualizado.',
        '',
        [
            'permisos_documentos' => $capabilities,
            'employees' => $employees,
            'areas' => $areas,
            'branches' => $branches,
            'hoy' => $today,
            'actualizado' => $sqlNow
        ],
        200
    );

    exit;

} catch (Throwable $error) {

    if ($pdo !== null && $pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log(
        '[dashboard/get_dashboard] ' . $error->getMessage()
    );

    answerBackend(
        'error',
        'No se pudieron cargar los datos del Dashboard.',
        'GET_DASHBOARD_ERROR',
        [],
        500
    );

    exit;

}