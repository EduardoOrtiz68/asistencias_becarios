<?php
declare(strict_types=1);

require_once __DIR__ . '/employee_form.php';

$data = formBody();

$id = ($data['id_sucursal'] ?? '') === ''
    ? null
    : formId($data['id_sucursal']);

$name = formText($data, 'nombre', 100, true);

$active = formFlag($data['activo'] ?? null);


// ==========================================
// VALIDAR ZONA HORARIA
// ==========================================

$defaultTimezone = 'America/Mexico_City';

$timezone = null;

if (array_key_exists('zona_horaria', $data)) {

    $rawTimezone = $data['zona_horaria'];

    if (!is_string($rawTimezone)) {

        formError(
            'Zona horaria inválida.',
            'INVALID_TIMEZONE',
            422
        );

    }

    $timezone = trim($rawTimezone);

    if (
        strlen($timezone) > 100 ||
        !in_array(
            $timezone,
            DateTimeZone::listIdentifiers(),
            true
        )
    ) {

        formError(
            'Selecciona una zona horaria válida.',
            'INVALID_TIMEZONE',
            422
        );

    }

}


$pdo = null;

try {

    $pdo = getConnection();

    $pdo->beginTransaction();


    // ==========================================
    // REGISTRAR NUEVA SUCURSAL
    // ==========================================

    if ($id === null) {

        // UTILIZAR ZONA HORARIA PREDETERMINADA

        $timezone = $timezone ?? $defaultTimezone;


        $stmt = $pdo->prepare("
            INSERT INTO dbo.Sucursales (
                Nombre,
                Activo,
                Zona_Horaria
            )
            OUTPUT INSERTED.Id_Sucursal
            VALUES (
                :nombre,
                :activo,
                :zona_horaria
            )
        ");

        $stmt->execute([
            'nombre' => $name,
            'activo' => $active,
            'zona_horaria' => $timezone
        ]);


        // OBTENER ID GENERADO POR SQL SERVER

        $id = (int)$stmt->fetchColumn();

        $stmt->closeCursor();


    } else {


        // ==========================================
        // VERIFICAR Y BLOQUEAR SUCURSAL
        // ==========================================

        $stmt = $pdo->prepare("
            SELECT
                Id_Sucursal,
                Zona_Horaria
            FROM dbo.Sucursales WITH (UPDLOCK, HOLDLOCK)
            WHERE Id_Sucursal = :id
        ");

        $stmt->execute([
            'id' => $id
        ]);

        $existingBranch = $stmt->fetch(PDO::FETCH_ASSOC);

        $stmt->closeCursor();

        if (!$existingBranch) {

            formError(
                'Sucursal no encontrada.',
                'BRANCH_NOT_FOUND',
                404,
                $pdo
            );

        }


        // CONSERVAR ZONA HORARIA SI NO SE ENVÍA

        $timezone = $timezone
            ?? $existingBranch['Zona_Horaria'];


        // ==========================================
        // ACTUALIZAR SUCURSAL
        // ==========================================

        $stmt = $pdo->prepare("
            UPDATE dbo.Sucursales
            SET
                Nombre = :nombre,
                Activo = :activo,
                Zona_Horaria = :zona_horaria
            WHERE Id_Sucursal = :id
        ");

        $stmt->execute([
            'nombre' => $name,
            'activo' => $active,
            'zona_horaria' => $timezone,
            'id' => $id
        ]);

        $stmt->closeCursor();

    }


    // ==========================================
    // CONFIRMAR TRANSACCIÓN
    // ==========================================

    $pdo->commit();


    // ==========================================
    // RESPONDER AL FRONTEND
    // ==========================================

    answerBackend(
        'success',
        'Sucursal guardada correctamente.',
        '',
        [
            'id_sucursal' => $id,
            'zona_horaria' => $timezone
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