<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

// ==========================================
// VALIDAR MÉTODO Y PERMISOS
// ==========================================

usersMethod(
    'POST',
    'usuarios.administrar'
);

// ==========================================
// OBTENER INFORMACIÓN
// ==========================================

$data = usersBody();

$pdo = null;

try {

    // ==========================================
    // VALIDAR IDENTIFICADOR
    // ==========================================

    $id = usersId(
        $data['user_id'] ?? null,
        true
    );

    // ==========================================
    // VALIDAR NOMBRE DE USUARIO
    // ==========================================

    $name = usersText(
        $data['nombre_usuario'] ?? null,
        30
    );

    // ==========================================
    // VALIDAR ROL
    // ==========================================

    $role = usersId(
        $data['id_rol'] ?? null
    );

    // ==========================================
    // VALIDAR ESTADO
    // ==========================================

    $active = usersFlag(
        $data['activo'] ?? null
    );

    // ==========================================
    // VALIDAR CONTRASEÑA
    // ==========================================

    $password = $data['password'] ?? '';

    if (
        !is_string($password) ||
        (
            ($id === null || $password !== '') &&
            (
                strlen($password) < 12 ||
                strlen($password) > 72 ||
                strpos($password, "\0") !== false
            )
        )
    ) {

        throw new InvalidArgumentException(
            'La contraseña debe tener entre 12 y 72 bytes.'
        );
    }

    // ==========================================
    // GENERAR HASH
    // ==========================================

    $hash = $password !== ''
        ? password_hash(
            $password,
            PASSWORD_DEFAULT
        )
        : null;

    // ==========================================
    // CONECTAR A SQL SERVER
    // ==========================================

    $pdo = getConnection();

    // ==========================================
    // INICIAR TRANSACCIÓN
    // ==========================================

    $pdo->beginTransaction();

    // ==========================================
    // VALIDAR PERMISOS INDIVIDUALES
    // ==========================================

    $overrides = usersPermissions(
        $pdo,
        $data['excepciones'] ?? null,
        true
    );

    // ==========================================
    // COMPROBAR QUE EXISTE EL ROL
    // ==========================================

    $stmt = $pdo->prepare(
        'SELECT id_rol
         FROM dbo.roles WITH (UPDLOCK, HOLDLOCK)
         WHERE id_rol = ?'
    );

    $stmt->execute([$role]);

    $roleExists = $stmt->fetchColumn();

    $stmt->closeCursor();

    if ($roleExists === false) {

        throw new InvalidArgumentException(
            'El rol no existe.'
        );
    }

    $before = null;

    // ==========================================
    // EDITAR USUARIO EXISTENTE
    // ==========================================

    if ($id !== null) {

        $stmt = $pdo->prepare(
            'SELECT
                user_id,
                nombre_usuario,
                id_rol,
                activo,
                es_superadmin
             FROM dbo.users WITH (UPDLOCK, HOLDLOCK)
             WHERE user_id = ?'
        );

        $stmt->execute([$id]);

        $before = $stmt->fetch(
            PDO::FETCH_ASSOC
        );

        $stmt->closeCursor();

        if (!$before) {

            throw new InvalidArgumentException(
                'El usuario no existe.'
            );
        }

        // ==========================================
        // PROTEGER SUPERADMINISTRADOR
        // ==========================================

        if (
            (int) $before['es_superadmin'] === 1
        ) {

            throw new InvalidArgumentException(
                'La cuenta superadministradora está protegida; no puede editarse desde este formulario.'
            );
        }

        // ==========================================
        // OBTENER EXCEPCIONES ANTERIORES
        // ==========================================

        $stmt = $pdo->prepare(
            'SELECT
                codigo,
                permitido
             FROM dbo.usuarios_permisos
             WHERE user_id = ?'
        );

        $stmt->execute([$id]);

        $before['excepciones'] = $stmt->fetchAll(
            PDO::FETCH_KEY_PAIR
        );

        $stmt->closeCursor();

        // ==========================================
        // INVALIDAR SESIONES SI ES NECESARIO
        // ==========================================

        $invalidate = (
            $hash !== null ||
            (int) $before['activo'] !== $active
        );

        // ==========================================
        // PREPARAR ACTUALIZACIÓN
        // ==========================================

        $sql = '
            UPDATE dbo.users
            SET
                nombre_usuario = ?,
                id_rol = ?,
                activo = ?,
                auth_version = auth_version + ?
        ';

        $params = [
            $name,
            $role,
            $active,
            $invalidate ? 1 : 0
        ];

        // ==========================================
        // ACTUALIZAR CONTRASEÑA SI CAMBIÓ
        // ==========================================

        if ($hash !== null) {

            $sql .= ', password = ?';

            $params[] = $hash;
        }

        $sql .= ' WHERE user_id = ?';

        $params[] = $id;

        // ==========================================
        // EJECUTAR ACTUALIZACIÓN
        // ==========================================

        $stmt = $pdo->prepare($sql);

        $stmt->execute($params);

    } else {

        // ==========================================
        // CREAR NUEVO USUARIO
        // ==========================================

        // SQL Server genera el identificador
        // mediante IDENTITY.

        $stmt = $pdo->prepare(
            'INSERT INTO dbo.users
            (
                nombre_usuario,
                password,
                id_rol,
                activo
            )
            OUTPUT INSERTED.user_id
            VALUES (?, ?, ?, ?)'
        );

        $stmt->execute([
            $name,
            $hash,
            $role,
            $active
        ]);

        // ==========================================
        // OBTENER ID GENERADO
        // ==========================================

        $id = (int) $stmt->fetchColumn();

        $stmt->closeCursor();

        if ($id <= 0) {

            throw new RuntimeException(
                'No se pudo obtener el identificador del usuario.'
            );
        }
    }

    // ==========================================
    // ELIMINAR EXCEPCIONES ANTERIORES
    // ==========================================

    $stmt = $pdo->prepare(
        'DELETE FROM dbo.usuarios_permisos
         WHERE user_id = ?'
    );

    $stmt->execute([$id]);

    // ==========================================
    // REGISTRAR NUEVAS EXCEPCIONES
    // ==========================================

    $stmt = $pdo->prepare(
        'INSERT INTO dbo.usuarios_permisos
        (
            user_id,
            codigo,
            permitido
        )
        VALUES (?, ?, ?)'
    );

    foreach ($overrides as $code => $value) {

        $stmt->execute([
            $id,
            $code,
            $value
        ]);
    }

    // ==========================================
    // REGISTRAR AUDITORÍA
    // ==========================================

    usersAudit(
        $pdo,
        $before
            ? 'USUARIO_EDITADO'
            : 'USUARIO_CREADO',
        'usuario:' . $id,
        [
            'antes' => $before,

            'despues' => [
                'nombre_usuario' => $name,
                'id_rol' => $role,
                'activo' => $active,
                'excepciones' => $overrides
            ],

            'password_actualizada' => (
                $hash !== null
            )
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
        'Usuario guardado correctamente.',
        '',
        [
            'user_id' => $id
        ],
        200
    );

} catch (Throwable $e) {

    usersFailure($pdo, $e);
}