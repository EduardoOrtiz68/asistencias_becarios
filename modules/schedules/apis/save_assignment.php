<?php
declare(strict_types=1);

/*
 * SIGI - GUARDAR ASIGNACIÓN DE HORARIOS
 *
 * SQL Server 2022 Express
 * Base de datos: control_asistencias
 */

require_once __DIR__ . '/bootstrap.php';

// ==========================================
// OBTENER Y VALIDAR DATOS
// ==========================================

$data = scheduleBody();

$rawId = $data['id_asignacion'] ?? '';

$id = $rawId === ''
    ? null
    : scheduleInt($rawId, 'id_asignacion');

$employee = scheduleInt(
    $data['id_empleado'] ?? null,
    'id_empleado'
);

$shift = scheduleInt(
    $data['id_turno'] ?? null,
    'id_turno'
);

$start = scheduleDate(
    $data['fecha_inicio'] ?? null,
    'fecha_inicio'
);

$end = $data['fecha_fin'] ?? '';

$end = $end === ''
    ? null
    : scheduleDate($end, 'fecha_fin');

// ==========================================
// VALIDAR RANGO DE FECHAS
// ==========================================

if ($end !== null && $end < $start) {

    scheduleError(
        'La fecha fin no puede ser anterior al inicio.',
        'INVALID_DATE_RANGE'
    );
}

$pdo = null;

try {

    // ==========================================
    // CONECTAR A SQL SERVER
    // ==========================================

    $pdo = getConnection();

    // ==========================================
    // INICIAR TRANSACCIÓN
    // ==========================================

    $pdo->beginTransaction();

    // ==========================================
    // BLOQUEAR EMPLEADO
    // ==========================================

    /*
     * UPDLOCK:
     * Reserva un bloqueo para actualización.
     *
     * HOLDLOCK:
     * Mantiene el bloqueo hasta finalizar
     * la transacción.
     *
     * Esto ayuda a serializar las asignaciones
     * del mismo empleado.
     */

    $stmt = $pdo->prepare(
        'SELECT Activo
         FROM dbo.Empleados WITH (UPDLOCK, HOLDLOCK)
         WHERE Id_Empleado = :id'
    );

    $stmt->execute([
        'id' => $employee
    ]);

    $activeEmployee = $stmt->fetchColumn();

    $stmt->closeCursor();

    if ($activeEmployee === false) {

        scheduleError(
            'El empleado no existe.',
            'EMPLOYEE_NOT_FOUND',
            404,
            $pdo
        );
    }

    // ==========================================
    // CONSULTAR ASIGNACIÓN EXISTENTE
    // ==========================================

    $old = null;

    if ($id !== null) {

        $stmt = $pdo->prepare(
            'SELECT
                Id_Empleado,
                Id_Turno,
                Fecha_Inicio,
                Fecha_Fin
             FROM dbo.Asignacion_Turnos
             WITH (UPDLOCK, HOLDLOCK)
             WHERE Id_Asignacion = :id'
        );

        $stmt->execute([
            'id' => $id
        ]);

        $old = $stmt->fetch(
            PDO::FETCH_ASSOC
        );

        $stmt->closeCursor();

        if (
            !$old ||
            (int) $old['Id_Empleado'] !== $employee
        ) {

            scheduleError(
                'Asignación no encontrada para ese empleado.',
                'ASSIGNMENT_NOT_FOUND',
                404,
                $pdo
            );
        }

        // ==================================
        // NORMALIZAR FECHAS SQL SERVER
        // ==================================

        foreach (
            ['Fecha_Inicio', 'Fecha_Fin'] as $column
        ) {

            if ($old[$column] instanceof DateTimeInterface) {

                $old[$column] = $old[$column]->format(
                    'Y-m-d'
                );
            }
        }
    }

    // ==========================================
    // VALIDAR EMPLEADO ACTIVO
    // ==========================================

    if (
        $old === null &&
        (int) $activeEmployee !== 1
    ) {

        scheduleError(
            'No se pueden asignar horarios a empleados inactivos.',
            'EMPLOYEE_INACTIVE',
            409,
            $pdo
        );
    }

    // ==========================================
    // PROTEGER ASIGNACIONES INICIADAS
    // ==========================================

    $today = (
        new DateTimeImmutable('now')
    )->format('Y-m-d');

    if (
        $old !== null &&
        $old['Fecha_Inicio'] <= $today &&
        (
            (int) $old['Id_Turno'] !== $shift ||
            $old['Fecha_Inicio'] !== $start
        )
    ) {

        scheduleError(
            'La asignación ya comenzó. Finalízala y crea otra para cambiar el turno.',
            'ASSIGNMENT_STARTED',
            409,
            $pdo
        );
    }

    // ==========================================
    // VALIDAR TURNO
    // ==========================================

    $stmt = $pdo->prepare(
        'SELECT Activo
         FROM dbo.Turnos WITH (UPDLOCK, HOLDLOCK)
         WHERE Id_Turno = :id'
    );

    $stmt->execute([
        'id' => $shift
    ]);

    $activeShift = $stmt->fetchColumn();

    $stmt->closeCursor();

    if (
        $activeShift === false ||
        (
            (int) $activeShift !== 1 &&
            (
                $old === null ||
                (int) $old['Id_Turno'] !== $shift
            )
        )
    ) {

        scheduleError(
            'Selecciona un turno activo.',
            'INVALID_SHIFT',
            422,
            $pdo
        );
    }

    // ==========================================
    // DETECTAR HORARIOS SOLAPADOS
    // ==========================================

    /*
     * SQL Server utiliza TOP (1)
     * en lugar de LIMIT 1.
     *
     * Los parámetros tienen nombres distintos
     * para evitar problemas con PDO_SQLSRV.
     */

    $sql = '
        SELECT TOP (1)
            Id_Asignacion

        FROM dbo.Asignacion_Turnos
        WITH (UPDLOCK, HOLDLOCK)

        WHERE Id_Empleado = :empleado

          AND (
              :fin IS NULL
              OR Fecha_Inicio <= :fin_limite
          )

          AND (
              Fecha_Fin IS NULL
              OR Fecha_Fin >= :inicio
          )
    ';

    $params = [
        'empleado' => $employee,
        'fin' => $end,
        'fin_limite' => $end,
        'inicio' => $start
    ];

    // ==========================================
    // EXCLUIR ASIGNACIÓN ACTUAL
    // ==========================================

    if ($id !== null) {

        $sql .= '
            AND Id_Asignacion <> :id
        ';

        $params['id'] = $id;
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $overlap = $stmt->fetchColumn();

    $stmt->closeCursor();

    if ($overlap !== false) {

        scheduleError(
            'El empleado ya tiene un horario dentro de esas fechas. Finaliza o ajusta el anterior.',
            'OVERLAPPING_ASSIGNMENT',
            409,
            $pdo
        );
    }

    // ==========================================
    // CREAR NUEVA ASIGNACIÓN
    // ==========================================

    if ($id === null) {

        /*
         * OUTPUT INSERTED sustituye
         * lastInsertId() de MySQL.
         */

        $stmt = $pdo->prepare(
            'INSERT INTO dbo.Asignacion_Turnos
            (
                Id_Empleado,
                Id_Turno,
                Fecha_Inicio,
                Fecha_Fin
            )

            OUTPUT INSERTED.Id_Asignacion

            VALUES
            (
                :empleado,
                :turno,
                :inicio,
                :fin
            )'
        );

        $stmt->execute([
            'empleado' => $employee,
            'turno' => $shift,
            'inicio' => $start,
            'fin' => $end
        ]);

        // ==================================
        // OBTENER IDENTITY
        // ==================================

        $id = (int) $stmt->fetchColumn();

        $stmt->closeCursor();

        if ($id <= 0) {

            throw new RuntimeException(
                'No se pudo obtener el identificador de la asignación.'
            );
        }

        $message = 'Horario asignado correctamente.';

        $status = 201;

    } else {

        // ==========================================
        // ACTUALIZAR ASIGNACIÓN
        // ==========================================

        $stmt = $pdo->prepare(
            'UPDATE dbo.Asignacion_Turnos

             SET
                Id_Turno = :turno,
                Fecha_Inicio = :inicio,
                Fecha_Fin = :fin

             WHERE Id_Asignacion = :id'
        );

        $stmt->execute([
            'turno' => $shift,
            'inicio' => $start,
            'fin' => $end,
            'id' => $id
        ]);

        $message = 'Asignación actualizada correctamente.';

        $status = 200;
    }

    // ==========================================
    // CONFIRMAR TRANSACCIÓN
    // ==========================================

    $pdo->commit();

    // ==========================================
    // RESPUESTA EXITOSA
    // ==========================================

    answerBackend(
        'success',
        $message,
        '',
        [
            'id_asignacion' => $id
        ],
        $status
    );

} catch (Throwable $error) {

    // ==========================================
    // REGISTRAR ERROR
    // ==========================================

    error_log(
        '[schedules/save_assignment] ' .
        $error->getMessage()
    );

    // ==========================================
    // REVERTIR TRANSACCIÓN
    // ==========================================

    if (
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {
        $pdo->rollBack();
    }

    // ==========================================
    // RESPUESTA DE ERROR
    // ==========================================

    scheduleError(
        'No se pudo guardar la asignación.',
        'SAVE_ASSIGNMENT_ERROR',
        500,
        $pdo
    );
}
