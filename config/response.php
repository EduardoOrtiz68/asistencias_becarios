<?php
declare(strict_types=1);

if (!function_exists('answerBackend')) {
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

        echo json_encode([
            'status'  => $status,
            'data'    => $data,
            'message' => $message,
            'error'   => $error,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
