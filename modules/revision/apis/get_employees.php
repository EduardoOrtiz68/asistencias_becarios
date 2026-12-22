<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
requireMethod('GET');

try {
    $pdo = getConnection();
    $stmt = $pdo->query("
        SELECT E.Id_Empleado AS id_empleado, E.Clave AS clave,
               E.Nombre_Empleado AS nombre, E.Activo AS activo,
               A.Nombre AS departamento
        FROM Empleados E
        INNER JOIN Areas A ON A.Id_Area = E.Id_Area
        ORDER BY E.Activo DESC, E.Nombre_Empleado ASC, E.Id_Empleado ASC
    ");
    answerBackend('success', 'Empleados obtenidos.', '', [
        'empleados' => $stmt->fetchAll(PDO::FETCH_ASSOC)
    ], 200);
} catch (Throwable $error) {
    error_log('[revision/get_employees] ' . $error->getMessage());
    reviewError('No se pudieron obtener los empleados.', 'GET_EMPLOYEES_ERROR', 500);
}
