<?php
declare(strict_types=1);

require_once __DIR__ . '/document_common.php';

requireMethod('GET');

$fileId = formId($_GET['id_archivo'] ?? null);
$id = formId($_GET['id_empleado'] ?? null);

$mode = $_GET['modo'] ?? 'ver';

if (!in_array($mode, ['ver', 'descargar'], true)) {
    formError('Modo inválido.', 'INVALID_MODE', 422);
}

requirePermission(
    $mode === 'descargar'
        ? 'documentos.descargar'
        : 'documentos.ver'
);

try {

    $pdo = getConnection();


    // OBTENER INFORMACIÓN DEL ARCHIVO

    $stmt = $pdo->prepare("
        SELECT
            Nombre_Original,
            Ruta,
            Mime,
            Tamano_Bytes
        FROM dbo.archivos_empleados
        WHERE Id_Archivo = :file
        AND Id_Empleado = :id
    ");

    $stmt->execute([
        'file' => $fileId,
        'id' => $id
    ]);

    $file = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();


    if (!$file) {
        formError(
            'Archivo no encontrado.',
            'DOCUMENT_NOT_FOUND',
            404
        );
    }

    if (!in_array(
        $file['Mime'],
        ['application/pdf', 'image/png', 'image/jpeg'],
        true
    )) {

        formError(
            'Formato no permitido.',
            'INVALID_MIME',
            415
        );

    }

    $path = employeeDocumentPath($file['Ruta'], $id);

    if (!is_file($path) || !is_readable($path)) {

        formError(
            'Archivo no disponible.',
            'DOCUMENT_NOT_FOUND',
            404
        );

    }


    // Solo .enc activa el descifrado;
    // jamás se vuelve a texto plano si falla el tag.

    if (substr($file['Ruta'], -4) === '.enc') {

        $contents = decryptFile(
            $path,
            employeeDocumentContext(
                $file['Ruta'],
                $file['Mime']
            )
        );

    } else {

        // Compatibilidad con documentos previos (aún no cifrados).

        $contents = readBoundedFile(
            $path,
            REG_FILE_MAX_BYTES
        );

    }


    if (strlen($contents) !== (int)$file['Tamano_Bytes']) {

        throw new RuntimeException(
            'Tamaño de documento inconsistente.'
        );

    }


    $extensions = [
        'application/pdf' => 'pdf',
        'image/png' => 'png',
        'image/jpeg' => 'jpg'
    ];

    $base = pathinfo(
        $file['Nombre_Original'],
        PATHINFO_FILENAME
    ) ?: 'documento';

    $name = $base . '.' . $extensions[$file['Mime']];

    $fallback = preg_replace(
        '/[^a-zA-Z0-9._-]/',
        '_',
        $name
    ) ?: 'documento';

    $disposition = $mode === 'descargar'
        ? 'attachment'
        : 'inline';


    if (session_status() === PHP_SESSION_ACTIVE) {

        session_write_close();

    }


    header('Content-Type: ' . $file['Mime']);
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('Content-Security-Policy: default-src \'none\'; frame-ancestors \'none\'');
    header('Referrer-Policy: no-referrer');

    header(
        'Content-Disposition: ' .
        $disposition .
        '; filename="' . $fallback .
        '"; filename*=UTF-8\'\'' .
        rawurlencode($name)
    );

    header(
        'Content-Length: ' . (string)strlen($contents)
    );

    echo $contents;

    exit;

} catch (Throwable $error) {

    error_log(
        '[ERROR CIFRADO] ' . $error->getMessage()
    );

    error_log(
        '[employees/documents/read] ' .
        $error->getMessage()
    );

    if (!headers_sent()) {

        formError(
            'No se pudo abrir el archivo.',
            'DOCUMENT_READ_ERROR',
            500
        );

    }

    exit;

}