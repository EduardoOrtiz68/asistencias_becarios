<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../config/auth.php';
require_once __DIR__ . '/../../../config/db.php';
require_once __DIR__ . '/../../../config/response.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$user = currentUser();

if ($user === null) {
    answerBackend(
        'error',
        'Debes iniciar sesión',
        'UNAUTHORIZED',
        [],
        401
    );
}

function requireMethod(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header('Allow: ' . $method);

        answerBackend(
            'error',
            'Método no permitido',
            'METHOD_NOT_ALLOWED',
            [],
            405
        );
    }
}