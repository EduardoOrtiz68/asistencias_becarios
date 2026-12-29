<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

$username = 'admin';
$plainPassword = 'admin';

try {
    $pdo = getConnection();

    $stmt = $pdo->prepare(
        'SELECT TOP (1) user_id, nombre_usuario
         FROM users
         WHERE nombre_usuario = :username'
    );

    $stmt->execute([':username' => $username]);
    $existing = $stmt->fetch();

    if ($existing) {
        echo "El usuario '{$username}' ya existe (ID: {$existing['user_id']}).\n";
        exit(0);
    }

    $hashedPassword = password_hash(
        $plainPassword,
        PASSWORD_DEFAULT
    );

    if ($hashedPassword === false) {
        throw new RuntimeException(
            'No se pudo generar el hash de la contraseña.'
        );
    }

    $insert = $pdo->prepare(
        'INSERT INTO users (nombre_usuario, password)
         OUTPUT INSERTED.user_id
         VALUES (:username, :password)'
    );

    $insert->execute([
        ':username' => $username,
        ':password' => $hashedPassword,
    ]);

    $userId = $insert->fetchColumn();

    echo "Usuario '{$username}' creado correctamente con ID: " . $userId . "\n";

} catch (Throwable $e) {
    http_response_code(500);

    echo 'Error al crear el usuario admin: ' . $e->getMessage() . "\n";

    exit(1);
}