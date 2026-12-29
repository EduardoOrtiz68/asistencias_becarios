<?php
declare(strict_types=1);

/*
 * SIGI - CONSULTAR EMPLEADOS
 *
 * SQL Server 2022 Express
 * Base de datos: control_asistencias
 *
 * Obtiene empleados y departamentos
 * para el módulo de revisión.
 */

require_once __DIR__ . '/bootstrap.php';

// ==========================================
// VALIDAR MÉTODO HTTP
// ==========================================

requireMethod('GET');

// ==========================================
// CONSULTAR EMPLEADOS
// ==========================================

try {

    // ==================================
    // CONECTAR A SQL SERVER
    // ==================================

    $pdo = getConnection();

    // ==================================
    // PREPARAR CONSULTA
    // ==================================

    $sql = '
        SELECT
            E.Id_Empleado AS id_empleado,

            E.Clave AS clave,

            E.Nombre_Empleado AS nombre,

            E.Activo AS activo,

            A.Nombre AS departamento

        FROM dbo.Empleados AS E

        INNER JOIN dbo.Areas AS A
            ON A.Id_Area = E.Id_Area

        ORDER BY
            E.Activo DESC,
            E.Nombre_Empleado ASC,
            E.Id_Empleado ASC
    ';

    // ==================================
    // EJECUTAR CONSULTA
    // ==================================

    $stmt = $pdo->query($sql);

    // ==================================
    // OBTENER RESULTADOS
    // ==================================

    $empleados = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    // ==================================
    // NORMALIZAR TIPOS DE DATOS
    // ==================================

    foreach ($empleados as &$empleado) {

        // Identificador INT
        $empleado['id_empleado'] = (int) (
            $empleado['id_empleado']
        );

        // Estado BIT
        $empleado['activo'] = (int) (
            $empleado['activo']
        );
    }

    unset($empleado);

    // ==================================
    // RESPUESTA EXITOSA
    // ==================================

    answerBackend(
        'success',
        'Empleados obtenidos.',
        '',
        [
            'empleados' => $empleados
        ],
        200
    );

} catch (Throwable $error) {

    // ==================================
    // REGISTRAR ERROR
    // ==================================

    error_log(
        '[revision/get_employees] ' .
        $error->getMessage()
    );

    // ==================================
    // RESPUESTA DE ERROR
    // ==================================

    reviewError(
        'No se pudieron obtener los empleados.',
        'GET_EMPLOYEES_ERROR',
        500
    );
}