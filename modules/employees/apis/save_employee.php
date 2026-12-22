<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

requireMethod('POST');

// Obtener los datos enviados desde JavaScript.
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
}

// Validar token CSRF.
$token = $data['csrf_token'] ?? null;
if (!is_string($token) || !verifyCsrfToken($token)) {
    answerBackend(
        'error',
        'Token de seguridad inválido',
        'INVALID_CSRF_TOKEN',
        [],
        403
    );
}

// Validar los tipos de datos.
foreach (['clave', 'nombre', 'email'] as $field) {
    if (!is_string($data[$field] ?? '')) {
        answerBackend(
            'error',
            'Formato de datos inválido',
            'INVALID_FIELD',
            [],
            422
        );
    }
}

// Obtener los campos.
$clave = trim($data['clave'] ?? '');
$nombre = trim($data['nombre'] ?? '');
$email = trim($data['email'] ?? '');

$idArea = filter_var(
    $data['id_area'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

// Validar campos obligatorios.
if (
    $clave === '' ||
    $nombre === '' ||
    $idArea === false
) {
    answerBackend(
        'error',
        'Completa los campos obligatorios',
        'REQUIRED_FIELDS',
        [],
        422
    );
}

// Validar longitud de los campos.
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
}

// Validar correo electrónico.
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
}

// Si no tiene correo, almacenar NULL.
$email = $email === '' ? null : $email;

try {
    $pdo = getConnection();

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

    $idEmpleado = (int) $pdo->lastInsertId();

    answerBackend(
        'success',
        'Empleado registrado correctamente',
        '',
        [
            'id_empleado' => $idEmpleado,
            'clave' => $clave,
            'nombre' => $nombre,
            'qr_content' => $clave
        ],
        201
    );

} catch (PDOException $error) {

    $mysqlError = (int) ($error->errorInfo[1] ?? 0);

    // Clave o correo duplicado.
    if ($mysqlError === 1062) {
        answerBackend(
            'error',
            'La clave o el correo ya está registrado',
            'DUPLICATE_EMPLOYEE',
            [],
            409
        );
    }

    // El área seleccionada no existe.
    if ($mysqlError === 1452) {
        answerBackend(
            'error',
            'El área seleccionada no existe',
            'INVALID_AREA',
            [],
            422
        );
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
    error_log($error->getMessage());
    answerBackend(
        'error',
        'Error interno del servidor',
        'INTERNAL_ERROR',
        [],
        500
    );
}