<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/review_logic.php';
require_once __DIR__ . '/weekly_hours.php';
requireMethod('GET');

$id = reviewInt($_GET['id_empleado'] ?? null, 'id_empleado');
$page = reviewInt($_GET['pagina'] ?? '1', 'pagina', 1000000);
$size = 25;

// La zona horaria debe estar configurada igual que en check_record.php.
$zone = new DateTimeZone(date_default_timezone_get());
$now = new DateTimeImmutable('now', $zone);
$today = $now->setTime(0, 0, 0);
$weekStart = $today->modify('monday this week');
$weekEnd = $weekStart->modify('+7 days');
$monthStart = $today->modify('first day of this month');
$monthEnd = $monthStart->modify('+1 month');
$midMonth = $monthStart->modify('+15 days');
$fortnightStart = $today < $midMonth ? $monthStart : $midMonth;
$fortnightEnd = $today < $midMonth ? $midMonth : $monthEnd;

$from = reviewDate($_GET['desde'] ?? $monthStart->format('Y-m-d'), 'desde', $zone);
$to = reviewDate($_GET['hasta'] ?? $today->format('Y-m-d'), 'hasta', $zone);
if ($to < $from) {
    reviewError('La fecha final no puede ser anterior a la inicial.', 'INVALID_RANGE');
}
if ($from->diff($to)->days > 366) {
    reviewError('Selecciona como máximo 367 días por consulta de historial.', 'RANGE_TOO_LARGE');
}
$toExclusive = $to->modify('+1 day');
$sqlDate = static function (DateTimeImmutable $date): string {
    return $date->format('Y-m-d H:i:s');
};

$pdo = null;
try {
    $pdo = getConnection();
    $pdo->beginTransaction();

    // Datos del empleado.
    $stmt = $pdo->prepare("
        SELECT E.Id_Empleado AS id_empleado, E.Clave AS clave,
               E.Nombre_Empleado AS nombre, E.Activo AS activo,
               A.Nombre AS departamento
        FROM Empleados E
        INNER JOIN Areas A ON A.Id_Area = E.Id_Area
        WHERE E.Id_Empleado = :id
    ");
    $stmt->execute([':id' => $id]);
    $employee = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$employee) {
        $pdo->rollBack();
        reviewError('El empleado no existe.', 'EMPLOYEE_NOT_FOUND', 404);
    }

    // Turnos vigentes. Si hay más de uno, se devuelve un aviso de solapamiento.
    $stmt = $pdo->prepare("
        SELECT T.*, T.Id_Turno AS id_turno, T.Nombre AS nombre,
               T.Hora_Entrada AS hora_entrada, T.Hora_Salida AS hora_salida,
               T.Tolerancia_Min_Default AS tolerancia,
               AT.Fecha_Inicio AS fecha_inicio, AT.Fecha_Fin AS fecha_fin
        FROM Asignacion_Turnos AT
        INNER JOIN Turnos T ON T.Id_Turno = AT.Id_Turno
        WHERE AT.Id_Empleado = :id
        AND AT.Fecha_Inicio <= :inicio
        AND (AT.Fecha_Fin IS NULL OR AT.Fecha_Fin >= :fin)
        ORDER BY AT.Fecha_Inicio DESC, AT.Id_Asignacion DESC
        LIMIT 2
    ");
    $stmt->execute([':id' => $id, ':inicio' => $today->format('Y-m-d'), ':fin' => $today->format('Y-m-d')]);
    $shifts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($shifts as &$shift) {
        $hours = hoursForDate($shift, $today);
        $shift['hora_entrada'] = $hours['entrada'];
        $shift['hora_salida'] = $hours['salida'];
        $shift['descanso'] = $hours['entrada'] === null;
        $shift = array_intersect_key($shift, array_flip(['id_turno','nombre','hora_entrada','hora_salida','tolerancia','fecha_inicio','fecha_fin','descanso']));
    }
    unset($shift);

    // Registros cerrados que cruzan cualquier período actual.
    $earliest = $weekStart < $monthStart ? $weekStart : $monthStart;
    $stmt = $pdo->prepare("
        SELECT Fecha_Llegada, Fecha_Salida
        FROM Llegadas
        WHERE Id_Empleado = :id
        AND Fecha_Llegada < :ahora
        AND Fecha_Salida > :desde
        AND Fecha_Salida >= Fecha_Llegada
        AND Fecha_Salida <= :cierre_maximo
        ORDER BY Fecha_Llegada ASC
    ");
    $stmt->execute([
        ':id' => $id, ':ahora' => $sqlDate($now),
        ':desde' => $sqlDate($earliest), ':cierre_maximo' => $sqlDate($now)
    ]);
    $intervals = [];
    while ($record = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $arrival = new DateTimeImmutable($record['Fecha_Llegada'], $zone);
        $departure = new DateTimeImmutable($record['Fecha_Salida'], $zone);
        $intervals[] = [$arrival->getTimestamp(), $departure->getTimestamp()];
    }

    $periods = [
        'semana' => reviewPeriod($weekStart, $weekEnd, $now, $intervals),
        'quincena' => reviewPeriod($fortnightStart, $fortnightEnd, $now, $intervals),
        'mes' => reviewPeriod($monthStart, $monthEnd, $now, $intervals)
    ];

    // El primer registro de entrada por fecha define la puntualidad.
    $stmt = $pdo->prepare("
        SELECT Id_Llegada, Fecha_Llegada, Fecha_Salida, Llegada_A_Tiempo
        FROM Llegadas
        WHERE Id_Empleado = :id
        AND Fecha_Llegada >= :inicio
        AND Fecha_Llegada < :fin
        AND Fecha_Llegada <= :ahora
        ORDER BY Fecha_Llegada ASC, Id_Llegada ASC
    ");
    $stmt->execute([
        ':id' => $id, ':inicio' => $sqlDate($weekStart),
        ':fin' => $sqlDate($weekEnd), ':ahora' => $sqlDate($now)
    ]);
    $daysByDate = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $date = substr($r['Fecha_Llegada'], 0, 10);
        if (!isset($daysByDate[$date])) {
            $daysByDate[$date] = [
                'estado' => reviewPunctuality($r['Llegada_A_Tiempo']),
                'entrada' => $r['Fecha_Llegada'],
                'salida' => null,
                'pendientes' => 0
            ];
        }
        if ($r['Fecha_Salida'] === null) {
            $daysByDate[$date]['pendientes']++;
        } elseif ($daysByDate[$date]['salida'] === null || $r['Fecha_Salida'] > $daysByDate[$date]['salida']) {
            $daysByDate[$date]['salida'] = $r['Fecha_Salida'];
        }
    }

    // Consultar asignaciones que cruzan la semana para distinguir descansos.
    $stmt = $pdo->prepare("
        SELECT T.*, A.Fecha_Inicio AS fecha_inicio, A.Fecha_Fin AS fecha_fin
        FROM Asignacion_Turnos A INNER JOIN Turnos T ON T.Id_Turno = A.Id_Turno
        WHERE A.Id_Empleado = :id AND A.Fecha_Inicio < :fin
        AND (A.Fecha_Fin IS NULL OR A.Fecha_Fin >= :inicio)
    ");
    $stmt->execute([':id' => $id, ':inicio' => $weekStart->format('Y-m-d'), ':fin' => $weekEnd->format('Y-m-d')]);
    $weekShifts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $week = [];
    $counts = ['dias_registrados' => 0, 'a_tiempo' => 0, 'retardo' => 0, 'sin_evaluar' => 0, 'sin_registro' => 0];
    for ($day = $weekStart; $day < $weekEnd; $day = $day->modify('+1 day')) {
        $key = $day->format('Y-m-d');
        $info = $daysByDate[$key] ?? null;
        $state = $info !== null ? $info['estado'] : ($day > $today ? 'proximo' : 'sin_registro');
        if ($info === null) {
            $matches = array_values(array_filter($weekShifts, static function ($shift) use ($key) {
                return $shift['fecha_inicio'] <= $key &&
                    ($shift['fecha_fin'] === null || $shift['fecha_fin'] >= $key);
            }));
            if (count($matches) === 1 && hoursForDate($matches[0], $day)['entrada'] === null) {
                $state = 'descanso';
            }
        }
        if ($info !== null) {
            $counts['dias_registrados']++;
            $counts[$state]++;
        } elseif ($state === 'sin_registro') {
            $counts['sin_registro']++;
        }
        $dayEnd = $day->modify('+1 day');
        $week[] = [
            'fecha' => $key, 'estado' => $state,
            'entrada' => $info['entrada'] ?? null,
            'salida' => $info['salida'] ?? null,
            'pendientes' => $info['pendientes'] ?? 0,
            'segundos' => reviewPeriodSeconds($intervals, $day->getTimestamp(), min($dayEnd->getTimestamp(), $now->getTimestamp()))
        ];
    }

    // Entradas sin salida de todo el historial.
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM Llegadas
        WHERE Id_Empleado = :id AND Fecha_Salida IS NULL AND Fecha_Llegada <= :ahora
    ");
    $stmt->execute([':id' => $id, ':ahora' => $sqlDate($now)]);
    $pending = (int)$stmt->fetchColumn();

    // Historial por fecha de entrada, paginado.
    $where = "WHERE L.Id_Empleado = :id AND L.Fecha_Llegada >= :desde AND L.Fecha_Llegada < :hasta";
    $params = [':id' => $id, ':desde' => $sqlDate($from), ':hasta' => $sqlDate($toExclusive)];
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM Llegadas L " . $where);
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();
    $pages = max(1, (int)ceil($total / $size));
    $page = min($page, $pages);
    $offset = ($page - 1) * $size;

    $stmt = $pdo->prepare("
        SELECT CAST(L.Id_Llegada AS CHAR) AS id_llegada, L.Fecha_Llegada AS entrada,
               L.Fecha_Salida AS salida, L.Llegada_A_Tiempo AS a_tiempo,
               L.Minutos_Tolerancia_Dados AS tolerancia,
               T.Nombre AS turno, P.Nombre AS punto,
               EXISTS (
                   SELECT 1 FROM Auditoria_Asistencias AA
                   WHERE AA.Id_Llegada = L.Id_Llegada
               ) AS ajustado
        FROM Llegadas L
        LEFT JOIN Turnos T ON T.Id_Turno = L.Id_Turno
        LEFT JOIN Puntos_Registro P ON P.Id_Punto = L.Id_Punto
        " . $where . "
        ORDER BY L.Fecha_Llegada DESC, L.Id_Llegada DESC
        LIMIT :limite OFFSET :offset
    ");
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->bindValue(':desde', $params[':desde'], PDO::PARAM_STR);
    $stmt->bindValue(':hasta', $params[':hasta'], PDO::PARAM_STR);
    $stmt->bindValue(':limite', $size, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($history as &$r) {
        $r['estado'] = reviewPunctuality($r['a_tiempo']);
        $r['segundos'] = null;
        if ($r['salida'] !== null) {
            $a = new DateTimeImmutable($r['entrada'], $zone);
            $b = new DateTimeImmutable($r['salida'], $zone);
            if ($b >= $a && $b <= $now) {
                $r['segundos'] = $b->getTimestamp() - $a->getTimestamp();
            }
        }
    }
    unset($r);

    $pdo->commit();
    answerBackend('success', 'Revisión obtenida.', '', [
        'empleado' => $employee,
        'turno' => $shifts[0] ?? null,
        'turnos_solapados' => count($shifts) > 1,
        'hoy' => $today->format('Y-m-d'),
        'periodos' => $periods,
        'resumen' => $counts,
        'semana' => $week,
        'entradas_pendientes' => $pending,
        'historial' => $history,
        'paginacion' => [
            'pagina' => $page, 'paginas' => $pages, 'total' => $total,
            'desde' => $from->format('Y-m-d'), 'hasta' => $to->format('Y-m-d')
        ]
    ], 200);
} catch (Throwable $error) {
    if ($pdo !== null && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[revision/get_review] ' . $error->getMessage());
    reviewError('No se pudo cargar la revisión del empleado.', 'GET_REVIEW_ERROR', 500);
}
