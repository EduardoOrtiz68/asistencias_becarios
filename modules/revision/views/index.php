<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../config/auth.php';

$user = requireAuth();

$pageTitle = 'Revisión';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Revisión de asistencias</title>

    <link rel="stylesheet" href="../assets/css/styles.css">

    <style>
        .rv-employee-filters {
            display: grid;
            gap: 12px;
            margin-bottom: 16px;
        }

        .rv-filter-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .rv-filter-group .rv-input {
            width: 100%;
            box-sizing: border-box;
        }
    </style>
</head>

<body class="app-shell">

    <?php require __DIR__ . '/../../../partials/navbar.php'; ?>

    <main class="main-content review-main">

        <header class="rv-header">
            <div>
                <h1>Revisión de asistencias</h1>

                <p>
                    Consulta la puntualidad, las horas registradas
                    y el historial de cada empleado.
                </p>
            </div>
        </header>

        <div class="rv-layout">

            <!-- LISTADO DE EMPLEADOS -->

            <aside class="rv-panel rv-employees">

                <div class="rv-panel-header">

                    <h2>Empleados</h2>

                    <span id="employeeCount" class="rv-muted"></span>

                </div>


                <!-- FILTROS DE EMPLEADOS -->

                <div class="rv-employee-filters">

                    <div class="rv-filter-group">

                        <label class="rv-label" for="employeeSearch">
                            Buscar empleado
                        </label>

                        <input
                            class="rv-input"
                            type="search"
                            id="employeeSearch"
                            placeholder="Nombre, clave o departamento"
                        >

                    </div>


                    <!-- ESTADO -->

                    <div class="rv-filter-group">

                        <label class="rv-label" for="employeeStatus">
                            Estado del empleado
                        </label>

                        <select
                            class="rv-input"
                            id="employeeStatus"
                        >
                            <option value="1" selected>Activos</option>
                            <option value="0">Inactivos</option>
                            <option value="">Todos</option>
                        </select>

                    </div>


                    <!-- DEPARTAMENTOS -->

                    <div class="rv-filter-group">

                        <label class="rv-label" for="employeeDepartment">
                            Departamento
                        </label>

                        <select
                            class="rv-input"
                            id="employeeDepartment"
                        >
                            <option value="">
                                Todos los departamentos
                            </option>
                        </select>

                    </div>

                </div>


                <!-- RESULTADOS -->

                <div
                    id="employeeList"
                    class="rv-employee-list"
                    aria-label="Empleados registrados"
                >
                    <p class="rv-muted">Cargando empleados...</p>
                </div>

            </aside>


            <!-- CONTENIDO PRINCIPAL -->

            <section
                class="rv-content"
                aria-label="Revisión del empleado"
            >

                <p
                    id="reviewStatus"
                    class="rv-status"
                    role="status"
                ></p>

                <div id="reviewEmpty" class="rv-panel rv-empty">

                    <h2>Selecciona un empleado</h2>

                    <p>
                        Elige un nombre en la lista para consultar
                        sus asistencias.
                    </p>

                </div>

                <div id="reviewDetails" hidden>


                    <!-- PERFIL DEL EMPLEADO -->

                    <section class="rv-panel rv-profile">

                        <div
                            class="rv-profile-avatar"
                            id="profileInitials"
                            aria-hidden="true"
                        ></div>

                        <div class="rv-profile-info">

                            <div class="rv-profile-title">

                                <h2 id="profileName"></h2>

                                <span
                                    id="profileStatus"
                                    class="rv-badge"
                                ></span>

                            </div>

                            <p id="profileMetadata"></p>

                            <p id="profileShift"></p>

                            <p
                                id="shiftWarning"
                                class="rv-warning"
                                hidden
                            >
                                Hay más de un turno vigente asociado.
                            </p>

                        </div>

                        <button
                            id="refreshReview"
                            class="rv-button rv-secondary"
                            type="button"
                        >
                            Actualizar
                        </button>

                    </section>


                    <!-- HORAS REGISTRADAS -->

                    <div class="rv-summary-header">

                        <h2>Horas registradas</h2>

                        <p>Solo jornadas con entrada y salida.</p>

                    </div>

                    <section
                        class="rv-hours-grid"
                        aria-label="Horas por período"
                    >

                        <article class="rv-panel rv-hour-card">

                            <h3>Esta semana</h3>

                            <strong id="weekHours">—</strong>

                            <span
                                id="weekRange"
                                class="rv-muted"
                            ></span>

                        </article>

                        <article class="rv-panel rv-hour-card">

                            <h3>Esta quincena</h3>

                            <strong id="fortnightHours">—</strong>

                            <span
                                id="fortnightRange"
                                class="rv-muted"
                            ></span>

                        </article>

                        <article class="rv-panel rv-hour-card">

                            <h3>Este mes</h3>

                            <strong id="monthHours">—</strong>

                            <span
                                id="monthRange"
                                class="rv-muted"
                            ></span>

                        </article>

                    </section>


                    <!-- ENTRADAS SIN SALIDA -->

                    <div
                        id="pendingWarning"
                        class="rv-notice"
                        hidden
                    >

                        <strong id="pendingCount"></strong>

                        <span>
                            Las entradas sin salida no se suman
                            a las horas trabajadas.
                        </span>

                    </div>


                    <!-- ASISTENCIA SEMANAL -->

                    <section class="rv-panel">

                        <div class="rv-panel-header">

                            <h2>Asistencia de esta semana</h2>

                            <span
                                id="weeklyDates"
                                class="rv-muted"
                            ></span>

                        </div>

                        <div class="rv-counters">

                            <div>
                                <strong id="daysPresent">0</strong>
                                <span>Días registrados</span>
                            </div>

                            <div>
                                <strong id="daysOnTime" class="rv-green">
                                    0
                                </strong>
                                <span>A tiempo</span>
                            </div>

                            <div>
                                <strong id="daysLate" class="rv-red">
                                    0
                                </strong>
                                <span>Con retardo</span>
                            </div>

                            <div>
                                <strong id="daysUnknown">0</strong>
                                <span>Sin evaluar</span>
                            </div>

                        </div>

                        <div class="rv-week" id="weeklyCards"></div>

                        <p class="rv-help">
                            La puntualidad se toma de la primera entrada
                            de cada día. Un día sin registro no se
                            clasifica automáticamente como falta.
                        </p>

                    </section>


                    <!-- HISTORIAL DE LLEGADAS -->

                    <section class="rv-panel">

                        <div class="rv-panel-header rv-history-head">

                            <h2>Historial de llegadas</h2>

                            <span
                                id="historyCount"
                                class="rv-muted"
                            ></span>

                        </div>


                        <form id="historyFilter" class="rv-filters">

                            <div>

                                <label class="rv-label" for="dateFrom">
                                    Desde
                                </label>

                                <input
                                    class="rv-input"
                                    type="date"
                                    id="dateFrom"
                                    required
                                >

                            </div>

                            <div>

                                <label class="rv-label" for="dateTo">
                                    Hasta
                                </label>

                                <input
                                    class="rv-input"
                                    type="date"
                                    id="dateTo"
                                    required
                                >

                            </div>

                            <button
                                type="submit"
                                class="rv-button rv-primary"
                            >
                                Consultar
                            </button>

                            <button
                                type="button"
                                class="rv-button rv-secondary"
                                id="resetDates"
                            >
                                Este mes
                            </button>

                        </form>


                        <div class="rv-table-wrap">

                            <table class="rv-table">

                                <thead>
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Entrada</th>
                                        <th>Salida</th>
                                        <th>Turno</th>
                                        <th>Horas</th>
                                        <th>Puntualidad</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>

                                <tbody id="historyTable"></tbody>

                            </table>

                        </div>


                        <div class="rv-pagination">

                            <button
                                id="prevPage"
                                type="button"
                                class="rv-button rv-secondary"
                            >
                                Anterior
                            </button>

                            <span id="pageText"></span>

                            <button
                                id="nextPage"
                                type="button"
                                class="rv-button rv-secondary"
                            >
                                Siguiente
                            </button>

                        </div>

                    </section>

                </div>

            </section>

        </div>

    </main>


    <!-- MODAL DE AJUSTE DE ASISTENCIA -->

    <dialog
        id="attendanceModal"
        class="rv-adjust-modal"
        aria-labelledby="adjustTitle"
    >

        <div class="rv-panel-header">

            <h2 id="adjustTitle">Editar entrada y salida</h2>

            <button
                type="button"
                id="closeAdjustment"
                class="rv-button rv-secondary"
                aria-label="Cerrar"
            >
                ×
            </button>

        </div>

        <p id="adjustEmployee" class="rv-muted"></p>

        <form id="adjustForm">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrfToken()) ?>"
            >

            <div class="rv-adjust-field">

                <label for="adjustEntry" class="rv-label">
                    Fecha y hora de entrada
                </label>

                <input
                    type="datetime-local"
                    id="adjustEntry"
                    class="rv-input"
                    step="1"
                    required
                >

            </div>

            <div class="rv-adjust-field">

                <label for="adjustExit" class="rv-label">
                    Fecha y hora de salida
                </label>

                <input
                    type="datetime-local"
                    id="adjustExit"
                    class="rv-input"
                    step="1"
                >

                <p class="rv-help">
                    Deja la salida vacía únicamente si sigue pendiente.
                </p>

            </div>

            <div class="rv-adjust-field">

                <label for="adjustReason" class="rv-label">
                    Motivo del ajuste (obligatorio)
                </label>

                <textarea
                    id="adjustReason"
                    class="rv-input"
                    rows="4"
                    maxlength="2000"
                    placeholder="Explica por qué se debe modificar el registro."
                    required
                ></textarea>

            </div>

            <div class="rv-notice">
                Solo se pueden ajustar registros de la semana actual.
                Se recalculará la puntualidad y se guardarán los
                cambios y su motivo en auditoría.
            </div>

            <p
                id="adjustMessage"
                class="rv-error"
                role="alert"
            ></p>

            <div class="rv-adjust-actions">

                <button
                    type="button"
                    id="cancelAdjustment"
                    class="rv-button rv-secondary"
                >
                    Cancelar
                </button>

                <button
                    type="submit"
                    id="saveAdjustment"
                    class="rv-button rv-primary"
                >
                    Guardar ajuste
                </button>

            </div>

        </form>

    </dialog>


    <!-- MODAL DE AUDITORÍA -->

    <dialog
        id="auditModal"
        class="rv-adjust-modal rv-audit-modal"
        aria-labelledby="auditTitle"
    >

        <div class="rv-panel-header">

            <h2 id="auditTitle">Historial de modificaciones</h2>

            <button
                type="button"
                id="closeAudit"
                class="rv-button rv-secondary"
                aria-label="Cerrar historial"
            >
                ×
            </button>

        </div>

        <p id="auditEmployee" class="rv-muted"></p>

        <p
            id="auditStatus"
            class="rv-muted"
            role="status"
        ></p>

        <div id="auditList" class="rv-audit-list"></div>

    </dialog>


    <script src="../assets/js/revision.js?v=2.2" defer></script>

</body>
</html>