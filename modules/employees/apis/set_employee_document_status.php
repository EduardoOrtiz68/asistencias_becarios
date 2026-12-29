<?php
declare(strict_types=1);

require_once __DIR__ . '/document_common.php';

requirePermission('documentos.estado');

$data = formBody();

$id = formId($data['id_empleado'] ?? null);

$type = $data['tipo'] ?? null;

$value = formFlag($data['entregado'] ?? null);


// VALIDAR TIPO DE DOCUMENTO

try {

    employeeDocumentColumn($type);

} catch (InvalidArgumentException $e) {

    formError(
        $e->getMessage(),
        'INVALID_DOCUMENT',
        422
    );

}


$pdo = null;

try {

    $pdo = getConnection();

    $pdo->beginTransaction();


    // BLOQUEAR REGISTRO DEL EMPLEADO

    documentLockEmployee($pdo, $id);


    // VERIFICAR QUE NO EXISTAN ARCHIVOS ASOCIADOS

    if ($value === 0) {

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM dbo.archivos_empleados
            WHERE Id_Empleado = :id
            AND Tipo = :tipo
        ");

        $stmt->execute([
            'id' => $id,
            'tipo' => $type
        ]);

        $remaining = (int)$stmt->fetchColumn();

        $stmt->closeCursor();

        if ($remaining > 0) {

            formError(
                'Primero elimina todos los archivos de este tipo.',
                'DOCUMENTS_MUST_BE_DELETED',
                409,
                $pdo
            );

        }

    }


    // ACTUALIZAR ESTADO DEL DOCUMENTO

    documentSetFlag(
        $pdo,
        $id,
        $type,
        $value
    );


    // CONFIRMAR TRANSACCIÓN

    $pdo->commit();


    // RESPONDER AL FRONTEND

    answerBackend(
        'success',
        'Estado de documentación actualizado.',
        '',
        [
            'tipo' => $type,
            'entregado' => $value
        ],
        200
    );

} catch (Throwable $e) {

    error_log(
        '[documents/status] ' .
        $e->getMessage()
    );

    formError(
        'No se pudo actualizar el estado del documento.',
        'DOCUMENT_STATUS_ERROR',
        500,
        $pdo
    );

}