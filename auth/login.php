<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';


function startSessionsUsers(string $username, string $passwordIngresado): array
{
    // Normaliza y valida formato antes de tocar la base de datos
    $username = trim($username);

    if ($username === '' || $passwordIngresado === '') {
        return ['ok' => false, 'mensaje' => 'Ingresa usuario y contraseña.'];
    }

    // Evita procesar contraseñas excesivamente largas (mitiga DoS en algoritmos de hash)
    if (mb_strlen($username, 'UTF-8') > 30 || strlen($passwordIngresado) > 128) {
        return ['ok' => false, 'mensaje' => 'Credenciales incorrectas.'];
    }

    // Hash dummy para mantener un tiempo de respuesta más uniforme si el usuario no existe
    static $dummyHash = '$2y$12$eImiTXuWVxfM37uY4JANjQ==';

    try {
        $pdo = getConnection();

        $stmt = $pdo->prepare(
            'SELECT user_id, username, password
             FROM users
             WHERE username = :username
             LIMIT 1'
        );
        $stmt->bindValue(':username', $username, PDO::PARAM_STR);
        $stmt->execute();
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        $hashReferencia = is_array($usuario) && isset($usuario['password'])
            ? (string) $usuario['password']
            : $dummyHash;

        $passwordValido = password_verify($passwordIngresado, $hashReferencia);

        if (!is_array($usuario) || !$passwordValido) {
            return ['ok' => false, 'mensaje' => 'Credenciales incorrectas.'];
        }

        // Re-hash transparente si cambias el algoritmo en el futuro, evitar que el hash se quede obsoleto
        if (password_needs_rehash($hashReferencia, PASSWORD_DEFAULT)) {
            $nuevoHash = password_hash($passwordIngresado, PASSWORD_DEFAULT);
            if ($nuevoHash !== false) {
                $update = $pdo->prepare(
                    'UPDATE users
                     SET password = :password
                     WHERE user_id = :id'
                );
                $update->bindValue(':password', $nuevoHash, PDO::PARAM_STR);
                $update->bindValue(':id', (int) $usuario['user_id'], PDO::PARAM_INT);
                $update->execute();
            }
        }

        // Configurar parámetros de cookie
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $esHttps = (
                (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
            );

            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $esHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            session_start();
        }

        // Previene fijación de sesión al autenticar
        session_regenerate_id(true);

        $_SESSION['user_id'] = (int) $usuario['user_id'];
        $_SESSION['username'] = (string) $usuario['username'];
        $_SESSION['logged_in_at'] = time();

        return [
            'ok' => true,
            'user_id' => (int) $usuario['user_id'],
            'username' => (string) $usuario['username'],
        ];
    } catch (PDOException $e) {
        // Registra el error real en el log del servidor; nunca lo expongas al usuario
        error_log('Error en startSessionsUsers: ' . $e->getMessage());
        return ['ok' => false, 'mensaje' => 'No se pudo procesar el inicio de sesión.'];
    }
}