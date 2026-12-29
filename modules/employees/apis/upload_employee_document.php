<?php
declare(strict_types=1);

require_once __DIR__ . '/document_common.php';

requireMethod('POST');

requirePermission('documentos.subir');


// VALIDAR CSRF

if (
    !is_string($_POST['csrf_token'] ?? null) ||
    !verifyCsrfToken($_POST['csrf_token'])
) {

    formError(
        'Token de seguridad inválido o tamaño de petición excedido.',
        'INVALID_CSRF_TOKEN',
        403
    );

}


// OBTENER DATOS

$id = formId($_POST['id_empleado'] ?? null);

$type = $_POST['tipo'] ?? null;


// VALIDAR DOCUMENTO

try {

    employeeDocumentColumn($type);

    $info = employeeUploadInfo(
        is_array($_FILES['archivo'] ?? null)
            ? $_FILES['archivo']
            : []
    );

} catch (InvalidArgumentException $error) {

    formError(
        $error->getMessage(),
        'INVALID_DOCUMENT',
        422
    );

} catch (Throwable $error) {

    error_log(
        '[employees/documents/validation] ' .
        $error->getMessage()
    );

    formError(
        'No se pudo validar el archivo. Comprueba las extensiones de PHP.',
        'DOCUMENT_VALIDATION_ERROR',
        500
    );

}


$pdo = null;
$path = null;
$moved = false;

try {

    $pdo = getConnection();

    $pdo->beginTransaction();


    // BLOQUEAR REGISTRO DEL EMPLEADO

    documentLockEmployee($pdo, $id);


    // GENERAR RUTA DEL ARCHIVO CIFRADO

    $relative = $id . '/' . bin2hex(random_bytes(20)) . '.enc';

    $path = employeeDocumentPath(
        $relative,
        $id,
        true
    );


    // CIFRAR ARCHIVO

    encryptFile(
        $_FILES['archivo']['tmp_name'],
        $path,
        employeeDocumentContext(
            $relative,
            $info['mime']
        )
    );

    $moved = true;


    // REGISTRAR DOCUMENTO EN SQL SERVER

    $stmt = $pdo->prepare("
        INSERT INTO dbo.archivos_empleados (
            Id_Empleado,
            Tipo,
            Nombre_Original,
            Ruta,
            Mime,
            Tamano_Bytes
        )
        OUTPUT INSERTED.Id_Archivo
        VALUES (
            :id,
            :type,
            :name,
            :path,
            :mime,
            :size
        )
    ");

    $stmt->execute([
        'id' => $id,
        'type' => $type,
        'name' => $info['name'],
        'path' => $relative,
        'mime' => $info['mime'],
        'size' => $info['size']
    ]);


    // OBTENER IDENTIFICADOR DEL ARCHIVO

    $fileId = (string)$stmt->fetchColumn();

    $stmt->closeCursor();


    // ACTUALIZAR ESTADO DEL DOCUMENTO

    documentSetFlag(
        $pdo,
        $id,
        $type,
        1
    );


    // CONFIRMAR TRANSACCIÓN

    $pdo->commit();

} catch (Throwable $error) {


    // REVERTIR TRANSACCIÓN

    if ($pdo !== null && $pdo->inTransaction()) {

        $pdo->rollBack();

    }


    // ELIMINAR ARCHIVO SI OCURRIÓ UN ERROR

    if (
        $moved &&
        $path !== null &&
        !@unlink($path)
    ) {

        error_log(
            '[employees/documents/upload] Archivo privado pendiente de limpieza: ' .
            $path
        );

    }


    error_log(
        '[employees/documents/upload] ' .
        $error->getMessage()
    );


    formError(
        'No se pudo guardar el documento cifrado. Revisa la clave y el almacenamiento.',
        'DOCUMENT_UPLOAD_ERROR',
        500
    );

}


// RESPONDER AL FRONTEND

answerBackend(
    'success',
    'Documento subido correctamente.',
    '',
    [
        'id_archivo' => $fileId,
        'tipo' => $type,
        'entregado' => 1
    ],
    201
);