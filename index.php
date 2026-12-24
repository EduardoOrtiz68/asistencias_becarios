<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reloj Checador | Bravo Montacargas</title>
    <script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js" defer></script>
    <style>
        /* ==========================================
        BRAVO MONTACARGAS
        RELOJ CHECADOR
        ========================================== */
        :root {

            --rojo: #B50925;
            --rojo-oscuro: #8D0019;

            --negro: #171717;
            --blanco: #FFFFFF;

            --fondo: #F5F6F8;

            --gris: #777777;
            --borde: #E5E5E5;

            --verde: #087443;
            --verde-fondo: #E3F7EC;

            --error: #B50925;
            --error-fondo: #FFE5E9;

            --sombra:
                0 8px 30px rgba(0, 0, 0, 0.06);

        }

        /* ==========================================
   CONFIGURACIÓN GENERAL
========================================== */

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {

            min-height: 100vh;

            display: flex;
            flex-direction: column;

            background: var(--fondo);

            color: var(--negro);

            font-family:
                Arial,
                Helvetica,
                sans-serif;

            line-height: 1.5;

        }

        button,
        input {
            font: inherit;
        }

        button {
            cursor: pointer;
        }

        button:focus-visible,
        a:focus-visible,
        input:focus-visible {

            outline: 3px solid rgba(181, 9, 37, .35);
            outline-offset: 3px;

        }

        a {
            text-decoration: none;
        }

        /* ==========================================
   HEADER
========================================== */

        .header {

            width: 100%;

            background: white;

            border-bottom: 1px solid var(--borde);

            padding: 15px 5%;

            display: flex;

            justify-content: space-between;
            align-items: center;

            gap: 20px;

        }

        .header-brand {

            display: flex;
            align-items: center;

            gap: 20px;

        }

        .header-logo {

            width: 160px;
            height: 55px;

            object-fit: contain;

        }

        .header-title {

            border-left: 1px solid #DDDDDD;

            padding-left: 20px;

            color: var(--gris);

            font-size: 13px;

        }

        .header-nav {

            display: flex;
            align-items: center;

            gap: 20px;

        }

        .header-nav a {

            color: #555555;

            font-size: 13px;
            font-weight: bold;

        }

        .header-nav a:hover {
            color: var(--rojo);
        }

        .header-nav .active {
            color: var(--rojo);
        }

        /* ==========================================
   CONTENEDOR PRINCIPAL
========================================== */

        .main-container {

            width: 100%;

            max-width: 1100px;

            margin: 40px auto;

            padding: 0 25px;

            flex: 1;

        }

        /* ==========================================
   ENCABEZADO DEL MÓDULO
========================================== */

        .page-heading {

            text-align: center;

            margin-bottom: 30px;

        }

        .eyebrow {

            display: inline-block;

            color: var(--rojo);

            font-size: 11px;
            font-weight: 800;

            letter-spacing: 2px;

            margin-bottom: 10px;

        }

        .page-heading h1 {

            font-size: 32px;

            margin-bottom: 10px;

        }

        .page-heading p {

            color: var(--gris);

            font-size: 14px;

        }

        /* ==========================================
   TARJETA PRINCIPAL
========================================== */

        .attendance-card {

            width: 100%;

            max-width: 600px;

            margin: 0 auto;

            background: white;

            border: 1px solid var(--borde);

            border-radius: 18px;

            box-shadow: var(--sombra);

            overflow: hidden;

        }

        /* ==========================================
   RELOJ
========================================== */

        .clock-header {

            text-align: center;

            background:
                linear-gradient(135deg,
                    #171717,
                    #292929);

            padding: 30px 20px;

            color: white;

            border-bottom: 5px solid var(--rojo);

        }

        .clock-label {

            font-size: 11px;

            font-weight: bold;

            letter-spacing: 2px;

            color: #BBBBBB;

            margin-bottom: 10px;

        }

        .clock-time {

            font-size: clamp(36px, 7vw, 54px);

            font-weight: 800;

            letter-spacing: 2px;

            font-variant-numeric: tabular-nums;

            line-height: 1.2;

        }

        .clock-date {

            margin-top: 10px;

            color: #CCCCCC;

            font-size: 13px;

            text-transform: capitalize;

        }

        /* ==========================================
   CONTENIDO DE LA TARJETA
========================================== */

        .attendance-content {
            padding: 30px;
        }

        /* ==========================================
   PESTAÑAS
========================================== */

        .tabs {

            display: grid;

            grid-template-columns: 1fr 1fr;

            gap: 6px;

            padding: 5px;

            background: #F3F3F3;

            border-radius: 10px;

            margin-bottom: 28px;

        }

        .tab-btn {

            border: none;

            background: transparent;

            color: #666666;

            font-size: 13px;
            font-weight: bold;

            padding: 13px 10px;

            border-radius: 8px;

            transition: 0.2s;

        }

        .tab-btn:hover {
            color: var(--rojo);
        }

        .tab-btn.active {

            background: white;

            color: var(--rojo);

            box-shadow:
                0 2px 8px rgba(0, 0, 0, .08);

        }

        .tab-panel {
            display: none;
        }

        .tab-panel.active {
            display: block;
        }

        /* ==========================================
   TÍTULOS DE SECCIÓN
========================================== */

        .section-heading {

            text-align: center;

            margin-bottom: 25px;

        }

        .section-heading h2 {

            font-size: 20px;

            margin-bottom: 8px;

        }

        .section-heading p {

            color: var(--gris);

            font-size: 13px;

            line-height: 1.6;

        }

        /* ==========================================
   ESTADOS DE ASISTENCIA
========================================== */

        .status-box {

            display: none;

            text-align: center;

            padding: 22px;

            border-radius: 12px;

            margin-bottom: 22px;

            background: #F5F5F5;

            border: 1px solid var(--borde);

        }

        .status-box.visible {
            display: block;
        }

        .status-box[data-state="registrada"] {

            background: var(--verde-fondo);

            border-color: #BDE8CD;

        }

        .status-box[data-state="error"] {

            background: var(--error-fondo);

            border-color: #F1C4CB;

        }

        .status-badge {

            display: inline-block;

            padding: 6px 13px;

            border-radius: 20px;

            background: white;

            color: #666666;

            font-size: 11px;
            font-weight: bold;

            text-transform: uppercase;

            margin-bottom: 15px;

        }

        .status-box[data-state="registrada"] .status-badge {
            color: var(--verde);
        }

        .status-box[data-state="error"] .status-badge {
            color: var(--error);
        }

        .status-visual {

            width: 65px;
            height: 65px;

            margin: 0 auto 15px;

            display: grid;
            place-items: center;

            background: white;

            border-radius: 50%;

        }

        .spinner {

            width: 32px;
            height: 32px;

            border: 4px solid #E5E5E5;

            border-top-color: var(--rojo);

            border-radius: 50%;

            animation: spin .85s linear infinite;

        }

        .status-icon {

            display: none;

            font-size: 30px;
            font-weight: bold;

        }

        .status-box[data-state="registrada"] .spinner,
        .status-box[data-state="error"] .spinner {
            display: none;
        }

        .status-box[data-state="registrada"] .status-icon {

            display: block;

            color: var(--verde);

        }

        .status-box[data-state="error"] .status-icon {

            display: block;

            color: var(--error);

        }

        .status-title {

            font-size: 19px;

            margin-bottom: 8px;

        }

        .status-subtitle {

            font-size: 13px;

            color: var(--gris);

            line-height: 1.6;

        }

        /* ==========================================
   BOTONES
========================================== */

        .btn-primary,
        .btn-secondary {

            width: 100%;

            padding: 14px 18px;

            border: none;

            border-radius: 9px;

            font-size: 14px;
            font-weight: bold;

            transition: .2s;

        }

        .btn-primary {

            background: var(--rojo);

            color: white;

        }

        .btn-primary:hover {
            background: var(--rojo-oscuro);
        }

        .btn-secondary {

            background: #EEEEEE;

            color: var(--negro);

        }

        .btn-secondary:hover {
            background: #DDDDDD;
        }

        button:disabled {

            opacity: .6;

            cursor: not-allowed;

        }

        /* ==========================================
   ESCÁNER QR
========================================== */

        .qr-actions {

            display: flex;

            gap: 10px;

            margin-bottom: 20px;

        }

        .camera-wrapper {

            display: none;

            position: relative;

            width: 100%;

            aspect-ratio: 4 / 3;

            overflow: hidden;

            border-radius: 12px;

            background: #171717;

            border: 2px solid var(--borde);

            margin-bottom: 18px;

        }

        .camera-wrapper.active {
            display: block;
        }

        .camera-wrapper video {

            width: 100%;
            height: 100%;

            object-fit: cover;

            display: block;

        }

        .scan-frame {

            position: absolute;

            inset: 18%;

            border: 3px dashed rgba(255, 255, 255, .9);

            border-radius: 14px;

            pointer-events: none;

        }

        .scan-frame::after {

            content: "";

            position: absolute;

            inset: -3px;

            border: 3px solid var(--rojo);

            border-radius: 14px;

            opacity: .5;

        }

        .detected-url-box {

            background: #F8F8F8;

            border: 1px solid var(--borde);

            border-radius: 9px;

            padding: 13px;

            color: var(--gris);

            font-size: 12px;

            line-height: 1.6;

            overflow-wrap: anywhere;

        }

        .detected-url-box strong {
            color: var(--negro);
        }

        /* ==========================================
   FORMULARIO DE CREDENCIALES
========================================== */

        .form-group {

            margin-bottom: 20px;

            text-align: left;

        }

        .form-group label {

            display: block;

            font-size: 13px;

            font-weight: bold;

            margin-bottom: 8px;

        }

        .form-group input {

            width: 100%;

            padding: 14px;

            border: 1px solid #D5D5D5;

            border-radius: 9px;

            background: white;

            color: var(--negro);

            font-size: 14px;

            transition: .2s;

        }

        .form-group input:focus {

            outline: none;

            border-color: var(--rojo);

            box-shadow:
                0 0 0 3px rgba(181, 9, 37, .1);

        }

        .form-help {

            margin-top: 15px;

            text-align: center;

            color: var(--gris);

            font-size: 12px;

        }

        /* ==========================================
   FOOTER
========================================== */

        .footer {

            width: 100%;

            background: #171717;

            color: white;

            padding: 30px 5%;

        }

        .footer-content {

            max-width: 1200px;

            margin: 0 auto;

            display: flex;

            justify-content: space-between;
            align-items: center;

            gap: 20px;

        }

        .footer-brand strong {

            font-size: 13px;

            letter-spacing: 2px;

        }

        .footer-brand p {

            margin-top: 8px;

            color: #AAAAAA;

            font-size: 12px;

        }

        .footer-copy {

            color: #AAAAAA;

            font-size: 12px;

        }

        /* ==========================================
   ANIMACIONES
========================================== */

        @keyframes spin {

            to {
                transform: rotate(360deg);
            }

        }

        @media (prefers-reduced-motion: reduce) {

            .spinner {
                animation: none;
            }

        }

        /* ==========================================
   RESPONSIVE
========================================== */

        @media (max-width: 650px) {

            .header {
                flex-direction: column;
            }

            .header-title {
                display: none;
            }

            .main-container {
                padding: 0 15px;
                margin: 25px auto;
            }

            .page-heading h1 {
                font-size: 26px;
            }

            .attendance-content {
                padding: 20px;
            }

            .tab-btn {
                font-size: 12px;
                padding: 12px 6px;
            }

            .qr-actions {
                flex-direction: column;
            }

            .footer-content {
                flex-direction: column;
                text-align: center;
            }

        }
    </style>
</head>

<body>
    <!-- ==========================================
        CONTENIDO PRINCIPAL
    ========================================== -->
    <main class="main-container">
        <div class="page-heading">
            <span class="eyebrow">
                BRAVO MONTACARGAS
            </span>
            <h1>
                Reloj Checador
            </h1>
            <p>
                Registra tu entrada o salida
                de manera rápida y segura.
            </p>
        </div>

        <div class="attendance-card">
            <!-- RELOJ -->
            <header class="clock-header">
                <p class="clock-label">
                    HORA ACTUAL
                </p>
                <div class="clock-time" id="clockTime">
                    --:--:--
                </div>
                <div class="clock-date" id="clockDate">
                    Cargando fecha...
                </div>
            </header>

            <div class="attendance-content">
                <!-- PESTAÑAS -->
                <div class="tabs" role="tablist">
                    <button type="button" class="tab-btn active" id="tabQrBtn" role="tab" aria-selected="true"
                        aria-controls="panelQr">
                        Escanear QR
                    </button>
                    <button type="button" class="tab-btn" id="tabCredBtn" role="tab" aria-selected="false"
                        aria-controls="panelCredentials">
                        Mis credenciales
                    </button>
                </div>

                <!-- ==================================
                 ESCÁNER QR
            ================================== -->

                <section class="tab-panel active" id="panelQr" role="tabpanel">

                    <div class="section-heading">

                        <h2>
                            Escanear código QR
                        </h2>

                        <p>
                            Coloca tu código QR frente
                            a la cámara para registrar
                            tu asistencia.
                        </p>

                    </div>

                    <!-- ESTADO -->

                    <section class="status-box" id="statusBoxQr" data-state="esperando" aria-live="polite">

                        <span class="status-badge" id="statusBadgeQr">
                            En espera
                        </span>

                        <div class="status-visual">

                            <div class="spinner" aria-hidden="true"></div>

                            <span class="status-icon" id="statusIconQr" aria-hidden="true"></span>

                        </div>

                        <h3 class="status-title" id="statusTitleQr">
                            Esperando registro...
                        </h3>

                        <p class="status-subtitle" id="statusSubtitleQr">
                            Preparando lectura...
                        </p>

                    </section>

                    <!-- BOTONES -->

                    <div class="qr-actions">

                        <button type="button" class="btn-primary" id="openCameraBtn">
                            Abrir cámara
                        </button>

                        <button type="button" class="btn-secondary" id="stopCameraBtn" hidden>
                            Detener cámara
                        </button>

                    </div>

                    <!-- CÁMARA -->

                    <div class="camera-wrapper" id="cameraWrapper">

                        <video id="qrVideo" playsinline muted></video>

                        <div class="scan-frame" aria-hidden="true"></div>

                    </div>

                    <canvas id="qrCanvas" hidden></canvas>

                    <!-- RESULTADO -->

                    <div class="detected-url-box" id="detectedUrlBox">
                        Código detectado:
                        <strong>Ninguno todavía</strong>
                    </div>

                </section>

                <!-- ==================================
                 CREDENCIALES
            ================================== -->

                <section class="tab-panel" id="panelCredentials" role="tabpanel" hidden>

                    <div class="section-heading">

                        <h2>
                            Registro con credenciales
                        </h2>

                        <p>
                            Ingresa tu usuario y contraseña
                            para registrar tu asistencia.
                        </p>

                    </div>

                    <!-- ESTADO -->

                    <section class="status-box" id="statusBoxCred" data-state="esperando" aria-live="polite">

                        <span class="status-badge" id="statusBadgeCred">
                            En espera
                        </span>

                        <div class="status-visual">

                            <div class="spinner" aria-hidden="true"></div>

                            <span class="status-icon" id="statusIconCred" aria-hidden="true"></span>

                        </div>

                        <h3 class="status-title" id="statusTitleCred">
                            Esperando registro...
                        </h3>

                        <p class="status-subtitle" id="statusSubtitleCred">
                            Validando credenciales...
                        </p>

                    </section>

                    <!-- FORMULARIO -->

                    <form id="credentialsForm">

                        <div class="form-group">

                            <label for="credUsername">
                                Usuario del sistema
                            </label>

                            <input type="text" id="credUsername" name="username" placeholder="Ejemplo: antonio.gallegos"
                                autocomplete="username" required>

                        </div>

                        <div class="form-group">

                            <label for="credPassword">
                                Contraseña
                            </label>

                            <input type="password" id="credPassword" name="password" placeholder="Ingresa tu contraseña"
                                autocomplete="current-password" required>

                        </div>

                        <button type="submit" class="btn-primary">
                            Registrar asistencia
                        </button>

                    </form>

                    <p class="form-help">
                        Utiliza las credenciales
                        de tu cuenta de Bravo Montacargas.
                    </p>

                </section>

            </div>

        </div>

    </main>

    <!-- ==========================================
     FOOTER
========================================== -->

    <footer class="footer">

        <div class="footer-content">

            <div class="footer-brand">

                <strong>
                    BRAVO MONTACARGAS
                </strong>

                <p>
                    Sistema de Control de Asistencia
                    y Credenciales Digitales
                </p>

            </div>

            <div class="footer-copy">
                © <span id="footerYear"></span>
                Bravo Montacargas
            </div>

        </div>

    </footer>

    <!-- ==========================================
     JAVASCRIPT
========================================== -->

    <script>
        // ==========================================
        // VARIABLES
        // ==========================================

        let activeTab = "qr";

        let videoStream = null;
        let scanAnimationId = null;

        let isHandlingQr = false;

        // Este endpoint debe implementarse en PHP.
        // No se envían solicitudes a URLs arbitrarias.

        const API_ASISTENCIA = "modules/employees/apis/check_record.php";


        // ==========================================
        // RELOJ
        // ==========================================

        function updateClock() {

            const now = new Date();

            document.getElementById(
                "clockTime"
            ).textContent = now.toLocaleTimeString(
                "es-MX", {
                hour: "2-digit",
                minute: "2-digit",
                second: "2-digit",
                hour12: false
            }
            );

            document.getElementById(
                "clockDate"
            ).textContent = now.toLocaleDateString(
                "es-MX", {
                weekday: "long",
                day: "numeric",
                month: "long",
                year: "numeric"
            }
            );

        }

        updateClock();

        setInterval(updateClock, 1000);

        document.getElementById(
            "footerYear"
        ).textContent = new Date().getFullYear();


        // ==========================================
        // CAMBIAR PESTAÑAS
        // ==========================================

        function switchTab(tabName) {

            activeTab =
                tabName === "credentials" ?
                    "credentials" :
                    "qr";

            const isQr = activeTab === "qr";

            const qrBtn =
                document.getElementById("tabQrBtn");

            const credBtn =
                document.getElementById("tabCredBtn");

            const qrPanel =
                document.getElementById("panelQr");

            const credPanel =
                document.getElementById("panelCredentials");

            qrBtn.classList.toggle("active", isQr);
            credBtn.classList.toggle("active", !isQr);

            qrBtn.setAttribute(
                "aria-selected",
                String(isQr)
            );

            credBtn.setAttribute(
                "aria-selected",
                String(!isQr)
            );

            qrPanel.classList.toggle("active", isQr);
            credPanel.classList.toggle("active", !isQr);

            qrPanel.hidden = !isQr;
            credPanel.hidden = isQr;

            if (!isQr) {
                stopQrScanner();
            }

        }

        document.getElementById("tabQrBtn")
            .addEventListener("click", () => {
                switchTab("qr");
            });

        document.getElementById("tabCredBtn")
            .addEventListener("click", () => {
                switchTab("credentials");
            });


        // ==========================================
        // MOSTRAR ESTADO
        // ==========================================

        function setAttendanceState(
            state,
            message = "",
            targetTab = activeTab
        ) {

            const suffix =
                targetTab === "credentials" ?
                    "Cred" :
                    "Qr";

            const box =
                document.getElementById(
                    `statusBox${suffix}`
                );

            const badge =
                document.getElementById(
                    `statusBadge${suffix}`
                );

            const title =
                document.getElementById(
                    `statusTitle${suffix}`
                );

            const subtitle =
                document.getElementById(
                    `statusSubtitle${suffix}`
                );

            const icon =
                document.getElementById(
                    `statusIcon${suffix}`
                );

            box.classList.add("visible");

            box.dataset.state = state;

            if (state === "registrada") {

                badge.textContent = "Confirmado";

                icon.textContent = "✓";

                title.textContent =
                    "Asistencia registrada";

                subtitle.textContent =
                    message || "Registro exitoso.";

            } else if (state === "error") {

                badge.textContent = "Error";

                icon.textContent = "✕";

                title.textContent =
                    "No se pudo registrar";

                subtitle.textContent =
                    message || "Intenta nuevamente.";

            } else {

                badge.textContent = "Procesando";

                icon.textContent = "";

                title.textContent =
                    "Procesando registro...";

                subtitle.textContent =
                    message || "Espera un momento.";

            }

        }


        // ==========================================
        // PETICIONES AL SERVIDOR
        // ==========================================

        async function registrarAsistencia(datos) {

            try {

                const respuesta = await fetch(
                    API_ASISTENCIA, {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json"
                    },
                    credentials: "same-origin",
                    body: JSON.stringify(datos)
                }
                );

                // Obtener la respuesta original del servidor.
                const texto = await respuesta.text();

                console.log("URL:", respuesta.url);
                console.log("Código HTTP:", respuesta.status);
                console.log("Respuesta del servidor:", texto);

                let resultado;

                try {

                    resultado = JSON.parse(texto);

                } catch (error) {

                    return {
                        status: "error",
                        message: "El servidor devolvió una respuesta inválida."
                    };

                }

                return resultado;

            } catch (error) {

                return {
                    status: "error",
                    message: error.message
                };

            }
        }
        // ==========================================
        // INICIAR CÁMARA
        // ==========================================

        async function startQrScanner() {

            if (isHandlingQr) return;

            try {

                stopQrScanner();

                const video =
                    document.getElementById("qrVideo");

                videoStream =
                    await navigator.mediaDevices.getUserMedia({
                        video: {
                            facingMode: {
                                ideal: "environment"
                            }
                        },
                        audio: false
                    });

                video.srcObject = videoStream;

                await video.play();

                document.getElementById(
                    "cameraWrapper"
                ).classList.add("active");

                document.getElementById(
                    "openCameraBtn"
                ).hidden = true;

                document.getElementById(
                    "stopCameraBtn"
                ).hidden = false;

                const detector =
                    "BarcodeDetector" in window ?
                        new BarcodeDetector({
                            formats: ["qr_code"]
                        }) :
                        null;

                async function scanFrame() {

                    if (!videoStream || isHandlingQr) {
                        return;
                    }

                    let codigo = null;

                    if (
                        video.readyState >=
                        video.HAVE_ENOUGH_DATA
                    ) {

                        if (detector) {

                            try {

                                const resultados =
                                    await detector.detect(video);

                                if (resultados.length > 0) {

                                    codigo =
                                        resultados[0].rawValue;

                                }

                            } catch (error) {
                                console.warn(
                                    "Lectura QR no disponible:",
                                    error
                                );
                            }

                        } else if (
                            typeof window.jsQR === "function"
                        ) {

                            const canvas =
                                document.getElementById(
                                    "qrCanvas"
                                );

                            const ctx =
                                canvas.getContext("2d", {
                                    willReadFrequently: true
                                });

                            canvas.width = video.videoWidth;
                            canvas.height = video.videoHeight;

                            ctx.drawImage(
                                video,
                                0,
                                0,
                                canvas.width,
                                canvas.height
                            );

                            const imagen =
                                ctx.getImageData(
                                    0,
                                    0,
                                    canvas.width,
                                    canvas.height
                                );

                            const resultado =
                                window.jsQR(
                                    imagen.data,
                                    imagen.width,
                                    imagen.height
                                );

                            if (resultado) {
                                codigo = resultado.data;
                            }

                        }

                    }

                    if (codigo) {

                        await procesarQr(codigo);
                        return;

                    }

                    scanAnimationId =
                        requestAnimationFrame(scanFrame);

                }

                scanAnimationId =
                    requestAnimationFrame(scanFrame);

            } catch (error) {

                setAttendanceState(
                    "error",
                    "No se pudo acceder a la cámara. " +
                    "Revisa los permisos del navegador.",
                    "qr"
                );

            }

        }


        // ==========================================
        // DETENER CÁMARA
        // ==========================================

        function stopQrScanner() {

            if (scanAnimationId !== null) {

                cancelAnimationFrame(scanAnimationId);

                scanAnimationId = null;

            }

            if (videoStream) {

                videoStream.getTracks().forEach(
                    track => track.stop()
                );

                videoStream = null;

            }

            const video =
                document.getElementById("qrVideo");

            video.srcObject = null;

            document.getElementById(
                "cameraWrapper"
            ).classList.remove("active");

            document.getElementById(
                "openCameraBtn"
            ).hidden = false;

            document.getElementById(
                "stopCameraBtn"
            ).hidden = true;

        }


        // ==========================================
        // PROCESAR CÓDIGO QR
        // ==========================================

        async function procesarQr(codigo) {

            if (isHandlingQr) return;

            isHandlingQr = true;

            stopQrScanner();

            const box =
                document.getElementById(
                    "detectedUrlBox"
                );

            box.textContent =
                "Código detectado: " + codigo;

            setAttendanceState(
                "esperando",
                "Validando código de empleado...",
                "qr"
            );

            const resultado =
                await registrarAsistencia({
                    source: "qr",
                    codigo: codigo
                });

            if (
                resultado.status === "success" ||
                resultado.ok === true
            ) {

                setAttendanceState(
                    "registrada",
                    resultado.message ||
                    resultado.mensaje ||
                    "Asistencia registrada correctamente.",
                    "qr"
                );

            } else {

                setAttendanceState(
                    "error",
                    resultado.message ||
                    resultado.mensaje ||
                    "No fue posible registrar la asistencia.",
                    "qr"
                );

            }

            isHandlingQr = false;

        }


        // ==========================================
        // REGISTRO CON CREDENCIALES
        // ==========================================

        async function handleCredentialsSubmit(event) {

            event.preventDefault();

            const usuario =
                document.getElementById(
                    "credUsername"
                ).value.trim();

            const password =
                document.getElementById(
                    "credPassword"
                ).value;

            if (!usuario || !password) {
                return;
            }

            const boton =
                event.currentTarget.querySelector(
                    "button[type='submit']"
                );

            boton.disabled = true;

            setAttendanceState(
                "esperando",
                "Validando credenciales...",
                "credentials"
            );

            const resultado =
                await registrarAsistencia({
                    source: "credentials",
                    usuario: usuario,
                    password: password
                });

            // No conservar la contraseña en pantalla.

            document.getElementById(
                "credPassword"
            ).value = "";

            if (
                resultado.status === "success" ||
                resultado.ok === true
            ) {

                setAttendanceState(
                    "registrada",
                    resultado.message ||
                    resultado.mensaje ||
                    "Asistencia registrada correctamente.",
                    "credentials"
                );

            } else {

                setAttendanceState(
                    "error",
                    resultado.message ||
                    resultado.mensaje ||
                    "Credenciales incorrectas o registro rechazado.",
                    "credentials"
                );

            }

            boton.disabled = false;

        }


        // ==========================================
        // EVENTOS
        // ==========================================

        document.getElementById(
            "openCameraBtn"
        ).addEventListener(
            "click",
            startQrScanner
        );

        document.getElementById(
            "stopCameraBtn"
        ).addEventListener(
            "click",
            stopQrScanner
        );

        document.getElementById(
            "credentialsForm"
        ).addEventListener(
            "submit",
            handleCredentialsSubmit
        );

        window.addEventListener(
            "pagehide",
            stopQrScanner
        );
    </script>

</body>

</html>