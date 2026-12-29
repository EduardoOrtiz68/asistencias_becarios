<?php
declare(strict_types=1);

/*
 * SIGI - IMPORTACIÓN DE PRACTICANTES
 * SQL Server 2022 Express
 * Base de datos: control_asistencias
 */

// ==========================================
// OBTENER NOMBRES DE EMPLEADOS
// ==========================================

function importEmployeeNames(PDO $pdo): array
{
    $names = [];

    $stmt = $pdo->query(
        'SELECT Nombre_Empleado
         FROM dbo.Empleados'
    );

    foreach ($stmt as $e) {

        $key = importNormalize(
            $e['Nombre_Empleado']
        );

        $names[$key] = ($names[$key] ?? 0) + 1;
    }

    return $names;
}

// ==========================================
// BUSCAR ÁREAS Y SUCURSALES
// ==========================================

function importFindCatalog(
    PDO $pdo,
    string $type,
    string $name
): ?array {

    if ($type === 'area') {

        $sql = '
            SELECT TOP (1)
                Id_Area AS id,
                Nombre AS nombre,
                CAST(1 AS INT) AS activo
            FROM dbo.Areas
            WHERE Nombre = :nombre
        ';

    } elseif ($type === 'sucursal') {

        $sql = '
            SELECT TOP (1)
                Id_Sucursal AS id,
                Nombre AS nombre,
                Activo AS activo
            FROM dbo.Sucursales
            WHERE Nombre = :nombre
        ';

    } else {

        throw new LogicException(
            'Catálogo inválido.'
        );
    }

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'nombre' => $name
    ]);

    $row = $stmt->fetch(
        PDO::FETCH_ASSOC
    );

    $stmt->closeCursor();

    return $row ?: null;
}

// ==========================================
// CLASIFICAR REGISTROS
// ==========================================

function importClassify(
    PDO $pdo,
    array $rows
): array {

    $names = importEmployeeNames($pdo);

    $summary = [
        'nuevos' => 0,
        'existentes' => 0,
        'errores' => 0,
        'areas_nuevas' => 0,
        'sucursales_nuevas' => 0
    ];

    $areas = [];
    $branches = [];

    foreach ($rows as &$r) {

        // ==================================
        // VALIDAR ERRORES PREVIOS
        // ==================================

        if ($r['errores']) {

            $r['accion'] = 'error';

            $summary['errores']++;

            continue;
        }

        // ==================================
        // NORMALIZAR NOMBRE
        // ==================================

        $key = importNormalize(
            $r['nombre']
        );

        // ==================================
        // DETECTAR EMPLEADO EXISTENTE
        // ==================================

        if (isset($names[$key])) {

            $r['accion'] = 'omitir';

            $summary['existentes']++;

            $r['advertencias'][] =
                $names[$key] > 1
                    ? 'Hay varios empleados con este nombre. No se modificará ninguno.'
                    : 'Ya existe un empleado con este nombre; no se modificarán sus datos.';

            continue;
        }

        // ==================================
        // BUSCAR ÁREA
        // ==================================

        $area = importFindCatalog(
            $pdo,
            'area',
            $r['area']
        );

        // ==================================
        // BUSCAR SUCURSAL
        // ==================================

        $branch = importFindCatalog(
            $pdo,
            'sucursal',
            $r['sucursal']
        );

        // ==================================
        // VALIDAR SUCURSAL ACTIVA
        // ==================================

        if (
            $branch &&
            (int) $branch['activo'] !== 1
        ) {

            $r['accion'] = 'error';

            $r['errores'][] =
                'La sucursal existe, pero está inactiva. Actívala antes de importar.';

            $summary['errores']++;

            continue;
        }

        // ==================================
        // MARCAR REGISTRO NUEVO
        // ==================================

        $r['accion'] = 'crear';

        $summary['nuevos']++;

        $r['crear_area'] = $area === null;

        $r['crear_sucursal'] = $branch === null;

        if (!$area) {

            $areas[
                importNormalize($r['area'])
            ] = true;
        }

        if (!$branch) {

            $branches[
                importNormalize($r['sucursal'])
            ] = true;
        }
    }

    unset($r);

    // ==================================
    // RESUMEN
    // ==================================

    $summary['areas_nuevas'] = count($areas);

    $summary['sucursales_nuevas'] = count($branches);

    return [
        'filas' => $rows,
        'resumen' => $summary
    ];
}

// ==========================================
// CREAR O RECUPERAR CATÁLOGO
// ==========================================

function importEnsureCatalog(
    PDO $pdo,
    string $type,
    string $name,
    array &$summary
): int {

    // ==================================
    // BUSCAR REGISTRO EXISTENTE
    // ==================================

    $row = importFindCatalog(
        $pdo,
        $type,
        $name
    );

    if ($row) {

        if ((int) $row['activo'] !== 1) {

            throw new RuntimeException(
                'Una sucursal fue desactivada. Revisa la vista previa.'
            );
        }

        return (int) $row['id'];
    }

    // ==================================
    // PREPARAR INSERCIÓN SQL SERVER
    // ==================================

    if ($type === 'area') {

        $sql = '
            INSERT INTO dbo.Areas
                (Nombre)
            OUTPUT INSERTED.Id_Area
            VALUES (?)
        ';

        $summaryKey = 'areas_creadas';

    } elseif ($type === 'sucursal') {

        $sql = '
            INSERT INTO dbo.Sucursales
                (Nombre, Activo)
            OUTPUT INSERTED.Id_Sucursal
            VALUES (?, 1)
        ';

        $summaryKey = 'sucursales_creadas';

    } else {

        throw new LogicException(
            'Catálogo inválido.'
        );
    }

    try {

        // ==================================
        // INSERTAR REGISTRO
        // ==================================

        $stmt = $pdo->prepare($sql);

        $stmt->execute([$name]);

        // ==================================
        // RECUPERAR IDENTITY
        // ==================================

        $id = (int) $stmt->fetchColumn();

        $stmt->closeCursor();

        if ($id <= 0) {

            throw new RuntimeException(
                'No se pudo obtener el identificador del catálogo.'
            );
        }

        $summary[$summaryKey]++;

        return $id;

    } catch (PDOException $e) {

        // ==================================
        // DETECTAR CLAVE DUPLICADA
        // ==================================

        $sqlServerCode = (int) (
            $e->errorInfo[1] ?? 0
        );

        if (
            !in_array(
                $sqlServerCode,
                [2601, 2627],
                true
            )
        ) {
            throw $e;
        }

        /*
         * Una violación UNIQUE dentro de una
         * transacción puede dejarla no confirmable.
         *
         * No continuamos insertando registros
         * después de este error.
         *
         * La operación principal revertirá
         * la transacción completa.
         */

        throw $e;
    }
}

// ==========================================
// CONFIRMAR IMPORTACIÓN
// ==========================================

function importCommitRows(
    PDO $pdo,
    array $rows
): array {

    if ($pdo->inTransaction()) {

        throw new RuntimeException(
            'Ya existe una transacción activa.'
        );
    }

    // ==================================
    // INICIAR TRANSACCIÓN
    // ==================================

    $pdo->beginTransaction();

    try {

        // ==================================
        // BLOQUEO DE IMPORTACIÓN SQL SERVER
        // ==================================

        /*
         * sp_getapplock sustituye GET_LOCK().
         *
         * Transaction:
         * El bloqueo se libera al confirmar
         * o revertir la transacción.
         */

        $lockStmt = $pdo->prepare(
            "DECLARE @resultado INT;

             EXEC @resultado = sys.sp_getapplock
                @Resource = N'SIGI:importacion_practicantes',
                @LockMode = 'Exclusive',
                @LockOwner = 'Transaction',
                @LockTimeout = 10000;

             SELECT @resultado AS resultado;"
        );

        $lockStmt->execute();

        $lock = (int) $lockStmt->fetchColumn();

        $lockStmt->closeCursor();

        if ($lock < 0) {

            throw new RuntimeException(
                'Ya hay otra importación en curso o no se pudo obtener el bloqueo.'
            );
        }

        // ==================================
        // RECONSULTAR EMPLEADOS
        // ==================================

        $names = importEmployeeNames($pdo);

        // ==================================
        // PREPARAR RESUMEN
        // ==================================

        $summary = [
            'creados' => 0,
            'omitidos' => 0,
            'areas_creadas' => 0,
            'sucursales_creadas' => 0
        ];

        $results = [];

        // ==================================
        // PREPARAR INSERCIÓN DE EMPLEADOS
        // ==================================

        $sql = '
            INSERT INTO dbo.Empleados
            (
                Clave,
                Nombre_Empleado,
                Id_Area,
                Id_Sucursal,
                Email,
                Institucion,
                Escolaridad,
                Fecha_Ingreso,
                Fecha_Termino,
                Horas_Requeridas,
                Expediente_Entregado,
                Seguro_Medico_Entregado,
                Carta_Escolar_Entregada,
                Observaciones,
                Activo
            )
            VALUES
            (
                :clave,
                :nombre,
                :area,
                :sucursal,
                NULL,
                :institucion,
                :escolaridad,
                :ingreso,
                :termino,
                :horas,
                :expediente,
                :seguro,
                :carta,
                :observaciones,
                1
            )
        ';

        $stmt = $pdo->prepare($sql);

        // ==================================
        // PROCESAR REGISTROS
        // ==================================

        foreach ($rows as $r) {

            // ==================================
            // VALIDAR ERRORES
            // ==================================

            if ($r['errores']) {

                throw new RuntimeException(
                    'La vista previa contiene errores. Corrige el Excel.'
                );
            }

            $key = importNormalize(
                $r['nombre']
            );

            // ==================================
            // OMITIR EMPLEADOS EXISTENTES
            // ==================================

            if (
                isset($names[$key]) ||
                $r['accion'] === 'omitir'
            ) {

                $summary['omitidos']++;

                $results[] = [
                    'fila' => $r['fila'],
                    'nombre' => $r['nombre'],
                    'accion' => 'omitido',
                    'clave' => null
                ];

                continue;
            }

            // ==================================
            // VALIDAR ACCIÓN
            // ==================================

            if ($r['accion'] !== 'crear') {

                throw new RuntimeException(
                    'Estado de fila inválido.'
                );
            }

            // ==================================
            // OBTENER ÁREA
            // ==================================

            $area = importEnsureCatalog(
                $pdo,
                'area',
                $r['area'],
                $summary
            );

            // ==================================
            // OBTENER SUCURSAL
            // ==================================

            $branch = importEnsureCatalog(
                $pdo,
                'sucursal',
                $r['sucursal'],
                $summary
            );

            // ==================================
            // GENERAR CLAVE ÚNICA
            // ==================================

            $code = 'PRA-' . strtoupper(
                bin2hex(
                    random_bytes(10)
                )
            );

            // ==================================
            // INSERTAR EMPLEADO
            // ==================================

            $stmt->execute([
                'clave' => $code,
                'nombre' => $r['nombre'],
                'area' => $area,
                'sucursal' => $branch,
                'institucion' => $r['institucion'],
                'escolaridad' => $r['escolaridad'],
                'ingreso' => $r['fecha_ingreso'],
                'termino' => $r['fecha_termino'],
                'horas' => $r['horas_requeridas'],
                'expediente' => $r['expediente'],
                'seguro' => $r['seguro'],
                'carta' => $r['carta'],
                'observaciones' => $r['observaciones']
            ]);

            // ==================================
            // ACTUALIZAR CONTROL DE DUPLICADOS
            // ==================================

            $names[$key] = 1;

            $summary['creados']++;

            // ==================================
            // REGISTRAR RESULTADO
            // ==================================

            $results[] = [
                'fila' => $r['fila'],
                'nombre' => $r['nombre'],
                'accion' => 'creado',
                'clave' => $code
            ];
        }

        // ==================================
        // CONFIRMAR TRANSACCIÓN
        // ==================================

        $pdo->commit();

        // ==================================
        // RESPUESTA
        // ==================================

        return [
            'resumen' => $summary,
            'filas' => $results
        ];

    } catch (Throwable $e) {

        // ==================================
        // REVERTIR OPERACIONES
        // ==================================

        if ($pdo->inTransaction()) {

            $pdo->rollBack();
        }

        throw $e;
    }
}