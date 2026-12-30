<?php
declare(strict_types=1);

//aqui vemos si la seccion del usuario esta activa. Si esta activa podemos 
//seguir con el resto
if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

//se genera un token unico para cada formulario. Esto sirve para validar y aumentar 
//la seguridad de los formularios para solo validad formularios con usuarios registrados
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * lo que se hace aqui es verificar el token del formulario para saber
 * sirve para obtener el token del usuario que es unico en cada sesion
 */
function verifyCsrfToken(?string $token): bool
{
    if (!is_string($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}


/**
 * lo que hacemos es obtener la informacion principal del usuario como su id, 
 * nombre y empleado. Esto es para guardar estos datos en la sesion del usuario
 * @return array{id: int, "id_empleado": mixed, username: string|null}
 */
function currentUser(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    return [
        'id' => (int)$_SESSION['user_id'],
        'username' => (string)($_SESSION['nombre_usuario'] ?? ''),
        'id_empleado' => $_SESSION['id_empleado'] ?? null,
    ];
}

/**
 * veremos si existe un usuario registrado en el sistema.
 * si no existe un usuario en el sistema nosotros vamos a rediriguir al usuario
 * a la pantalla de logeo. Si existe un usuario obtendremos su datos y la guardaremos
 * en la sesion de la web.
 * @return array{id: int, "id_empleado": mixed, username: string|null}
 */
function requireAuth(): array
{
    $user = currentUser();
    if ($user === null) {
        header('Location: ../../../login.php');
        exit;
    }
    return $user;
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}