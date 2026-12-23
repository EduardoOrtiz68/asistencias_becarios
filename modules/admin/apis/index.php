<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../config/auth.php';
requireAuth();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Importación XLS | Bravo Montacargas</title>
    <link rel="stylesheet" href="../../../public/css/panel.css?v=1.2">
    <link rel="stylesheet" href="importacion.css?v=1.0">
</head>
<body class="app-shell">
    <?php require __DIR__ . '/../../../partials/navbar.php'; ?>
    <main class="main-content import-page" id="importApp">
        <header class="import-heading">
            <div><span class="import-eyebrow">ADMINISTRACIÓN DE DATOS</span><h1>Importación de archivos XLS</h1>
            <p>Convierte archivos de Excel a archivos legibles para la BD.</p></div>
            <span class="import-tag">Bravo Montacargas</span>
        </header>
        <div id="message" class="import-message" role="status" aria-live="polite" hidden></div>
        <section class="import-card">
            <div class="import-card-head"><span class="import-step">01</span><div><h2>Seleccionar archivo</h2><p>Únicamente archivos .xls, máximo 5 MB y 5,000 filas de datos.</p></div></div>
            <form id="uploadForm" enctype="multipart/form-data">
                <label for="archivo" class="import-drop"><span class="import-drop-icon">XLS</span><strong>Selecciona tu archivo de Excel</strong><small>Los datos se validan antes de importarlos.</small><input id="archivo" name="archivo" type="file" accept=".xls,application/vnd.ms-excel" required></label>
                <div class="import-actions"><button class="import-button" type="submit" id="previewBtn">Convertir y mostrar vista previa</button><span id="fileName" class="import-muted">Ningún archivo seleccionado</span></div>
            </form>
        </section>
        <section class="import-card" id="previewSection" hidden>
            <div class="import-card-head"><span class="import-step">02</span><div><h2>Vista previa del CSV</h2><p id="previewInfo">Primeras 20 filas</p></div></div>
            <div class="import-table-scroll"><table id="previewTable"><thead></thead><tbody></tbody></table></div>
            <div class="import-actions"><button type="button" class="import-button" id="importBtn">Guardar registros en la base de datos</button><span class="import-muted">Los encabezados originales se conservan en Datos_JSON.</span></div>
        </section>
        <section class="import-card">
            <div class="import-card-head"><span class="import-step">03</span><div><h2>Consultas SQL</h2><p>Solo consultas SELECT sobre Importacion_Registros. Máximo 100 resultados.</p></div></div>
            <form id="queryForm">
                <label for="sqlQuery" class="import-label">Consulta</label>
                <textarea id="sqlQuery" name="sql" spellcheck="false" rows="3">SELECT * FROM Importacion_Registros LIMIT 20</textarea>
                <div class="import-actions"><button class="import-button" type="submit" id="queryBtn">Ejecutar consulta</button><button class="import-button import-secondary" type="button" id="pendingBtn">Ver expedientes pendientes</button></div>
            </form>
            <div id="queryResult" hidden><h3>Resultados</h3><p id="queryCount" class="import-muted"></p><div class="import-table-scroll"><table id="resultTable"><thead></thead><tbody></tbody></table></div></div>
        </section>
    </main>
    </div><!-- Cierre de app-layout abierto por navbar.php -->
    <script src="importacion.js?v=1.0" defer></script>
</body>
</html>
