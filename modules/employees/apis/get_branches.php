<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
requireMethod('GET');
try {
    $rows = getConnection()->query("SELECT Id_Sucursal AS id_sucursal, Nombre AS nombre,
        Activo AS activo FROM Sucursales ORDER BY Activo DESC, Nombre")->fetchAll(PDO::FETCH_ASSOC);
    answerBackend('success', 'Sucursales obtenidas.', '', ['branches' => $rows]);
} catch (Throwable $error) {
    error_log('[employees/get_branches] ' . $error->getMessage());
    answerBackend('error', 'No se pudieron cargar las sucursales.', 'GET_BRANCHES_ERROR', [], 500);
}
