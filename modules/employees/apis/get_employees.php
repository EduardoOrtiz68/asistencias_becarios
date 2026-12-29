<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

requireMethod('GET');

try {

    $pdo = getConnection();

    $stmt = $pdo->query("
        SELECT
            E.Id_Empleado AS id_empleado,
            E.Clave AS clave,
            E.Nombre_Empleado AS nombre,
            E.Id_Area AS id_area,
            A.Nombre AS area,
            E.Email AS email,
            E.Fecha_Ingreso AS fecha_ingreso,
            E.Fecha_Termino AS fecha_termina,
            E.Id_Sucursal AS id_sucursal,
            S.Nombre AS sucursal,
            E.Horas_Requeridas AS horas_requeridas,
            E.Expediente_Entregado AS expediente_entregado,
            E.Seguro_Medico_Entregado AS seguro_medico_entregado,
            E.Carta_Escolar_Entregada AS carta_escolar_entregada,
            E.Institucion AS institucion,
            E.Escolaridad AS escolaridad,
            E.Observaciones AS observaciones,
            E.Activo AS activo,

            COALESCE(F.expediente, 0) AS archivos_expediente,
            COALESCE(F.seguro, 0) AS archivos_seguro,
            COALESCE(F.carta, 0) AS archivos_carta

        FROM dbo.Empleados E

        INNER JOIN dbo.Areas A
            ON A.Id_Area = E.Id_Area

        LEFT JOIN dbo.Sucursales S
            ON S.Id_Sucursal = E.Id_Sucursal

        LEFT JOIN (

            SELECT
                Id_Empleado,

                SUM(
                    CASE
                        WHEN Tipo = 'EXPEDIENTE' THEN 1
                        ELSE 0
                    END
                ) AS expediente,

                SUM(
                    CASE
                        WHEN Tipo = 'SEGURO_MEDICO' THEN 1
                        ELSE 0
                    END
                ) AS seguro,

                SUM(
                    CASE
                        WHEN Tipo = 'CARTA_ESCOLAR' THEN 1
                        ELSE 0
                    END
                ) AS carta

            FROM dbo.archivos_empleados

            GROUP BY Id_Empleado

        ) F ON F.Id_Empleado = E.Id_Empleado

        ORDER BY
            E.Activo DESC,
            E.Nombre_Empleado ASC,
            E.Id_Empleado ASC
    ");


    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt->closeCursor();


    answerBackend(
        'success',
        'Empleados obtenidos correctamente.',
        '',
        [
            'employees' => $employees
        ],
        200
    );

} catch (Throwable $error) {

    error_log(
        '[employees/get_employees] ' .
        $error->getMessage()
    );

    answerBackend(
        'error',
        'No se pudieron obtener los empleados.',
        'GET_EMPLOYEES_ERROR',
        [],
        500
    );

}