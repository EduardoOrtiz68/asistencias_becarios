<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

requireMethod('POST');


// OBTENER DATOS

$data = json_decode(
    file_get_contents('php://input'),
    true
);

if (!is_array($data)) {

    answerBackend(
        'error',
        'Datos inválidos',
        'INVALID_DATA',
        [],
        400
    );

    exit;
}


// VALIDAR CSRF

$token = $data['csrf_token'] ?? null;

if (!is_string($token) || !verifyCsrfToken($token)) {

    answerBackend(
        'error',
        'Token de seguridad inválido',
        'INVALID_CSRF_TOKEN',
        [],
        403
    );

    exit;
}


// VALIDAR IDENTIFICADOR

$rawId = $data['id_area'] ?? null;

$idArea = (
    is_string($rawId) || is_int($rawId)
) ? filter_var(
    $rawId,
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1
        ]
    ]
) : false;

if ($idArea === false) {

    answerBackend(
        'error',
        'Departamento inválido',
        'INVALID_AREA_ID',
        [],
        422
    );

    exit;
}


// ELIMINAR DEPARTAMENTO

try {

    $pdo = getConnection();

    $sql = "
        DELETE FROM dbo.Areas
        WHERE Id_Area = :id_area
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':id_area' => $idArea
    ]);

    if ($stmt->rowCount() === 0) {

        answerBackend(
            'error',
            'El departamento no existe',
            'AREA_NOT_FOUND',
            [],
            404
        );

        exit;
    }

    answerBackend(
        'success',
        'Departamento eliminado correctamente',
        '',
        [
            'id_area' => $idArea
        ],
        200
    );

} catch (PDOException $error) {

    $sqlServerError = (int) ($error->errorInfo[1] ?? 0);

    // El departamento tiene empleados asociados.

    if ($sqlServerError === 547) {

        answerBackend(
            'error',
            'No puedes eliminar un departamento que tiene empleados asignados',
            'AREA_IN_USE',
            [],
            409
        );

        exit;
    }

    error_log($error->getMessage());

    answerBackend(
        'error',
        'No se pudo eliminar el departamento',
        'DELETE_AREA_ERROR',
        [],
        500
    );

} catch (Throwable $error) {

    error_log($error->getMessage());

    answerBackend(
        'error',
        'Error interno del servidor',
        'INTERNAL_ERROR',
        [],
        500
    );

}