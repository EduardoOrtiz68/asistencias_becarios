<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

requireMethod('GET');

try {

    $pdo = getConnection();


    // OBTENER EMPLEADOS

    $sql = "
        SELECT
            E.Id_Empleado AS id_empleado,
            E.Clave AS clave,
            E.Nombre_Empleado AS nombre,
            E.Activo AS activo,
            E.Id_Area AS id_area,
            A.Nombre AS departamento
        FROM dbo.Empleados E
        INNER JOIN dbo.Areas A
            ON A.Id_Area = E.Id_Area
        ORDER BY
            E.Activo DESC,
            E.Nombre_Empleado ASC,
            E.Id_Empleado ASC
    ";

    $stmt = $pdo->query($sql);

    $empleados = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt->closeCursor();


    // NORMALIZAR TIPOS DE DATOS

    foreach ($empleados as &$empleado) {

        $empleado['id_empleado'] = (int)$empleado['id_empleado'];

        $empleado['activo'] = (int)$empleado['activo'];

        $empleado['id_area'] = (int)$empleado['id_area'];

    }

    unset($empleado);


    // OBTENER DEPARTAMENTOS

    $stmt = $pdo->query("
        SELECT
            Id_Area AS id_area,
            Nombre AS nombre
        FROM dbo.Areas
        ORDER BY Nombre ASC
    ");

    $departamentos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    foreach ($departamentos as &$departamento) {

        $departamento['id_area'] = (int)$departamento['id_area'];

    }

    unset($departamento);


    // RESPONDER AL FRONTEND

    answerBackend(
        'success',
        'Empleados obtenidos.',
        '',
        [
            'empleados' => $empleados,
            'departamentos' => $departamentos
        ],
        200
    );

} catch (Throwable $error) {

    error_log(
        '[revision/get_employees] ' .
        $error->getMessage()
    );

    reviewError(
        'No se pudieron obtener los empleados.',
        'GET_EMPLOYEES_ERROR',
        500
    );

}