<?php
declare(strict_types=1);

// ==========================================
// SIGI - IMPORTACIONES MASIVAS
// SQL SERVER 2022 EXPRESS
// BASE DE DATOS: control_asistencias
// ==========================================

// ==========================================
// NORMALIZAR FECHAS SQL SERVER
// ==========================================

function batchSqlDate($value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }

    if ($value instanceof DateTimeInterface) {
        return $value->format('Y-m-d');
    }

    return substr((string) $value, 0, 10);
}

function batchSqlDateTime($value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }

    if ($value instanceof DateTimeInterface) {
        return $value->format('Y-m-d H:i:s');
    }

    return str_replace('T', ' ', substr((string) $value, 0, 19));
}

// ==========================================
// CATÁLOGO DE EMPLEADOS Y TURNOS
// ==========================================

function batchCatalog(PDO $pdo, string $kind): array
{
    if ($kind === 'empleado') {

        $sql = '
            SELECT
                Id_Empleado AS id,
                Nombre_Empleado AS nombre,
                Activo,
                Fecha_Ingreso,
                Fecha_Termino
            FROM dbo.Empleados
        ';

    } else {

        $sql = '
            SELECT
                Id_Turno AS id,
                Nombre AS nombre,
                Activo
            FROM dbo.Turnos
        ';
    }

    $map = [];

    $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {

        if ($kind === 'empleado') {
            $row['Fecha_Ingreso'] = batchSqlDate(
                $row['Fecha_Ingreso']
            );

            $row['Fecha_Termino'] = batchSqlDate(
                $row['Fecha_Termino']
            );
        }

        $map[batchNorm($row['nombre'])][] = $row;
    }

    return $map;
}

// ==========================================
// BUSCAR COINCIDENCIA
// ==========================================

function batchMatch(
    array $map,
    string $name,
    string $kind
): array {

    $matches = $map[batchNorm($name)] ?? [];

    if (!$matches) {

        throw new InvalidArgumentException(
            $kind . ' no encontrado. Revisa el nombre completo.'
        );
    }

    if (count($matches) !== 1) {

        throw new InvalidArgumentException(
            $kind . ' ambiguo: existen varios con ese nombre.'
        );
    }

    return $matches[0];
}

// ==========================================
// BLOQUEAR EMPLEADOS DURANTE IMPORTACIÓN
// ==========================================

function batchLockEmployees(
    PDO $pdo,
    array $rows,
    array $map
): void {

    $ids = [];

    foreach ($rows as $r) {

        if (!isset($r['nombre'])) {
            continue;
        }

        $matches = $map[
            batchNorm($r['nombre'])
        ] ?? [];

        if (count($matches) === 1) {

            $ids[(int) $matches[0]['id']] = $matches[0];
        }
    }

    ksort($ids, SORT_NUMERIC);

    $stmt = $pdo->prepare(
        'SELECT
            Id_Empleado AS id,
            Nombre_Empleado AS nombre,
            Activo,
            Fecha_Ingreso,
            Fecha_Termino
         FROM dbo.Empleados WITH (UPDLOCK, HOLDLOCK)
         WHERE Id_Empleado = ?'
    );

    foreach ($ids as $id => $expected) {

        $stmt->execute([$id]);

        $current = $stmt->fetch(PDO::FETCH_ASSOC);

        $stmt->closeCursor();

        if ($current) {

            $current['Fecha_Ingreso'] = batchSqlDate(
                $current['Fecha_Ingreso']
            );

            $current['Fecha_Termino'] = batchSqlDate(
                $current['Fecha_Termino']
            );
        }

        if (!$current || $current != $expected) {

            throw new InvalidArgumentException(
                'Cambió un empleado durante la importación. Analiza nuevamente.'
            );
        }
    }
}

// ==========================================
// CLASIFICAR REGISTROS
// ==========================================

function batchClassify(
    PDO $pdo,
    array $raw,
    string $kind,
    array $opts,
    bool $lock = false
): array {

    $employees = batchCatalog($pdo, 'empleado');

    $turns = $kind === 'horarios'
        ? batchCatalog($pdo, 'turno')
        : [];

    if ($lock) {
        batchLockEmployees($pdo, $raw, $employees);
    }

    $summary = [
        'nuevos' => 0,
        'omitidos' => 0,
        'errores' => 0
    ];

    $out = [];
    $plans = [];

    $now = new DateTimeImmutable('now');

    foreach ($raw as $r) {

        $r['accion'] = 'error';

        if (!$r['errores']) {

            try {

                // ==================================
                // IDENTIFICAR EMPLEADO
                // ==================================

                $emp = batchMatch(
                    $employees,
                    $r['nombre'],
                    'Empleado'
                );

                $id = (int) $emp['id'];

                $r['id_empleado'] = $id;
                $r['nombre_bd'] = $emp['nombre'];

                // ==================================
                // IMPORTACIÓN DE HORARIOS
                // ==================================

                if ($kind === 'horarios') {

                    $turn = batchMatch(
                        $turns,
                        $r['horario'],
                        'Horario'
                    );

                    $r['id_turno'] = (int) $turn['id'];
                    $r['horario_bd'] = $turn['nombre'];

                    $start = $opts['inicio_modo'] === 'ingreso'
                        ? $emp['Fecha_Ingreso']
                        : $opts['inicio'];

                    if (!$start) {

                        throw new InvalidArgumentException(
                            'Empleado sin fecha de ingreso. Indica una fecha inicial fija.'
                        );
                    }

                    $end = $opts['fin_modo'] === 'termino'
                        ? $emp['Fecha_Termino']
                        : $opts['fin'];

                    if ($end !== null && $end < $start) {

                        throw new InvalidArgumentException(
                            'Fecha fin anterior al inicio.'
                        );
                    }

                    $r['fecha_inicio'] = $start;
                    $r['fecha_fin'] = $end;

                    // ==================================
                    // COMPROBAR ASIGNACIONES EXISTENTES
                    // ==================================

                    $hint = $lock
                        ? ' WITH (UPDLOCK, HOLDLOCK)'
                        : '';

                    $sql = '
                        SELECT
                            Id_Turno,
                            Fecha_Inicio,
                            Fecha_Fin
                        FROM dbo.Asignacion_Turnos' . $hint . '
                        WHERE Id_Empleado = :id
                          AND (
                              :fin IS NULL
                              OR Fecha_Inicio <= :fin2
                          )
                          AND (
                              Fecha_Fin IS NULL
                              OR Fecha_Fin >= :inicio
                          )
                    ';

                    $stmt = $pdo->prepare($sql);

                    $stmt->execute([
                        'id' => $id,
                        'fin' => $end,
                        'fin2' => $end,
                        'inicio' => $start
                    ]);

                    $existing = $stmt->fetchAll(
                        PDO::FETCH_ASSOC
                    );

                    foreach ($existing as &$old) {

                        $old['Fecha_Inicio'] = batchSqlDate(
                            $old['Fecha_Inicio']
                        );

                        $old['Fecha_Fin'] = batchSqlDate(
                            $old['Fecha_Fin']
                        );
                    }

                    unset($old);

                    // ==================================
                    // DETECTAR HORARIO YA EXISTENTE
                    // ==================================

                    if (
                        count($existing) === 1 &&
                        (int) $existing[0]['Id_Turno'] ===
                            $r['id_turno'] &&
                        $existing[0]['Fecha_Inicio'] <= $start &&
                        (
                            $existing[0]['Fecha_Fin'] === null ||
                            (
                                $end !== null &&
                                $existing[0]['Fecha_Fin'] >= $end
                            )
                        )
                    ) {

                        $r['accion'] = 'omitir';

                        $r['advertencias'][] =
                            'El horario ya cubre el período solicitado.';

                    } elseif ($existing) {

                        throw new InvalidArgumentException(
                            'El período se solapa con una asignación existente. Ajusta el horario anterior manualmente.'
                        );

                    } else {

                        if ((int) $emp['Activo'] !== 1) {

                            throw new InvalidArgumentException(
                                'Empleado inactivo. No se crea una asignación nueva.'
                            );
                        }

                        if ((int) $turn['Activo'] !== 1) {

                            throw new InvalidArgumentException(
                                'El horario está inactivo.'
                            );
                        }

                        // ==================================
                        // VERIFICAR TURNO CON BLOQUEO
                        // ==================================

                        if ($lock) {

                            $s = $pdo->prepare(
                                'SELECT
                                    Nombre,
                                    Activo
                                 FROM dbo.Turnos
                                 WITH (UPDLOCK, HOLDLOCK)
                                 WHERE Id_Turno = ?'
                            );

                            $s->execute([
                                $r['id_turno']
                            ]);

                            $currentTurn = $s->fetch(
                                PDO::FETCH_ASSOC
                            );

                            $s->closeCursor();

                            if (
                                !$currentTurn ||
                                (int) $currentTurn['Activo'] !== 1 ||
                                $currentTurn['Nombre'] !== $turn['nombre']
                            ) {

                                throw new InvalidArgumentException(
                                    'El horario dejó de estar activo.'
                                );
                            }
                        }

                        $r['accion'] = 'crear';
                    }

                } else {

                    // ==================================
                    // IMPORTACIÓN DE ASISTENCIAS
                    // ==================================

                    $hint = $lock
                        ? ' WITH (UPDLOCK, HOLDLOCK)'
                        : '';

                    // SQL SERVER UTILIZA TOP (2)

                    $sql = '
                        SELECT TOP (2)
                            T.*
                        FROM dbo.Asignacion_Turnos A' . $hint . '
                        INNER JOIN dbo.Turnos T
                            ON T.Id_Turno = A.Id_Turno
                        WHERE A.Id_Empleado = :id
                          AND A.Fecha_Inicio <= :fecha
                          AND (
                              A.Fecha_Fin IS NULL
                              OR A.Fecha_Fin >= :fecha2
                          )
                    ';

                    $stmt = $pdo->prepare($sql);

                    $stmt->execute([
                        'id' => $id,
                        'fecha' => $r['fecha'],
                        'fecha2' => $r['fecha']
                    ]);

                    $shifts = $stmt->fetchAll(
                        PDO::FETCH_ASSOC
                    );

                    if (count($shifts) !== 1) {

                        throw new InvalidArgumentException(
                            !$shifts
                                ? 'No tiene horario asignado para esta fecha.'
                                : 'Hay horarios solapados en esta fecha.'
                        );
                    }

                    $shift = $shifts[0];

                    $r['id_turno'] = (int) $shift['Id_Turno'];
                    $r['horario_bd'] = $shift['Nombre'];

                    // ==================================
                    // CALCULAR ASISTENCIA
                    // ==================================

                    $r += batchAttendanceValues(
                        $r,
                        $shift,
                        $now
                    );

                    if ($r['descanso']) {

                        $r['advertencias'][] =
                            'Día de descanso: se registran horas, puntualidad sin evaluar.';
                    }

                    // ==================================
                    // DEFINIR INTERVALO DE FECHAS
                    // ==================================

                    $day = $r['fecha'] . ' 00:00:00';

                    $next = (
                        new DateTimeImmutable($r['fecha'])
                    )
                        ->modify('+1 day')
                        ->format('Y-m-d') . ' 00:00:00';

                    // ==================================
                    // BUSCAR ASISTENCIAS EXISTENTES
                    // ==================================

                    $sql = '
                        SELECT
                            Fecha_Llegada,
                            Fecha_Salida
                        FROM dbo.Llegadas' . $hint . '
                        WHERE Id_Empleado = :id
                          AND (
                              (
                                  Fecha_Llegada >= :dia
                                  AND Fecha_Llegada < :siguiente
                              )
                              OR
                              (
                                  Fecha_Llegada < :salida
                                  AND Fecha_Salida > :entrada
                              )
                          )
                    ';

                    $stmt = $pdo->prepare($sql);

                    $stmt->execute([
                        'id' => $id,
                        'dia' => $day,
                        'siguiente' => $next,
                        'salida' => $r['fecha_salida'],
                        'entrada' => $r['fecha_llegada']
                    ]);

                    $existing = $stmt->fetchAll(
                        PDO::FETCH_ASSOC
                    );

                    // ==================================
                    // DETECTAR REGISTROS DUPLICADOS
                    // ==================================

                    $same = false;

                    foreach ($existing as $old) {

                        $arrival = batchSqlDateTime(
                            $old['Fecha_Llegada']
                        );

                        $departure = batchSqlDateTime(
                            $old['Fecha_Salida']
                        );

                        if (
                            $arrival === $r['fecha_llegada'] &&
                            $departure === $r['fecha_salida']
                        ) {
                            $same = true;
                        }
                    }

                    if ($same) {

                        $r['accion'] = 'omitir';

                        $r['advertencias'][] =
                            'Ya existe la misma entrada y salida; se conserva el registro anterior.';

                    } elseif ($existing) {

                        throw new InvalidArgumentException(
                            'Ya existe otra asistencia ese día o un intervalo solapado. No se sustituye automáticamente.'
                        );

                    } else {

                        // ==================================
                        // VALIDAR SOLAPAMIENTOS EN EXCEL
                        // ==================================

                        foreach ($plans[$id] ?? [] as $p) {

                            if (
                                $p[0] < $r['fecha_salida'] &&
                                $p[1] > $r['fecha_llegada']
                            ) {

                                throw new InvalidArgumentException(
                                    'Esta jornada se solapa con otra fila del Excel.'
                                );
                            }
                        }

                        $plans[$id][] = [
                            $r['fecha_llegada'],
                            $r['fecha_salida']
                        ];

                        $r['accion'] = 'crear';
                    }
                }

            } catch (InvalidArgumentException $e) {

                $r['errores'][] = $e->getMessage();
            }
        }

        // ==================================
        // CONTABILIZAR RESULTADOS
        // ==================================

        if ($r['errores']) {
            $r['accion'] = 'error';
        }

        $key = $r['accion'] === 'crear'
            ? 'nuevos'
            : (
                $r['accion'] === 'omitir'
                    ? 'omitidos'
                    : 'errores'
            );

        $summary[$key]++;

        $out[] = $r;
    }

    return [
        'filas' => $out,
        'resumen' => $summary
    ];
}

// ==========================================
// HUELLA DE VALIDACIÓN
// ==========================================

function batchFingerprint(array $result): string
{
    $key = [];

    foreach ($result['filas'] as $r) {

        $key[] = [
            $r['accion'],
            $r['id_empleado'] ?? null,
            $r['id_turno'] ?? null,
            $r['fecha_inicio'] ?? null,
            $r['fecha_fin'] ?? null,
            $r['fecha_llegada'] ?? null,
            $r['fecha_salida'] ?? null,
            $r['puntual'] ?? null,
            $r['tolerancia'] ?? null,
            $r['descanso'] ?? null
        ];
    }

    return hash(
        'sha256',
        json_encode(
            $key,
            JSON_THROW_ON_ERROR
        )
    );
}

// ==========================================
// CONFIRMAR IMPORTACIÓN
// ==========================================

function batchConfirm(
    PDO $pdo,
    array $preview,
    array $actor
): array {

    $pdo->beginTransaction();

    try {

        // ==================================
        // REVALIDAR INFORMACIÓN
        // ==================================

        $result = batchClassify(
            $pdo,
            $preview['raw'],
            $preview['tipo'],
            $preview['opciones'],
            true
        );

        if (
            $result['resumen']['errores'] ||
            !hash_equals(
                $preview['fingerprint'],
                batchFingerprint($result)
            )
        ) {

            throw new InvalidArgumentException(
                'La información cambió después de la vista previa. Analiza nuevamente.'
            );
        }

        $count = 0;

        // ==================================
        // GUARDAR HORARIOS
        // ==================================

        if ($preview['tipo'] === 'horarios') {

            $stmt = $pdo->prepare(
                'INSERT INTO dbo.Asignacion_Turnos
                (
                    Id_Empleado,
                    Id_Turno,
                    Fecha_Inicio,
                    Fecha_Fin
                )
                VALUES (?, ?, ?, ?)'
            );

            foreach ($result['filas'] as $r) {

                if ($r['accion'] !== 'crear') {
                    continue;
                }

                $stmt->execute([
                    $r['id_empleado'],
                    $r['id_turno'],
                    $r['fecha_inicio'],
                    $r['fecha_fin']
                ]);

                $count++;
            }

        } else {

            // ==================================
            // GUARDAR ASISTENCIAS
            // ==================================

            $stmt = $pdo->prepare(
                'INSERT INTO dbo.Llegadas
                (
                    Id_Empleado,
                    Id_Turno,
                    Id_Punto,
                    Fecha_Llegada,
                    Fecha_Salida,
                    Llegada_A_Tiempo,
                    Minutos_Tolerancia_Dados
                )
                OUTPUT INSERTED.Id_Llegada
                VALUES (?, ?, NULL, ?, ?, ?, ?)'
            );

            // ==================================
            // PREPARAR AUDITORÍA
            // ==================================

            $audit = $pdo->prepare(
                'INSERT INTO dbo.Auditoria_Asistencias
                (
                    Id_Llegada,
                    Modificado_Por,
                    Campo_Modificado,
                    Valor_Anterior,
                    Valor_Nuevo,
                    Comentario
                )
                VALUES (
                    ?,
                    ?,
                    ?,
                    NULL,
                    ?,
                    ?
                )'
            );

            $who = $actor['nombre_usuario']
                . ' (#'
                . $actor['user_id']
                . ')';

            foreach ($result['filas'] as $r) {

                if ($r['accion'] !== 'crear') {
                    continue;
                }

                // ==================================
                // INSERTAR ASISTENCIA
                // ==================================

                $stmt->execute([
                    $r['id_empleado'],
                    $r['id_turno'],
                    $r['fecha_llegada'],
                    $r['fecha_salida'],
                    $r['puntual'],
                    $r['tolerancia']
                ]);

                // ==================================
                // OBTENER IDENTITY GENERADO
                // ==================================

                $newId = (int) $stmt->fetchColumn();

                $stmt->closeCursor();

                if ($newId <= 0) {

                    throw new RuntimeException(
                        'No se pudo obtener el identificador de asistencia.'
                    );
                }

                // ==================================
                // REGISTRAR AUDITORÍA
                // ==================================

                $audit->execute([
                    $newId,
                    $who,
                    'Importacion',
                    $r['fecha_llegada']
                        . ' / '
                        . $r['fecha_salida'],
                    'Alta histórica por importación Excel. Hoja '
                        . $r['hoja']
                        . ', fila '
                        . $r['fila']
                        . '.'
                ]);

                $count++;
            }
        }

        // ==================================
        // CONFIRMAR TRANSACCIÓN
        // ==================================

        $pdo->commit();

        return [
            'creados' => $count,
            'omitidos' => $result['resumen']['omitidos']
        ];

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}