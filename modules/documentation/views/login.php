<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| BRAVO MONTACARGAS
| LOGIN DEL MÓDULO DOCUMENTACIÓN
|--------------------------------------------------------------------------
| Acceso para:
|
| - Administrador principal
| - Administradores autorizados
| - Observadores
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../bootstrap.php';

/*
|--------------------------------------------------------------------------
| VERIFICAR SESIÓN ACTIVA
|--------------------------------------------------------------------------
*/

if (docUser()) {

    header('Location: index.php');

    exit;
}

/*
|--------------------------------------------------------------------------
| VARIABLES
|--------------------------------------------------------------------------
*/

$error = '';

$email = '';

$username = '';

/*
|--------------------------------------------------------------------------
| PROCESAR FORMULARIO
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /*
    |--------------------------------------------------------------------------
    | VALIDAR TOKEN CSRF
    |--------------------------------------------------------------------------
    */

    docCheckCsrf();

    /*
    |--------------------------------------------------------------------------
    | OBTENER CREDENCIALES
    |--------------------------------------------------------------------------
    */

    $email = trim(
        (string) ($_POST['correo'] ?? '')
    );

    $username = trim(
        (string) ($_POST['usuario'] ?? '')
    );

    $password = (string) (
        $_POST['password'] ?? ''
    );

    /*
    |--------------------------------------------------------------------------
    | VALIDACIONES BÁSICAS
    |--------------------------------------------------------------------------
    */

    if ($username === '' || $password === '') {

        $error = 'Ingresa usuario y contraseña.';

    } elseif (
        strlen($username) > 60 ||
        strlen($password) > 128
    ) {

        $error = 'Credenciales incorrectas.';

    } else {

        /*
        |--------------------------------------------------------------------------
        | ADMINISTRADOR PRINCIPAL
        |--------------------------------------------------------------------------
        | Se utiliza el usuario "admin" existente
        | en la tabla users.
        |
        | La contraseña se valida con password_verify().
        |--------------------------------------------------------------------------
        */

        if ($username === 'admin') {

            $sqlAdmin = "
                SELECT
                    user_id,
                    nombre_usuario,
                    password

                FROM users

                WHERE nombre_usuario = ?

                LIMIT 1
            ";

            $stmtAdmin = $pdo->prepare($sqlAdmin);

            $stmtAdmin->execute(['admin']);

            $admin = $stmtAdmin->fetch(
                PDO::FETCH_ASSOC
            );

            if (
                $admin &&
                password_verify(
                    $password,
                    (string) $admin['password']
                )
            ) {

                /*
                |--------------------------------------------------------------------------
                | CREAR SESIÓN DEL ADMINISTRADOR
                |--------------------------------------------------------------------------
                */

                session_regenerate_id(true);

                unset(
                    $_SESSION['documentation_access_id']
                );

                $_SESSION['documentation_primary_admin_id'] =
                    (int) $admin['user_id'];

                header('Location: index.php');

                exit;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | ADMINISTRADORES Y OBSERVADORES
        |--------------------------------------------------------------------------
        | Estas cuentas utilizan la tabla:
        |
        | Documentacion_Accesos
        |--------------------------------------------------------------------------
        */

        $sqlAccount = "
            SELECT
                Id_Acceso,
                Correo,
                Usuario,
                Password_Hash,
                Rol,
                Activo

            FROM Documentacion_Accesos

            WHERE Correo = ?
              AND Usuario = ?
              AND Activo = 1

            LIMIT 1
        ";

        $stmtAccount = $pdo->prepare($sqlAccount);

        $stmtAccount->execute([
            $email,
            $username
        ]);

        $account = $stmtAccount->fetch(
            PDO::FETCH_ASSOC
        );

        /*
        |--------------------------------------------------------------------------
        | VALIDAR CONTRASEÑA
        |--------------------------------------------------------------------------
        */

        if (
            $account &&
            password_verify(
                $password,
                (string) $account['Password_Hash']
            )
        ) {

            /*
            |--------------------------------------------------------------------------
            | INICIAR SESIÓN
            |--------------------------------------------------------------------------
            */

            session_regenerate_id(true);

            unset(
                $_SESSION['documentation_primary_admin_id']
            );

            $_SESSION['documentation_access_id'] =
                (int) $account['Id_Acceso'];

            header('Location: index.php');

            exit;
        }

        /*
        |--------------------------------------------------------------------------
        | ERROR DE AUTENTICACIÓN
        |--------------------------------------------------------------------------
        */

        $error = 'Credenciales incorrectas.';
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Iniciar sesión | Documentación
    </title>

    <!-- CSS DEL MÓDULO -->

    <link
        rel="stylesheet"
        href="../assets/css/style.css?v=2.0"
    >

</head>

<body class="doc-login">

    <!-- ========================================
         CONTENEDOR PRINCIPAL
    ========================================= -->

    <main class="doc-card doc-login-card">

        <!-- ENCABEZADO -->

        <div class="doc-login-header">

            <div class="doc-login-logo">

                <img
                    src="../../../public/img/bravo-logo.png"
                    alt="Bravo Montacargas"
                    style="max-width: 200px; width: 100%;"
                >

            </div>

            <h1>
                Documentación
            </h1>

            <p>
                Portal de expedientes de practicantes
                y residentes profesionales.
            </p>

        </div>


        <!-- ========================================
             MENSAJES DE ERROR
        ========================================= -->

        <?php if ($error !== ''): ?>

            <div
                class="doc-error"
                role="alert"
            >

                <?= docEsc($error) ?>

            </div>

        <?php endif; ?>


        <!-- ========================================
             FORMULARIO DE LOGIN
        ========================================= -->

        <form
            method="POST"
            action=""
            class="doc-login-form"
        >

            <!-- TOKEN CSRF -->

            <input
                type="hidden"
                name="csrf"
                value="<?= docEsc(docCsrf()) ?>"
            >


            <!-- CORREO ELECTRÓNICO -->

            <div class="doc-form-group">

                <label for="correo">

                    Correo electrónico

                </label>

                <input
                    type="email"
                    id="correo"
                    name="correo"
                    value="<?= docEsc($email) ?>"
                    placeholder="correo@empresa.com"
                    autocomplete="email"
                >

                <small>
                    Opcional para el administrador principal.
                </small>

            </div>


            <!-- NOMBRE DE USUARIO -->

            <div class="doc-form-group">

                <label for="usuario">

                    Nombre de usuario

                </label>

                <input
                    type="text"
                    id="usuario"
                    name="usuario"
                    value="<?= docEsc($username) ?>"
                    placeholder="Ingresa tu usuario"
                    autocomplete="username"
                    maxlength="60"
                    required
                >

            </div>


            <!-- CONTRASEÑA -->

            <div class="doc-form-group">

                <label for="password">

                    Contraseña

                </label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Ingresa tu contraseña"
                    autocomplete="current-password"
                    maxlength="128"
                    required
                >

            </div>


            <!-- BOTÓN INGRESAR -->

            <div class="doc-form-actions">

                <button
                    type="submit"
                    class="doc-btn"
                >

                    Ingresar a Documentación

                </button>

            </div>

        </form>


        <!-- ========================================
             PIE DEL LOGIN
        ========================================= -->

        <footer class="doc-login-footer">

            <p>
                Acceso exclusivo para personal autorizado.
            </p>

            <small>
                Bravo Montacargas
            </small>

        </footer>

    </main>

</body>

</html>
