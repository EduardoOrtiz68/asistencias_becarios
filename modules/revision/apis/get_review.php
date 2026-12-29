<?php
declare(strict_types=1);

/*
 * SIGI - REVISIÓN DE ASISTENCIAS
 *
 * SQL Server 2022 Express
 * Base de datos: control_asistencias
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/review_logic.php';
require_once __DIR__ . '/weekly_hours.php';

requireMethod('GET');

// ==========================================
// NORMALIZAR FECHAS SQL SERVER
// ==========================================

function reviewSqlDate($value): ?string
{
    if ($value === null) {
        return null;
    }

    if ($value instanceof DateTimeInterface) {
        return $value->format('Y-m-d');
    }

    return substr((string) $value, 0, 10);
}

function reviewSqlDateTime($value): ?string
{
    if ($value === null) {
        return null;
    }

    if ($value instanceof DateTimeInterface) {
        return $value->format('Y-m-d H:i:s');
    }

    return str_replace(
        'T',
        ' ',
        substr((string) $value, 0, 19)
    );
}

function reviewSqlTime($value): ?string
{
    if ($value === null) {
        return null;
    }

    if ($value instanceof DateTimeInterface) {
        return $value->format('H:i:s');
    }

    return substr((string) $value, 0, 8);
}

// ==========================================
// NORMALIZAR TURNO
// ==========================================

function reviewNormalizeShift(array $shift): array
{
    foreach ($shift as $key => $value) {

        if (
            preg_match(
                '/^(Hora_|(?:Lun|Mar|Mie|Jue|Vie|Sab|Dom)_)(Entrada|Salida)$/',
                $key
            )
        ) {
            $shift[$key] = reviewSqlTime($value);
        }
    }

    foreach (
        ['fecha_inicio', 'fecha_fin'] as $column
    ) {
        if (array_key_exists($column, $shift)) {
            $shift[$column] = reviewSqlDate(
                $shift[$column]
            );
        }
    }

    return $shift;
}

// ==========================================
// VALIDAR PARÁMETROS
// ==========================================

$id = reviewInt(
    $_GET['id_empleado'] ?? null,
    'id_empleado'
);

$page = reviewInt(
    $_GET['pagina'] ?? '1',
    'pagina',
    1000000
);

$size = 25;

// ==========================================
// CONFIGURACIÓN DE FECHAS
// ==========================================

$zone = new DateTimeZone(
    date_default_timezone_get()
);

$now = new DateTimeImmutable(
    'now',
    $zone
);

$today = $now->setTime(0, 0, 0);

// ==========================================
// SEMANA ACTUAL
// ==========================================

$weekStart = $today->modify(
    'monday this week'
);

$weekEnd = $weekStart->modify(
    '+7 days'
);

// ==========================================
// MES ACTUAL
// ==========================================

$monthStart = $today->modify(
    'first day of this month'
);

$monthEnd = $monthStart->modify(
    '+1 month'
);

// ==========================================
// QUINCENA ACTUAL
// ==========================================

$midMonth = $monthStart->modify(
    '+15 days'
);

$fortnightStart = $today < $midMonth
    ? $monthStart
    : $midMonth;

$fortnightEnd = $today < $midMonth
    ? $midMonth
    : $monthEnd;

// ==========================================
// FILTROS DE HISTORIAL
// ==========================================

$from = reviewDate(
    $_GET['desde'] ?? $monthStart->format('Y-m-d'),
    'desde',
    $zone
);

$to = reviewDate(
    $_GET['hasta'] ?? $today->format('Y-m-d'),
    'hasta',
    $zone
);

// ==========================================
// VALIDAR RANGO
// ==========================================

if ($to < $from) {

    reviewError(
        'La fecha final no puede ser anterior a la inicial.',
        'INVALID_RANGE'
    );
}

if ($from->diff($to)->days > 366) {

    reviewError(
        'Selecciona como máximo 367 días por consulta de historial.',
        'RANGE_TOO_LARGE'
    );
}

$toExclusive = $to->modify('+1 day');

// ==========================================
// FORMATO SQL SERVER DATETIME2
// ==========================================

$sqlDate = static function (
    DateTimeImmutable $date
): string {

    return $date->format(
        'Y-m-d H:i:s'
    );
};

// ==========================================
// INICIAR CONSULTAS
// ==========================================

$pdo = null;

try {

    $pdo = getConnection();

    $pdo->beginTransaction();

    // ======================================
    // 1. DATOS DEL EMPLEADO
    // ======================================

    $stmt = $pdo->prepare(
        'SELECT
            E.Id_Empleado AS id_empleado,
            E.Clave AS clave,
            E.Nombre_Empleado AS nombre,
            E.Activo AS activo,
            A.Nombre AS departamento

         FROM dbo.Empleados E

         INNER JOIN dbo.Areas A
            ON A.Id_Area = E.Id_Area

         WHERE E.Id_Empleado = :id'
    );

    $stmt->execute([
        'id' => $id
    ]);

    $employee = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    if (!$employee) {

        $pdo->rollBack();

        reviewError(
            'El empleado no existe.',
            'EMPLOYEE_NOT_FOUND',
            404
        );
    }

    $employee['id_empleado'] = (int) (
        $employee['id_empleado']
    );

    $employee['activo'] = (int) (
        $employee['activo']
    );

    // ======================================
    // 2. TURNOS VIGENTES
    // ======================================

    $stmt = $pdo->prepare(
        'SELECT TOP (2)
            T.*,
            T.Id_Turno AS id_turno,
            T.Nombre AS nombre,
            T.Hora_Entrada AS hora_entrada,
            T.Hora_Salida AS hora_salida,
            T.Tolerancia_Min_Default AS tolerancia,
            AT.Fecha_Inicio AS fecha_inicio,
            AT.Fecha_Fin AS fecha_fin

         FROM dbo.Asignacion_Turnos AT

         INNER JOIN dbo.Turnos T
            ON T.Id_Turno = AT.Id_Turno

         WHERE AT.Id_Empleado = :id

           AND AT.Fecha_Inicio <= :inicio

           AND (
               AT.Fecha_Fin IS NULL
               OR AT.Fecha_Fin >= :fin
           )

         ORDER BY
            AT.Fecha_Inicio DESC,
            AT.Id_Asignacion DESC'
    );

    $stmt->execute([
        'id' => $id,
        'inicio' => $today->format('Y-m-d'),
        'fin' => $today->format('Y-m-d')
    ]);

    $shifts = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    foreach ($shifts as &$shift) {

        $shift = reviewNormalizeShift($shift);

        $hours = hoursForDate(
            $shift,
            $today
        );

        $shift['hora_entrada'] = $hours['entrada'];
        $shift['hora_salida'] = $hours['salida'];

        $shift['descanso'] = (
            $hours['entrada'] === null
        );

        $shift = array_intersect_key(
            $shift,
            array_flip([
                'id_turno',
                'nombre',
                'hora_entrada',
                'hora_salida',
                'tolerancia',
                'fecha_inicio',
                'fecha_fin',
                'descanso'
            ])
        );
    }

    unset($shift);

    // ======================================
    // 3. REGISTROS CERRADOS
    // ======================================

    $earliest = $weekStart < $monthStart
        ? $weekStart
        : $monthStart;

    $stmt = $pdo->prepare(
        'SELECT
            Fecha_Llegada,
            Fecha_Salida

         FROM dbo.Llegadas

         WHERE Id_Empleado = :id

           AND Fecha_Llegada < :ahora

           AND Fecha_Salida > :desde

           AND Fecha_Salida >= Fecha_Llegada

           AND Fecha_Salida <= :cierre_maximo

         ORDER BY Fecha_Llegada ASC'
    );

    $stmt->execute([
        'id' => $id,
        'ahora' => $sqlDate($now),
        'desde' => $sqlDate($earliest),
        'cierre_maximo' => $sqlDate($now)
    ]);

    $intervals = [];

    while (
        $record = $stmt->fetch(PDO::FETCH_ASSOC)
    ) {

        $arrival = new DateTimeImmutable(
            reviewSqlDateTime(
                $record['Fecha_Llegada']
            ),
            $zone
        );

        $departure = new DateTimeImmutable(
            reviewSqlDateTime(
                $record['Fecha_Salida']
            ),
            $zone
        );

        $intervals[] = [
            $arrival->getTimestamp(),
            $departure->getTimestamp()
        ];
    }

    $stmt->closeCursor();

    // ======================================
    // 4. RESUMEN DE HORAS
    // ======================================

    $periods = [

        'semana' => reviewPeriod(
            $weekStart,
            $weekEnd,
            $now,
            $intervals
        ),

        'quincena' => reviewPeriod(
            $fortnightStart,
            $fortnightEnd,
            $now,
            $intervals
        ),

        'mes' => reviewPeriod(
            $monthStart,
            $monthEnd,
            $now,
            $intervals
        )
    ];

    // ======================================
    // 5. ASISTENCIAS DE LA SEMANA
    // ======================================

    $stmt = $pdo->prepare(
        'SELECT
            Id_Llegada,
            Fecha_Llegada,
            Fecha_Salida,
            Llegada_A_Tiempo

         FROM dbo.Llegadas

         WHERE Id_Empleado = :id

           AND Fecha_Llegada >= :inicio

           AND Fecha_Llegada < :fin

           AND Fecha_Llegada <= :ahora

         ORDER BY
            Fecha_Llegada ASC,
            Id_Llegada ASC'
    );

    $stmt->execute([
        'id' => $id,
        'inicio' => $sqlDate($weekStart),
        'fin' => $sqlDate($weekEnd),
        'ahora' => $sqlDate($now)
    ]);

    $daysByDate = [];

    while (
        $r = $stmt->fetch(PDO::FETCH_ASSOC)
    ) {

        $entrada = reviewSqlDateTime(
            $r['Fecha_Llegada']
        );

        $salida = reviewSqlDateTime(
            $r['Fecha_Salida']
        );

        $date = substr(
            $entrada,
            0,
            10
        );

        // Primera entrada del día
        if (!isset($daysByDate[$date])) {

            $daysByDate[$date] = [

                'estado' => reviewPunctuality(
                    $r['Llegada_A_Tiempo']
                ),

                'entrada' => $entrada,

                'salida' => null,

                'pendientes' => 0
            ];
        }

        if ($salida === null) {

            $daysByDate[$date]['pendientes']++;

        } elseif (
            $daysByDate[$date]['salida'] === null ||
            $salida > $daysByDate[$date]['salida']
        ) {

            $daysByDate[$date]['salida'] = $salida;
        }
    }

    $stmt->closeCursor();

    // ======================================
    // 6. TURNOS QUE CRUZAN LA SEMANA
    // ======================================

    $stmt = $pdo->prepare(
        'SELECT
            T.*,
            A.Fecha_Inicio AS fecha_inicio,
            A.Fecha_Fin AS fecha_fin

         FROM dbo.Asignacion_Turnos A

         INNER JOIN dbo.Turnos T
            ON T.Id_Turno = A.Id_Turno

         WHERE A.Id_Empleado = :id

           AND A.Fecha_Inicio < :fin

           AND (
               A.Fecha_Fin IS NULL
               OR A.Fecha_Fin >= :inicio
           )'
    );

    $stmt->execute([
        'id' => $id,
        'inicio' => $weekStart->format('Y-m-d'),
        'fin' => $weekEnd->format('Y-m-d')
    ]);

    $weekShifts = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    foreach ($weekShifts as &$shift) {
        $shift = reviewNormalizeShift($shift);
    }

    unset($shift);

    // ======================================
    // 7. RESUMEN SEMANAL
    // ======================================

    $week = [];

    $counts = [
        'dias_registrados' => 0,
        'a_tiempo' => 0,
        'retardo' => 0,
        'sin_evaluar' => 0,
        'sin_registro' => 0
    ];

    for (
        $day = $weekStart;
        $day < $weekEnd;
        $day = $day->modify('+1 day')
    ) {

        $key = $day->format('Y-m-d');

        $info = $daysByDate[$key] ?? null;

        $state = $info !== null
            ? $info['estado']
            : (
                $day > $today
                    ? 'proximo'
                    : 'sin_registro'
            );

        // ==================================
        // DETECTAR DÍAS DE DESCANSO
        // ==================================

        if ($info === null) {

            $matches = array_values(
                array_filter(
                    $weekShifts,

                    static function ($shift) use ($key) {

                        return (
                            $shift['fecha_inicio'] <= $key &&
                            (
                                $shift['fecha_fin'] === null ||
                                $shift['fecha_fin'] >= $key
                            )
                        );
                    }
                )
            );

            if (
                count($matches) === 1 &&
                hoursForDate(
                    $matches[0],
                    $day
                )['entrada'] === null
            ) {

                $state = 'descanso';
            }
        }

        // ==================================
        // CONTABILIZAR ESTADOS
        // ==================================

        if ($info !== null) {

            $counts['dias_registrados']++;

            $counts[$state]++;

        } elseif ($state === 'sin_registro') {

            $counts['sin_registro']++;
        }

        // ==================================
        // CALCULAR SEGUNDOS DEL DÍA
        // ==================================

        $dayEnd = $day->modify('+1 day');

        $seconds = reviewPeriodSeconds(
            $intervals,
            $day->getTimestamp(),
            min(
                $dayEnd->getTimestamp(),
                $now->getTimestamp()
            )
        );

        $week[] = [
            'fecha' => $key,
            'estado' => $state,
            'entrada' => $info['entrada'] ?? null,
            'salida' => $info['salida'] ?? null,
            'pendientes' => $info['pendientes'] ?? 0,
            'segundos' => $seconds
        ];
    }

    // ======================================
    // 8. ENTRADAS SIN SALIDA
    // ======================================

    $stmt = $pdo->prepare(
        'SELECT COUNT(*)

         FROM dbo.Llegadas

         WHERE Id_Empleado = :id

           AND Fecha_Salida IS NULL

           AND Fecha_Llegada <= :ahora'
    );

    $stmt->execute([
        'id' => $id,
        'ahora' => $sqlDate($now)
    ]);

    $pending = (int) $stmt->fetchColumn();

    $stmt->closeCursor();

    // ======================================
    // 9. HISTORIAL PAGINADO
    // ======================================

    $where = '
        WHERE L.Id_Empleado = :id

          AND L.Fecha_Llegada >= :desde

          AND L.Fecha_Llegada < :hasta
    ';

    $params = [
        'id' => $id,
        'desde' => $sqlDate($from),
        'hasta' => $sqlDate($toExclusive)
    ];

    // ==================================
    // CONTAR REGISTROS
    // ==================================

    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM dbo.Llegadas L ' . $where
    );

    $stmt->execute($params);

    $total = (int) $stmt->fetchColumn();

    $stmt->closeCursor();

    // ==================================
    // CALCULAR PAGINACIÓN
    // ==================================

    $pages = max(
        1,
        (int) ceil($total / $size)
    );

    $page = min(
        $page,
        $pages
    );

    $offset = ($page - 1) * $size;

    // ======================================
    // 10. CONSULTAR HISTORIAL
    // ======================================

    /*
     * SQL Server utiliza:
     *
     * OFFSET ... ROWS
     * FETCH NEXT ... ROWS ONLY
     *
     * Se reemplaza LIMIT/OFFSET de MySQL.
     */

    $sqlHistory = '
        SELECT

            CONVERT(
                VARCHAR(20),
                L.Id_Llegada
            ) AS id_llegada,

            L.Fecha_Llegada AS entrada,

            L.Fecha_Salida AS salida,

            L.Llegada_A_Tiempo AS a_tiempo,

            L.Minutos_Tolerancia_Dados AS tolerancia,

            T.Nombre AS turno,

            P.Nombre AS punto,

            CASE
                WHEN EXISTS (
                    SELECT 1

                    FROM dbo.Auditoria_Asistencias AA

                    WHERE AA.Id_Llegada = L.Id_Llegada
                )
                THEN 1
                ELSE 0
            END AS ajustado

        FROM dbo.Llegadas L

        LEFT JOIN dbo.Turnos T
            ON T.Id_Turno = L.Id_Turno

        LEFT JOIN dbo.Puntos_Registro P
            ON P.Id_Punto = L.Id_Punto

        ' . $where . '

        ORDER BY
            L.Fecha_Llegada DESC,
            L.Id_Llegada DESC

        OFFSET :offset ROWS

        FETCH NEXT :limite ROWS ONLY
    ';

    $stmt = $pdo->prepare(
        $sqlHistory
    );

    $stmt->bindValue(
        ':id',
        $id,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':desde',
        $params['desde'],
        PDO::PARAM_STR
    );

    $stmt->bindValue(
        ':hasta',
        $params['hasta'],
        PDO::PARAM_STR
    );

    $stmt->bindValue(
        ':offset',
        $offset,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':limite',
        $size,
        PDO::PARAM_INT
    );

    $stmt->execute();

    $history = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    // ======================================
    // 11. PROCESAR HISTORIAL
    // ======================================

    foreach ($history as &$r) {

        // Normalizar fechas
        $r['entrada'] = reviewSqlDateTime(
            $r['entrada']
        );

        $r['salida'] = reviewSqlDateTime(
            $r['salida']
        );

        // Normalizar campos numéricos
        $r['ajustado'] = (int) $r['ajustado'];

        $r['tolerancia'] = (int) $r['tolerancia'];

        if ($r['a_tiempo'] !== null) {
            $r['a_tiempo'] = (int) $r['a_tiempo'];
        }

        // ==================================
        // CALCULAR ESTADO
        // ==================================

        $r['estado'] = reviewPunctuality(
            $r['a_tiempo']
        );

        $r['segundos'] = null;

        // ==================================
        // CALCULAR DURACIÓN
        // ==================================

        if ($r['salida'] !== null) {

            $a = new DateTimeImmutable(
                $r['entrada'],
                $zone
            );

            $b = new DateTimeImmutable(
                $r['salida'],
                $zone
            );

            if (
                $b >= $a &&
                $b <= $now
            ) {

                $r['segundos'] =
                    $b->getTimestamp() -
                    $a->getTimestamp();
            }
        }
    }

    unset($r);

    // ======================================
    // 12. CONFIRMAR TRANSACCIÓN
    // ======================================

    $pdo->commit();

    // ======================================
    // 13. RESPUESTA JSON
    // ======================================

    answerBackend(
        'success',
        'Revisión obtenida.',
        '',
        [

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

                'pagina' => $page,

                'paginas' => $pages,

                'total' => $total,

                'desde' => $from->format('Y-m-d'),

                'hasta' => $to->format('Y-m-d')
            ]
        ],
        200
    );

} catch (Throwable $error) {

    // ======================================
    // REVERTIR TRANSACCIÓN
    // ======================================

    if (
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();
    }

    // ======================================
    // REGISTRAR ERROR
    // ======================================

    error_log(
        '[revision/get_review] ' .
        $error->getMessage()
    );

    // ======================================
    // RESPUESTA DE ERROR
    // ======================================

    reviewError(
        'No se pudo cargar la revisión del empleado.',
        'GET_REVIEW_ERROR',
        500
    );
}