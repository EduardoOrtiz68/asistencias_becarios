<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../config/auth.php';
$user = requireAuth();
$pageTitle = 'Horarios';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Horarios | Sistema de Asistencia</title>
    <link rel="stylesheet" href="../../employees/assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body class="app-shell">
    <?php require __DIR__ . '/../../../partials/navbar.php'; ?>

    <main class="main-content schedules">
        <header class="schedule-header">
            <div>
                <h1>Horarios</h1>
                <p>Administra los turnos y asigna horarios a los empleados.</p>
            </div>
            <div class="schedule-actions">
                <button type="button" id="btnNewShift" class="btn btn-ghost">
                    <i class="fi fi-rr-clock"></i> Nuevo turno
                </button>
                <button type="button" id="btnNewAssignment" class="btn btn-primary">
                    <i class="fi fi-rr-plus"></i> Asignar horario
                </button>
            </div>
        </header>

        <section class="schedule-stats" aria-label="Resumen">
            <article class="schedule-stat"><span>Turnos activos</span><strong id="shiftCount">0</strong></article>
            <article class="schedule-stat"><span>Asignaciones vigentes</span><strong id="currentCount">0</strong></article>
            <article class="schedule-stat"><span>Empleados sin horario</span><strong id="unassignedCount">0</strong></article>
        </section>
        <p id="scheduleMessage" class="status-message" role="status"></p>

        <section class="card">
            <div class="card-header"><h2>Turnos disponibles</h2></div>
            <div class="table-container">
                <table class="data-table">
                    <thead><tr><th>Turno</th><th>Entrada</th><th>Salida</th><th>Tolerancia</th><th>Estado</th><th>Acciones</th></tr></thead>
                    <tbody id="shiftsTable"></tbody>
                </table>
            </div>
        </section>

        <section class="card">
            <div class="card-header schedule-assignment-header">
                <h2>Horarios de empleados</h2>
                <div class="schedule-actions">
                    <input type="search" id="searchSchedule" placeholder="Buscar empleado..." aria-label="Buscar empleado">
                    <select id="filterSchedule" aria-label="Filtrar por vigencia">
                        <option value="all">Todas las asignaciones</option>
                        <option value="current">Vigentes</option>
                        <option value="future">Próximas</option>
                        <option value="ended">Finalizadas</option>
                    </select>
                </div>
            </div>
            <div class="table-container">
                <table class="data-table">
                    <thead><tr><th>Empleado</th><th>Turno</th><th>Horario</th><th>Fecha inicio</th><th>Fecha fin</th><th>Estado</th><th>Acciones</th></tr></thead>
                    <tbody id="assignmentsTable"></tbody>
                </table>
            </div>
        </section>
    </main>

    <dialog id="shiftModal" class="modal schedule-modal">
        <div class="modal-header">
            <h2 id="shiftTitle">Nuevo turno</h2>
            <button type="button" id="btnCloseShift" class="icon-button" aria-label="Cerrar">×</button>
        </div>
        <form id="shiftForm">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="id_turno" id="shiftId">
            <div class="form-group">
                <label for="shiftName">Nombre del turno</label>
                <input id="shiftName" name="nombre" maxlength="60" placeholder="Ej. Matutino" required>
            </div>
            <div class="schedule-form-grid">
                <div class="form-group">
                    <label for="shiftStart">Hora de entrada</label>
                    <input type="time" id="shiftStart" name="hora_entrada" step="1" required>
                </div>
                <div class="form-group">
                    <label for="shiftEnd">Hora de salida</label>
                    <input type="time" id="shiftEnd" name="hora_salida" step="1" required>
                </div>
            </div>
            <div class="form-group">
                <label for="shiftTolerance">Tolerancia (minutos)</label>
                <input type="number" id="shiftTolerance" name="tolerancia" min="0" max="255" value="10" required>
            </div>
            <div class="form-group">
                <label for="shiftActive">Estado</label>
                <select id="shiftActive" name="activo">
                    <option value="1">Activo</option>
                    <option value="0">Inactivo</option>
                </select>
            </div>
            <p id="shiftMessage" class="form-error" role="alert"></p>
            <div class="modal-footer"><button type="submit" class="btn btn-primary" id="btnSaveShift">Guardar turno</button></div>
        </form>
    </dialog>

    <dialog id="assignmentModal" class="modal schedule-modal">
        <div class="modal-header">
            <h2 id="assignmentTitle">Asignar horario</h2>
            <button type="button" id="btnCloseAssignment" class="icon-button" aria-label="Cerrar">×</button>
        </div>
        <form id="assignmentForm">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="id_asignacion" id="assignmentId">
            <input type="hidden" name="id_empleado" id="assignmentEmployeeId">
            <div class="form-group">
                <label for="assignmentEmployee">Empleado</label>
                <select id="assignmentEmployee" required></select>
            </div>
            <div class="form-group">
                <label for="assignmentShift">Turno</label>
                <select id="assignmentShift" name="id_turno" required></select>
            </div>
            <div class="schedule-form-grid">
                <div class="form-group">
                    <label for="assignmentStart">Fecha inicio</label>
                    <input type="date" id="assignmentStart" name="fecha_inicio" required>
                </div>
                <div class="form-group">
                    <label for="assignmentEnd">Fecha fin (opcional)</label>
                    <input type="date" id="assignmentEnd" name="fecha_fin">
                </div>
            </div>
            <p class="schedule-help">Sin fecha fin, el horario permanece vigente. La fecha fin incluye ese día.</p>
            <p id="assignmentMessage" class="form-error" role="alert"></p>
            <div class="modal-footer"><button type="submit" id="btnSaveAssignment" class="btn btn-primary">Guardar horario</button></div>
        </form>
    </dialog>

    <script src="../assets/js/schedules.js?v=1.0" defer></script>
</body>
</html>
