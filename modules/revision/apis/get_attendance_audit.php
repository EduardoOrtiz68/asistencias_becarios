<?php
declare(strict_types=1);

/*
 * SIGI - HISTORIAL DE AUDITORÍA
 *
 * SQL Server 2022 Express
 * Base de datos: control_asistencias
 *
 * Consulta modificaciones realizadas
 * sobre registros de asistencia.
 */

require_once __DIR__ . '/bootstrap.php';

// ==========================================
// VALIDAR MÉTODO HTTP
// ==========================================

requireMethod('GET');

// ==========================================
// VALIDAR IDENTIFICADORES
// ==========================================

$id = reviewInt(
    $_GET['id_llegada'] ?? null,
    'id_llegada'
);

$employee = reviewInt(
    $_GET['id_empleado'] ?? null,
    'id_empleado'
);

// ==========================================
// NORMALIZAR FECHAS SQL SERVER
// ==========================================

function auditSqlDateTime($value): ?string
{
    if ($value === null) {
        return null;
    }

    if ($value instanceof DateTimeInterface) {
        return $value->format('Y-m-d H:i:s');
    }

    return (string) $value;
}

// ==========================================
// CONSULTAR AUDITORÍA
// ==========================================

try {

    // ==================================
    // CONECTAR A SQL SERVER
    // ==================================

    $pdo = getConnection();

    // ==================================
    // VERIFICAR REGISTRO DE ASISTENCIA
    // ==================================

    $sqlAttendance = '
        SELECT
            L.Id_Llegada,
            L.Fecha_Llegada,
            E.Nombre_Empleado

        FROM dbo.Llegadas AS L

        INNER JOIN dbo.Empleados AS E
            ON E.Id_Empleado = L.Id_Empleado

        WHERE
            L.Id_Llegada = :id
            AND L.Id_Empleado = :empleado
    ';

    $stmt = $pdo->prepare(
        $sqlAttendance
    );

    $stmt->execute([
        'id' => $id,
        'empleado' => $employee
    ]);

    $attendance = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    // ==================================
    // VALIDAR EXISTENCIA
    // ==================================

    if (!$attendance) {

        reviewError(
            'No existe el registro para ese empleado.',
            'ATTENDANCE_NOT_FOUND',
            404
        );
    }

    // ==================================
    // CONSULTAR HISTORIAL
    // ==================================

    /*
     * SQL Server utiliza CONVERT para
     * convertir el identificador BIGINT
     * a una cadena de texto.
     */

    $sqlAudit = '
        SELECT
            CONVERT(
                VARCHAR(20),
                Id_Auditoria
            ) AS id_auditoria,

            Modificado_Por AS responsable,

            Campo_Modificado AS campo,

            Valor_Anterior AS anterior,

            Valor_Nuevo AS nuevo,

            Comentario AS motivo,

            Creado_En AS fecha

        FROM dbo.Auditoria_Asistencias

        WHERE Id_Llegada = :id

        ORDER BY Id_Auditoria DESC
    ';

    $stmt = $pdo->prepare(
        $sqlAudit
    );

    $stmt->execute([
        'id' => $id
    ]);

    // ==================================
    // OBTENER REGISTROS
    // ==================================

    $historial = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    // ==================================
    // NORMALIZAR FECHAS
    // ==================================

    foreach ($historial as &$registro) {

        $registro['fecha'] = auditSqlDateTime(
            $registro['fecha']
        );
    }

    unset($registro);

    // ==================================
    // PREPARAR RESPUESTA
    // ==================================

    $resultado = [
        'id_llegada' => (string) $id,

        'empleado' => $attendance['Nombre_Empleado'],

        'historial' => $historial
    ];

    // ==================================
    // RESPUESTA EXITOSA
    // ==================================

    answerBackend(
        'success',
        'Auditoría obtenida.',
        '',
        $resultado,
        200
    );

} catch (Throwable $error) {

    // ==================================
    // REGISTRAR ERROR
    // ==================================

    error_log(
        '[revision/get_attendance_audit] ' .
        $error->getMessage()
    );

    // ==================================
    // RESPUESTA DE ERROR
    // ==================================

    reviewError(
        'No se pudo consultar el historial de cambios.',
        'GET_AUDIT_ERROR',
        500
    );
}