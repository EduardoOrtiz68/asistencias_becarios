<!-- Estilos de iconos de Flaticon -->
<link rel="stylesheet" href="https://cdn-uicons.flaticon.com/2.6.0/uicons-regular-rounded/css/uicons-regular-rounded.css">
<link rel="stylesheet" href="https://cdn-uicons.flaticon.com/uicons-regular-rounded/css/uicons-regular-rounded.css">

<!-- Estilos globales que se usarán en toda la web -->
<link rel="stylesheet" href="../../../public/css/panel.css?v=1.2">

<script src="../../../public/js/send_to_server.js?v=1.2"></script>
<script src="../../../public/js/styles.js?v=1.2"></script>

<header class="topbar">
    <div class="topbar-left">

        <button
            type="button"
            id="toggleSidebar"
            class="sidebar-toggle"
            aria-label="Abrir o cerrar menú"
        >
            <i class="fi fi-rr-menu-burger"></i>
        </button>

        <div class="brand">
            <img
                src="../../../public/img/bravo-logo.png"
                alt="Bravo Montacargas"
            >
            <span>Portal de colaboradores</span>
        </div>

    </div>

    <nav>
        <a href="dashboard.php" class="active">
            Mi asistencia
        </a>
    </nav>
</header>

<div class="app-layout">

    <aside class="sidebar" id="sidebar">

        <nav class="sidebar-nav">

            <!-- MÓDULO DE EMPLEADOS -->
            <a
                href="../../../modules/employees/views/employees.php"
                class="sidebar-link"
                title="Empleados"
            >
                <i class="fi fi-rr-users"></i>
                <span class="link-text">Empleados</span>
            </a>

            <!-- MÓDULO DE HORARIOS -->
            <a
                href="../../../modules/schedules/views/index.php"
                class="sidebar-link"
                title="Horarios"
            >
                <i class="fi fi-rr-clock"></i>
                <span class="link-text">Horarios</span>
            </a>

            <!-- MÓDULO DE REVISIÓN -->
            <a
                href="../../../modules/revision/views/index.php"
                class="sidebar-link"
                title="Revisión"
            >
                <i class="fi fi-rr-clipboard-check"></i>
                <span class="link-text">Revisión</span>
            </a>

            <!-- NUEVO MÓDULO DE DOCUMENTACIÓN -->
            <a
                href="../../../modules/documentation/views/index.php"
                class="sidebar-link"
                title="Documentación"
            >
                <i class="fi fi-rr-folder-open"></i>
                <span class="link-text">Documentación</span>
            </a>

            <!-- MÓDULO DE IMPORTACIÓN XLS -->

<a
    href="../../../modules/admin/apis/index.php"
    class="sidebar-link"
    title="Importación de datos"
>
    <i class="fi fi-rr-file-spreadsheet"></i>

    <span class="link-text">
        Importación de datos
    </span>
</a>

        </nav>

        <!-- CERRAR SESIÓN -->
        <div class="sidebar-footer">

            <a
                href="../../../config/logout.php"
                class="sidebar-link logout-link"
                title="Salir"
            >
                <i class="fi fi-rr-sign-out-alt"></i>
                <span class="link-text">Salir</span>
            </a>

        </div>

    </aside>

<!--
    NO CIERRES ESTE DIV, YA QUE SERÁ CONCATENADO
    CON OTROS ESTILOS Y CONTENIDO PHP EN LAS WEBS.

    SI CIERRAS ESTE DIV, SE ARRUINARÁ
    LA VISTA EN TODAS LAS WEBS.
-->