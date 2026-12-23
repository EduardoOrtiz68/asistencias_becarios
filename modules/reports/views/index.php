<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../config/auth.php';
$user = requireAuth();
$pageTitle = 'Reportes';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes de asistencia | Control de asistencia</title>
    <link rel="stylesheet" href="../assets/css/styles.css?v=1.0">
</head>
<body class="app-shell">
    <?php require __DIR__ . '/../../../partials/navbar.php'; ?>
    <main class="main-content rp-main">
        <header class="rp-header">
            <div><h1>Reportes de asistencia</h1><p>Consulta las jornadas registradas y genera reportes mensuales en PDF.</p></div>
        </header>
        <section class="rp-card rp-config">
            <h2>Configurar reporte</h2>
            <form id="reportForm">
                <div class="rp-filters">
                    <label>Mes del reporte<input id="reportMonth" name="mes" type="month" value="<?= e(date('Y-m')) ?>" max="<?= e(date('Y-m')) ?>" required></label>
                    <label>Tipo de reporte<select id="reportScope" name="alcance"><option value="global">Global · Todos los empleados</option><option value="empleado">Por empleado</option></select></label>
                    <label id="reportBranchGroup">Sucursal<select id="reportBranch" name="id_sucursal"><option value="">Todas las sucursales</option></select></label>
                    <div id="reportEmployeeGroup" class="rp-employee-group" hidden>
                        <label>Buscar empleado<input id="reportSearch" type="search" placeholder="Clave o nombre" autocomplete="off"></label>
                        <label>Empleado<select id="reportEmployee" name="id_empleado" disabled><option value="">Selecciona un empleado</option></select></label>
                    </div>
                </div>
                <fieldset class="rp-options"><legend>Contenido</legend>
                    <label><input id="reportEmpty" type="checkbox" checked> Incluir días sin registro y días futuros del mes</label>
                    <label><input id="reportSignatures" type="checkbox" checked> Reproducir firma registrada en los días con horas trabajadas</label>
                    <p>La firma se toma del expediente actual; no representa una firma capturada en esa fecha.</p>
                </fieldset>
                <div class="rp-buttons">
                    <button id="reportGenerate" type="submit" class="rp-button rp-primary" disabled><i class="fi fi-rr-document" aria-hidden="true"></i> Generar reporte</button>
                    <button id="reportDownload" type="button" class="rp-button" disabled><i class="fi fi-rr-download" aria-hidden="true"></i> Descargar PDF</button>
                </div>
            </form>
            <p id="reportMessage" class="rp-message" role="status" aria-live="polite"></p>
        </section>
        <section id="reportResult" hidden>
            <div class="rp-result-head"><div><h2 id="reportPeriod">Reporte mensual</h2><p id="reportCutoff"></p></div><span id="reportCount" class="rp-badge"></span></div>
            <div class="rp-summary">
                <article class="rp-card rp-metric"><span>Primera quincena</span><strong id="reportQ1">—</strong><small>Del día 1 al 15</small></article>
                <article class="rp-card rp-metric"><span>Segunda quincena</span><strong id="reportQ2">—</strong><small>Del día 16 al final del mes</small></article>
                <article class="rp-card rp-metric rp-total"><span>Total mensual</span><strong id="reportTotal">—</strong><small>Horas de jornadas cerradas</small></article>
            </div>
            <div id="reportEmployees" class="rp-employees"></div>
            <p class="rp-note">Las horas son tiempo real entre entrada y salida, sin descontar comidas y sin duplicar solapamientos. Las entradas sin salida no suman horas. Sin registro no equivale a falta. Las jornadas que cruzan medianoche se reparten por fecha.</p>
        </section>
    </main>
    <script src="../assets/js/report-pdf.js?v=1.0" defer></script>
    <script src="../assets/js/reports.js?v=1.0" defer></script>
</body>
</html>
