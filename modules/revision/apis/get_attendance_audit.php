<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
requireMethod('GET');

$id = reviewInt($_GET['id_llegada'] ?? null, 'id_llegada');
$employee = reviewInt($_GET['id_empleado'] ?? null, 'id_empleado');

try {
    $pdo = getConnection();
    $stmt = $pdo->prepare("
        SELECT L.Id_Llegada, L.Fecha_Llegada, E.Nombre_Empleado
        FROM Llegadas L
        INNER JOIN Empleados E ON E.Id_Empleado = L.Id_Empleado
        WHERE L.Id_Llegada = :id AND L.Id_Empleado = :empleado
    ");
    $stmt->execute([':id' => $id, ':empleado' => $employee]);
    $attendance = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$attendance) {
        reviewError('No existe el registro para ese empleado.', 'ATTENDANCE_NOT_FOUND', 404);
    }

    $stmt = $pdo->prepare("
        SELECT CAST(Id_Auditoria AS CHAR) AS id_auditoria,
               Modificado_Por AS responsable,
               Campo_Modificado AS campo,
               Valor_Anterior AS anterior,
               Valor_Nuevo AS nuevo,
               Comentario AS motivo,
               Creado_En AS fecha
        FROM Auditoria_Asistencias
        WHERE Id_Llegada = :id
        ORDER BY Id_Auditoria DESC
    ");
    $stmt->execute([':id' => $id]);

    answerBackend('success', 'Auditoría obtenida.', '', [
        'id_llegada' => (string)$id,
        'empleado' => $attendance['Nombre_Empleado'],
        'historial' => $stmt->fetchAll(PDO::FETCH_ASSOC)
    ], 200);
} catch (Throwable $error) {
    error_log('[revision/get_attendance_audit] ' . $error->getMessage());
    reviewError('No se pudo consultar el historial de cambios.', 'GET_AUDIT_ERROR', 500);
}
