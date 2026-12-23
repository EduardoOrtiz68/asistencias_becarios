<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../../config/auth.php';
require_once __DIR__ . '/../../../config/db.php';
require_once __DIR__ . '/../../../config/response.php';
require_once __DIR__ . '/../../../config/permissions.php';
requirePermission('dashboard.ver');

if (currentUser() === null) {
    answerBackend('error', 'Debes iniciar sesión.', 'UNAUTHORIZED', [], 401);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    answerBackend('error', 'Método no permitido.', 'METHOD_NOT_ALLOWED', [], 405);
    exit;
}
