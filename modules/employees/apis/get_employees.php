<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getConnection();

    $sql = "
        SELECT
            e.Id_Empleado AS id_empleado,
            e.Clave AS clave,
            e.Nombre_Empleado AS nombre,
            e.Email AS email,
            e.Activo AS activo,
            e.Id_Area AS id_area,
            a.Nombre AS area,
            e.Creado_En AS creado_en
        FROM Empleados e
        INNER JOIN Areas a
            ON e.Id_Area = a.Id_Area
        ORDER BY e.Nombre_Empleado ASC
    ";

    $stmt = $pdo->query($sql);

    answerBackend(
        'success',
        'Empleados obtenidos correctamente',
        '',
        [
            'employees' => $stmt->fetchAll()
        ]
    );

} catch (Throwable $error) {

    error_log($error->getMessage());

    answerBackend(
        'error',
        'No se pudieron obtener los empleados',
        'GET_EMPLOYEES_ERROR',
        [],
        500
    );
}