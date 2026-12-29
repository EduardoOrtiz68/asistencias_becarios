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
            Hora_Salida AS hora_salida
        FROM dbo.Turnos
        WHERE Activo = 1
        ORDER BY Nombre
    ";

    $stmt = $pdo->query($sql);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    answerBackend(
        'success',
        'Horarios obtenidos.',
        '',
        [
            'shifts' => $rows
        ]
    );

} catch (Throwable $error) {

    error_log(
        '[employees/get_shifts] ' .
        $error->getMessage()
    );

    answerBackend(
        'error',
        'No se pudieron cargar los horarios.',
        'GET_SHIFTS_ERROR',
        [],
        500
    );

}