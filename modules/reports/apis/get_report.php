<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/report_logic.php';

$now = new DateTimeImmutable('now');

$pdo = null;


// VALIDAR FILTROS DEL REPORTE

try {

    [$start, $mid, $end] = reportMonth(
        $_GET['mes'] ?? null,
        $now
    );

    $scope = $_GET['alcance'] ?? 'global';

    if (!in_array($scope, ['global', 'empleado'], true)) {

        throw new InvalidArgumentException(
            'Alcance inválido.'
        );

    }

    $employee = $scope === 'empleado'
        ? reportId($_GET['id_empleado'] ?? null)
        : null;

    $branch = $scope === 'global' &&
        ($_GET['id_sucursal'] ?? '') !== ''
            ? reportId($_GET['id_sucursal'])
            : null;

    $includeSignatureRaw = $_GET['firmas'] ?? '0';

    $showEmptyRaw = $_GET['sin_registro'] ?? '1';

    if (
        !in_array($includeSignatureRaw, ['0', '1'], true) ||
        !in_array($showEmptyRaw, ['0', '1'], true)
    ) {

        throw new InvalidArgumentException(
            'Filtro inválido.'
        );

    }

    $includeSignature = $includeSignatureRaw === '1';

    $showEmpty = $showEmptyRaw === '1';

} catch (InvalidArgumentException $error) {

    answerBackend(
        'error',
        $error->getMessage(),
        'INVALID_REPORT_FILTER',
        [],
        422
    );

    exit;

}


// GENERAR REPORTE

try {

    $pdo = getConnection();

    $pdo->beginTransaction();


    // CONSTRUIR FILTROS

    $where = 'WHERE 1=1';

    $params = [];

    if ($employee !== null) {

        $where .= ' AND E.Id_Empleado = :employee';

        $params['employee'] = $employee;

    }

    if ($branch !== null) {

        $where .= ' AND E.Id_Sucursal = :branch';

        $params['branch'] = $branch;

    }


    // INCLUIR FIRMA SI SE SOLICITA

    $signatureColumn = $includeSignature
        ? ', E.Firma_JSON AS firma'
        : '';


    // OBTENER EMPLEADOS

    $stmt = $pdo->prepare("
        SELECT
            E.Id_Empleado AS id_empleado,
            E.Clave AS clave,
            E.Nombre_Empleado AS nombre,
            E.Activo AS activo,
            A.Nombre AS departamento,
            S.Nombre AS sucursal
            $signatureColumn

        FROM dbo.Empleados E

        LEFT JOIN dbo.Areas A
            ON A.Id_Area = E.Id_Area

        LEFT JOIN dbo.Sucursales S
            ON S.Id_Sucursal = E.Id_Sucursal

        $where

        ORDER BY
            E.Nombre_Empleado,
            E.Id_Empleado
    ");

    $stmt->execute($params);

    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt->closeCursor();


    // VERIFICAR EXISTENCIA DEL EMPLEADO

    if ($employee !== null && !$employees) {

        $pdo->rollBack();

        answerBackend(
            'error',
            'Empleado no encontrado.',
            'EMPLOYEE_NOT_FOUND',
            [],
            404
        );

        exit;

    }


    // Seleccionar registros intersectando el mes,
    // incluidos los turnos nocturnos que empezaron
    // el mes anterior. Nunca incluir futuras entradas.

    $cutoff = min($end, $now);


    // OBTENER REGISTROS DE ASISTENCIA

    $stmt = $pdo->prepare("
        SELECT
            L.Id_Llegada,
            L.Id_Empleado,
            L.Fecha_Llegada,
            L.Fecha_Salida,
            L.Llegada_A_Tiempo

        FROM dbo.Llegadas L

        INNER JOIN dbo.Empleados E
            ON E.Id_Empleado = L.Id_Empleado

        $where

        AND L.Fecha_Llegada < :fin_mes

        AND L.Fecha_Llegada <= :ahora

        AND (
            L.Fecha_Llegada >= :inicio
            OR L.Fecha_Salida > :inicio_cruce
        )

        ORDER BY
            L.Id_Empleado,
            L.Fecha_Llegada,
            L.Id_Llegada
    ");

    $stmt->execute(
        $params + [
            'fin_mes' => $end->format('Y-m-d H:i:s'),

            'ahora' => $now->format('Y-m-d H:i:s'),

            'inicio' => $start->format('Y-m-d H:i:s'),

            'inicio_cruce' => $start->format('Y-m-d H:i:s')
        ]
    );


    // AGRUPAR REGISTROS POR EMPLEADO

    $records = [];

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

        $records[(int)$row['Id_Empleado']][] = $row;

    }

    $stmt->closeCursor();


    // PREPARAR RESULTADOS Y TOTALES

    $result = [];

    $global = [
        'primera_quincena' => 0,
        'segunda_quincena' => 0,
        'mes' => 0,
        'dias_con_registro' => 0,
        'dias_con_horas' => 0,
        'entradas_sin_salida' => 0,
        'registros_invalidos' => 0
    ];


    // GENERAR REPORTE POR EMPLEADO

    foreach ($employees as $e) {

        $built = reportBuildDays(
            $records[(int)$e['id_empleado']] ?? [],
            $start,
            $mid,
            $end,
            $now,
            $showEmpty
        );

        $signature = $includeSignature
            ? reportSignature($e['firma'] ?? null)
            : null;

        unset($e['firma']);

        $e['firma'] = $signature;


        // ACUMULAR TOTALES GLOBALES

        foreach ($global as $key => $_) {

            $global[$key] += $built['totales'][$key];

        }

        $result[] = $e + $built;

    }


    // CONFIRMAR TRANSACCIÓN

    $pdo->commit();


    // RESPONDER AL FRONTEND

    answerBackend(
        'success',
        'Reporte generado.',
        '',
        [
            'mes' => $start->format('Y-m'),

            'desde' => $start->format('Y-m-d'),

            'hasta' => $end
                ->modify('-1 day')
                ->format('Y-m-d'),

            'corte' => $cutoff->format('Y-m-d H:i:s'),

            'generado' => $now->format('Y-m-d H:i:s'),

            'zona_horaria' => $now->getTimezone()->getName(),

            'alcance' => $scope,

            'firmas' => $includeSignature,

            'empleados' => $result,

            'totales' => $global
        ],
        200
    );

    exit;

} catch (Throwable $error) {

    if ($pdo !== null && $pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log(
        '[reports/report] ' .
        $error->getMessage()
    );

    answerBackend(
        'error',
        'No se pudo generar el reporte.',
        'REPORT_ERROR',
        [],
        500
    );

    exit;

}