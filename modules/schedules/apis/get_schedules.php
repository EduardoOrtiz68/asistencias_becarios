<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
requireMethod('GET');

try {
    $pdo = getConnection();

    $turnos = $pdo->query("
        SELECT Id_Turno AS id_turno, Nombre AS nombre,
               Hora_Entrada AS hora_entrada, Hora_Salida AS hora_salida,
               Minutos_Tolerancia_Default AS tolerancia, Activo AS activo
        FROM Turnos ORDER BY Nombre ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $empleados = $pdo->query("
        SELECT Id_Empleado AS id_empleado, Clave AS clave,
               Nombre_Empleado AS nombre, Activo AS activo
        FROM Empleados ORDER BY Nombre_Empleado ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $asignaciones = $pdo->query("
        SELECT A.Id_Asignacion AS id_asignacion, A.Id_Empleado AS id_empleado,
               A.Id_Turno AS id_turno, E.Nombre_Empleado AS empleado,
               E.Clave AS clave, T.Nombre AS turno,
               T.Hora_Entrada AS hora_entrada, T.Hora_Salida AS hora_salida,
               A.Fecha_Inicio AS fecha_inicio, A.Fecha_Fin AS fecha_fin
        FROM Asignacion_Turnos A
        INNER JOIN Empleados E ON E.Id_Empleado = A.Id_Empleado
        INNER JOIN Turnos T ON T.Id_Turno = A.Id_Turno
        ORDER BY A.Fecha_Inicio DESC, A.Id_Asignacion DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    answerBackend('success', 'Horarios obtenidos.', '', [
        'turnos' => $turnos,
        'empleados' => $empleados,
        'asignaciones' => $asignaciones,
        'hoy' => (new DateTimeImmutable('now'))->format('Y-m-d')
    ], 200);
} catch (Throwable $error) {

    error_log($error->getMessage());

    http_response_code(500);

    echo json_encode([
        'status' => 'error',
        'message' => $error->getMessage(),
        'error' => 'GET_SCHEDULES_ERROR',
        'line' => $error->getLine(),
        'data' => []
    ], JSON_UNESCAPED_UNICODE);

    exit;
}