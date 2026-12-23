<?php
declare(strict_types=1);

// Comparte la autenticación y la base de datos con dashboard.php.
require_once __DIR__ . '/../../../config/auth.php';
require_once __DIR__ . '/../../../config/db.php';
requireAuth();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($userId < 1) {
    http_response_code(401);
    exit('Inicia sesión para consultar tu credencial.');
}

$pdo = getConnection();
$sql = <<<'SQL'
SELECT e.Nombre_Empleado AS nombre,
       e.Clave AS codigo,
       a.Nombre AS area,
       COALESCE(p.Puesto, 'Colaborador') AS tipo_colaborador
FROM Credencial_Usuarios cu
JOIN Empleados e ON e.Id_Empleado = cu.Id_Empleado
JOIN Areas a ON a.Id_Area = e.Id_Area
LEFT JOIN Documentacion_Perfiles p ON p.Id_Empleado = e.Id_Empleado
WHERE cu.user_id = ? AND e.Activo = 1
LIMIT 1
SQL;
$stmt = $pdo->prepare($sql);
$stmt->execute([$userId]);
$empleado = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$empleado) {
    http_response_code(404);
    exit('Tu cuenta no tiene un empleado activo asociado. Solicita al administrador que vincule tu usuario con Id_Empleado.');
}

$partes = preg_split('/\s+/', trim((string) $empleado['nombre']));
$nombreCorto = implode(' ', array_slice($partes ?: [], 0, 2));
$tipoColaborador = (string) $empleado['tipo_colaborador'];
$area = (string) $empleado['area'];
$descripcionPuesto = $tipoColaborador . ': ' . $area;
$datos = [
    'nombre' => $nombreCorto,
    'area' => $area,
    'tipo' => $tipoColaborador,
    'descripcion' => $descripcionPuesto,
    'codigo' => (string) $empleado['codigo'],
];
function limpiar(string $texto): string {
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Credencial digital | Bravo Montacargas
    </title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;

            padding: 30px;

            background: #f2f3f5;

            font-family: Arial, sans-serif;

            text-align: center;
        }

        h1 {
            font-size: 24px;

            color: #171717;
        }

        .description {
            color: #777777;

            font-size: 14px;
        }

        /* ==================================
           CREDENCIAL
        ================================== */

        .credential {
            width: 300px;
            height: 475px;

            margin: 25px auto;

            padding: 25px 20px;

            background: linear-gradient(
                155deg,
                white 0%,
                white 76%,
                #b50925 76%,
                #8d0019 100%
            );

            border-radius: 16px;

            box-shadow:
                0 15px 35px rgba(0,0,0,0.15);

            display: flex;

            flex-direction: column;

            align-items: center;

            overflow: hidden;
        }

        /* LOGO */

        .credential .logo {
            width: 180px;
            height: 55px;

            object-fit: contain;
        }

        /* FOTO */

        .credential .photo {
            width: 115px;
            height: 115px;

            object-fit: contain;

            border-radius: 50%;

            border: 4px solid #eeeeee;

            margin: 20px 0 12px;
        }

        /* NOMBRE */

        .credential h2 {
            font-size: 19px;

            margin: 4px 0;

            color: #171717;
        }

        /* TIPO Y ÁREA */

        .credential-position {
            color: #555555;

            font-size: 13px;

            font-weight: 600;

            margin: 6px 0 15px;

            text-align: center;
        }

        /* CÓDIGO DE BARRAS */

        #barcode {
            display: block;

            width: 240px;
            height: 75px;

            min-height: 75px;

            margin: 10px auto 0;

            padding: 8px;

            background: #ffffff;

            overflow: visible;
        }

        #barcode rect {
            fill: #000000;
        }

        /* IDENTIFICADOR */

        .credential small {
            margin-top: 6px;

            font-size: 11px;

            color: #171717;
        }

        /* ==================================
           BOTONES
        ================================== */

        .actions {
            display: flex;

            justify-content: center;

            gap: 12px;

            flex-wrap: wrap;
        }

        .actions button {
            background: #b50925;

            color: white;

            border: 0;

            border-radius: 8px;

            padding: 13px 22px;

            font-weight: bold;

            cursor: pointer;

            transition: 0.2s;
        }

        .actions button:hover {
            background: #8d0019;
        }

        /* ==================================
           IMPRESIÓN PDF
        ================================== */

        @page {
            size: 54mm 85.6mm;
            margin: 0;
        }

        @media print {

            html,
            body {
                width: 54mm;
                height: 85.6mm;

                margin: 0;
                padding: 0;

                background: white;

                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            h1,
            .description,
            .actions {
                display: none !important;
            }

            .credential {
                width: 54mm;
                height: 85.6mm;

                margin: 0;

                padding: 4mm 3mm;

                border-radius: 0;

                box-shadow: none;

                break-inside: avoid;
            }

            .credential .logo {
                width: 34mm;
                height: 10mm;
            }

            .credential .photo {
                width: 22mm;
                height: 22mm;

                margin: 3mm 0 2mm;
            }

            .credential h2 {
                font-size: 12px;
            }

            .credential-position {
                font-size: 10px;

                margin: 2mm 0 3mm;
            }

            #barcode {
                width: 44mm;
                height: 12mm;

                min-height: 12mm;

                margin: 0;

                padding: 1mm;
            }

            .credential small {
                font-size: 8px;
            }

        }

    </style>

</head>

<body>

<h1>
    Mi credencial digital
</h1>

<p class="description">
    Identificación de colaborador
</p>

<!-- ==================================
     CREDENCIAL
================================== -->

<div class="credential">

    <!-- LOGO -->

    <img
        class="logo"
        src="images/bravo-logo.png"
        alt="Bravo Montacargas"
    >

    <!-- FOTO -->

    <img
        class="photo"
        src="images/icono-bm-usuario.png"
        alt="Foto del empleado"
    >

    <!-- NOMBRE -->

    <h2>
        <?= limpiar($nombreCorto) ?>
    </h2>

    <!-- TIPO Y ÁREA -->

    <p class="credential-position">

        <?= limpiar($descripcionPuesto) ?>

    </p>

    <!-- CÓDIGO DE BARRAS -->

    <svg
        id="barcode"
        aria-label="Código de barras del empleado"
    ></svg>

    <!-- IDENTIFICADOR -->

    <small>
        <?= limpiar($empleado["codigo"]) ?>
    </small>

</div>

<!-- ==================================
     DESCARGAS
================================== -->

<div class="actions">

    <button
        id="descargarJPG"
        type="button"
    >
        Descargar JPG
    </button>

    <button
        id="descargarPDF"
        type="button"
    >
        Guardar como PDF
    </button>

</div>

<!-- ==================================
     JAVASCRIPT
================================== -->

<script src="barcode.js?v=3"></script>

<script src="credencial.js?v=4"></script>

<script>

const datosCredencial = <?= json_encode(
    $datos,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?>;

// GENERAR CÓDIGO DE BARRAS

generarCodigoBarras(
    document.getElementById("barcode"),
    datosCredencial.codigo
);

// DESCARGAR JPG

document
    .getElementById("descargarJPG")
    .addEventListener("click", function() {

        descargarJPG(datosCredencial);

    });

// GUARDAR PDF

document
    .getElementById("descargarPDF")
    .addEventListener("click", function() {

        window.print();

    });

</script>

</body>

</html>