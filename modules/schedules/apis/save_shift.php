<?php
declare(strict_types=1);

/*
 * SIGI - GUARDAR TURNOS
 *
 * SQL Server 2022 Express
 * Base de datos: control_asistencias
 */

require_once __DIR__ . '/bootstrap.php';

require_once __DIR__ . '/weekly_hours.php';

// ==========================================
// OBTENER DATOS
// ==========================================

$data = scheduleBody();

$rawId = $data['id_turno'] ?? '';

$id = $rawId === ''
    ? null
    : scheduleInt(
        $rawId,
        'id_turno'
    );

// ==========================================
// VALIDAR NOMBRE
// ==========================================

$nombre = $data['nombre'] ?? '';

if (
    !is_string($nombre) ||
    trim($nombre) === '' ||
    mb_strlen(trim($nombre)) > 100
) {

    scheduleError(
        'Escribe un nombre de máximo 100 caracteres.',
        'INVALID_NAME'
    );
}

$nombre = trim($nombre);

// ==========================================
// VALIDAR TOLERANCIA
// ==========================================

$tolerance = scheduleInt(
    $data['tolerancia'] ?? null,
    'tolerancia',
    0,
    255
);

// ==========================================
// VALIDAR ESTADO
// ==========================================

$active = scheduleInt(
    $data['activo'] ?? null,
    'activo',
    0,
    1
);

// ==========================================
// PREPARAR COLUMNAS
// ==========================================

$columns = [
    'Nombre' => $nombre,

    'Tolerancia_Min_Default' => $tolerance,

    'Activo' => $active
];

$first = null;

// ==========================================
// PROCESAR HORARIOS SEMANALES
// ==========================================

foreach (
    [
        'Lun',
        'Mar',
        'Mie',
        'Jue',
        'Vie',
        'Sab',
        'Dom'
    ] as $day
) {

    $key = strtolower($day);

    // ==================================
    // VALIDAR DÍA ACTIVO
    // ==================================

    $enabled = scheduleInt(
        $data[$key . '_activo'] ?? null,
        $key,
        0,
        1
    );

    $entry = null;
    $exit = null;

    // ==================================
    // OBTENER HORARIOS
    // ==================================

    if ($enabled === 1) {

        $entry = scheduleTime(
            $data[$key . '_entrada'] ?? null
        );

        $exit = scheduleTime(
            $data[$key . '_salida'] ?? null
        );

        // ==================================
        // VALIDAR ENTRADA Y SALIDA
        // ==================================

        if ($entry === $exit) {

            scheduleError(
                'Entrada y salida deben ser distintas: ' .
                $day,
                'INVALID_HOURS'
            );
        }

        // ==================================
        // PRIMER DÍA LABORABLE
        // ==================================

        if ($first === null) {

            $first = [
                $entry,
                $exit
            ];
        }
    }

    // ==================================
    // GUARDAR HORARIO DEL DÍA
    // ==================================

    $columns[$day . '_Entrada'] = $entry;

    $columns[$day . '_Salida'] = $exit;
}

// ==========================================
// VALIDAR DÍAS LABORABLES
// ==========================================

if ($first === null) {

    scheduleError(
        'Habilita al menos un día de trabajo.',
        'NO_WORK_DAYS'
    );
}

// ==========================================
// HORARIOS GENERALES
// ==========================================

/*
 * Las columnas Hora_Entrada y Hora_Salida
 * son NOT NULL en SQL Server.
 *
 * Se conservan las horas del primer día
 * laborable, como en el sistema original.
 */

$columns['Hora_Entrada'] = $first[0];

$columns['Hora_Salida'] = $first[1];

// ==========================================
// CONECTAR A SQL SERVER
// ==========================================

$pdo = null;

try {

    $pdo = getConnection();

    // ==================================
    // INICIAR TRANSACCIÓN
    // ==================================

    $pdo->beginTransaction();

    // ==================================
    // OBTENER NOMBRES DE COLUMNAS
    // ==================================

    $names = array_keys($columns);

    // ==========================================
    // CREAR TURNO
    // ==========================================

    if ($id === null) {

        // ==================================
        // PREPARAR INSERT DINÁMICO
        // ==================================

        $sql = '
            INSERT INTO dbo.Turnos
            (
                ' . implode(', ', $names) . '
            )

            OUTPUT INSERTED.Id_Turno

            VALUES
            (
                :' . implode(', :', $names) . '
            )
        ';

        $stmt = $pdo->prepare($sql);

        $stmt->execute($columns);

        // ==================================
        // RECUPERAR IDENTITY
        // ==================================

        $id = (int) $stmt->fetchColumn();

        $stmt->closeCursor();

        if ($id <= 0) {

            throw new RuntimeException(
                'No se pudo obtener el identificador del turno.'
            );
        }

        $status = 201;

    } else {

        // ==========================================
        // EDITAR TURNO EXISTENTE
        // ==========================================

        $stmt = $pdo->prepare(
            'SELECT *
             FROM dbo.Turnos WITH (UPDLOCK, HOLDLOCK)
             WHERE Id_Turno = :id'
        );

        $stmt->execute([
            'id' => $id
        ]);

        $old = $stmt->fetch(
            PDO::FETCH_ASSOC
        );

        $stmt->closeCursor();

        if (!$old) {

            scheduleError(
                'Turno no encontrado.',
                'SHIFT_NOT_FOUND',
                404,
                $pdo
            );
        }

        // ==========================================
        // NORMALIZAR HORAS SQL SERVER
        // ==========================================

        foreach (
            [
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
            ] as $column
        ) {

            if (
                isset($old[$column]) &&
                $old[$column] instanceof DateTimeInterface
            ) {

                $old[$column] = $old[$column]->format(
                    'H:i:s'
                );
            }
        }

        // ==========================================
        // COMPROBAR ASIGNACIONES EXISTENTES
        // ==========================================

        $stmt = $pdo->prepare(
            'SELECT TOP (1)
                Id_Asignacion

             FROM dbo.Asignacion_Turnos
             WITH (UPDLOCK, HOLDLOCK)

             WHERE Id_Turno = :id'
        );

        $stmt->execute([
            'id' => $id
        ]);

        $hasAssignments = (
            $stmt->fetchColumn() !== false
        );

        $stmt->closeCursor();

        // ==========================================
        // PROTEGER HISTORIAL
        // ==========================================

        if (
            $hasAssignments &&
            (
                weeklyHours($old) !== weeklyHours($columns) ||

                (int) $old['Tolerancia_Min_Default'] !==
                    $tolerance
            )
        ) {

            scheduleError(
                'El turno ya tiene asignaciones. Crea un turno nuevo y cambia la asignación para conservar el historial.',
                'SHIFT_IN_USE',
                409,
                $pdo
            );
        }

        // ==========================================
        // PREPARAR ACTUALIZACIÓN
        // ==========================================

        $sets = array_map(
            static function ($col) {

                return $col . ' = :' . $col;

            },
            $names
        );

        $sql = '
            UPDATE dbo.Turnos

            SET ' . implode(', ', $sets) . '

            WHERE Id_Turno = :id
        ';

        // ==========================================
        // EJECUTAR ACTUALIZACIÓN
        // ==========================================

        $stmt = $pdo->prepare($sql);

        $stmt->execute(
            $columns + [
                'id' => $id
            ]
        );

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
        'Turno guardado correctamente.',
        '',
        [
            'id_turno' => $id
        ],
        $status
    );

    exit;

} catch (Throwable $error) {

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
    // DETECTAR NOMBRE DUPLICADO
    // ==========================================

    if ($error instanceof PDOException) {

        $sqlServerCode = (int) (
            $error->errorInfo[1] ?? 0
        );

        if (
            in_array(
                $sqlServerCode,
                [2601, 2627],
                true
            )
        ) {

            scheduleError(
                'Ya existe un turno con ese nombre.',
                'DUPLICATE_SHIFT',
                409,
                $pdo
            );
        }
    }

    // ==========================================
    // REGISTRAR ERROR
    // ==========================================

    error_log(
        '[schedules/save_shift] ' .
        $error->getMessage()
    );

    // ==========================================
    // RESPUESTA DE ERROR
    // ==========================================

    scheduleError(
        'No se pudo guardar el turno.',
        'SAVE_SHIFT_ERROR',
        500,
        $pdo
    );
}