<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
requireMethod('GET');
try {
    $rows = getConnection()->query("SELECT Id_Turno AS id_turno, Nombre AS nombre,
        Hora_Entrada AS hora_entrada, Hora_Salida AS hora_salida FROM Turnos
        WHERE Activo = 1 ORDER BY Nombre")->fetchAll(PDO::FETCH_ASSOC);
    answerBackend('success', 'Horarios obtenidos.', '', ['shifts' => $rows]);
} catch (Throwable $error) {
    error_log('[employees/get_shifts] ' . $error->getMessage());
    answerBackend('error', 'No se pudieron cargar los horarios.', 'GET_SHIFTS_ERROR', [], 500);
}
