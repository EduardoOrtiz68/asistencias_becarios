<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../config/permissions.php';

requirePermission('usuarios.administrar', 'page');

$pageTitle = 'Usuarios';

$user = requireAuth();

$canManageRoles = hasPermission('roles.administrar');

?>
<!doctype html>
<html lang="es">

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width,initial-scale=1"
    >

    <title>Usuarios y permisos</title>

    <link rel="stylesheet" href="../assets/css/styles.css">

    <style>

        .acl-catalog {
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid #dddddd;
        }

        .acl-catalog-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin: 15px 0;
        }

        .acl-catalog-summary article {
            background: #f5f5f5;
            border: 1px solid #e5e5e5;
            border-radius: 8px;
            padding: 15px;
        }

        .acl-catalog-summary strong {
            display: block;
            font-size: 25px;
            margin-top: 8px;
        }

        .acl-catalog-group {
            border: 1px solid #dddddd;
            border-radius: 7px;
            margin-bottom: 8px;
        }

        .acl-catalog-group summary {
            padding: 14px;
            cursor: pointer;
            font-weight: bold;
        }

        .acl-catalog-permission {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: 12px 15px;
            border-top: 1px solid #eeeeee;
        }

        .acl-catalog-permission small {
            display: block;
            margin-top: 5px;
            color: #777777;
            overflow-wrap: anywhere;
        }

        .acl-catalog-reserved {
            color: #9e102b;
            background: #ffe5e9;
            border-radius: 5px;
            padding: 5px 8px;
            font-size: 11px;
        }

        .acl-catalog-missing {
            color: #8b5100;
            background: #fff2db;
            border-radius: 5px;
            padding: 5px 8px;
            font-size: 11px;
        }

        @media (max-width: 600px) {

            .acl-catalog-summary {
                grid-template-columns: 1fr;
            }

        }

    </style>

</head>

<body class="app-shell">

<?php require __DIR__ . '/../../../partials/navbar.php'; ?>

<main class="main-content acl-main">


    <!-- ENCABEZADO -->

    <header class="acl-header">

        <div>

            <h1>Usuarios y permisos</h1>

            <p>Administra el acceso al sistema de asistencia.</p>

        </div>

        <button
            class="acl-btn primary"
            id="newUser"
            type="button"
        >
            + Nuevo usuario
        </button>

    </header>


    <!-- ESTADÍSTICAS -->

    <div class="acl-stats">

        <article>
            <span>Usuarios</span>
            <strong id="totalUsers">0</strong>
        </article>

        <article>
            <span>Activos</span>
            <strong id="activeUsers">0</strong>
        </article>

        <article>
            <span>Inactivos</span>
            <strong id="inactiveUsers">0</strong>
        </article>

        <article>
            <span>Roles</span>
            <strong id="totalRoles">0</strong>
        </article>

    </div>


    <!-- PESTAÑAS -->

    <nav class="acl-tabs" aria-label="Secciones">

        <button
            type="button"
            data-tab="users"
            aria-pressed="true"
        >
            Usuarios
        </button>

        <button
            type="button"
            data-tab="roles"
            aria-pressed="false"
        >
            Roles y permisos
        </button>

        <button
            type="button"
            data-tab="audit"
            aria-pressed="false"
        >
            Auditoría
        </button>

    </nav>

    <p
        id="pageMessage"
        class="acl-message"
        role="status"
    ></p>


    <!-- USUARIOS -->

    <section class="acl-card" id="panel-users">

        <div class="acl-card-head">

            <h2>Cuentas del sistema</h2>

            <div class="acl-filters">

                <input
                    type="search"
                    id="searchUsers"
                    placeholder="Buscar usuario…"
                    aria-label="Buscar usuario"
                >

                <select
                    id="filterStatus"
                    aria-label="Filtrar estado"
                >

                    <option value="all">Todos los estados</option>

                    <option value="1" selected>Activos</option>

                    <option value="0">Inactivos</option>

                </select>

            </div>

        </div>

        <div class="acl-table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Usuario</th>
                        <th>Rol</th>
                        <th>Estado</th>
                        <th>Excepciones</th>
                        <th>Acciones</th>
                    </tr>
                </thead>

                <tbody id="usersTable"></tbody>

            </table>

        </div>

    </section>


    <!-- ROLES Y PERMISOS -->

    <section class="acl-card" id="panel-roles" hidden>


        <!-- CATÁLOGO DE PERMISOS -->

        <div class="acl-catalog">

            <div class="acl-card-head">

                <h2>Catálogo de permisos</h2>

                <?php if ($canManageRoles): ?>

                    <button
                        id="syncPermissions"
                        type="button"
                        class="acl-btn primary"
                    >
                        Sincronizar permisos
                    </button>

                <?php endif; ?>

            </div>

            <div class="acl-catalog-summary">

                <article>
                    <span>Permisos registrados</span>
                    <strong id="totalPermissions">0</strong>
                </article>

                <article>
                    <span>Permisos reservados</span>
                    <strong id="reservedPermissions">0</strong>
                </article>

                <article>
                    <span>Permisos faltantes</span>
                    <strong id="missingPermissions">0</strong>
                </article>

            </div>

            <p
                id="catalogMessage"
                class="acl-message"
                role="status"
            ></p>

            <div id="permissionCatalog"></div>

        </div>


        <!-- LISTADO DE ROLES -->

        <div class="acl-card-head">

            <h2>Roles y permisos</h2>

            <button
                id="newRole"
                type="button"
                class="acl-btn primary"
            >
                + Nuevo rol
            </button>

        </div>

        <div id="rolesList" class="acl-roles"></div>

    </section>


    <!-- AUDITORÍA -->

    <section class="acl-card" id="panel-audit" hidden>

        <div class="acl-card-head">

            <h2>Últimos 100 cambios</h2>

        </div>

        <div class="acl-table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Usuario</th>
                        <th>Acción</th>
                        <th>Objetivo</th>
                        <th>Detalles</th>
                    </tr>
                </thead>

                <tbody id="auditTable"></tbody>

            </table>

        </div>

    </section>

</main>


<!-- MODAL DE USUARIO -->

<dialog class="acl-dialog" id="userDialog">

    <form id="userForm">

        <header>

            <h2 id="userTitle">Nuevo usuario</h2>

            <button
                type="button"
                data-close="userDialog"
                class="acl-btn"
                aria-label="Cerrar"
            >
                ✕
            </button>

        </header>

        <div class="acl-dialog-body">

            <div class="acl-fields">

                <label>
                    Usuario
                    <input
                        name="nombre_usuario"
                        maxlength="30"
                        required
                        autocomplete="off"
                    >
                </label>

                <label>
                    Contraseña
                    <input
                        name="password"
                        type="password"
                        autocomplete="new-password"
                        minlength="12"
                        maxlength="72"
                        placeholder="Mínimo 12 caracteres"
                    >
                </label>

                <label>
                    Rol
                    <select
                        name="id_rol"
                        id="userRole"
                        required
                    ></select>
                </label>

                <label>
                    Estado

                    <select name="activo">
                        <option value="1">Activo</option>
                        <option value="0">Inactivo</option>
                    </select>

                </label>

            </div>

            <p class="acl-help">
                Al editar, deja la contraseña vacía para conservarla.
                Al desactivar una cuenta, sus sesiones quedan invalidadas.
            </p>

            <h3>Permisos individuales</h3>

            <p class="acl-help">
                Heredar usa el permiso del rol. Permitir o denegar
                sustituye el permiso del rol para este usuario.
            </p>

            <div
                id="userPermissions"
                class="acl-permissions"
            ></div>

        </div>

        <footer>

            <p
                id="userMessage"
                class="acl-error"
                role="alert"
            ></p>

            <button type="submit" class="acl-btn primary">
                Guardar usuario
            </button>

        </footer>

    </form>

</dialog>


<!-- MODAL DE ROLES -->

<dialog class="acl-dialog" id="roleDialog">

    <form id="roleForm">

        <header>

            <h2 id="roleTitle">Nuevo rol</h2>

            <button
                type="button"
                data-close="roleDialog"
                class="acl-btn"
                aria-label="Cerrar"
            >
                ✕
            </button>

        </header>

        <div class="acl-dialog-body">

            <div class="acl-fields">

                <label>
                    Nombre del rol
                    <input name="nombre" maxlength="60" required>
                </label>

                <label>
                    Descripción
                    <input name="descripcion" maxlength="255">
                </label>

            </div>

            <h3>Permisos del rol</h3>

            <div
                class="acl-permissions"
                id="rolePermissions"
            ></div>

        </div>

        <footer>

            <p
                id="roleMessage"
                class="acl-error"
                role="alert"
            ></p>

            <button type="submit" class="acl-btn primary">
                Guardar rol
            </button>

        </footer>

    </form>

</dialog>


<!-- MODAL DE AUDITORÍA -->

<dialog class="acl-dialog acl-small" id="auditDialog">

    <header>

        <h2>Detalle de modificación</h2>

        <button
            type="button"
            data-close="auditDialog"
            class="acl-btn"
            aria-label="Cerrar"
        >
            ✕
        </button>

    </header>

    <div class="acl-dialog-body">

        <pre id="auditDetail"></pre>

    </div>

</dialog>


<input
    type="hidden"
    id="aclCsrf"
    value="<?= e(csrfToken()) ?>"
>

<script src="../assets/js/users.js?v=2.0" defer></script>

<script src="../assets/js/permissions_catalog.js?v=2.0" defer></script>

</body>

</html>