<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/xlsx_reader.php';
require_once __DIR__ . '/import_logic.php';
require_once __DIR__ . '/import_db.php';

importPost();

importCsrf($_POST['csrf_token'] ?? null);

unset($_SESSION['practicantes_import_preview']);


// 1. VERIFICAR EXTENSIONES DE PHP

$extensions = ['zip', 'dom', 'mbstring', 'pdo_mysql'];

foreach ($extensions as $extension) {

    if (!extension_loaded($extension)) {

        importError(
            'La extensión PHP ' . $extension . ' no está habilitada.',
            'MISSING_EXTENSION',
            500
        );

    }

}


// 2. VALIDAR ARCHIVO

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


$extension = strtolower(
    pathinfo($file['name'], PATHINFO_EXTENSION)
);

if ($extension !== 'xlsx') {

    importError(
        'Solo se permiten archivos XLSX.',
        'INVALID_EXTENSION'
    );

}


$size = filesize($file['tmp_name']);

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


// 3. ANALIZAR ARCHIVO

$stage = 'LECTURA_EXCEL';

try {

    // LEER EL EXCEL
    $book = xlsxRead($file['tmp_name']);


    // PROCESAR LAS FILAS
    $stage = 'PROCESAR_FILAS';

    $rows = importParse($book);


    // CONECTAR BASE DE DATOS
    $stage = 'CONEXION_BASE_DATOS';

    $pdo = getConnection();


    // COMPROBAR EMPLEADOS, ÁREAS Y SUCURSALES
    $stage = 'CONSULTAR_EMPLEADOS';

    $data = importClassify($pdo, $rows);


    // GENERAR VISTA PREVIA
    $stage = 'GENERAR_VISTA_PREVIA';

    $token = null;

    if (
        $data['resumen']['errores'] === 0 &&
        $data['resumen']['nuevos'] > 0
    ) {

        $token = bin2hex(random_bytes(32));

        $_SESSION['practicantes_import_preview'] = [

            'token' => $token,

            'expira' => time() + 900,

            'actor' => (int) $_SESSION['user_id'],

            'filas' => $data['filas']

        ];

    }


    $data['token'] = $token;

    $data['hoja'] = $book['sheet'];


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

    importError(
        $error->getMessage(),
        'INVALID_EXCEL',
        422
    );

} catch (Throwable $error) {

    error_log(
        '[UPLOAD ERROR] Etapa: ' . $stage .
        ' | Mensaje: ' . $error->getMessage() .
        ' | Archivo: ' . $error->getFile() .
        ' | Línea: ' . $error->getLine()
    );

    importError(
        'Error durante la etapa: ' . $stage .
        '. Consulta el registro de errores de PHP.',
        'IMPORT_ERROR',
        500
    );

}