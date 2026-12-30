<?php
/**
 * una funcion global que se usara en todos los modulos y apis para
 * que todos devolvamos el mismo json al frontend. En todas nuestras vistas
 * hacemos peticiones a nuestras apis y la estructura que esperan son la siguiente:
 * @param string $status
 * @param string $message
 * @param string $error
 * @param array $data
 * @param int $httpCode
 * @return never
 */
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

    //si no se pudo cargar correctamente la informacion devolvemos un error general
    if ($payload === false) {
        http_response_code(500);
        echo '{"status":"error","data":[],"message":"Error al codificar JSON","error":"JSON_ENCODE_FAILED"}';
        exit;
    }

    echo $payload;
    exit;
}
