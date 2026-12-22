<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/config.php';

// 1. Solo permitir POST
if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    answerBackend('error', 'Método no permitido. Usa POST.', 'METHOD_NOT_ALLOWED');
}

// 2. Leer body JSON (opcional si solo mandan employee_id por URL, pero válido si viene con datos)
$rawInput = file_get_contents('php://input');
$input = [];

if ($rawInput !== false && trim($rawInput) !== '') {
    $decoded = json_decode($rawInput, true);
    if (!is_array($decoded)) {
        answerBackend('error', 'El cuerpo de la petición no es un JSON válido.', 'INVALID_JSON');
    }
    $input = $decoded;
}

// 3. Obtener employee_id desde la ruta (ej. /registro/15 o $_GET['employee_id'])
$pathInfo = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
$segments = array_values(array_filter(explode('/', trim($pathInfo, '/'))));
$routeEmployeeIdRaw = $_GET['employee_id'] ?? null;

if ($routeEmployeeIdRaw === null && count($segments) >= 2 && strtolower($segments[count($segments) - 2]) === 'registro') {
    $routeEmployeeIdRaw = $segments[count($segments) - 1];
}

$routeEmployeeId = filter_var(
    $routeEmployeeIdRaw,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

// 4. Detectar si se enviaron credenciales (name y password)
$hasName = array_key_exists('name', $input) && trim((string) $input['name']) !== '';
$hasPassword = array_key_exists('password', $input) && (string) $input['password'] !== '';
$hasCredentials = $hasName || $hasPassword;

$idTurno = isset($input['id_turno']) && $input['id_turno'] !== null
    ? filter_var($input['id_turno'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : null;

$idPunto = isset($input['id_punto']) && $input['id_punto'] !== null
    ? filter_var($input['id_punto'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : null;

if ($idTurno === false) {
    answerBackend('error', 'El id_turno no es válido.', 'VALIDATION_ERROR');
}
if ($idPunto === false) {
    answerBackend('error', 'El id_punto no es válido.', 'VALIDATION_ERROR');
}

try {
    $pdo = getConnection();
    $user = null;

    if ($hasCredentials) {
        // Si envían credenciales, se ignoran el employee_id de la URL y se autentica por name + password
        if (!$hasName || !$hasPassword) {
            answerBackend('error', 'Debes enviar tanto name como password para autenticar.', 'INVALID_CREDENTIALS');
        }

        $name = trim((string) $input['name']);
        $password = (string) $input['password'];

        // Ajusta el nombre de columnas de contraseña/estado según tu tabla Usuarios
        $stmtUser = $pdo->prepare(
            'SELECT Id_Usuario, Nombre, Password_Hash, Id_Turno
             FROM Usuarios
             WHERE Nombre = :nombre
             LIMIT 1'
        );
        $stmtUser->bindValue(':nombre', $name, PDO::PARAM_STR);
        $stmtUser->execute();
        $user = $stmtUser->fetch(PDO::FETCH_ASSOC);

        if (!$user || !password_verify($password, (string) ($user['Password_Hash'] ?? ''))) {
            answerBackend('error', 'Credenciales inválidas.', 'UNAUTHORIZED');
        }
    } else {
        // Sin credenciales: usar el employee_id de la petición
        if ($routeEmployeeId === false || $routeEmployeeId === null) {
            answerBackend('error', 'Debes indicar un employee_id válido o enviar credenciales.', 'VALIDATION_ERROR');
        }

        $stmtUser = $pdo->prepare(
            'SELECT Id_Usuario, Nombre, Id_Turno
             FROM Usuarios
             WHERE Id_Usuario = :id_usuario
             LIMIT 1'
        );
        $stmtUser->bindValue(':id_usuario', $routeEmployeeId, PDO::PARAM_INT);
        $stmtUser->execute();
        $user = $stmtUser->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            answerBackend('error', 'El empleado indicado no existe.', 'USER_NOT_FOUND');
        }
    }

    $idUsuario = (int) $user['Id_Usuario'];
    $idTurnoFinal = $idTurno ?? (isset($user['Id_Turno']) ? (int) $user['Id_Turno'] : null);

    // Verificar FK opcionales si vienen informadas
    if ($idTurnoFinal !== null) {
        $stmtTurno = $pdo->prepare('SELECT Id_Turno FROM Turnos WHERE Id_Turno = :id_turno LIMIT 1');
        $stmtTurno->bindValue(':id_turno', $idTurnoFinal, PDO::PARAM_INT);
        $stmtTurno->execute();
        if (!$stmtTurno->fetch()) {
            answerBackend('error', 'El turno indicado no existe.', 'TURNO_NOT_FOUND');
        }
    }

    if ($idPunto !== null) {
        $stmtPunto = $pdo->prepare('SELECT Id_Punto FROM Puntos_Registro WHERE Id_Punto = :id_punto LIMIT 1');
        $stmtPunto->bindValue(':id_punto', $idPunto, PDO::PARAM_INT);
        $stmtPunto->execute();
        if (!$stmtPunto->fetch()) {
            answerBackend('error', 'El punto de registro indicado no existe.', 'PUNTO_NOT_FOUND');
        }
    }

    // 5. Hora oficial del reloj del backend
    $ahora = new DateTimeImmutable('now');
    $fechaLlegadaSql = $ahora->format('Y-m-d H:i:s');

    // 6. Calcular tolerancia y Llegada_A_Tiempo
    // Si tienes hora de entrada y tolerancia en Turnos, cárgala aquí; si no, queda en 0 y null.
    $minutosTolerancia = 0;
    $llegadaATiempo = null;

    /*
    Ejemplo si tu tabla Turnos tiene Hora_Entrada (TIME) y Minutos_Tolerancia (INT):
    if ($idTurnoFinal !== null) {
        $stmtHora = $pdo->prepare('SELECT Hora_Entrada, Minutos_Tolerancia FROM Turnos WHERE Id_Turno = :id_turno LIMIT 1');
        $stmtHora->execute([':id_turno' => $idTurnoFinal]);
        if ($turnoData = $stmtHora->fetch(PDO::FETCH_ASSOC)) {
            $minutosTolerancia = max(0, (int) ($turnoData['Minutos_Tolerancia'] ?? 0));
            $limite = new DateTimeImmutable($ahora->format('Y-m-d') . ' ' . $turnoData['Hora_Entrada']);
            $limite = $limite->modify('+' . $minutosTolerancia . ' minutes');
            $llegadaATiempo = ($ahora <= $limite) ? 1 : 0;
        }
    }
    */

    // 7. Insertar registro de llegada
    $sql = 'INSERT INTO Llegadas (
                Id_Usuario,
                Id_Turno,
                Id_Punto,
                Fecha_Llegada,
                Fecha_Salida,
                Llegada_A_Tiempo,
                Minutos_Tolerancia_Dados
            ) VALUES (
                :id_usuario,
                :id_turno,
                :id_punto,
                :fecha_llegada,
                NULL,
                :llegada_a_tiempo,
                :minutos_tolerancia
            )';

    $stmtInsert = $pdo->prepare($sql);
    $stmtInsert->bindValue(':id_usuario', $idUsuario, PDO::PARAM_INT);
    $stmtInsert->bindValue(':id_turno', $idTurnoFinal, $idTurnoFinal === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmtInsert->bindValue(':id_punto', $idPunto, $idPunto === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmtInsert->bindValue(':fecha_llegada', $fechaLlegadaSql, PDO::PARAM_STR);
    $stmtInsert->bindValue(':llegada_a_tiempo', $llegadaATiempo, $llegadaATiempo === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmtInsert->bindValue(':minutos_tolerancia', $minutosTolerancia, PDO::PARAM_INT);
    $stmtInsert->execute();

    $idLlegada = (int) $pdo->lastInsertId();

    answerBackend('success', 'Llegada registrada correctamente.', '', [
        'id_llegada'               => $idLlegada,
        'id_usuario'               => $idUsuario,
        'id_turno'                 => $idTurnoFinal,
        'id_punto'                 => $idPunto,
        'fecha_llegada'            => $fechaLlegadaSql,
        'llegada_a_tiempo'         => $llegadaATiempo,
        'minutos_tolerancia_dados' => $minutosTolerancia,
    ]);

} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        answerBackend('error', 'Error de integridad referencial al registrar la llegada.', 'FOREIGN_KEY_ERROR');
    }

    error_log('Error al registrar llegada: ' . $e->getMessage());
    answerBackend('error', 'Ocurrió un error interno al registrar la llegada.', 'DB_ERROR');
}