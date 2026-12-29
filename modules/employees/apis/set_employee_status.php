<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

requireMethod('POST');


function employeeStatusError(
    string $message,
    string $code,
    int $status = 422,
    ?PDO $pdo = null
): void {

    if ($pdo !== null && $pdo->inTransaction()) {

        $pdo->rollBack();

    }

    answerBackend(
        'error',
        $message,
        $code,
        [],
        $status
    );

    exit;
}


// OBTENER DATOS

$data = json_decode(
    file_get_contents('php://input'),
    true
);

if (!is_array($data)) {

    employeeStatusError(
        'Datos inválidos.',
        'INVALID_DATA',
        400
    );

}


// VALIDAR CSRF

$token = $data['csrf_token'] ?? null;

if (!is_string($token) || !verifyCsrfToken($token)) {

    employeeStatusError(
        'Token de seguridad inválido.',
        'INVALID_CSRF_TOKEN',
        403
    );

}


// VALIDAR IDENTIFICADOR Y ESTADO

$rawId = $data['id_empleado'] ?? null;

$id = (is_string($rawId) || is_int($rawId))
    ? filter_var(
        $rawId,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    )
    : false;

$rawStatus = $data['activo'] ?? null;

if (
    $id === false ||
    !in_array($rawStatus, [0, 1, '0', '1'], true)
) {

    employeeStatusError(
        'Empleado o estado inválido.',
        'INVALID_FIELD'
    );

}

$active = (int)$rawStatus;


$pdo = null;

try {

    $pdo = getConnection();

    $pdo->beginTransaction();


    // VERIFICAR Y BLOQUEAR EMPLEADO

    $stmt = $pdo->prepare("
        SELECT Activo
        FROM dbo.Empleados WITH (UPDLOCK, HOLDLOCK)
        WHERE Id_Empleado = :id
    ");

    $stmt->execute([
        ':id' => $id
    ]);

    $old = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    if (!$old) {

        employeeStatusError(
            'El empleado no existe.',
            'EMPLOYEE_NOT_FOUND',
            404,
            $pdo
        );

    }


    // ACTUALIZAR ESTADO DEL EMPLEADO

    if ((int)$old['Activo'] !== $active) {

        $stmt = $pdo->prepare("
            UPDATE dbo.Empleados
            SET Activo = :activo
            WHERE Id_Empleado = :id
        ");

        $stmt->execute([
            ':activo' => $active,
            ':id' => $id
        ]);

        $stmt->closeCursor();

    }


    // CONFIRMAR TRANSACCIÓN

    $pdo->commit();


    // RESPONDER AL FRONTEND

    answerBackend(
        'success',

        $active === 1
            ? 'Empleado activado correctamente.'
            : 'Empleado dado de baja correctamente.',

        '',

        [
            'id_empleado' => $id,
            'activo' => $active
        ],

        200
    );

    exit;

} catch (Throwable $error) {

    error_log(
        '[employees/set_employee_status] ' .
        $error->getMessage()
    );

    employeeStatusError(
        'No se pudo cambiar el estado del empleado.',
        'EMPLOYEE_STATUS_ERROR',
        500,
        $pdo
    );

}