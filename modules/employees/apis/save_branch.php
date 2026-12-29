<?php
declare(strict_types=1);

require_once __DIR__ . '/employee_form.php';

$data = formBody();

$id = ($data['id_sucursal'] ?? '') === ''
    ? null
    : formId($data['id_sucursal']);

$name = formText($data, 'nombre', 100, true);

$active = formFlag($data['activo'] ?? null);

$pdo = null;

try {

    $pdo = getConnection();

    $pdo->beginTransaction();

    if ($id === null) {


        // REGISTRAR NUEVA SUCURSAL

        $stmt = $pdo->prepare("
            INSERT INTO dbo.Sucursales (
                Nombre,
                Activo
            )
            OUTPUT INSERTED.Id_Sucursal
            VALUES (
                :nombre,
                :activo
            )
        ");

        $stmt->execute([
            'nombre' => $name,
            'activo' => $active
        ]);


        // OBTENER ID GENERADO POR SQL SERVER

        $id = (int)$stmt->fetchColumn();

        $stmt->closeCursor();


    } else {


        // VERIFICAR Y BLOQUEAR SUCURSAL

        $stmt = $pdo->prepare("
            SELECT Id_Sucursal
            FROM dbo.Sucursales WITH (UPDLOCK, HOLDLOCK)
            WHERE Id_Sucursal = :id
        ");

        $stmt->execute([
            'id' => $id
        ]);

        $existingBranch = $stmt->fetchColumn();

        $stmt->closeCursor();

        if ($existingBranch === false) {

            formError(
                'Sucursal no encontrada.',
                'BRANCH_NOT_FOUND',
                404,
                $pdo
            );

        }


        // ACTUALIZAR SUCURSAL

        $stmt = $pdo->prepare("
            UPDATE dbo.Sucursales
            SET
                Nombre = :nombre,
                Activo = :activo
            WHERE Id_Sucursal = :id
        ");

        $stmt->execute([
            'nombre' => $name,
            'activo' => $active,
            'id' => $id
        ]);

        $stmt->closeCursor();

    }


    // CONFIRMAR TRANSACCIÓN

    $pdo->commit();


    // RESPONDER AL FRONTEND

    answerBackend(
        'success',
        'Sucursal guardada correctamente.',
        '',
        [
            'id_sucursal' => $id
        ]
    );

    exit;

} catch (Throwable $error) {


    // VALIDAR NOMBRES DUPLICADOS EN SQL SERVER

    if (
        $error instanceof PDOException &&
        in_array(
            (int)($error->errorInfo[1] ?? 0),
            [2601, 2627],
            true
        )
    ) {

        formError(
            'Ya existe una sucursal con ese nombre.',
            'DUPLICATE_BRANCH',
            409,
            $pdo
        );

    }

    error_log(
        '[employees/save_branch] ' .
        $error->getMessage()
    );

    formError(
        'No se pudo guardar la sucursal.',
        'SAVE_BRANCH_ERROR',
        500,
        $pdo
    );

}