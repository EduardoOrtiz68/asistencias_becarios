<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../config/auth.php';
require_once __DIR__ . '/../../../config/permissions.php';
requirePermission('dashboard.ver','page'); //vemos si tiene este permiso 
$user = requireAuth();
$pageTitle = 'Dashboard';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | Control de asistencia</title>
    <link rel="stylesheet" href="../assets/css/styles.css?v=1.3">
    <link rel="stylesheet" href="../assets/css/documents.css?v=1.0">
</head>
<body class="app-shell">
    <?php require __DIR__ . '/../../../partials/navbar.php'; ?>
    <main class="main-content db-main">
        <header class="db-header">
            <div>
                <h1>Dashboard</h1>
                <p>Seguimiento de horas, horarios y documentación del personal.</p>
            </div>
            <button id="dbRefresh" type="button" class="db-button db-primary">Actualizar</button>
        </header>

        <section class="db-stats" aria-label="Resumen de empleados filtrados">
            <article class="db-card db-stat"><span>Empleados</span><strong id="statTotal">—</strong><small id="statActive">—</small></article>
            <article class="db-card db-stat"><span>Metas cumplidas</span><strong id="statComplete">—</strong><small>Empleados que alcanzaron su meta</small></article>
            <article class="db-card db-stat"><span>Metas pendientes</span><strong id="statPending">—</strong><small>Empleados con meta por cumplir</small></article>
            <article class="db-card db-stat"><span>Documentos pendientes</span><strong id="statDocs">—</strong><small>Empleados con documentación incompleta</small></article>
        </section>

        <section class="db-card db-filter-box" aria-label="Filtros de empleados">
            <div class="db-filter-heading"><h2>Buscar y filtrar</h2><button id="dbReset" type="button" class="db-button">Limpiar filtros</button></div>
            <div class="db-filters">
                <label class="db-search">Buscar empleado
                    <input type="search" id="dbSearch" placeholder="Identificador, ID o nombre" autocomplete="off">
                </label>
                <label>Sucursal<select id="dbBranch"><option value="">Todas</option></select></label>
                <label>Departamento<select id="dbArea"><option value="">Todos</option></select></label>
                <label>Estado<select id="dbStatus"><option value="">Todos</option><option value="1" selected>Activos</option><option value="0">Inactivos</option></select></label>
                <label>Avance<select id="dbProgress"><option value="">Todos</option><option value="completo">Meta cumplida</option><option value="pendiente">Meta pendiente</option><option value="sin_meta">Sin meta positiva</option></select></label>
                <label>Documentación<select id="dbDocs">
                    <option value="">Todos</option><option value="complete">Completa</option><option value="missing">Incompleta</option>
                    <option value="expediente">Falta expediente</option><option value="seguro">Falta seguro médico</option><option value="carta">Falta carta escolar</option>
                </select></label>
            </div>
            <details class="db-advanced">
                <summary>Más filtros</summary>
                <div class="db-filters">
                    <label>Institución<select id="dbInstitution"><option value="">Todas</option></select></label>
                    <label>Escolaridad<select id="dbEducation"><option value="">Todas</option></select></label>
                    <label>Turno<select id="dbShift"><option value="">Todos</option></select></label>
                    <label>Vigencia del turno<select id="dbShiftState"><option value="">Todas</option><option value="vigente">Vigente</option><option value="proximo">Próximo</option><option value="finalizado">Finalizado</option><option value="none">Sin asignación</option></select></label>
                    <label>Fecha de término<select id="dbEnding"><option value="">Todas</option><option value="next30">Próximos 30 días</option><option value="past">Ya terminó</option><option value="unlimited">Sin fecha fin (con ingreso)</option><option value="none">Sin fechas registradas</option></select></label>
                    <label>Entradas sin salida<select id="dbOpen"><option value="">Todas</option><option value="yes">Con entradas abiertas</option><option value="no">Sin entradas abiertas</option></select></label>
                </div>
            </details>
        </section>

        <section class="db-card db-table-card" aria-label="Listado de empleados">
            <div class="db-table-heading">
                <div><h2>Personal registrado</h2><p id="dbCount" role="status" aria-live="polite">Cargando...</p></div>
                <div class="db-controls">
                    <label>Ordenar por <select id="dbSort"><option value="name">Nombre A–Z</option><option value="key">Identificador A–Z</option><option value="progress">Mayor avance</option><option value="pending">Más horas pendientes</option><option value="end">Fecha de término</option><option value="start">Ingreso reciente</option></select></label>
                    <label>Por página <select id="dbSize"><option value="15">15</option><option value="30">30</option><option value="60">60</option></select></label>
                </div>
            </div>
            <p id="dbMessage" class="db-message" role="status" aria-live="polite"></p>
            <div class="db-table-scroll" tabindex="0" aria-label="Tabla desplazable de empleados">
                <table class="db-table">
                    <thead><tr>
                        <th scope="col">Identificador / empleado</th>
                        <th scope="col">Fecha ingreso</th>
                        <th scope="col">Fecha término</th>
                        <th scope="col">Horas requeridas</th>
                        <th scope="col">Horas trabajadas</th>
                        <th scope="col">Horas pendientes</th>
                        <th scope="col">% avance</th>
                        <th scope="col">Horario semanal</th>
                        <th scope="col">Expediente</th>
                        <th scope="col">Seguro médico</th>
                        <th scope="col">Carta escolar</th>
                        <th scope="col">Observaciones</th>
                        <th scope="col">Institución</th>
                        <th scope="col">Escolaridad</th>
                        <th scope="col">Sucursal</th>
                        <th scope="col">Departamento</th>
                        <th scope="col">Acciones</th>
                    </tr></thead>
                    <tbody id="dbRows"><tr><td colspan="17" class="db-empty">Cargando información…</td></tr></tbody>
                </table>
            </div>
            <div class="db-pagination">
                <span id="dbPageInfo">—</span>
                <div class="db-controls">
                    <button id="dbPrev" type="button" class="db-button" disabled>Anterior</button>
                    <button id="dbNext" type="button" class="db-button" disabled>Siguiente</button>
                </div>
            </div>
        </section>
        <p class="db-footnote">Las fechas de ingreso y término pertenecen al empleado y son independientes de las asignaciones de turnos. Las horas trabajadas acumulan todo el historial con entrada y salida, sin descontar descansos automáticamente. Los registros abiertos no cuentan hasta registrar la salida.</p>
        <p class="db-footnote" id="dbUpdated"></p>
    </main>

    <dialog id="dbNotesModal" class="db-dialog">
        <div class="db-dialog-header"><h2 id="dbNotesTitle">Observaciones</h2><button id="dbCloseNotes" type="button" class="db-button" aria-label="Cerrar observaciones">Cerrar</button></div>
        <p id="dbNotesText"></p>
    </dialog>

    <dialog id="dbEditModal" class="db-dialog db-editor" aria-labelledby="dbEditTitle">
        <div class="db-dialog-header">
            <h2 id="dbEditTitle">Editar empleado</h2>
            <button id="dbEditClose" type="button" class="db-button" aria-label="Cerrar formulario">Cerrar</button>
        </div>
        <form id="dbEditForm">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="id_empleado" id="dbEditId">
            <div class="db-edit-grid">
                <label>Identificador<input name="clave" maxlength="30" required></label>
                <label>Nombre completo<input name="nombre" maxlength="120" required></label>
                <label>Departamento<select name="id_area" required></select></label>
                <label>Sucursal<select name="id_sucursal"></select></label>
                <label class="db-edit-wide">Correo electrónico<input name="email" type="email" maxlength="120"></label>
            </div>
            <p class="db-edit-help">Si cambias el identificador, descarga un QR nuevo desde Empleados; el anterior dejará de corresponder al empleado.</p>
            <fieldset>
                <legend>Periodo y horas</legend>
                <div class="db-edit-grid">
                    <label>Fecha de ingreso<input name="fecha_ingreso" type="date" min="1000-01-01" max="9999-12-31"></label>
                    <label>Fecha de término<input name="fecha_termina" type="date" min="1000-01-01" max="9999-12-31"></label>
                    <label>Horas requeridas<input name="horas_requeridas" type="number" min="0" max="999.99" step="0.01"></label>
                </div>
            </fieldset>
            <fieldset>
                <legend>Expediente y estudios</legend>
                <div class="db-edit-grid">
                    <label>Institución<input name="institucion" maxlength="150"></label>
                    <label>Escolaridad<input name="escolaridad" maxlength="100"></label>
                    <label>Expediente entregado<select name="expediente_entregado"><option value="0">No</option><option value="1">Sí</option></select><small id="db_lock_expediente_entregado" class="db-edit-help" hidden>Elimina sus archivos antes de marcar No.</small></label>
                    <label>Seguro médico entregado<select name="seguro_medico_entregado"><option value="0">No</option><option value="1">Sí</option></select><small id="db_lock_seguro_medico_entregado" class="db-edit-help" hidden>Elimina sus archivos antes de marcar No.</small></label>
                    <label>Carta escolar entregada<select name="carta_escolar_entregada"><option value="0">No</option><option value="1">Sí</option></select><small id="db_lock_carta_escolar_entregada" class="db-edit-help" hidden>Elimina sus archivos antes de marcar No.</small></label>
                    <label class="db-edit-wide">Observaciones<textarea name="observaciones" rows="3" maxlength="10000"></textarea></label>
                </div>
            </fieldset>
            <p class="db-edit-help">El horario y el estado del empleado se conservan. Gestiona el turno en <a href="../../schedules/views/index.php">Horarios</a>.</p>
            <p id="dbEditMessage" role="alert"></p>
            <div class="db-edit-footer">
                <button id="dbEditCancel" type="button" class="db-button">Cancelar</button>
                <button id="dbEditSave" type="submit" class="db-button db-primary">Guardar cambios</button>
            </div>
        </form>
    </dialog>

    <dialog id="dbDocumentModal" class="db-dialog db-document-dialog" aria-labelledby="dbDocumentTitle">
        <div class="db-dialog-header">
            <div><h2 id="dbDocumentTitle">Documentación</h2><p class="db-sub" id="dbDocumentEmployee"></p></div>
            <button type="button" class="db-button" id="dbDocClose">Cerrar</button>
        </div>
        <div class="db-document-body">
            <nav class="db-document-tabs" aria-label="Tipo de documento">
                <button type="button" data-doc-type="EXPEDIENTE">Expediente</button>
                <button type="button" data-doc-type="SEGURO_MEDICO">Seguro médico</button>
                <button type="button" data-doc-type="CARTA_ESCOLAR">Carta escolar</button>
            </nav>
            <div class="db-document-summary"><div><strong id="dbDocState">—</strong><p id="dbDocStateHelp" class="db-sub"></p></div>
                <label id="dbDocStatusLabel">Estado de entrega<select id="dbDocStatus"><option value="0">Pendiente</option><option value="1">Entregado</option></select></label>
                <button type="button" class="db-button" id="dbDocSaveStatus">Actualizar estado</button>
            </div>
            <form id="dbDocUpload" class="db-document-upload">
                <label for="dbDocFile">Subir documento</label>
                <p class="db-sub">PDF, JPG o PNG · Máximo 10 MB por archivo</p>
                <input type="file" id="dbDocFile" accept="application/pdf,image/jpeg,image/png" required>
                <button type="submit" class="db-button2 db-primary2" id="dbDocUploadButton">Subir archivo</button>
                <small>Se guardará cifrado y marcará la entrega automáticamente.</small>
            </form>
            <h3>Archivos registrados</h3>
            <div id="dbDocFiles" class="db-document-files"></div>
            <p id="dbDocMessage" role="status" aria-live="polite"></p>
        </div>
    </dialog>
    <input type="hidden" id="dbDocCsrf" value="<?= e(csrfToken()) ?>">
    <script src="../assets/js/dashboard.js?v=1.4" defer></script>
</body>
</html>
