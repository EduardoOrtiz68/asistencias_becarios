<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

requireMethod('GET');

try {

    $pdo = getConnection();

    $sql = "
        SELECT
            Id_Area AS id_area,
            Nombre AS nombre
        FROM dbo.Areas
        ORDER BY Nombre ASC
    ";

    $stmt = $pdo->query($sql);

    $areas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    answerBackend(
        'success',
        'Departamentos obtenidos correctamente',
        '',
        [
            'areas' => $areas
        ],
        200
    );

} catch (Throwable $error) {

    error_log($error->getMessage());

    answerBackend(
        'error',
        'No se pudieron obtener los departamentos',
        'GET_AREAS_ERROR',
        [],
        500
    );

}