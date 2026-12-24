<!--estilos de iconos de flaticon-->
<link rel="stylesheet" href="https://cdn-uicons.flaticon.com/2.6.0/uicons-regular-rounded/css/uicons-regular-rounded.css">
<link rel="stylesheet" href="https://cdn-uicons.flaticon.com/uicons-regular-rounded/css/uicons-regular-rounded.css">
<link rel="stylesheet" href="https://cdn-uicons.flaticon.com/uicons-solid-rounded/css/uicons-solid-rounded.css">


<!--estilos globales que se usaran en toda la web-->
<link rel="stylesheet" href="../../../public/css/styles.css?v=1.4">
<link rel="stylesheet" href="../../../public/css/panel.css?v=1.2">
<script src="../../../public/js/send_to_server.js?v=1.2"></script>
<script src="../../../public/js/styles.js?v=1.2"></script>

<link rel="stylesheet" href="../../../public/css/notification.css?v=1.2">
<script src="../../../public/js/notification.js?v=1.2"></script>


<header class="topbar">
    <div class="topbar-left">
        <div class="brand">
            <img
                src="../../../public/img/bravo-logo.png"
                alt="Bravo Montacargas"
            >
            <span>Portal de colaboradores</span>
        </div>
    </div>

    <nav>
        <a href="../../../modules/dashboard/views/index.php" class="active">
            Mi asistencia
        </a>
    </nav>
</header>

<div id="loading" class="loading-overlay" style="display: none;">
    <div class="loading-content">
        <div class="spinner"></div>
        <span>Cargando información...</span>
    </div>
</div>

<div class="app-layout">
    <aside class="sidebar" id="sidebar">
        <nav class="sidebar-nav">
            <a href="/registros/modules/dashboard/views/index.php" class="sidebar-link">
                <i class="fi fi-rr-dashboard"></i>
                Dashboard
            </a>
            <a href="../../../modules/employees/views/index.php" class="sidebar-link" title="Empleados">
                <i class="fi fi-rr-users"></i>
                <span class="link-text">Practicantes</span>
            </a>
            <a href="../../../modules/schedules/views/index.php" class="sidebar-link" title="Empleados">
                <i class="fi fi-rr-clock"></i>
                Horarios
            </a>
            <a href="../../../modules/revision/views/index.php" class="sidebar-link">
                <i class="fi fi-rr-clipboard-check"></i>
                Revisión
            </a>
            <a href="../../../modules/reports/views/index.php" class="sidebar-link">
                <i class="fi fi-rr-chart-pie-alt"></i>
                Reportes
            </a>
            <a href="../../../modules/users/views/index.php" class="sidebar-link">
                <i class="fi fi-rr-user"></i>
                Usuarios
            </a>
            <a href="/registros/modules/upload/views/index.php" class="sidebar-link">
                <i class="fi fi-rr-file-excel"></i>
                Importar Excel
            </a>
        </nav>

        <div class="sidebar-footer">
            <a href="../../../config/logout.php" class="sidebar-link logout-link" title="Salir">
                <i class="fi fi-rr-sign-out-alt"></i>
                <span class="link-text">Salir</span>
            </a>
        </div>
    </aside>

<!--
    NO CIERRES ESTE DIV YA QUE SERA CONCATENADO CON OTRON
    OTORS ESTILOS Y CONTENIDO DE PHP EN LAS WEBS. 
    SI CIERRAS ESTE DIV SE ARRUINARA LA VISTA EN TODAS LAS WEBS
-->

   