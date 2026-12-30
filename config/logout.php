<?php
declare(strict_types=1);
//si no tiene una seccion activa se la activamos 
//ya que aqui vamos a cerrar la seion del usuario.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Vaciar todas las variables de sesión
$_SESSION = [];

// Eliminar la cookie de sesión en el navegador (si existe)
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        [
            'expires'  => time() - 42000,
            'path'     => $params['path'] ?: '/',
            'domain'   => $params['domain'] ?: '',
            'secure'   => (bool) $params['secure'],
            'httponly' => (bool) $params['httponly'],
            'samesite' => $params['samesite'] ?: 'Lax',
        ]
    );
}

// Destruir la sesión en el servidor
session_destroy();

// Evitar que el navegador cachee la página tras cerrar sesión
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Redirigir al login
header('Location: ../login.php');
exit;

