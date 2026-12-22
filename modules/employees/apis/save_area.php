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


// VALIDAR NOMBRE

if (!is_string($data['nombre'] ?? null)) {

    answerBackend(
        'error',
        'Nombre de departamento inválido',
        'INVALID_FIELD',
        [],
        422
    );

    exit;
}

$nombre = trim($data['nombre']);

if ($nombre === '') {

    answerBackend(
        'error',
        'Escribe el nombre del departamento',
        'REQUIRED_FIELDS',
        [],
        422
    );

    exit;
}

if (mb_strlen($nombre) > 60) {

    answerBackend(
        'error',
        'El nombre no puede superar los 60 caracteres',
        'INVALID_LENGTH',
        [],
        422
    );

    exit;
}


// VALIDAR IDENTIFICADOR

$idArea = null;

$rawId = $data['id_area'] ?? '';

if ($rawId !== '') {

    if (!is_string($rawId) && !is_int($rawId)) {

        answerBackend(
            'error',
            'Identificador inválido',
            'INVALID_AREA_ID',
            [],
            422
        );

        exit;
    }

    $idArea = filter_var(
        $rawId,
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1
            ]
        ]
    );

    if ($idArea === false) {

        answerBackend(
            'error',
            'Identificador de departamento inválido',
            'INVALID_AREA_ID',
            [],
            422
        );

        exit;
    }
}


// REGISTRAR O ACTUALIZAR

try {

    $pdo = getConnection();

    if ($idArea === null) {

        // REGISTRAR DEPARTAMENTO

        $sql = "
            INSERT INTO Areas (
                Nombre
            ) VALUES (
                :nombre
            )
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            ':nombre' => $nombre
        ]);

        $idArea = (int) $pdo->lastInsertId();

        answerBackend(
            'success',
            'Departamento registrado correctamente',
            '',
            [
                'id_area' => $idArea,
                'nombre' => $nombre
            ],
            201
        );

        exit;
    }


    // ACTUALIZAR DEPARTAMENTO

    $sql = "
        UPDATE Areas
        SET Nombre = :nombre
        WHERE Id_Area = :id_area
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':nombre' => $nombre,
        ':id_area' => $idArea
    ]);


    // Si no hubo cambios, comprobar si existe.
    // rowCount() también devuelve cero cuando se
    // guarda exactamente el mismo nombre.

    if ($stmt->rowCount() === 0) {

        $check = $pdo->prepare("
            SELECT Id_Area
            FROM Areas
            WHERE Id_Area = :id_area
        ");

        $check->execute([
            ':id_area' => $idArea
        ]);

        if ($check->fetchColumn() === false) {

            answerBackend(
                'error',
                'El departamento no existe',
                'AREA_NOT_FOUND',
                [],
                404
            );

            exit;
        }
    }


    answerBackend(
        'success',
        'Departamento actualizado correctamente',
        '',
        [
            'id_area' => $idArea,
            'nombre' => $nombre
        ],
        200
    );

} catch (PDOException $error) {

    $mysqlError = (int) ($error->errorInfo[1] ?? 0);

    // Nombre duplicado.

    if ($mysqlError === 1062) {

        answerBackend(
            'error',
            'Ya existe un departamento con ese nombre',
            'DUPLICATE_AREA',
            [],
            409
        );

        exit;
    }

    error_log($error->getMessage());

    answerBackend(
        'error',
        'No se pudo guardar el departamento',
        'SAVE_AREA_ERROR',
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