<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../config/auth.php';
$user = requireAuth();
$pageTitle = 'Empleados';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Empleados</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="../assets/css/employee-management.css?v=2.2">
</head>
<body class="app-shell">
    <?php require __DIR__ . '/../../../partials/navbar.php'; ?>

    <div id="loading" class="loading-overlay" style="display: none;">
        <div class="loading-content">
            <div class="spinner"></div>
            <span>Cargando información...</span>
        </div>
    </div>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1>Empleados</h1>
                <p>Administra el personal de tu empresa.</p>
            </div>
            <div class="page-header-actions">
                <button type="button" id="btnManageAreas" class="btn btn-ghost">
                    <i class="fi fi-rr-building"></i> Departamentos
                </button>
                <button type="button" id="btnManageBranches" class="btn btn-ghost">
                    <i class="fi fi-rr-building"></i> Sucursales
                </button>
                <button type="button" id="btnNewEmployee" class="btn btn-primary">
                    <i class="fi fi-rr-plus"></i> Nuevo empleado
                </button>
            </div>
        </div>

        <section class="statistics-grid">
            <article class="stat-card">
                <div class="stat-icon blue"><i class="fi fi-rr-users-alt"></i></div>
                <span>Total de empleados</span>
                <strong id="totalEmployees">0</strong>
            </article>
            <article class="stat-card">
                <div class="stat-icon green"><i class="fi fi-rr-check"></i></div>
                <span>Empleados activos</span>
                <strong id="activeEmployees">0</strong>
            </article>
            <article class="stat-card">
                <div class="stat-icon gray"><i class="fi fi-rr-cross-circle"></i></div>
                <span>Empleados inactivos</span>
                <strong id="inactiveEmployees">0</strong>
            </article>
        </section>

        <p id="statusMessage" class="status-message" role="status"></p>

        <section class="card">
            <div class="card-header">
                <h2>Personal registrado</h2>
                <div class="employee-list-filters">
                    <div class="search-container">
                        <i class="fi fi-rr-search"></i>
                        <input type="search" id="searchEmployee" placeholder="Buscar empleado..." aria-label="Buscar empleado">
                    </div>
                    <select id="filterEmployeeStatus" class="employee-status-filter" aria-label="Filtrar empleados por estado">
                        <option value="all">Todos</option>
                        <option value="1" selected>Activos</option>
                        <option value="0">Inactivos</option>
                    </select>
                </div>
            </div>

            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Clave</th><th>Nombre completo</th><th>Departamento</th>
                            <th>Sucursal</th><th>Correo electrónico</th><th>Estado</th><th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="employeesTable"></tbody>
                </table>
            </div>
        </section>
    </main>

    <dialog id="employeeModal" class="modal">
        <div class="modal-header">
            <h2 id="employeeModalTitle">Nuevo empleado</h2>
            <button type="button" id="btnCancelEmployee" class="icon-button" aria-label="Cerrar formulario">
                <i class="fi fi-rr-cross"></i>
            </button>
        </div>
        <form id="employeeForm">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" id="employeeId" name="id_empleado" value="">
            <div class="form-group">
                <label for="clave">Clave del empleado</label>
                <input type="text" id="clave" name="clave" placeholder="EMP001" maxlength="30" required>
                <p id="employeeKeyHelp" class="employee-help" hidden>Si cambias la clave, el QR anterior dejará de corresponder al empleado. Entrega el nuevo QR.</p>
            </div>
            <div class="form-group">
                <label for="nombre">Nombre completo</label>
                <input type="text" id="nombre" name="nombre" placeholder="Nombre del empleado" maxlength="120" required>
            </div>
            <div class="form-group">
                <label for="id_area">Departamento</label>
                <select id="id_area" name="id_area" required>
                    <option value="">Selecciona un departamento</option>
                </select>
            </div>
            <div class="form-group">
                <label for="id_sucursal">Sucursal</label>
                <select id="id_sucursal" name="id_sucursal" required></select>
            </div>
            <div class="form-group" id="employeeShiftGroup">
                <label for="id_turno">Horario de trabajo</label>
                <select id="id_turno" name="id_turno" required>
                    <option value="">Selecciona un horario</option>
                </select>
            </div>
            <p id="employeeShiftHelp" class="employee-help" hidden>El turno actual se conserva. Para cambiarlo, utiliza el módulo de <a href="/registros/modules/schedules/views/index.php">Horarios</a>.</p>
            <div class="form-group">
                <label for="email">Correo electrónico</label>
                <input type="email" id="email" name="email" maxlength="120" placeholder="empleado@empresa.com">
            </div>
            <fieldset class="employee-expediente"><legend>Periodo del empleado</legend>
                <div class="employee-date-grid">
                    <div class="form-group"><label for="fecha_ingreso">Fecha de ingreso</label><input type="date" id="fecha_ingreso" name="fecha_ingreso" min="1000-01-01" max="9999-12-31"></div>
                    <div class="form-group"><label for="fecha_termina">Fecha de término</label><input type="date" id="fecha_termina" name="fecha_termina" min="1000-01-01" max="9999-12-31"></div>
                </div>
                <p class="employee-help">Opcionales. No modifican la vigencia del turno ni las asistencias.</p>
            </fieldset>
            <fieldset class="employee-expediente"><legend>Expediente y estudios</legend><div class="form-group"><label for="horas_requeridas">Horas requeridas</label><input id="horas_requeridas" name="horas_requeridas" type="number" min="0" max="999.99" step="0.01"></div>
<div class="form-group"><label for="institucion">Institución</label><input id="institucion" name="institucion" type="text" maxlength="150"></div>
<div class="form-group"><label for="escolaridad">Escolaridad</label><input id="escolaridad" name="escolaridad" type="text" maxlength="100"></div>
<div class="form-group"><label for="expediente_entregado">Expediente entregado</label><select id="expediente_entregado" name="expediente_entregado"><option value="0">No</option><option value="1">Sí</option></select><p id="expediente_entregado_lock" class="employee-help" hidden>Hay archivos asociados; elimina todos antes de marcar No.</p></div>
<div class="form-group"><label for="seguro_medico_entregado">Seguro médico entregado</label><select id="seguro_medico_entregado" name="seguro_medico_entregado"><option value="0">No</option><option value="1">Sí</option></select><p id="seguro_medico_entregado_lock" class="employee-help" hidden>Hay archivos asociados; elimina todos antes de marcar No.</p></div>
<div class="form-group"><label for="carta_escolar_entregada">Carta escolar entregada</label><select id="carta_escolar_entregada" name="carta_escolar_entregada"><option value="0">No</option><option value="1">Sí</option></select><p id="carta_escolar_entregada_lock" class="employee-help" hidden>Hay archivos asociados; elimina todos antes de marcar No.</p></div>
<div class="form-group"><label for="observaciones">Observaciones</label><textarea id="observaciones" name="observaciones" rows="3" maxlength="10000"></textarea></div></fieldset>
            <p id="employeeFormMessage" class="form-error" role="alert"></p>
            <div class="modal-footer">
                <button type="submit" id="btnSaveEmployee" class="btn btn-primary">
                    <i class="fi fi-rr-check"></i>
                    <span id="employeeSaveLabel">Registrar empleado</span>
                </button>
            </div>
        </form>
    </dialog>

    <dialog id="branchesModal" class="modal branch-modal">
        <div class="modal-header">
            <h2>Sucursales</h2>
            <button type="button" id="btnCloseBranches" class="icon-button" aria-label="Cerrar">×</button>
        </div>
        <div class="areas-toolbar">
            <button type="button" id="btnNewBranch" class="btn btn-primary">Nueva sucursal</button>
        </div>
        <p id="branchesMessage" role="status"></p>
        <div class="table-container">
            <table class="data-table"><thead><tr><th>Nombre</th><th>Estado</th><th>Acciones</th></tr></thead><tbody id="branchesTable"></tbody></table>
        </div>
    </dialog>
    <dialog id="branchFormModal" class="modal">
        <div class="modal-header">
            <h2 id="branchTitle">Nueva sucursal</h2>
            <button type="button" id="btnCloseBranchForm" class="icon-button" aria-label="Cerrar">×</button>
        </div>
        <form id="branchForm">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrfToken()) ?>"
            >

            <input
                type="hidden"
                name="id_sucursal"
                id="branchId"
            >


            <!-- NOMBRE -->

            <div class="form-group">

                <label for="branchName">Nombre</label>

                <input
                    id="branchName"
                    name="nombre"
                    maxlength="100"
                    required
                >

            </div>


            <!-- ZONA HORARIA -->

            <div class="form-group">

                <label for="branchTimezone">Zona horaria</label>

                <select
                    id="branchTimezone"
                    name="zona_horaria"
                    required
                >

                    <option value="America/Mexico_City" selected>
                        Ciudad de México (Predeterminada)
                    </option>

                    <?php
                    $timezones = DateTimeZone::listIdentifiers(
                        DateTimeZone::PER_COUNTRY,
                        'MX'
                    );

                    foreach ($timezones as $timezone):

                        if ($timezone === 'America/Mexico_City') {
                            continue;
                        }

                        $label = str_replace(
                            '_',
                            ' ',
                            substr(
                                $timezone,
                                strrpos($timezone, '/') + 1
                            )
                        );
                    ?>

                        <option value="<?= e($timezone) ?>">
                            <?= e($label) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <p class="employee-help">
                    Determina la hora local utilizada para registrar
                    las entradas y salidas de los empleados de esta sucursal.
                </p>

            </div>


            <!-- ESTADO -->

            <div class="form-group">

                <label for="branchActive">Estado</label>

                <select id="branchActive" name="activo">

                    <option value="1">Activa</option>

                    <option value="0">Inactiva</option>

                </select>

            </div>


            <p class="employee-help">
                Desactivar conserva a los empleados vinculados
                y evita nuevas asignaciones.
            </p>

            <p
                id="branchFormMessage"
                class="form-error"
                role="alert"
            ></p>


            <div class="modal-footer">

                <button
                    type="submit"
                    id="btnSaveBranch"
                    class="btn btn-primary"
                >
                    Guardar sucursal
                </button>

            </div>

        </form>
    </dialog>
    <dialog id="qrModal" class="modal qr-modal">
        <div class="modal-header">
            <h2>Código QR</h2>
            <button type="button" id="btnCloseQR" class="icon-button" aria-label="Cerrar código QR">
                <i class="fi fi-rr-cross"></i>
            </button>
        </div>
        <div class="qr-content">
            <div id="employeeQRCode"></div>
            <h3 id="qrEmployeeName"></h3>
            <p id="qrEmployeeKey"></p>
            <button id="btnDownloadQR" type="button" class="btn btn-primary"><i class="fi fi-rr-download"></i> Descargar QR</button>
            <p id="qrDownloadMessage" role="status" class="employee-help"></p>
        </div>
    </dialog>

    <dialog id="dossierModal" class="modal dossier-modal" aria-labelledby="dossierTitle">
        <div class="dossier-header">
            <div><h2 id="dossierTitle">Documentos y firma</h2><p id="dossierSubtitle"></p></div>
            <button type="button" id="dossierClose" class="icon-button" aria-label="Cerrar ficha">×</button>
        </div>
        <div class="dossier-tabs" role="tablist" aria-label="Ficha documental">
            <button id="dossierDocumentsTab" type="button" role="tab" aria-selected="true" aria-controls="dossierDocuments" class="dossier-tab">Documentos</button>
            <button id="dossierSignatureTab" type="button" role="tab" aria-selected="false" aria-controls="dossierSignature" class="dossier-tab" tabindex="-1">Firma</button>
        </div>
        <p id="dossierMessage" class="dossier-message" role="status" aria-live="polite"></p>
        <input type="hidden" id="dossierCsrf" value="<?= e(csrfToken()) ?>">
        <section id="dossierDocuments" role="tabpanel" aria-labelledby="dossierDocumentsTab">
            <div class="dossier-upload">
                <div><h3>Subir documento</h3><p>PDF, JPG o PNG · hasta 10 MB por archivo</p></div>
                <form id="dossierUploadForm">
                    <label for="dossierType">Tipo de documento</label>
                    <select id="dossierType" name="tipo" required>
                        <option value="EXPEDIENTE">Expediente</option>
                        <option value="SEGURO_MEDICO">Seguro médico</option>
                        <option value="CARTA_ESCOLAR">Carta escolar</option>
                    </select>
                    <label for="dossierFile">Archivo</label>
                    <input id="dossierFile" type="file" name="archivo" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
                    <button id="dossierUpload" type="submit" class="btn btn-primary"><i class="fi fi-rr-upload"></i> Subir archivo</button>
                </form>
            </div>
            <div id="dossierFiles" class="dossier-groups"></div>
            <p class="dossier-help">Al subir un archivo se marca como entregado. El estado se conserva mientras exista al menos un archivo de ese tipo. Al borrar el último, se marca como no entregado.</p>
        </section>
        <section id="dossierSignature" role="tabpanel" aria-labelledby="dossierSignatureTab" hidden>
            <div class="dossier-sign-heading">
                <div><h3>Firma del empleado</h3><p id="signatureStatus"></p></div>
            </div>
            <div class="dossier-pad">
                <canvas id="signatureCanvas" width="900" height="300" aria-label="Área para dibujar la firma con el mouse o dedo"></canvas>
                <div class="dossier-sign-line" aria-hidden="true"></div>
                <span class="dossier-sign-label">Firma aquí</span>
            </div>
            <p class="dossier-help">Dibuja con el mouse o el dedo. Guarda la firma solamente con autorización de su titular para reutilizar sus trazos.</p>
            <div class="dossier-sign-actions">
                <button id="signatureUndo" type="button" class="btn btn-ghost">Deshacer</button>
                <button id="signatureClear" type="button" class="btn btn-ghost">Limpiar lienzo</button>
                <button id="signatureDelete" type="button" class="btn employee-deactivate">Eliminar firma guardada</button>
                <button id="signatureSave" type="button" class="btn btn-primary">Guardar firma</button>
            </div>
        </section>
    </dialog>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script src="../assets/js/employees.js?v=2.3" defer></script>
    <script src="../assets/js/employee-dossier.js?v=1.0" defer></script>
    <?php require __DIR__ . '/../partials/departaments.php'; ?>
</body>
</html>
