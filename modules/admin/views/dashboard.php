<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../config/auth.php';
require_once __DIR__ . '/../../../config/db.php';

$user = requireAuth();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body>
    <?php require __DIR__ . '/../../../partials/navbar.php'; ?>

<div class="app-layout">

    <!-- CONTENIDO PRINCIPAL -->
    <main class="dashboard">

        <section class="welcome">

            <div class="welcome-info">

                <span class="eyebrow">
                    MI ESPACIO DE TRABAJO
                </span>

                <h1>
                    Mi asistencia
                </h1>

                <p>
                    Consulta tus horarios, horas trabajadas
                    y registros de asistencia.
                </p>

            </div>

            <div class="employee-profile">

                <img
                    src="images/icono-bm-usuario.png"
                    alt="Foto de perfil"
                >

                <div>
                    Eduardo | ITI
                </div>

            </div>

        </section>

        <!-- RESUMEN -->

        <section class="summary-grid">

            <article class="summary-card">
                <span>Horas trabajadas hoy</span>
                <strong id="horasHoy">0.00 h</strong>
                <small>Jornada actual</small>
            </article>

            <article class="summary-card">
                <span>Horas esta semana</span>
                <strong id="horasSemana">0.00 h</strong>
                <small>Semana actual</small>
            </article>

            <article class="summary-card">
                <span>Horas este mes</span>
                <strong id="horasMes">0.00 h</strong>
                <small>Mes actual</small>
            </article>

        </section>

        <!-- CALENDARIO Y DETALLES -->

        <section class="main-grid">

            <article class="card calendar-card">

                <div class="section-header">

                    <div>
                        <span class="eyebrow">
                            REGISTRO DE ASISTENCIA
                        </span>

                        <h2>Calendario laboral</h2>
                    </div>

                    <div class="calendar-navigation">

                        <button
                            type="button"
                            id="mesAnterior"
                            aria-label="Mes anterior"
                        >
                            ‹
                        </button>

                        <strong id="mesActual"></strong>

                        <button
                            type="button"
                            id="mesSiguiente"
                            aria-label="Mes siguiente"
                        >
                            ›
                        </button>

                    </div>

                </div>

                <div class="calendar-weekdays">
                    <span>Lun</span>
                    <span>Mar</span>
                    <span>Mié</span>
                    <span>Jue</span>
                    <span>Vie</span>
                    <span>Sáb</span>
                    <span>Dom</span>
                </div>

                <div
                    id="calendario"
                    class="calendar-grid"
                ></div>

                <div class="calendar-legend">
                    <span>
                        <i class="legend-dot worked"></i>
                        Con asistencia
                    </span>

                    <span>
                        <i class="legend-dot pending"></i>
                        Sin registro
                    </span>
                </div>

            </article>

            <aside class="side-column">

                <article class="card detail-card">

                    <span class="eyebrow">
                        DETALLE DE JORNADA
                    </span>

                    <h2 id="fechaSeleccionada">
                        Selecciona una fecha
                    </h2>

                    <div id="detalleAsistencia">
                        <p class="empty-state">
                            Selecciona un día del calendario
                            para consultar tus registros.
                        </p>
                    </div>

                </article>

                <article class="card credential-access">

                    <div class="credential-icon">▣</div>

                    <h2>Mi credencial digital</h2>

                    <p>
                        Consulta tu identificación
                        de Bravo Montacargas.
                    </p>

                    <a
                        href="/modules/admin/views/credencial.php"
                        target="_blank"
                        rel="noopener"
                        class="credential-button"
                    >
                        Ver mi credencial
                    </a>

                </article>

            </aside>

        </section>

    </main>

</div>

<script src="calendario.js"></script>

</body>
</html>