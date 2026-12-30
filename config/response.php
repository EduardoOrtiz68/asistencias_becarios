<?php
// Exige tipos estrictos en este archivo.
declare(strict_types=1);

// Evita redeclarar el helper si ya fue cargado.
if (!function_exists('answerBackend')) {
    //Envía una respuesta JSON estándar y termina la ejecución.
    function answerBackend(
        string $status,
        string $message = '',
        string $error = '',
        array $data = [],
        int $httpCode = 200
    ): never {
        // Limpia buffers previos para no contaminar el JSON.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        // Fija el código HTTP y la cabecera JSON UTF-8.
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');

        // Serializa conservando acentos y tolerando UTF-8 inválido.
        echo json_encode([
            'status'  => $status,
            'data'    => $data,
            'message' => $message,
            'error'   => $error,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
