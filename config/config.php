<?php
function answerBackend(
    string $status,
    string $message = '',
    string $error = '',
    array $data = [],
    int $httpCode = 200
): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');

    $payload = json_encode([
        'status'  => $status,
        'data'    => $data,
        'message' => $message,
        'error'   => $error,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    if ($payload === false) {
        http_response_code(500);
        echo '{"status":"error","data":[],"message":"Error al codificar JSON","error":"JSON_ENCODE_FAILED"}';
        exit;
    }

    echo $payload;
    exit;
}
