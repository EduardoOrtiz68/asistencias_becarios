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


// VALIDAR TOKEN CSRF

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


// VALIDAR TIPOS DE DATOS

foreach (['clave', 'nombre', 'email'] as $field) {

    if (!is_string($data[$field] ?? '')) {

        answerBackend(
            'error',
            'Formato de datos inválido',
            'INVALID_FIELD',
            [],
            422
        );

        exit;
    }

}


// OBTENER CAMPOS

$clave = trim($data['clave'] ?? '');
$nombre = trim($data['nombre'] ?? '');
$email = trim($data['email'] ?? '');

$idAreaRaw = $data['id_area'] ?? null;
$idTurnoRaw = $data['id_turno'] ?? null;

$idArea = (
    is_string($idAreaRaw) || is_int($idAreaRaw)
) ? filter_var(
    $idAreaRaw,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
) : false;

$idTurno = (
    is_string($idTurnoRaw) || is_int($idTurnoRaw)
) ? filter_var(
    $idTurnoRaw,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
) : false;


// VALIDAR CAMPOS OBLIGATORIOS

if (
    $clave === '' ||
    $nombre === '' ||
    $idArea === false ||
    $idTurno === false
) {

    answerBackend(
        'error',
        'Completa los campos obligatorios y selecciona un horario',
        'REQUIRED_FIELDS',
        [],
        422
    );

    exit;
}


// VALIDAR LONGITUD

if (
    mb_strlen($clave) > 30 ||
    mb_strlen($nombre) > 120 ||
    mb_strlen($email) > 120
) {

    answerBackend(
        'error',
        'Alguno de los campos es demasiado largo',
        'INVALID_LENGTH',
        [],
        422
    );

    exit;
}


// VALIDAR CORREO

if (
    $email !== '' &&
    !filter_var($email, FILTER_VALIDATE_EMAIL)
) {

    answerBackend(
        'error',
        'El correo electrónico no es válido',
        'INVALID_EMAIL',
        [],
        422
    );

    exit;
}

$email = $email === '' ? null : $email;


$pdo = null;

try {

    $pdo = getConnection();

    // INICIAR TRANSACCION

    $pdo->beginTransaction();


    // 1. VERIFICAR QUE EL DEPARTAMENTO EXISTE

    $stmt = $pdo->prepare("
        SELECT Id_Area
        FROM Areas
        WHERE Id_Area = :id_area
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([
        ':id_area' => $idArea
    ]);

    if ($stmt->fetchColumn() === false) {

        $pdo->rollBack();

        answerBackend(
            'error',
            'El departamento seleccionado no existe',
            'INVALID_AREA',
            [],
            422
        );

        exit;
    }


    // 2. VERIFICAR QUE EL HORARIO EXISTE Y ESTA ACTIVO

    $stmt = $pdo->prepare("
        SELECT
            Id_Turno,
            Nombre
        FROM Turnos
        WHERE Id_Turno = :id_turno
        AND Activo = 1
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([
        ':id_turno' => $idTurno
    ]);

    $turno = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$turno) {

        $pdo->rollBack();

        answerBackend(
            'error',
            'El horario seleccionado no existe o está inactivo',
            'INVALID_SHIFT',
            [],
            422
        );

        exit;
    }


    // 3. REGISTRAR EMPLEADO

    $sql = "
        INSERT INTO Empleados (
            Clave,
            Id_Area,
            Nombre_Empleado,
            Email,
            Activo
        ) VALUES (
            :clave,
            :id_area,
            :nombre,
            :email,
            1
        )
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':clave' => $clave,
        ':id_area' => $idArea,
        ':nombre' => $nombre,
        ':email' => $email
    ]);


    // OBTENER IDENTIFICADOR DEL EMPLEADO

    $idEmpleado = (int) $pdo->lastInsertId();


    // 4. ASIGNAR HORARIO AL EMPLEADO

    $fechaInicio = (new DateTimeImmutable('now'))
        ->format('Y-m-d');

    $sql = "
        INSERT INTO Asignacion_Turnos (
            Id_Empleado,
            Id_Turno,
            Fecha_Inicio,
            Fecha_Fin
        ) VALUES (
            :id_empleado,
            :id_turno,
            :fecha_inicio,
            NULL
        )
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':id_empleado' => $idEmpleado,
        ':id_turno' => $idTurno,
        ':fecha_inicio' => $fechaInicio
    ]);

    $idAsignacion = (int) $pdo->lastInsertId();


    // 5. CONFIRMAR TRANSACCION

    $pdo->commit();


    // 6. DEVOLVER RESPUESTA

    answerBackend(
        'success',
        'Empleado registrado y horario asignado correctamente',
        '',
        [
            'id_empleado' => $idEmpleado,
            'clave' => $clave,
            'nombre' => $nombre,
            'id_area' => $idArea,
            'id_turno' => $idTurno,
            'nombre_turno' => $turno['Nombre'],
            'id_asignacion' => $idAsignacion,
            'fecha_inicio' => $fechaInicio,
            'qr_content' => $clave
        ],
        201
    );

    exit;

} catch (PDOException $error) {

    if ($pdo !== null && $pdo->inTransaction()) {

        $pdo->rollBack();

    }

    $mysqlError = (int) ($error->errorInfo[1] ?? 0);


    // CLAVE O CORREO DUPLICADO

    if ($mysqlError === 1062) {

        answerBackend(
            'error',
            'La clave o el correo ya está registrado',
            'DUPLICATE_EMPLOYEE',
            [],
            409
        );

        exit;
    }


    // ERROR DE RELACION

    if ($mysqlError === 1452) {

        answerBackend(
            'error',
            'El departamento o el horario seleccionado no es válido',
            'INVALID_RELATION',
            [],
            422
        );

        exit;
    }

    error_log($error->getMessage());

    answerBackend(
        'error',
        'No se pudo registrar al empleado',
        'SAVE_EMPLOYEE_ERROR',
        [],
        500
    );

} catch (Throwable $error) {

    if ($pdo !== null && $pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log($error->getMessage());

    answerBackend(
        'error',
        'Error interno del servidor',
        'INTERNAL_ERROR',
        [],
        500
    );

}