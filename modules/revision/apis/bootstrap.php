<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../../config/auth.php';
require_once __DIR__ . '/../../../config/db.php';
require_once __DIR__ . '/../../../config/response.php';

if (currentUser() === null) {
    answerBackend('error', 'Debes iniciar sesión.', 'UNAUTHORIZED', [], 401);
    exit;
}

function reviewError(string $message, string $code, int $status = 422): void
{
    answerBackend('error', $message, $code, [], $status);
    exit;
}

function requireMethod(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        reviewError('Método no permitido.', 'METHOD_NOT_ALLOWED', 405);
    }
}

function reviewInt($value, string $field, int $max = PHP_INT_MAX): int
{
    if (!is_string($value) && !is_int($value)) {
        reviewError('Campo inválido: ' . $field, 'INVALID_FIELD');
    }
    $number = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => $max]
    ]);
    if ($number === false) {
        reviewError('Campo inválido: ' . $field, 'INVALID_FIELD');
    }
    return $number;
}

function reviewDate($value, string $field, DateTimeZone $zone): DateTimeImmutable
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        reviewError('Fecha inválida: ' . $field, 'INVALID_DATE');
    }
    [$year, $month, $day] = array_map('intval', explode('-', $value));
    if ($year < 1000 || $year > 9998 || !checkdate($month, $day, $year)) {
        reviewError('Fecha inválida: ' . $field, 'INVALID_DATE');
    }
    return new DateTimeImmutable($value . ' 00:00:00', $zone);
}
