<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

function iniciarSesionUsuario(string $username, string $passwordIngresado): array
{
    $username = trim($username);

    if ($username === '' || $passwordIngresado === '') {
        return ['ok' => false, 'mensaje' => 'Ingresa usuario y contraseña.'];
    }

    $pdo = getConnection();
    $stmt = $pdo->prepare(
        'SELECT user_id, username, password FROM users WHERE username = :username LIMIT 1'
    );
    $stmt->execute([':username' => $username]);
    $usuario = $stmt->fetch();

    // Verifica comparando contra el salt embebido en el hash guardado
    if (!$usuario || !password_verify($passwordIngresado, (string) $usuario['password'])) {
        return ['ok' => false, 'mensaje' => 'Credenciales incorrectas.'];
    }

    // Si en el futuro cambias el algoritmo o el costo, actualiza el hash automáticamente
    if (password_needs_rehash((string) $usuario['password'], PASSWORD_DEFAULT)) {
        $nuevoHash = password_hash($passwordIngresado, PASSWORD_DEFAULT);
        if ($nuevoHash !== false) {
            $update = $pdo->prepare('UPDATE users SET password = :password WHERE user_id = :id');
            $update->execute([
                ':password' => $nuevoHash,
                ':id' => $usuario['user_id'],
            ]);
        }
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $usuario['user_id'];
    $_SESSION['username'] = (string) $usuario['username'];

    return [
        'ok' => true,
        'user_id' => (int) $usuario['user_id'],
        'username' => (string) $usuario['username'],
    ];
}