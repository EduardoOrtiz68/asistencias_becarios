<?php
declare(strict_types=1);

/*
 * SIGI - CONFIRMAR IMPORTACIÓN
 *
 * SQL Server 2022 Express
 * Base de datos: control_asistencias
 */

// ==========================================
// DEPENDENCIAS
// ==========================================

require_once __DIR__ . '/bootstrap.php';

require_once __DIR__ . '/import_logic.php';

require_once __DIR__ . '/import_db.php';

// ==========================================
// VALIDAR MÉTODO HTTP
// ==========================================

importPost();

// ==========================================
// OBTENER DATOS JSON
// ==========================================

$data = json_decode(
    file_get_contents('php://input'),
    true
);

// ==========================================
// VALIDAR DATOS
// ==========================================

if (!is_array($data)) {

    importError(
        'Datos inválidos.',
        'INVALID_DATA'
    );
}

// ==========================================
// VALIDAR TOKEN CSRF
// ==========================================

importCsrf(
    $data['csrf_token'] ?? null
);

// ==========================================
// RECUPERAR VISTA PREVIA
// ==========================================

$preview = $_SESSION[
    'practicantes_import_preview'
] ?? null;

$token = $data['token'] ?? null;

// ==========================================
// VALIDAR VISTA PREVIA
// ==========================================

$validPreview = (
    is_array($preview) &&
    is_string($token) &&
    isset(
        $preview['token'],
        $preview['expira'],
        $preview['actor'],
        $preview['filas']
    ) &&
    is_string($preview['token']) &&
    is_array($preview['filas']) &&
    hash_equals(
        $preview['token'],
        $token
    ) &&
    $preview['expira'] >= time() &&
    $preview['actor'] ===
        (int) ($_SESSION['user_id'] ?? 0)
);

// ==========================================
// RECHAZAR VISTA PREVIA INVÁLIDA
// ==========================================

if (!$validPreview) {

    importError(
        'La vista previa expiró o no coincide. Analiza el archivo nuevamente.',
        'INVALID_PREVIEW',
        409
    );
}

// ==========================================
// INVALIDAR TOKEN DE CONFIRMACIÓN
// ==========================================

unset(
    $_SESSION[
        'practicantes_import_preview'
    ]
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
    // GUARDAR REGISTROS
    // ==================================

    $result = importCommitRows(
        $pdo,
        $preview['filas']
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

} catch (Throwable $e) {

    // ==================================
    // REGISTRAR ERROR TÉCNICO
    // ==================================

    error_log(
        '[upload/confirm] '
        . get_class($e)
        . ' código '
        . (string) $e->getCode()
    );

    // ==================================
    // RESPUESTA DE ERROR
    // ==================================

    importError(
        'No se pudo confirmar la importación. Si hubo un error antes de confirmar la transacción, los cambios se revirtieron. Analiza otra vez el Excel para comprobar qué se importó.',
        'IMPORT_FAILED',
        409
    );
}