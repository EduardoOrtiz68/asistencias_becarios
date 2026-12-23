<?php
declare(strict_types=1);
require_once __DIR__.'/../../../config/permissions.php';
requirePermission('usuarios.administrar','page');
$pageTitle='Usuarios';
$user=requireAuth();
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Usuarios y permisos</title>
<link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body class="app-shell">
<?php require __DIR__.'/../../../partials/navbar.php'; ?>
<main class="main-content acl-main">
    <header class="acl-header"><div><h1>Usuarios y permisos</h1><p>Administra el acceso al sistema de asistencia.</p></div><button class="acl-btn primary" id="newUser" type="button">+ Nuevo usuario</button></header>
    <div class="acl-stats">
        <article><span>Usuarios</span><strong id="totalUsers">0</strong></article>
        <article><span>Activos</span><strong id="activeUsers">0</strong></article>
        <article><span>Inactivos</span><strong id="inactiveUsers">0</strong></article>
        <article><span>Roles</span><strong id="totalRoles">0</strong></article>
    </div>
    <nav class="acl-tabs" aria-label="Secciones">
        <button type="button" data-tab="users" aria-pressed="true">Usuarios</button>
        <button type="button" data-tab="roles" aria-pressed="false">Roles y permisos</button>
        <button type="button" data-tab="audit" aria-pressed="false">Auditoría</button>
    </nav>
    <p id="pageMessage" class="acl-message" role="status"></p>
    <section class="acl-card" id="panel-users">
        <div class="acl-card-head"><h2>Cuentas del sistema</h2><div class="acl-filters"><input type="search" id="searchUsers" placeholder="Buscar usuario…" aria-label="Buscar usuario"><select id="filterStatus" aria-label="Filtrar estado"><option value="all">Todos los estados</option><option value="1">Activos</option><option value="0">Inactivos</option></select></div></div>
        <div class="acl-table-wrap"><table><thead><tr><th>Usuario</th><th>Rol</th><th>Estado</th><th>Excepciones</th><th>Acciones</th></tr></thead><tbody id="usersTable"></tbody></table></div>
    </section>
    <section class="acl-card" id="panel-roles" hidden>
        <div class="acl-card-head"><h2>Roles y permisos</h2><button id="newRole" type="button" class="acl-btn primary">+ Nuevo rol</button></div>
        <div id="rolesList" class="acl-roles"></div>
    </section>
    <section class="acl-card" id="panel-audit" hidden>
        <div class="acl-card-head"><h2>Últimos 100 cambios</h2></div>
        <div class="acl-table-wrap"><table><thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Objetivo</th><th>Detalles</th></tr></thead><tbody id="auditTable"></tbody></table></div>
    </section>
</main>

<dialog class="acl-dialog" id="userDialog">
<form id="userForm">
    <header><h2 id="userTitle">Nuevo usuario</h2><button type="button" data-close="userDialog" class="acl-btn" aria-label="Cerrar">✕</button></header>
    <div class="acl-dialog-body">
        <div class="acl-fields">
            <label>Usuario<input name="nombre_usuario" maxlength="30" required autocomplete="off"></label>
            <label>Contraseña<input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" placeholder="Mínimo 12 caracteres"></label>
            <label>Rol<select name="id_rol" id="userRole" required></select></label>
            <label>Estado<select name="activo"><option value="1">Activo</option><option value="0">Inactivo</option></select></label>
        </div>
        <p class="acl-help">Al editar, deja la contraseña vacía para conservarla. Al desactivar una cuenta, sus sesiones quedan invalidadas.</p>
        <h3>Permisos individuales</h3><p class="acl-help">Heredar usa el permiso del rol. Permitir o denegar sustituye el permiso del rol para este usuario.</p>
        <div id="userPermissions" class="acl-permissions"></div>
    </div>
    <footer><p id="userMessage" class="acl-error" role="alert"></p><button type="submit" class="acl-btn primary">Guardar usuario</button></footer>
</form>
</dialog>

<dialog class="acl-dialog" id="roleDialog">
<form id="roleForm">
    <header><h2 id="roleTitle">Nuevo rol</h2><button type="button" data-close="roleDialog" class="acl-btn" aria-label="Cerrar">✕</button></header>
    <div class="acl-dialog-body">
        <div class="acl-fields"><label>Nombre del rol<input name="nombre" maxlength="60" required></label><label>Descripción<input name="descripcion" maxlength="255"></label></div>
        <h3>Permisos del rol</h3><div class="acl-permissions" id="rolePermissions"></div>
    </div>
    <footer><p id="roleMessage" class="acl-error" role="alert"></p><button type="submit" class="acl-btn primary">Guardar rol</button></footer>
</form>
</dialog>

<dialog class="acl-dialog acl-small" id="auditDialog"><header><h2>Detalle de modificación</h2><button type="button" data-close="auditDialog" class="acl-btn" aria-label="Cerrar">✕</button></header><div class="acl-dialog-body"><pre id="auditDetail"></pre></div></dialog>
<input type="hidden" id="aclCsrf" value="<?= e(csrfToken()) ?>">
<script src="../assets/js/users.js" defer></script>
</body></html>
