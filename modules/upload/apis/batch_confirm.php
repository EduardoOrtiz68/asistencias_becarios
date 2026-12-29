<?php
declare(strict_types=1);

// ==========================================
// SIGI - CONFIRMACIÓN DE IMPORTACIONES
// SQL SERVER 2022 EXPRESS
// ==========================================

// ==========================================
// DEPENDENCIAS
// ==========================================

require_once __DIR__ . '/batch_bootstrap.php';

require_once __DIR__ . '/batch_logic.php';

require_once __DIR__ . '/batch_db.php';

// ==========================================
// VALIDAR MÉTODO HTTP
// ==========================================

batchPost();

// ==========================================
// OBTENER DATOS JSON
// ==========================================

$data = json_decode(
    file_get_contents('php://input'),
    true
);

// ==========================================
// VALIDAR ESTRUCTURA
// ==========================================

if (
    !is_array($data) ||
    !is_string($data['tipo'] ?? null)
) {

    batchError(
        'Datos inválidos.'
    );
}

// ==========================================
// IDENTIFICAR TIPO DE IMPORTACIÓN
// ==========================================

$kind = $data['tipo'];

// ==========================================
// VALIDAR PERMISOS
// ==========================================

batchRequire($kind);

// ==========================================
// VALIDAR TOKEN CSRF
// ==========================================

batchCsrf(
    $data['csrf_token'] ?? null
);

// ==========================================
// RECUPERAR VISTA PREVIA
// ==========================================

$p = $_SESSION[
    'upload_batch_preview'
][$kind] ?? null;

// ==========================================
// VALIDAR VISTA PREVIA
// ==========================================

if (
    !is_array($p) ||
    !is_string($data['token'] ?? null) ||
    !isset(
        $p['token'],
        $p['actor'],
        $p['vence']
    ) ||
    !is_string($p['token']) ||
    !hash_equals(
        $p['token'],
        $data['token']
    ) ||
    $p['actor'] !== (int) ($_SESSION['user_id'] ?? 0) ||
    $p['vence'] < time()
) {

    batchError(
        'Vista previa inválida o expirada. Analiza el archivo de nuevo.',
        'INVALID_PREVIEW',
        409
    );
}

// ==========================================
// INVALIDAR TOKEN DE CONFIRMACIÓN
// ==========================================

unset(
    $_SESSION[
        'upload_batch_preview'
    ][$kind]
);

// ==========================================
// CONFIRMAR IMPORTACIÓN
// ==========================================

try {

    // ==================================
    // CONEXIÓN SQL SERVER
    // ==================================

    $pdo = getConnection();

    // ==================================
    // EJECUTAR IMPORTACIÓN
    // ==================================

    $result = batchConfirm(
        $pdo,
        $p,
        aclCurrent()
    );

    // ==================================
    // RESPUESTA EXITOSA
    // ==================================

    answerBackend(
        'success',
        'Importación completada.',
        '',
        $result,
        200
    );

} catch (InvalidArgumentException $e) {

    batchError(
        $e->getMessage(),
        'BATCH_CHANGED',
        409
    );

} catch (Throwable $e) {

    error_log(
        '[upload/batch/confirm] '
        . $e->getMessage()
    );

    batchError(
        'No fue posible confirmar. Revisa el log y vuelve a analizar el Excel.',
        'BATCH_CONFIRM_ERROR',
        500
    );
}
