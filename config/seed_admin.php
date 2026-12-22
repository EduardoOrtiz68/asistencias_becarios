<?php
declare(strict_types=1);

// Ajusta la ruta según dónde guardes este archivo (ej. si está en /config/seed_admin.php, es __DIR__ . '/db.php')
require_once __DIR__ . '/db.php';

$username = 'admin';
$plainPassword = 'admin';

try {
    $pdo = getConnection();

    $stmt = $pdo->prepare('SELECT user_id, nombre_usuario FROM users WHERE nombre_usuario = :username LIMIT 1');
    $stmt->execute([':username' => $username]);
    $existing = $stmt->fetch();

    if ($existing) {
        echo "El usuario '{$username}' ya existe (ID: {$existing['user_id']}).\n";
        exit(0);
    }

    $hashedPassword = password_hash($plainPassword, PASSWORD_DEFAULT);
    if ($hashedPassword === false) {
        throw new RuntimeException('No se pudo generar el hash de la contraseña.');
    }

    $insert = $pdo->prepare(
        'INSERT INTO users (nombre_usuario, password) VALUES (:username, :password)'
    );
    $insert->execute([
        ':username' => $username,
        ':password' => $hashedPassword,
    ]);

    echo "Usuario '{$username}' creado correctamente con ID: " . $pdo->lastInsertId() . "\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Error al crear el usuario admin: ' . $e->getMessage() . "\n";
    exit(1);
}