<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

try {

    $pdo = getConnection();


    // OBTENER EMPLEADOS

    $stmt = $pdo->query("
        SELECT
            E.Id_Empleado AS id_empleado,
            E.Clave AS clave,
            E.Nombre_Empleado AS nombre,
            E.Activo AS activo,
            E.Id_Sucursal AS id_sucursal,
            S.Nombre AS sucursal
        FROM dbo.Empleados E
        LEFT JOIN dbo.Sucursales S
            ON S.Id_Sucursal = E.Id_Sucursal
        ORDER BY
            E.Nombre_Empleado,
            E.Id_Empleado
    ");

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt->closeCursor();


    // OBTENER SUCURSALES

    $stmt = $pdo->query("
        SELECT
            Id_Sucursal AS id_sucursal,
            Nombre AS nombre
        FROM dbo.Sucursales
        ORDER BY Nombre
    ");

    $branches = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt->closeCursor();


    // RESPONDER AL FRONTEND

    answerBackend(
        'success',
        'Empleados obtenidos.',
        '',
        [
            'empleados' => $rows,
            'sucursales' => $branches,
            'mes' => date('Y-m')
        ],
        200
    );

} catch (Throwable $error) {

    error_log(
        '[reports/catalog] ' .
        $error->getMessage()
    );

    answerBackend(
        'error',
        'No se pudo cargar el catálogo.',
        'REPORT_CATALOG_ERROR',
        [],
        500
    );

}