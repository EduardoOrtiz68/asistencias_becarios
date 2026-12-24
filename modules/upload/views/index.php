<?php
declare(strict_types=1);
require_once __DIR__.'/../../../config/permissions.php';
requirePermissions(['upload.importar','empleados.ver','empleados.crear','departamentos.gestionar','sucursales.gestionar','documentos.estado'],'page');
$user=requireAuth();
$pageTitle='Importar practicantes';
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Importar practicantes</title>
<link rel="stylesheet" href="../assets/css/styles.css?v=1.1">
<link rel="stylesheet" href="../assets/css/batch.css?v=1">
</head>
<body class="app-shell">
<?php require __DIR__.'/../../../partials/navbar.php'; ?>
<main class="main-content up-main">
    <header class="up-header"><div><h1>Importar practicantes</h1><p>Importa empleados desde el formato Control de Practicantes.</p></div></header>
    <?php $uploadTab='empleados'; require __DIR__.'/../partials/import_tabs.php'; ?>
    <section class="up-card">
        <h2>Archivo Excel</h2>
        <form id="upForm">
            <input type="hidden" id="upCsrf" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <label class="up-drop" id="upDrop" for="upFile">
                <i class="fi fi-rr-file-excel" aria-hidden="true"></i>
                <strong>Selecciona o arrastra tu archivo Excel</strong>
                <span id="upFileName">.xlsx · Máximo 5 MB y 1000 practicantes</span>
                <input type="file" name="excel" id="upFile" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
            </label>
            <div class="up-actions-group">
                <div class="up-actions">
                    <a class="up-btn outline-danger" id="upDownloadTemplate" href="../assets/EjemploSubirPracticantes.xlsx" download="EjemploSubirPracticantes.xls">Descargar Plantilla Excel</a>
                </div>
                <div class="up-actions">
                    <button class="up-btn primary" id="upAnalyze" type="submit">Analizar Excel</button>
                </div>
            </div>
        </form>
        <p class="up-hint">No se asignarán horarios ni se modificarán empleados existentes. Revisa los datos antes de confirmar.</p>
    </section>
    <p class="up-message" id="upMessage" role="status" aria-live="polite"></p>
    <section id="upPreview" hidden>
        <div class="up-stats">
            <article><span>Empleados nuevos</span><strong id="upNew">0</strong></article>
            <article><span>Existentes / omitidos</span><strong id="upExisting">0</strong></article>
            <article><span>Filas con errores</span><strong id="upErrors">0</strong></article>
            <article><span>Áreas nuevas</span><strong id="upAreas">0</strong></article>
            <article><span>Sucursales nuevas</span><strong id="upBranches">0</strong></article>
        </div>
        <section class="up-card up-results">
            <div class="up-card-head"><div><h2>Vista previa</h2><p id="upInfo"></p></div><label>Mostrar <select id="upFilter"><option value="all">Todas</option><option value="crear">Nuevos</option><option value="omitir">Existentes</option><option value="error">Errores</option></select></label></div>
            <div class="up-scroll"><table><thead><tr><th>Fila</th><th>Practicante</th><th>Institución / escolaridad</th><th>Sucursal / área</th><th>Ingreso / término</th><th>Horas requeridas</th><th>Documentación</th><th>Observaciones</th><th>Acción</th></tr></thead><tbody id="upRows"></tbody></table></div>
            <div class="up-footer"><p>Los estados de documentos no crean archivos digitales.</p><button type="button" class="up-btn primary" id="upConfirm" disabled>Confirmar importación</button></div>
        </section>
    </section>
    <section id="upDone" class="up-card" hidden>
        <h2>Resultado de la importación</h2><p id="upDoneSummary"></p>
        <div class="up-scroll"><table><thead><tr><th>Fila</th><th>Practicante</th><th>Resultado</th><th>Clave generada</th></tr></thead><tbody id="upDoneRows"></tbody></table></div>
        <div class="up-actions"><a class="up-btn" href="../../employees/views/index.php">Ir a empleados</a><a class="up-btn" href="../../dashboard/views/index.php">Ver dashboard</a></div>
    </section>
</main>
<script src="../assets/js/upload.js?v=1" defer></script>
</body>
</html>
