<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

// ==========================================
// VALIDAR MÉTODO Y PERMISOS
// ==========================================

usersMethod('POST', 'roles.administrar');

// ==========================================
// OBTENER DATOS
// ==========================================

$data = usersBody();

$pdo = null;

try {

    // ==========================================
    // VALIDAR INFORMACIÓN
    // ==========================================

    $id = usersId(
        $data['id_rol'] ?? null,
        true
    );

    $name = usersText(
        $data['nombre'] ?? null,
        60
    );

    $description = usersText(
        $data['descripcion'] ?? '',
        255,
        false
    );

    // ==========================================
    // CONECTAR A SQL SERVER
    // ==========================================

    $pdo = getConnection();

    // ==========================================
    // INICIAR TRANSACCIÓN
    // ==========================================

    $pdo->beginTransaction();

    // ==========================================
    // VALIDAR PERMISOS
    // ==========================================

    $perms = usersPermissions(
        $pdo,
        $data['permisos'] ?? null,
        false
    );

    $before = null;

    // ==========================================
    // EDITAR ROL EXISTENTE
    // ==========================================

    if ($id !== null) {

        // SQL Server utiliza UPDLOCK y HOLDLOCK
        // en lugar de FOR UPDATE.

        $stmt = $pdo->prepare(
            'SELECT
                id_rol,
                nombre,
                descripcion
             FROM dbo.roles WITH (UPDLOCK, HOLDLOCK)
             WHERE id_rol = ?'
        );

        $stmt->execute([$id]);

        $before = $stmt->fetch(
            PDO::FETCH_ASSOC
        );

        $stmt->closeCursor();

        if (!$before) {

            throw new InvalidArgumentException(
                'El rol no existe.'
            );
        }

        // ==========================================
        // OBTENER PERMISOS ANTERIORES
        // ==========================================

        $stmt = $pdo->prepare(
            'SELECT codigo
             FROM dbo.roles_permisos
             WHERE id_rol = ?'
        );

        $stmt->execute([$id]);

        $before['permisos'] = $stmt->fetchAll(
            PDO::FETCH_COLUMN
        );

        $stmt->closeCursor();

        // ==========================================
        // ACTUALIZAR ROL
        // ==========================================

        $stmt = $pdo->prepare(
            'UPDATE dbo.roles
             SET
                nombre = ?,
                descripcion = ?
             WHERE id_rol = ?'
        );

        $stmt->execute([
            $name,
            $description,
            $id
        ]);

    } else {

        // ==========================================
        // CREAR NUEVO ROL
        // ==========================================

        // OUTPUT INSERTED permite recuperar
        // el IDENTITY generado por SQL Server.

        $stmt = $pdo->prepare(
            'INSERT INTO dbo.roles
                (nombre, descripcion)
             OUTPUT INSERTED.id_rol
             VALUES (?, ?)'
        );

        $stmt->execute([
            $name,
            $description
        ]);

        $id = (int) $stmt->fetchColumn();

        $stmt->closeCursor();

        if ($id <= 0) {

            throw new RuntimeException(
                'No se pudo obtener el identificador del rol.'
            );
        }
    }

    // ==========================================
    // ELIMINAR ASIGNACIONES ANTERIORES
    // ==========================================

    $stmt = $pdo->prepare(
        'DELETE FROM dbo.roles_permisos
         WHERE id_rol = ?'
    );

    $stmt->execute([$id]);

    // ==========================================
    // REGISTRAR NUEVOS PERMISOS
    // ==========================================

    $stmt = $pdo->prepare(
        'INSERT INTO dbo.roles_permisos
            (id_rol, codigo)
         VALUES (?, ?)'
    );

    foreach ($perms as $code => $_) {

        $stmt->execute([
            $id,
            $code
        ]);
    }

    // ==========================================
    // REGISTRAR AUDITORÍA
    // ==========================================

    usersAudit(
        $pdo,
        $before ? 'ROL_EDITADO' : 'ROL_CREADO',
        'rol:' . $id,
        [
            'antes' => $before,

            'despues' => [
                'nombre' => $name,
                'descripcion' => $description,
                'permisos' => array_keys($perms)
            ]
        ]
    );

    // ==========================================
    // CONFIRMAR TRANSACCIÓN
    // ==========================================

    $pdo->commit();

    // ==========================================
    // RESPUESTA EXITOSA
    // ==========================================

    answerBackend(
        'success',
        'Rol guardado correctamente.',
        '',
        [
            'id_rol' => $id
        ],
        200
    );

} catch (Throwable $e) {

    usersFailure($pdo, $e);
}