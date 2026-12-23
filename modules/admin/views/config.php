<?php

session_start();

date_default_timezone_set('America/Mexico_City');

// ==========================================
// CONFIGURACIÓN DE BASE DE DATOS
// ==========================================

$host = "localhost";
$dbname = "bravo_asistencia";
$username = "root";
$password = "";

try {

    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE =>
                PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE =>
                PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES =>
                false
        ]
    );

} catch (PDOException $e) {

    error_log($e->getMessage());

    die("Error de conexión con la base de datos.");

}


// ==========================================
// PROTEGER TEXTO HTML
// ==========================================

function limpiar($texto) {

    return htmlspecialchars(
        (string)$texto,
        ENT_QUOTES,
        'UTF-8'
    );

}


// ==========================================
// OBTENER USUARIO ACTUAL
// ==========================================

function usuarioActual() {

    global $pdo;

    if (empty($_SESSION['usuario_id'])) {
        return null;
    }

    $sql = "SELECT *
            FROM empleados
            WHERE id = ?";

    $consulta = $pdo->prepare($sql);

    $consulta->execute([
        $_SESSION['usuario_id']
    ]);

    return $consulta->fetch();

}


// ==========================================
// VERIFICAR INICIO DE SESIÓN
// ==========================================

function verificarSesion() {

    $usuario = usuarioActual();

    if (!$usuario) {

        header("Location: index.php");
        exit;

    }

    if ($usuario["estado"] !== "activo") {

        $_SESSION = [];

        session_destroy();

        header("Location: index.php");
        exit;

    }

    return $usuario;

}

// ==========================================
// VERIFICAR ADMINISTRADOR
// ==========================================

function verificarAdmin() {

    $usuario = verificarSesion();

    if ($usuario['rol'] !== 'admin') {

        http_response_code(403);

        die("No tienes permisos para acceder.");

    }

    return $usuario;

}


// ==========================================
// TOKEN DE SEGURIDAD
// ==========================================

function obtenerToken() {

    if (empty($_SESSION['csrf'])) {

        $_SESSION['csrf'] =
            bin2hex(random_bytes(32));

    }

    return $_SESSION['csrf'];

}


// ==========================================
// VALIDAR TOKEN
// ==========================================

function validarToken() {

    $token = $_POST['csrf'] ?? '';

    if (!hash_equals(obtenerToken(), $token)) {

        http_response_code(403);

        die("Solicitud no autorizada.");

    }

}


// ==========================================
// GENERAR CÓDIGO ÚNICO
// ==========================================

function generarCodigo($id) {

    return "BM" .
        str_pad(
            $id,
            8,
            "0",
            STR_PAD_LEFT
        );

}


// ==========================================
// CALCULAR HORAS TRABAJADAS
// ==========================================

function calcularHoras($entrada, $salida) {

    if (!$salida) {
        return 0;
    }

    $inicio = strtotime($entrada);
    $fin = strtotime($salida);

    $segundos = max(0, $fin - $inicio);

    return round($segundos / 3600, 2);

}

?>