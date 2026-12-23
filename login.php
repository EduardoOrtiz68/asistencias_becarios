<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/permissions.php';

$error = '';
$username = '';

// Verificar que el usuario tenga una sesión vigente.
try {

    if (aclCurrent() !== null) {

        header('Location: modules/admin/views/dashboard.php');
        exit;

    }

} catch (Throwable $ex) {

    error_log('Error al verificar sesión: ' . $ex->getMessage());

    $error = 'No se pudo verificar la sesión.';

}


// PROCESAR INICIO DE SESIÓN

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {

    $username = is_string($_POST['nombre_usuario'] ?? null)
        ? trim($_POST['nombre_usuario'])
        : '';

    $password = is_string($_POST['password'] ?? null)
        ? $_POST['password']
        : '';

    $csrf = $_POST['csrf_token'] ?? null;


    // VALIDAR TOKEN CSRF

    if (!is_string($csrf) || !verifyCsrfToken($csrf)) {

        $error = 'Token de seguridad inválido. Recarga la página e intenta de nuevo.';

    } elseif ($username === '' || $password === '') {

        $error = 'Ingresa tu usuario y contraseña.';

    } else {

        try {

            $pdo = getConnection();


            // 1. BUSCAR USUARIO ACTIVO

            $sql = "
                SELECT
                    user_id,
                    nombre_usuario,
                    password,
                    id_rol,
                    activo,
                    es_superadmin,
                    auth_version
                FROM users
                WHERE nombre_usuario = :usuario
                AND activo = 1
                LIMIT 1
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ':usuario' => $username
            ]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);


            // 2. VALIDAR CREDENCIALES

            if (
                !$user ||
                !password_verify(
                    $password,
                    $user['password']
                )
            ) {

                $error = 'Usuario o contraseña incorrectos.';

            } else {


                // 3. INICIAR SESIÓN Y CARGAR PERMISOS

                $sessionCreated = aclStartSession(
                    $pdo,
                    (int) $user['user_id'],
                    (int) $user['auth_version']
                );


                // 4. VERIFICAR QUE SE CREÓ LA SESIÓN

                if (!$sessionCreated) {

                    $error = 'No se pudo iniciar sesión. Intenta nuevamente.';

                } else {


                    // 5. REDIRECCIONAR AL DASHBOARD

                    header('Location: modules/admin/views/dashboard.php');

                    exit;

                }

            }

        } catch (Throwable $ex) {

            error_log(
                'Error en login.php: ' .
                $ex->getMessage()
            );

            $error = 'No se pudo procesar el inicio de sesión.';

        }

    }

}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar sesión — Control de Asistencia</title>
    <style>
        /* ==========================================
           BRAVO MONTACARGAS — LOGIN
        ========================================== */

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #f5f5f6;
            color: #171717;
        }

        .login-body {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 35px 20px;
            background: linear-gradient(
                135deg,
                #ffffff,
                #ededed
            );
        }

        .login-container {
            width: 100%;
            max-width: 480px;
            margin: 0 auto;
        }

        .login-card {
            width: 100%;
            background: #ffffff;
            padding: 38px;
            border-radius: 16px;
            border-top: 5px solid #b50925;
            box-shadow: 0 15px 45px rgba(0, 0, 0, 0.10);
            text-align: center;
        }

        .login-logo {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 25px;
        }

        .login-logo img {
            width: 220px;
            max-width: 100%;
            height: auto;
            display: block;
            object-fit: contain;
        }

        .login-card h1 {
            font-size: 25px;
            font-weight: 700;
            color: #171717;
            margin: 0 0 8px;
        }

        .subtitle {
            font-size: 14px;
            color: #777777;
            margin: 0 0 28px;
        }

        .form-group {
            width: 100%;
            margin-bottom: 18px;
            text-align: left;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #333333;
            margin-bottom: 7px;
        }

        .form-group input,
        .form-group select {
            display: block;
            width: 100%;
            padding: 13px 14px;
            border: 1px solid #d6d6d6;
            border-radius: 8px;
            background: #ffffff;
            color: #171717;
            font-family: inherit;
            font-size: 14px;
            transition: 0.2s ease;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #b50925;
            box-shadow: 0 0 0 3px rgba(181, 9, 37, 0.10);
        }

        .btn-primary {
            display: block;
            width: 100%;
            padding: 14px 18px;
            margin-top: 8px;
            background: #b50925;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-family: inherit;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.2s ease;
        }

        .btn-primary:hover {
            background: #8d0019;
        }

        .btn-primary:disabled {
            background: #bbbbbb;
            cursor: not-allowed;
        }

        .alert {
            padding: 12px;
            margin-bottom: 20px;
            background: #ffe5e9;
            color: #97001a;
            border-radius: 8px;
            font-size: 13px;
            text-align: left;
        }

        .login-footer {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #eeeeee;
            color: #777777;
            font-size: 12px;
        }

        .login-footer p {
            margin: 0 0 5px;
            font-weight: bold;
            letter-spacing: 2px;
        }

        @media (max-width: 500px) {
            .login-body {
                padding: 20px 12px;
            }

            .login-card {
                padding: 28px 20px;
            }

            .login-logo img {
                width: 190px;
            }

            .login-card h1 {
                font-size: 22px;
            }
        }
    </style>
</head>
<body class="login-body">
    <main class="login-container">
        <div class="login-card">
            <div class="login-logo">
                <img src="public/img/bravo-logo.png" alt="Bravo Montacargas">
            </div>

            <h1>Iniciar sesión</h1>
            <p class="subtitle">Ingresa tus credenciales para continuar.</p>

            <?php if ($error !== ''): ?>
                <div class="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="login.php" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

                <div class="form-group">
                    <label for="nombre_usuario">Usuario</label>
                    <input
                        type="text"
                        id="nombre_usuario"
                        name="nombre_usuario"
                        value="<?= e($username) ?>"
                        required
                        autofocus
                    >
                </div>

                <div class="form-group">
                    <label for="password">Contraseña</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        required
                    >
                </div>

                <button type="submit" class="btn-primary">Entrar</button>
            </form>

            <div class="login-footer">
                <p>BRAVO MONTACARGAS</p>
                <small>Sistema de control de asistencia</small>
            </div>
        </div>
    </main>
</body>
</html>
