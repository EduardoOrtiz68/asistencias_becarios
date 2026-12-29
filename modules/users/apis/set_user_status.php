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
// OBTENER DATOS DE LA SOLICITUD
// ==========================================

$data = usersBody();

$pdo = null;

try {

    // ==========================================
    // VALIDAR IDENTIFICADOR DEL USUARIO
    // ==========================================

    $id = usersId(
        $data['user_id'] ?? null
    );

    // ==========================================
    // VALIDAR ESTADO
    // 1 = ACTIVO
    // 0 = INACTIVO
    // ==========================================

    $active = usersFlag(
        $data['activo'] ?? null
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
    // CONSULTAR USUARIO
    // ==========================================

    // SQL Server utiliza UPDLOCK y HOLDLOCK
    // en lugar de FOR UPDATE.
    //
    // UPDLOCK:
    // Reserva un bloqueo para actualización.
    //
    // HOLDLOCK:
    // Mantiene la protección hasta finalizar
    // la transacción.

    $stmt = $pdo->prepare(
        'SELECT
            nombre_usuario,
            activo,
            es_superadmin
         FROM dbo.users WITH (UPDLOCK, HOLDLOCK)
         WHERE user_id = ?'
    );

    $stmt->execute([$id]);

    $user = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    // ==========================================
    // VALIDAR EXISTENCIA DEL USUARIO
    // ==========================================

    if (!$user) {

        throw new InvalidArgumentException(
            'El usuario no existe.'
        );
    }

    // ==========================================
    // PROTEGER CUENTA SUPERADMINISTRADORA
    // ==========================================

    if (
        (int) $user['es_superadmin'] === 1
    ) {

        throw new InvalidArgumentException(
            'La cuenta superadministradora está protegida.'
        );
    }

    // ==========================================
    // COMPROBAR SI CAMBIÓ EL ESTADO
    // ==========================================

    $previousStatus = (int) $user['activo'];

    if ($previousStatus !== $active) {

        // ==========================================
        // ACTUALIZAR ESTADO DEL USUARIO
        // ==========================================

        $stmt = $pdo->prepare(
            'UPDATE dbo.users
             SET
                activo = ?,
                auth_version = auth_version + 1
             WHERE user_id = ?'
        );

        $stmt->execute([
            $active,
            $id
        ]);

        // ==========================================
        // REGISTRAR AUDITORÍA
        // ==========================================

        usersAudit(
            $pdo,

            $active
                ? 'USUARIO_ACTIVADO'
                : 'USUARIO_DESACTIVADO',

            'usuario:' . $id,

            [
                'nombre_usuario' =>
                    $user['nombre_usuario'],

                'antes' => [
                    'activo' => $previousStatus
                ],

                'despues' => [
                    'activo' => $active
                ]
            ]
        );
    }

    // ==========================================
    // CONFIRMAR TRANSACCIÓN
    // ==========================================

    $pdo->commit();

    // ==========================================
    // RESPUESTA EXITOSA
    // ==========================================

    answerBackend(
        'success',

        $active
            ? 'Usuario activado.'
            : 'Usuario desactivado.',

        '',
        [],
        200
    );

} catch (Throwable $e) {

    // ==========================================
    // MANEJAR ERRORES
    // ==========================================

    usersFailure(
        $pdo,
        $e
    );
}
