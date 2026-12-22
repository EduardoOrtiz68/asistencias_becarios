<?php
//Vemos si el usuario esta registrado
declare(strict_types=1);
require_once __DIR__ . '/../../../config/auth.php';
$user = requireAuth(); //if esta registrado obtenemos sus datos
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- ESTILOS GENERALES DE ESTA VISTA-->
    <link rel="stylesheet" href="../assets/css/styles.css">
</head>

<body class="app-shell">
    <!-- navbar y menu de apps-->
    <?php require __DIR__ . '/../../../partials/navbar.php'; ?>


    <!-- LOADING -->
    <div id="loading" class="loading-overlay" style="display: none;">
        <div class="loading-content">
            <div class="spinner"></div>
            <span>Cargando información...</span>
        </div>
    </div>


    <!-- CONTENIDO PRINCIPAL -->
    <main class="main-content">

        <!-- ENCABEZADO -->

        <div class="page-header">

            <div>

                <h1>Empleados</h1>

                <p>Administra el personal de tu empresa.</p>

            </div>

            <div class="page-header-actions">
                <button
                    type="button"
                    id="btnManageAreas"
                    class="btn btn-ghost"
                >
                    <i class="fi fi-rr-building"></i>
                    Departamentos
                </button>

                <button
                    type="button"
                    id="btnNewEmployee"
                    class="btn btn-primary"
                >
                    <i class="fi fi-rr-plus"></i>
                    Nuevo empleado
                </button>
            </div>

        </div>


        <!-- ESTADÍSTICAS -->
        <section class="statistics-grid">

            <article class="stat-card">

                <div class="stat-icon blue">
                    <i class="fi fi-rr-users-alt"></i>
                </div>

                <span>Total de empleados</span>

                <strong id="totalEmployees">0</strong>

            </article>

            <article class="stat-card">

                <div class="stat-icon green">
                    <i class="fi fi-rr-check"></i>
                </div>

                <span>Empleados activos</span>

                <strong id="activeEmployees">0</strong>

            </article>

            <article class="stat-card">
                <div class="stat-icon gray">
                    <i class="fi fi-rr-cross-circle"></i>
                </div>
                <span>Empleados inactivos</span>
                <strong id="inactiveEmployees">0</strong>
            </article>
        </section>


        <p id="statusMessage" class="status-message" role="status"></p>


        <!-- LISTADO DE EMPLEADOS -->

        <section class="card">
            <div class="card-header">
                <h2>Personal registrado</h2>
                <div class="search-container">
                    <i class="fi fi-rr-search"></i>
                    <input
                        type="search"
                        id="searchEmployee"
                        placeholder="Buscar empleado..."
                        aria-label="Buscar empleado"
                    >
                </div>
            </div>

            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Clave</th>
                            <th>Nombre completo</th>
                            <th>Departamento</th>
                            <th>Correo electrónico</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="employeesTable">

                        <!-- JavaScript renderiza los empleados -->

                    </tbody>
                </table>
            </div>
        </section>
    </main>


    <!-- MODAL NUEVO EMPLEADO -->
    <dialog id="employeeModal" class="modal">
        <div class="modal-header">
            <h2>Nuevo empleado</h2>
            <button
                type="button"
                id="btnCancelEmployee"
                class="icon-button"
                aria-label="Cerrar formulario"
            >
                <i class="fi fi-rr-cross"></i>
            </button>
        </div>

        <form id="employeeForm">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrfToken()) ?>"
            >

            <div class="form-group">
                <label for="clave">Clave del empleado</label>
                <input
                    type="text"
                    id="clave"
                    name="clave"
                    placeholder="EMP001"
                    maxlength="30"
                    required
                >
            </div>

            <div class="form-group">
                <label for="nombre">Nombre completo</label>
                <input
                    type="text"
                    id="nombre"
                    name="nombre"
                    placeholder="Nombre del empleado"
                    maxlength="120"
                    required
                >
            </div>

            <div class="form-group">
                <label for="id_area">Departamento</label>
                <select id="id_area" name="id_area" required>
                    <option value="">
                        Selecciona un departamento
                    </option>
                </select>
            </div>
            <div class="form-group">
                <label for="id_turno">Horario de trabajo</label>
                <select id="id_turno" name="id_turno" required>
                    <option value="">
                        Selecciona un horario
                    </option>
                </select>
            </div>

            <div class="form-group">
                <label for="email">Correo electrónico</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="120"
                    placeholder="empleado@empresa.com"
                >
            </div>

            <p id="employeeFormMessage" class="form-error" role="alert"></p>
            <div class="modal-footer">
                <button
                    type="submit"
                    id="btnSaveEmployee"
                    class="btn btn-primary"
                >
                    <i class="fi fi-rr-check"></i>
                    Registrar empleado
                </button>
            </div>
        </form>
    </dialog>


    <!-- MODAL CÓDIGO QR -->
    <dialog id="qrModal" class="modal qr-modal">
        <div class="modal-header">
            <h2>Código QR</h2>
            <button
                type="button"
                id="btnCloseQR"
                class="icon-button"
                aria-label="Cerrar código QR"
            >
                <i class="fi fi-rr-cross"></i>
            </button>
        </div>

        <div class="qr-content">
            <div id="employeeQRCode"></div>
            <h3 id="qrEmployeeName"></h3>
            <p id="qrEmployeeKey"></p>
        </div>

    </dialog>

    <!-- JAVASCRIPT QUE GENERA LOS QR -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

    <!-- JAVASCRIPT DE ESTA VISTA-->
    <script src="../assets/js/employees.js?v=1.3" defer></script>


    <?php require __DIR__ . '/../partials/departaments.php'; ?>
</body>
</html>