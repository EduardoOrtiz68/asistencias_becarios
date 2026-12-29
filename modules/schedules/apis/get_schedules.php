<?php
declare(strict_types=1);

/*
 * SIGI - CONSULTA DE HORARIOS
 *
 * SQL Server 2022 Express
 * Base de datos: control_asistencias
 */

// ==========================================
// DEPENDENCIAS
// ==========================================

require_once __DIR__ . '/bootstrap.php';

require_once __DIR__ . '/weekly_hours.php';

// ==========================================
// VALIDAR MÉTODO HTTP
// ==========================================

requireMethod('GET');

// ==========================================
// NORMALIZAR VALORES DE SQL SERVER
// ==========================================

function scheduleSqlValue(
    $value,
    string $format
) {

    if ($value === null) {
        return null;
    }

    if ($value instanceof DateTimeInterface) {
        return $value->format($format);
    }

    return (string) $value;
}

// ==========================================
// CONSULTAR HORARIOS
// ==========================================

try {

    // ==================================
    // CONECTAR A SQL SERVER
    // ==================================

    $pdo = getConnection();

    // ==================================
    // OBTENER TURNOS
    // ==================================

    $sqlTurnos = '
        SELECT
            T.*,

            T.Id_Turno AS id_turno,

            T.Nombre AS nombre,

            T.Hora_Entrada AS hora_entrada,

            T.Hora_Salida AS hora_salida,

            T.Tolerancia_Min_Default AS tolerancia,

            T.Activo AS activo

        FROM dbo.Turnos AS T

        ORDER BY T.Nombre ASC
    ';

    $turnos = $pdo->query(
        $sqlTurnos
    )->fetchAll(PDO::FETCH_ASSOC);

    // ==================================
    // PROCESAR TURNOS
    // ==================================

    foreach ($turnos as &$turno) {

        // ==================================
        // NORMALIZAR HORAS SQL SERVER
        // ==================================

        $columnasHoras = [
            'Hora_Entrada',
            'Hora_Salida',
            'Lun_Entrada',
            'Mar_Entrada',
            'Mie_Entrada',
            'Jue_Entrada',
            'Vie_Entrada',
            'Sab_Entrada',
            'Dom_Entrada',
            'Lun_Salida',
            'Mar_Salida',
            'Mie_Salida',
            'Jue_Salida',
            'Vie_Salida',
            'Sab_Salida',
            'Dom_Salida'
        ];

        foreach ($columnasHoras as $columna) {

            if (array_key_exists($columna, $turno)) {

                $turno[$columna] = scheduleSqlValue(
                    $turno[$columna],
                    'H:i:s'
                );
            }
        }

        // ==================================
        // CALCULAR HORARIO SEMANAL
        // ==================================

        $turno['dias'] = weeklyHours(
            $turno
        );

        // ==================================
        // NORMALIZAR CAMPOS DE RESPUESTA
        // ==================================

        $turno['hora_entrada'] = scheduleSqlValue(
            $turno['hora_entrada'],
            'H:i:s'
        );

        $turno['hora_salida'] = scheduleSqlValue(
            $turno['hora_salida'],
            'H:i:s'
        );

        $turno['id_turno'] = (int) $turno['id_turno'];

        $turno['tolerancia'] = (int) $turno['tolerancia'];

        $turno['activo'] = (int) $turno['activo'];

        // ==================================
        // CONSERVAR ESTRUCTURA ORIGINAL
        // ==================================

        $turno = array_intersect_key(
            $turno,
            array_flip([
                'id_turno',
                'nombre',
                'hora_entrada',
                'hora_salida',
                'tolerancia',
                'activo',
                'dias'
            ])
        );
    }

    unset($turno);

    // ==================================
    // OBTENER EMPLEADOS
    // ==================================

    $sqlEmpleados = '
        SELECT
            E.Id_Empleado AS id_empleado,

            E.Clave AS clave,

            E.Nombre_Empleado AS nombre,

            E.Activo AS activo

        FROM dbo.Empleados AS E

        ORDER BY E.Nombre_Empleado ASC
    ';

    $empleados = $pdo->query(
        $sqlEmpleados
    )->fetchAll(PDO::FETCH_ASSOC);

    // ==================================
    // NORMALIZAR EMPLEADOS
    // ==================================

    foreach ($empleados as &$empleado) {

        $empleado['id_empleado'] = (int) (
            $empleado['id_empleado']
        );

        $empleado['activo'] = (int) (
            $empleado['activo']
        );
    }

    unset($empleado);

    // ==================================
    // OBTENER ASIGNACIONES
    // ==================================

    $sqlAsignaciones = '
        SELECT
            A.Id_Asignacion AS id_asignacion,

            A.Id_Empleado AS id_empleado,

            A.Id_Turno AS id_turno,

            E.Nombre_Empleado AS empleado,

            E.Clave AS clave,

            T.Nombre AS turno,

            T.Hora_Entrada AS hora_entrada,

            T.Hora_Salida AS hora_salida,

            A.Fecha_Inicio AS fecha_inicio,

            A.Fecha_Fin AS fecha_fin

        FROM dbo.Asignacion_Turnos AS A

        INNER JOIN dbo.Empleados AS E
            ON E.Id_Empleado = A.Id_Empleado

        INNER JOIN dbo.Turnos AS T
            ON T.Id_Turno = A.Id_Turno

        ORDER BY
            A.Fecha_Inicio DESC,
            A.Id_Asignacion DESC
    ';

    $asignaciones = $pdo->query(
        $sqlAsignaciones
    )->fetchAll(PDO::FETCH_ASSOC);

    // ==================================
    // NORMALIZAR ASIGNACIONES
    // ==================================

    foreach ($asignaciones as &$asignacion) {

        // ==================================
        // IDENTIFICADORES
        // ==================================

        $asignacion['id_asignacion'] = (int) (
            $asignacion['id_asignacion']
        );

        $asignacion['id_empleado'] = (int) (
            $asignacion['id_empleado']
        );

        $asignacion['id_turno'] = (int) (
            $asignacion['id_turno']
        );

        // ==================================
        // HORAS
        // ==================================

        $asignacion['hora_entrada'] = scheduleSqlValue(
            $asignacion['hora_entrada'],
            'H:i:s'
        );

        $asignacion['hora_salida'] = scheduleSqlValue(
            $asignacion['hora_salida'],
            'H:i:s'
        );

        // ==================================
        // FECHAS
        // ==================================

        $asignacion['fecha_inicio'] = scheduleSqlValue(
            $asignacion['fecha_inicio'],
            'Y-m-d'
        );

        $asignacion['fecha_fin'] = scheduleSqlValue(
            $asignacion['fecha_fin'],
            'Y-m-d'
        );
    }

    unset($asignacion);

    // ==================================
    // OBTENER FECHA ACTUAL
    // ==================================

    $hoy = (
        new DateTimeImmutable('now')
    )->format('Y-m-d');

    // ==================================
    // RESPUESTA JSON
    // ==================================

    answerBackend(
        'success',
        'Horarios obtenidos.',
        '',
        [
            'turnos' => $turnos,

            'empleados' => $empleados,

            'asignaciones' => $asignaciones,

            'hoy' => $hoy
        ],
        200
    );

} catch (Throwable $error) {

    // ==================================
    // REGISTRAR ERROR
    // ==================================

    error_log(
        '[get_schedules] ' .
        $error->getMessage()
    );

    // ==================================
    // RESPUESTA DE ERROR
    // ==================================

    scheduleError(
        'No se pudieron cargar los horarios.',
        'GET_SCHEDULES_ERROR',
        500
    );
}