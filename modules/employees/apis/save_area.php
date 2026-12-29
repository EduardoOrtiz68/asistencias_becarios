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
            INSERT INTO dbo.Areas (
                Nombre
            )
            OUTPUT INSERTED.Id_Area
            VALUES (
                :nombre
            )
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            ':nombre' => $nombre
        ]);


        // OBTENER ID GENERADO POR SQL SERVER

        $idArea = (int)$stmt->fetchColumn();

        $stmt->closeCursor();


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
        UPDATE dbo.Areas
        SET Nombre = :nombre
        WHERE Id_Area = :id_area
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':nombre' => $nombre,
        ':id_area' => $idArea
    ]);


    // OBTENER CANTIDAD DE REGISTROS AFECTADOS

    $affectedRows = $stmt->rowCount();

    $stmt->closeCursor();


    // Si no hubo registros afectados, comprobar si existe.

    if ($affectedRows === 0) {

        $check = $pdo->prepare("
            SELECT Id_Area
            FROM dbo.Areas
            WHERE Id_Area = :id_area
        ");

        $check->execute([
            ':id_area' => $idArea
        ]);

        $existingArea = $check->fetchColumn();

        $check->closeCursor();

        if ($existingArea === false) {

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

    $sqlServerError = (int)($error->errorInfo[1] ?? 0);


    // NOMBRE DUPLICADO

    if (in_array($sqlServerError, [2601, 2627], true)) {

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