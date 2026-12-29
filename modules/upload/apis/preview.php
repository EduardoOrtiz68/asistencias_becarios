<?php
declare(strict_types=1);

/*
 * SIGI - VISTA PREVIA DE IMPORTACIÓN
 *
 * SQL Server 2022 Express
 * Base de datos: control_asistencias
 *
 * Importación de practicantes desde XLSX.
 */

// ==========================================
// DEPENDENCIAS
// ==========================================

require_once __DIR__ . '/bootstrap.php';

require_once __DIR__ . '/xlsx_reader.php';

require_once __DIR__ . '/import_logic.php';

require_once __DIR__ . '/import_db.php';

// ==========================================
// VALIDAR MÉTODO HTTP
// ==========================================

importPost();

// ==========================================
// VALIDAR TOKEN CSRF
// ==========================================

importCsrf(
    $_POST['csrf_token'] ?? null
);

// ==========================================
// INVALIDAR VISTA PREVIA ANTERIOR
// ==========================================

unset(
    $_SESSION['practicantes_import_preview']
);

// ==========================================
// VERIFICAR EXTENSIONES PHP
// ==========================================

// SQL Server utiliza pdo_sqlsrv.
// Ya no necesitamos exigir pdo_mysql.

$extensions = [
    'zip',
    'dom',
    'mbstring',
    'pdo_sqlsrv'
];

foreach ($extensions as $extension) {

    if (!extension_loaded($extension)) {

        importError(
            'La extensión PHP ' .
            $extension .
            ' no está habilitada.',
            'MISSING_EXTENSION',
            500
        );
    }
}

// ==========================================
// VALIDAR ARCHIVO EXCEL
// ==========================================

$file = $_FILES['excel'] ?? null;

if (
    !is_array($file) ||
    ($file['error'] ?? null) !== UPLOAD_ERR_OK ||
    !is_string($file['name'] ?? null) ||
    !is_string($file['tmp_name'] ?? null) ||
    !is_uploaded_file($file['tmp_name'])
) {

    importError(
        'Selecciona un archivo Excel válido.',
        'INVALID_FILE'
    );
}

// ==========================================
// VALIDAR EXTENSIÓN XLSX
// ==========================================

$extension = strtolower(
    pathinfo(
        $file['name'],
        PATHINFO_EXTENSION
    )
);

if ($extension !== 'xlsx') {

    importError(
        'Solo se permiten archivos XLSX.',
        'INVALID_EXTENSION'
    );
}

// ==========================================
// VALIDAR TAMAÑO DEL ARCHIVO
// ==========================================

$size = filesize(
    $file['tmp_name']
);

if (
    $size === false ||
    $size < 1 ||
    $size > 5 * 1024 * 1024
) {

    importError(
        'El archivo debe pesar como máximo 5 MB.',
        'INVALID_SIZE'
    );
}

// ==========================================
// INICIAR ANÁLISIS
// ==========================================

$stage = 'LECTURA_EXCEL';

try {

    // ==================================
    // LEER ARCHIVO XLSX
    // ==================================

    $book = xlsxRead(
        $file['tmp_name']
    );

    // ==================================
    // PROCESAR FILAS
    // ==================================

    $stage = 'PROCESAR_FILAS';

    $rows = importParse($book);

    // ==================================
    // CONECTAR A SQL SERVER
    // ==================================

    $stage = 'CONEXION_BASE_DATOS';

    $pdo = getConnection();

    // ==================================
    // CONSULTAR EMPLEADOS Y CATÁLOGOS
    // ==================================

    $stage = 'CONSULTAR_EMPLEADOS';

    $data = importClassify(
        $pdo,
        $rows
    );

    // ==================================
    // GENERAR VISTA PREVIA
    // ==================================

    $stage = 'GENERAR_VISTA_PREVIA';

    $token = null;

    // Solo permitir confirmación cuando
    // no existan errores y haya registros nuevos.

    if (
        $data['resumen']['errores'] === 0 &&
        $data['resumen']['nuevos'] > 0
    ) {

        // ==================================
        // GENERAR TOKEN SEGURO
        // ==================================

        $token = bin2hex(
            random_bytes(32)
        );

        // ==================================
        // GUARDAR DATOS EN SESIÓN
        // ==================================

        $_SESSION[
            'practicantes_import_preview'
        ] = [

            'token' => $token,

            // Caducidad de 15 minutos
            'expira' => time() + 900,

            // Usuario que realizó el análisis
            'actor' => (int) $_SESSION['user_id'],

            // Filas procesadas
            'filas' => $data['filas']
        ];
    }

    // ==================================
    // PREPARAR RESPUESTA
    // ==================================

    $data['token'] = $token;

    $data['hoja'] = $book['sheet'];

    // ==================================
    // RESPUESTA EXITOSA
    // ==================================

    answerBackend(
        'success',

        empty($rows)
            ? 'El Excel no contiene practicantes.'
            : 'Vista previa generada correctamente.',

        '',
        $data,
        200
    );

    exit;

} catch (InvalidArgumentException $error) {

    // ==================================
    // ERRORES DE VALIDACIÓN
    // ==================================

    importError(
        $error->getMessage(),
        'INVALID_EXCEL',
        422
    );

} catch (Throwable $error) {

    // ==================================
    // REGISTRAR ERROR TÉCNICO
    // ==================================

    error_log(
        '[UPLOAD ERROR] Etapa: ' .
        $stage .
        ' | Mensaje: ' .
        $error->getMessage() .
        ' | Archivo: ' .
        $error->getFile() .
        ' | Línea: ' .
        $error->getLine()
    );

    // ==================================
    // RESPUESTA SEGURA
    // ==================================

    importError(
        'Error durante la etapa: ' .
        $stage .
        '. Consulta el registro de errores de PHP.',
        'IMPORT_ERROR',
        500
    );
}