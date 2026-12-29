<?php
declare(strict_types=1);

require_once __DIR__ . '/document_common.php';

requirePermission('documentos.eliminar');

$data = formBody();

$id = formId($data['id_empleado'] ?? null);
$fileId = formId($data['id_archivo'] ?? null);

$pdo = null;
$path = null;
$quarantine = null;
$renamed = false;
$remaining=0;

try {

    $pdo = getConnection();

    $pdo->beginTransaction();

    documentLockEmployee($pdo, $id);

    $stmt = $pdo->prepare("
        SELECT
            Id_Archivo,
            Tipo,
            Ruta
        FROM dbo.archivos_empleados WITH (UPDLOCK, HOLDLOCK)
        WHERE Id_Archivo = :file
        AND Id_Empleado = :employee
    ");

    $stmt->execute([
        'file' => $fileId,
        'employee' => $id
    ]);

    $file = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt->closeCursor();

    if (!$file) {
        formError(
            'Archivo no encontrado.',
            'DOCUMENT_NOT_FOUND',
            404,
            $pdo
        );
    }

    $type = $file['Tipo'];


    // Renombrar primero: si falla la transacción,
    // devolver el archivo a su ubicación.

    $path = employeeDocumentPath($file['Ruta'], $id);

    if (file_exists($path)) {

        $quarantine = $path . '.deleted-' . bin2hex(random_bytes(8));

        if (!rename($path, $quarantine)) {
            throw new RuntimeException(
                'No se pudo retirar el archivo.'
            );
        }

        $renamed = true;

    }


    // ELIMINAR REGISTRO DEL ARCHIVO

    $stmt = $pdo->prepare("
        DELETE FROM dbo.archivos_empleados
        WHERE Id_Archivo = :file
        AND Id_Empleado = :employee
    ");

    $stmt->execute([
        'file' => $fileId,
        'employee' => $id
    ]);

    $stmt->closeCursor();


    // CONSULTAR DOCUMENTOS RESTANTES

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM dbo.archivos_empleados
        WHERE Id_Empleado = :id
        AND Tipo = :type
    ");

    $stmt->execute([
        'id' => $id,
        'type' => $type
    ]);

    $remaining = (int)$stmt->fetchColumn();

    $stmt->closeCursor();


    // ACTUALIZAR ESTADO DEL DOCUMENTO

    documentSetFlag(
        $pdo,
        $id,
        $type,
        $remaining > 0 ? 1 : 0
    );

    $pdo->commit();

} catch (Throwable $error) {

    if ($pdo !== null && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($renamed && !@rename($quarantine, $path)) {

        error_log(
            '[employees/documents/delete] No se pudo restaurar: ' .
            $quarantine
        );

    }

    error_log(
        '[employees/documents/delete] ' .
        $error->getMessage()
    );

    formError(
        'No se pudo eliminar el documento.',
        'DOCUMENT_DELETE_ERROR',
        500
    );

}

$cleanupOk = !$renamed || @unlink($quarantine);

if (!$cleanupOk) {

    error_log(
        '[employees/documents/delete] Archivo privado pendiente de limpieza: ' .
        $quarantine
    );

}

answerBackend(
    'success',
    $cleanupOk
        ? 'Documento eliminado.'
        : 'Documento retirado. El servidor requiere limpieza del archivo privado.',
    '',
    [
        'tipo' => $type,
        'entregado' => $remaining > 0 ? 1 : 0,
        'restantes' => $remaining
    ],
    200
);