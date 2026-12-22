<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

requireMethod('GET');

try {

    $pdo = getConnection();

    $sql = "
        SELECT
            Id_Turno AS id_turno,
            Nombre AS nombre,
            Hora_Entrada AS hora_entrada,
            Hora_Salida AS hora_salida,
            Minutos_Tolerancia_Default AS tolerancia
        FROM Turnos
        WHERE Activo = 1
        ORDER BY Nombre ASC
    ";

    $stmt = $pdo->query($sql);

    $shifts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    answerBackend(
        'success',
        'Horarios obtenidos correctamente',
        '',
        [
            'shifts' => $shifts
        ],
        200
    );

} catch (Throwable $error) {

    error_log($error->getMessage());

    answerBackend(
        'error',
        'No se pudieron obtener los horarios',
        'GET_SHIFTS_ERROR',
        [],
        500
    );

}