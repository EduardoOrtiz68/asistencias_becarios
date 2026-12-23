<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../../config/auth.php';
require_once __DIR__ . '/../../../config/db.php';
require_once __DIR__ . '/../../../config/response.php';

$user = currentUser();
if ($user === null) {
    answerBackend('error', 'Debes iniciar sesión.', 'UNAUTHORIZED', [], 401);
    exit;
}

function requireMethod(string $method): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        answerBackend('error', 'Método no permitido.', 'METHOD_NOT_ALLOWED', [], 405);
        exit;
    }
}

function scheduleError(string $message, string $code, int $status = 422, ?PDO $pdo = null): void {
    if ($pdo !== null && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    answerBackend('error', $message, $code, [], $status);
    exit;
}

function scheduleBody(): array {
    requireMethod('POST');
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        scheduleError('Datos inválidos.', 'INVALID_DATA', 400);
    }
    $token = $data['csrf_token'] ?? null;
    if (!is_string($token) || !verifyCsrfToken($token)) {
        scheduleError('Token de seguridad inválido.', 'INVALID_CSRF_TOKEN', 403);
    }
    return $data;
}

function scheduleInt($value, string $field, int $min = 1, int $max = PHP_INT_MAX): int {
    if (!is_string($value) && !is_int($value)) {
        scheduleError("Campo inválido: $field", 'INVALID_FIELD');
    }
    $number = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => $min, 'max_range' => $max]
    ]);
    if ($number === false) {
        scheduleError("Campo inválido: $field", 'INVALID_FIELD');
    }
    return $number;
}

function scheduleDate($value, string $field): string {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        scheduleError("Fecha inválida: $field", 'INVALID_DATE');
    }
    [$year, $month, $day] = array_map('intval', explode('-', $value));
    if ($year < 1000 || !checkdate($month, $day, $year)) {
        scheduleError("Fecha inválida: $field", 'INVALID_DATE');
    }
    return $value;
}

function scheduleTime($value): string {
    if (!is_string($value) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $value)) {
        scheduleError('Hora inválida.', 'INVALID_TIME');
    }
    return strlen($value) === 5 ? $value . ':00' : $value;
}
