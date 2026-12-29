<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../config/permissions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// ==========================================
// RESPUESTAS DE ERROR
// ==========================================

function usersError(
    string $message,
    string $code = 'INVALID_DATA',
    int $status = 422
): void {

    answerBackend(
        'error',
        $message,
        $code,
        [],
        $status
    );

    exit;
}

// ==========================================
// VALIDAR MÉTODO Y PERMISOS
// ==========================================

function usersMethod(
    string $method,
    string $permission
): void {

    requirePermission($permission);

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {

        header('Allow: ' . $method);

        usersError(
            'Método no permitido.',
            'METHOD_NOT_ALLOWED',
            405
        );
    }
}

// ==========================================
// OBTENER CUERPO JSON
// ==========================================

function usersBody(): array {

    $raw = file_get_contents(
        'php://input',
        false,
        null,
        0,
        100000
    );

    $data = json_decode($raw ?: '', true);

    if (!is_array($data)) {
        usersError('Datos inválidos.');
    }

    $token = $data['csrf_token'] ?? null;

    if (
        !is_string($token) ||
        !verifyCsrfToken($token)
    ) {
        usersError(
            'Token de seguridad inválido.',
            'INVALID_CSRF_TOKEN',
            403
        );
    }

    return $data;
}

// ==========================================
// VALIDAR IDENTIFICADORES
// ==========================================

function usersId(
    $v,
    bool $optional = false
): ?int {

    if (
        $optional &&
        ($v === null || $v === '')
    ) {
        return null;
    }

    $id = (
        is_string($v) ||
        is_int($v)
    )
        ? filter_var(
            $v,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1
                ]
            ]
        )
        : false;

    if ($id === false) {
        throw new InvalidArgumentException(
            'Identificador inválido.'
        );
    }

    return $id;
}

// ==========================================
// VALIDAR TEXTO
// ==========================================

function usersText(
    $value,
    int $max,
    bool $required = true
): string {

    if (!is_string($value)) {
        throw new InvalidArgumentException(
            'Formato inválido.'
        );
    }

    $value = trim($value);

    if (
        ($required && $value === '') ||
        mb_strlen($value) > $max
    ) {
        throw new InvalidArgumentException(
            'Completa los campos correctamente.'
        );
    }

    return $value;
}

// ==========================================
// VALIDAR ESTADOS BIT
// ==========================================

function usersFlag($value): int {

    if (!in_array(
        $value,
        [0, 1, '0', '1'],
        true
    )) {
        throw new InvalidArgumentException(
            'Estado inválido.'
        );
    }

    return (int) $value;
}

// ==========================================
// CATÁLOGO DE PERMISOS
// ==========================================

function usersCatalog(PDO $pdo): array {

    return $pdo->query(
        'SELECT
            codigo,
            grupo,
            nombre,
            reservado
         FROM dbo.permisos
         ORDER BY grupo, codigo'
    )->fetchAll(PDO::FETCH_ASSOC);
}

// ==========================================
// VALIDACIÓN DE PERMISOS
// ==========================================

function usersPermissions(
    PDO $pdo,
    $input,
    bool $overrides
): array {

    if (
        !is_array($input) ||
        count($input) > 300
    ) {
        throw new InvalidArgumentException(
            'Permisos inválidos.'
        );
    }

    $catalog = [];

    foreach (usersCatalog($pdo) as $p) {

        if (!(int) $p['reservado']) {
            $catalog[$p['codigo']] = true;
        }
    }

    $result = [];

    foreach ($input as $key => $value) {

        $code = $overrides
            ? $key
            : $value;

        if (
            !is_string($code) ||
            !isset($catalog[$code])
        ) {
            throw new InvalidArgumentException(
                'Permiso desconocido o reservado.'
            );
        }

        $result[$code] = $overrides
            ? usersFlag($value)
            : 1;
    }

    return $result;
}

// ==========================================
// AUDITORÍA DE USUARIOS
// ==========================================

function usersAudit(
    PDO $pdo,
    string $action,
    string $target,
    array $detail
): void {

    $actor = aclCurrent();

    $sql = '
        INSERT INTO dbo.auditoria_usuarios
        (
            actor_id,
            actor_nombre,
            accion,
            objetivo,
            detalle
        )
        VALUES (?, ?, ?, ?, ?)
    ';

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $actor['user_id'],
        $actor['nombre_usuario'],
        $action,
        $target,
        json_encode(
            $detail,
            JSON_UNESCAPED_UNICODE |
            JSON_THROW_ON_ERROR
        )
    ]);
}

// ==========================================
// MANEJO DE ERRORES SQL SERVER
// ==========================================

function usersFailure(
    ?PDO $pdo,
    Throwable $e
): void {

    // Revertir cambios pendientes
    if (
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {
        $pdo->rollBack();
    }

    // Errores de validación
    if ($e instanceof InvalidArgumentException) {

        usersError(
            $e->getMessage()
        );
    }

    // Errores de SQL Server
    if ($e instanceof PDOException) {

        $sqlServerCode = (int) (
            $e->errorInfo[1] ?? 0
        );

        // 2601: Índice único duplicado
        // 2627: Restricción UNIQUE o PRIMARY KEY
        if (in_array(
            $sqlServerCode,
            [2601, 2627],
            true
        )) {

            usersError(
                'Ya existe un registro con esos datos.',
                'DUPLICATE_NAME',
                409
            );
        }

        // 547: Restricción de clave foránea
        if ($sqlServerCode === 547) {

            usersError(
                'No se puede completar la operación porque existen registros relacionados.',
                'RELATED_RECORDS',
                409
            );
        }
    }

    // Registrar error técnico
    error_log(
        '[users] ' . $e->getMessage()
    );

    usersError(
        'No se pudo completar la operación.',
        'USERS_ERROR',
        500
    );
}