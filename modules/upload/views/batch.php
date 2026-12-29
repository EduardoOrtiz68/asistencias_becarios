<?php
declare(strict_types=1);
require_once __DIR__.'/../../../config/permissions.php';
$kind=$_GET['tipo']??'horarios';
if(!is_string($kind)||!in_array($kind,['horarios','asistencias'],true)){http_response_code(404);exit('Sección no encontrada.');}
$shift=$kind==='horarios';
requirePermissions($shift?['upload.horarios','empleados.ver','horarios.ver','horarios.asignar']:['upload.asistencias','empleados.ver','asistencias.ver'],'page');
$user=requireAuth();$pageTitle=$shift?'Importar horarios':'Importar asistencias';$uploadTab=$kind;
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($pageTitle) ?></title>
<link rel="stylesheet" href="../assets/css/styles.css?v=1">
<link rel="stylesheet" href="../assets/css/batch.css?v=1">
</head>
<body class="app-shell">
<?php require __DIR__.'/../../../partials/navbar.php'; ?>
<main class="main-content up-main">
    <header class="up-header"><div><h1><?= e($pageTitle) ?></h1><p><?= $shift?'Asigna turnos existentes a varios empleados.':'Registra jornadas históricas desde todas las hojas del Excel.' ?></p></div></header>
    <?php require __DIR__.'/../partials/import_tabs.php'; ?>
    <section class="up-card">
        <form id="batchForm">
            <input type="hidden" name="csrf_token" id="batchCsrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="tipo" id="batchKind" value="<?= e($kind) ?>">
            <h2>Archivo Excel</h2>
            <label class="up-drop" for="batchFile">
                <i class="fi fi-rr-file-excel" aria-hidden="true"></i><strong>Selecciona tu archivo Excel</strong>
                <span>.xlsx · 5 MB · 3000 registros · 100 hojas</span>
                <input type="file" id="batchFile" name="excel" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
            </label>
            <?php if($shift): ?>
                <h3>Vigencia del turno</h3>
                <div class="up-batch-dates">
                    <label>Inicio<select name="inicio_modo" id="batchStartMode"><option value="ingreso">Fecha de ingreso de cada empleado</option><option value="fija">Fecha fija para todos</option></select></label>
                    <label id="batchStartLabel" hidden>Fecha inicial<input type="date" name="inicio" id="batchStart"></label>
                    <label>Fin<select name="fin_modo" id="batchEndMode"><option value="termino">Fecha de término de cada empleado (si existe)</option><option value="sin_fin">Sin fecha fin</option><option value="fija">Fecha fija para todos</option></select></label>
                    <label id="batchEndLabel" hidden>Fecha final<input type="date" name="fin" id="batchEnd"></label>
                </div>
                <p class="up-hint">
                    El turno debe existir y estar activo en el sistema. 
                    El sistema no cambia asignaciones solapadas ni crea turnos nuevos.
                    <br>
                    El objetivo principal es poder subir asignarle un horario a los practicantes de forma mas rapida y sencilla y no hacerlo uno por uno.
                </p>
            <?php else: ?>
                <p class="up-hint">
                    Cada hoja debe llevar el nombre completo en A1 (o primera fila con datos),
                     encabezados Día, Hora de entrada y Hora de salida en la siguiente fila, y 
                     después las jornadas. Primero importa los horarios vigentes porque los becarios necesitan tener un horario para calcular sus llegadas.
                    <br>
                    El objetivo es poder cargar la asistencia de los practicantes de forma masiva y más rapida. 
                </p>
            <?php endif; ?>

            <div class="up-actions-group">
                <div class="up-actions">
                    <a class="up-btn outline-danger" id="upDownloadHorarios" href="../assets/EjemploHorarios.xlsx" download="EjemploHorarios.xls">Plantilla Horarios</a>
                </div>
                <div class="up-actions">
                    <a class="up-btn outline-danger" id="upDownloadAsistencias" href="../assets/EjemploAsistencias.xlsx" download="EjemploAsistencias.xls">Plantilla Asistencias</a>
                </div>
                <div class="up-actions">
                    <button class="up-btn primary" id="batchAnalyze" type="submit">Analizar Excel</button>
                </div>
            </div>

        </form>
    </section>
    <p class="up-message" id="batchMessage" role="status" aria-live="polite"></p>
    <section id="batchPreview" hidden>
        <div class="up-stats up-batch-stats">
            <article><span>Registros nuevos</span><strong id="batchNew">0</strong></article>
            <article><span>Ya registrados</span><strong id="batchSkipped">0</strong></article>
            <article><span>Errores</span><strong id="batchErrors">0</strong></article>
            <article><span>Hojas leídas</span><strong id="batchSheets">0</strong></article>
        </div>
        <section class="up-card up-results">
            <div class="up-card-head"><div><h2>Vista previa</h2><p id="batchInfo"></p></div><label>Filtrar<select id="batchFilter"><option value="all">Todas</option><option value="crear">Nuevos</option><option value="omitir">Omitidos</option><option value="error">Errores</option></select></label></div>
            <div class="up-scroll"><table><thead><tr><th>Hoja / fila</th><th>Empleado</th><th>Horario</th><th><?= $shift?'Vigencia':'Entrada / salida' ?></th><th><?= $shift?'Estado':'Puntualidad' ?></th><th>Validación</th></tr></thead><tbody id="batchRows"></tbody></table></div>
            <div class="up-footer"><div class="up-actions"><button type="button" class="up-btn" id="batchPrev">Anterior</button><button type="button" class="up-btn" id="batchNext">Siguiente</button><span id="batchPage"></span></div><button type="button" class="up-btn primary" id="batchConfirm" disabled>Confirmar importación</button></div>
        </section>
    </section>
    <section class="up-card" id="batchDone" hidden><h2>Importación terminada</h2><p id="batchResult"></p><div class="up-actions"><a class="up-btn" href="../../schedules/views/index.php">Ir a horarios</a><a class="up-btn" href="../../revision/views/index.php">Ir a revisión</a></div></section>
</main>
<script src="../assets/js/batch.js?v=1.1d" defer></script>
</body>
</html>
