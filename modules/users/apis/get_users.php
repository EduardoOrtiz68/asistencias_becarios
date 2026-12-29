<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

usersMethod('GET', 'usuarios.administrar');

try {
    $pdo = getConnection();

    $pdo->beginTransaction();

    // ==========================================
    // USUARIOS
    // ==========================================

    $users = $pdo->query(
        'SELECT
            user_id,
            nombre_usuario,
            id_rol,
            activo,
            es_superadmin,
            creado_en
         FROM dbo.users
         ORDER BY nombre_usuario'
    )->fetchAll(PDO::FETCH_ASSOC);

    // ==========================================
    // ROLES
    // ==========================================

    $roles = $pdo->query(
        'SELECT
            id_rol,
            nombre,
            descripcion
         FROM dbo.roles
         ORDER BY nombre'
    )->fetchAll(PDO::FETCH_ASSOC);

    // ==========================================
    // PERMISOS POR ROL
    // ==========================================

    $roleMap = [];

    $stmt = $pdo->query(
        'SELECT
            id_rol,
            codigo
         FROM dbo.roles_permisos'
    );

    foreach ($stmt as $r) {
        $roleMap[$r['id_rol']][] = $r['codigo'];
    }

    // ==========================================
    // PERMISOS INDIVIDUALES
    // ==========================================

    $userMap = [];

    $stmt = $pdo->query(
        'SELECT
            user_id,
            codigo,
            permitido
         FROM dbo.usuarios_permisos'
    );

    foreach ($stmt as $u) {
        $userMap[$u['user_id']][$u['codigo']] =
            (int) $u['permitido'];
    }

    // ==========================================
    // ASIGNAR PERMISOS A ROLES
    // ==========================================

    foreach ($roles as &$r) {
        $r['permisos'] = $roleMap[$r['id_rol']] ?? [];
    }

    unset($r);

    // ==========================================
    // ASIGNAR EXCEPCIONES A USUARIOS
    // ==========================================

    foreach ($users as &$u) {
        $u['activo'] = (int) $u['activo'];
        $u['es_superadmin'] = (int) $u['es_superadmin'];

        $u['excepciones'] = (object) (
            $userMap[$u['user_id']] ?? []
        );
    }

    unset($u);

    // ==========================================
    // CATÁLOGO DE PERMISOS
    // ==========================================

    $catalog = usersCatalog($pdo);

    // ==========================================
    // AUDITORÍA
    // SQL SERVER UTILIZA TOP
    // ==========================================

    $audit = $pdo->query(
        'SELECT TOP (100)
            actor_nombre,
            accion,
            objetivo,
            detalle,
            creado_en
         FROM dbo.auditoria_usuarios
         ORDER BY id_auditoria DESC'
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($audit as &$a) {
        $a['detalle'] = json_decode(
            $a['detalle'],
            true
        );
    }

    unset($a);

    // ==========================================
    // FINALIZAR TRANSACCIÓN
    // ==========================================

    $pdo->commit();

    // ==========================================
    // RESPUESTA JSON
    // ==========================================

    answerBackend(
        'success',
        'Datos cargados.',
        '',
        [
            'usuarios' => $users,
            'roles' => $roles,
            'permisos' => $catalog,
            'auditoria' => $audit,
            'mi_id' => aclCurrent()['user_id']
        ],
        200
    );

} catch (Throwable $e) {
    usersFailure($pdo ?? null, $e);
}