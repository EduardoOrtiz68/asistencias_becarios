<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| BRAVO MONTACARGAS
| MÓDULO DE DOCUMENTACIÓN
| ADMINISTRACIÓN DE ACCESOS
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../bootstrap.php';

/*
|--------------------------------------------------------------------------
| AUTENTICACIÓN Y PERMISOS
|--------------------------------------------------------------------------
*/

$user = docRequireAdmin();

$error = '';
$success = '';

/*
|--------------------------------------------------------------------------
| PROCESAR REGISTRO
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    docCheckCsrf();

    $idEmpleado = filter_input(
        INPUT_POST,
        'empleado',
        FILTER_VALIDATE_INT
    );

    $correo = trim(
        (string) ($_POST['correo'] ?? '')
    );

    $usuario = trim(
        (string) ($_POST['usuario'] ?? '')
    );

    $password = (string) (
        $_POST['password'] ?? ''
    );

    $rol = (string) (
        $_POST['rol'] ?? ''
    );

    /*
    |--------------------------------------------------------------------------
    | VALIDAR DATOS
    |--------------------------------------------------------------------------
    */

    if (
        !$idEmpleado ||
        !filter_var($correo, FILTER_VALIDATE_EMAIL) ||
        strlen($correo) > 160 ||
        !preg_match('/^[a-zA-Z0-9_.-]{3,60}$/', $usuario) ||
        strtolower($usuario) === 'admin' ||
        strlen($password) < 12 ||
        strlen($password) > 128 ||
        !in_array($rol, ['ADMIN', 'OBSERVADOR'], true)
    ) {

        $error = 'Verifica los datos ingresados. La contraseña debe tener al menos 12 caracteres.';

    } else {

        /*
        |--------------------------------------------------------------------------
        | REGISTRAR ACCESO
        |--------------------------------------------------------------------------
        */

        try {

            $sql = "
                INSERT INTO Documentacion_Accesos (
                    Id_Empleado,
                    Correo,
                    Usuario,
                    Password_Hash,
                    Rol
                )
                VALUES (?, ?, ?, ?, ?)
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                $idEmpleado,
                $correo,
                $usuario,
                password_hash($password, PASSWORD_DEFAULT),
                $rol
            ]);

            $success = 'La cuenta se registró correctamente.';

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $error = 'No fue posible registrar la cuenta. Verifica que el empleado exista y que los datos no estén duplicados.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| CONSULTAR EMPLEADOS
|--------------------------------------------------------------------------
*/

$sqlEmployees = "
    SELECT
        e.Id_Empleado,
        e.Nombre_Empleado,
        a.Nombre AS Area

    FROM Empleados e

    LEFT JOIN Areas a
        ON a.Id_Area = e.Id_Area

    WHERE e.Activo = 1

    ORDER BY e.Nombre_Empleado ASC
";

$employees = $pdo
    ->query($sqlEmployees)
    ->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| CONSULTAR CUENTAS REGISTRADAS
|--------------------------------------------------------------------------
*/

$sqlAccounts = "
    SELECT
        ac.Id_Acceso,
        ac.Usuario,
        ac.Correo,
        ac.Rol,
        ac.Activo,

        e.Nombre_Empleado,

        ar.Nombre AS Area,

        p.Puesto

    FROM Documentacion_Accesos ac

    INNER JOIN Empleados e
        ON e.Id_Empleado = ac.Id_Empleado

    LEFT JOIN Areas ar
        ON ar.Id_Area = e.Id_Area

    LEFT JOIN Documentacion_Perfiles p
        ON p.Id_Empleado = e.Id_Empleado

    ORDER BY e.Nombre_Empleado ASC
";

$accounts = $pdo
    ->query($sqlAccounts)
    ->fetchAll(PDO::FETCH_ASSOC);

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
        Administrar accesos | Documentación
    </title>

    <!-- CSS CORRECTO -->

    <link
        rel="stylesheet"
        href="../assets/css/style.css?v=3.0"
    >

</head>

<body class="doc-login doc-accounts-page">

    <main class="doc-accounts-container">

        <!-- ENCABEZADO -->

        <header class="doc-accounts-header">

            <a
                href="index.php"
                class="doc-back-link"
            >
                ← Volver a expedientes
            </a>

            <div class="doc-accounts-title">

                <div>

                    <h1>Administrar accesos</h1>

                    <p>
                        Gestiona los permisos de administradores
                        y observadores del módulo Documentación.
                    </p>

                </div>

                <span class="doc-admin-badge">
                    Administrador
                </span>

            </div>

        </header>


        <!-- MENSAJES -->

        <?php if ($error !== ''): ?>

            <div class="doc-error" role="alert">

                <?= docEsc($error) ?>

            </div>

        <?php endif; ?>


        <?php if ($success !== ''): ?>

            <div class="doc-success" role="status">

                <?= docEsc($success) ?>

            </div>

        <?php endif; ?>


        <!-- REGISTRAR ACCESO -->

        <section class="doc-card">

            <div class="doc-section-header">

                <h2>Registrar nuevo acceso</h2>

                <p>
                    Selecciona un empleado y configura
                    sus credenciales y permisos.
                </p>

            </div>

            <form
                method="POST"
                action="accounts.php"
                class="doc-profile-form"
            >

                <input
                    type="hidden"
                    name="csrf"
                    value="<?= docEsc(docCsrf()) ?>"
                >

                <!-- EMPLEADO -->

                <div class="doc-form-group">

                    <label for="empleado">
                        Empleado
                    </label>

                    <select
                        id="empleado"
                        name="empleado"
                        required
                    >

                        <option value="">
                            Selecciona un empleado
                        </option>

                        <?php foreach ($employees as $employee): ?>

                            <option
                                value="<?= (int) $employee['Id_Empleado'] ?>"
                            >

                                <?= docEsc($employee['Nombre_Empleado']) ?>

                                -
                                <?= docEsc($employee['Area'] ?? 'Sin área') ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <!-- CORREO -->

                <div class="doc-form-group">

                    <label for="correo">
                        Correo electrónico
                    </label>

                    <input
                        type="email"
                        id="correo"
                        name="correo"
                        placeholder="correo@empresa.com"
                        maxlength="160"
                        required
                    >

                </div>


                <!-- USUARIO -->

                <div class="doc-form-group">

                    <label for="usuario">
                        Nombre de usuario
                    </label>

                    <input
                        type="text"
                        id="usuario"
                        name="usuario"
                        placeholder="Nombre de usuario"
                        minlength="3"
                        maxlength="60"
                        required
                    >

                </div>


                <!-- CONTRASEÑA -->

                <div class="doc-form-group">

                    <label for="password">
                        Contraseña inicial
                    </label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Mínimo 12 caracteres"
                        minlength="12"
                        maxlength="128"
                        autocomplete="new-password"
                        required
                    >

                </div>


                <!-- ROL -->

                <div class="doc-form-group">

                    <label for="rol">
                        Rol de acceso
                    </label>

                    <select
                        id="rol"
                        name="rol"
                        required
                    >

                        <option value="OBSERVADOR">
                            Observador
                        </option>

                        <option value="ADMIN">
                            Administrador
                        </option>

                    </select>

                </div>


                <!-- GUARDAR -->

                <div class="doc-form-actions">

                    <button
                        type="submit"
                        class="doc-btn"
                    >
                        Crear acceso
                    </button>

                </div>

            </form>

        </section>


        <!-- CUENTAS REGISTRADAS -->

        <section class="doc-card">

            <div class="doc-section-header">

                <h2>Cuentas registradas</h2>

                <p>
                    Usuarios autorizados para acceder
                    al módulo de Documentación.
                </p>

            </div>

            <div class="doc-table-wrap">

                <table>

                    <thead>

                        <tr>
                            <th>Empleado</th>
                            <th>Área</th>
                            <th>Puesto</th>
                            <th>Usuario</th>
                            <th>Correo</th>
                            <th>Rol</th>
                            <th>Estado</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($accounts)): ?>

                            <tr>

                                <td
                                    colspan="7"
                                    class="doc-empty-state"
                                >
                                    No hay cuentas adicionales registradas.
                                </td>

                            </tr>

                        <?php else: ?>

                            <?php foreach ($accounts as $account): ?>

                                <tr>

                                    <td>
                                        <?= docEsc($account['Nombre_Empleado']) ?>
                                    </td>

                                    <td>
                                        <?= docEsc($account['Area'] ?? 'Sin área') ?>
                                    </td>

                                    <td>
                                        <?= docEsc($account['Puesto'] ?? 'Sin registrar') ?>
                                    </td>

                                    <td>
                                        <?= docEsc($account['Usuario']) ?>
                                    </td>

                                    <td>
                                        <?= docEsc($account['Correo']) ?>
                                    </td>

                                    <td>

                                        <?php if ($account['Rol'] === 'ADMIN'): ?>

                                            <span class="doc-role-admin">
                                                Administrador
                                            </span>

                                        <?php else: ?>

                                            <span class="doc-role-observer">
                                                Observador
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <?php if ($account['Activo']): ?>

                                            <span class="doc-status active">
                                                Activo
                                            </span>

                                        <?php else: ?>

                                            <span class="doc-status inactive">
                                                Inactivo
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</body>

</html>
