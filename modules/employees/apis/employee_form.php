<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/employee_dates.php';
require_once __DIR__ . '/document_rules.php';
require_once __DIR__ . '/../../../config/permissions.php';


function formError(
    string $message,
    string $code,
    int $status = 422,
    ?PDO $pdo = null
): void {

    if ($pdo !== null && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    answerBackend('error', $message, $code, [], $status);

    exit;
}


function formBody(): array
{
    requireMethod('POST');

    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        formError('Datos inválidos.', 'INVALID_DATA', 400);
    }

    $token = $data['csrf_token'] ?? null;

    if (!is_string($token) || !verifyCsrfToken($token)) {

        formError(
            'Token de seguridad inválido.',
            'INVALID_CSRF_TOKEN',
            403
        );

    }

    return $data;
}


function formId($value): int
{
    $id = (is_string($value) || is_int($value))
        ? filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        )
        : false;

    if ($id === false) {
        formError('Identificador inválido.', 'INVALID_ID');
    }

    return $id;
}


function formText(
    array $data,
    string $field,
    int $max,
    bool $required = false
): ?string {

    $value = $data[$field] ?? '';

    if (!is_string($value)) {

        formError(
            'Formato inválido: ' . $field,
            'INVALID_FIELD'
        );

    }

    $value = trim($value);

    if (mb_strlen($value) > $max || ($required && $value === '')) {

        formError(
            'Revisa el campo ' . $field . '.',
            'INVALID_FIELD'
        );

    }

    return $value === '' ? null : $value;
}


function formFlag($value): int
{
    if (!in_array($value, [0, 1, '0', '1'], true)) {
        formError('Estado inválido.', 'INVALID_FLAG');
    }

    return (int)$value;
}


function saveEmployeeRecord(bool $editing): void
{
    requirePermission(
        $editing ? 'empleados.editar' : 'empleados.crear'
    );

    if (!$editing) {
        requirePermission('horarios.asignar');
    }

    $data = formBody();


    if (
        !array_key_exists('fecha_termina', $data) &&
        array_key_exists('fecha_termino', $data)
    ) {

        $data['fecha_termina'] = $data['fecha_termino'];

    }


    $id = $editing
        ? formId($data['id_empleado'] ?? null)
        : null;

    $shift = $editing
        ? null
        : formId($data['id_turno'] ?? null);

    $area = formId($data['id_area'] ?? null);

    $branchRaw = $data['id_sucursal'] ?? null;


    // Permitir conservar una sucursal NULL en empleados antiguos;
    // las altas requieren sucursal.

    $branch = $editing && ($branchRaw === null || $branchRaw === '')
        ? null
        : formId($branchRaw);


    $key = formText($data, 'clave', 30, true);

    $name = formText($data, 'nombre', 120, true);

    $email = formText($data, 'email', 120);


    if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {

        formError(
            'Correo electrónico inválido.',
            'INVALID_EMAIL'
        );

    }


    $hours = $data['horas_requeridas'] ?? '';

    if (
        !is_string($hours) &&
        !is_int($hours) &&
        !is_float($hours)
    ) {

        formError(
            'Horas requeridas inválidas.',
            'INVALID_HOURS'
        );

    }

    $hours = trim((string)$hours);

    if (
        $hours !== '' &&
        !preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $hours)
    ) {

        formError(
            'Las horas requeridas deben estar entre 0 y 999.99.',
            'INVALID_HOURS'
        );

    }


    $values = [
        'Clave' => $key,
        'Nombre_Empleado' => $name,
        'Id_Area' => $area,
        'Id_Sucursal' => $branch,
        'Email' => $email,

        'Horas_Requeridas' => $hours === ''
            ? null
            : $hours,

        'Expediente_Entregado' => formFlag(
            $data['expediente_entregado'] ?? null
        ),

        'Seguro_Medico_Entregado' => formFlag(
            $data['seguro_medico_entregado'] ?? null
        ),

        'Carta_Escolar_Entregada' => formFlag(
            $data['carta_escolar_entregada'] ?? null
        ),

        'Institucion' => formText($data, 'institucion', 150),

        'Escolaridad' => formText($data, 'escolaridad', 100),

        'Observaciones' => formText($data, 'observaciones', 10000)
    ];


    $pdo = null;

    try {

        $pdo = getConnection();

        $pdo->beginTransaction();

        $old = null;


        // OBTENER INFORMACIÓN ACTUAL DEL EMPLEADO

        if ($editing) {

            $stmt = $pdo->prepare("
                SELECT
                    Clave,
                    Id_Sucursal,
                    Fecha_Ingreso,
                    Fecha_Termino,
                    Expediente_Entregado,
                    Seguro_Medico_Entregado,
                    Carta_Escolar_Entregada
                FROM dbo.Empleados WITH (UPDLOCK, HOLDLOCK)
                WHERE Id_Empleado = :id
            ");

            $stmt->execute([
                'id' => $id
            ]);

            $old = $stmt->fetch(PDO::FETCH_ASSOC);

            $stmt->closeCursor();

            if (!$old) {

                formError(
                    'Empleado no encontrado.',
                    'EMPLOYEE_NOT_FOUND',
                    404,
                    $pdo
                );

            }


            $stmt = $pdo->prepare("
                SELECT DISTINCT Tipo
                FROM dbo.archivos_empleados
                WHERE Id_Empleado = :id
            ");

            $stmt->execute([
                'id' => $id
            ]);

            $documentTypes = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $stmt->closeCursor();

            try {

                validateDocumentFlags(
                    $values,
                    $documentTypes
                );

            } catch (InvalidArgumentException $error) {

                formError(
                    $error->getMessage(),
                    'DOCUMENTS_MUST_BE_DELETED',
                    409,
                    $pdo
                );

            }

        }


        // VALIDAR PERMISOS DE DOCUMENTOS

        foreach (employeeDocumentColumns() as $column) {

            if (
                $values[$column] !== (int)($old[$column] ?? 0) &&
                !hasPermission('documentos.estado')
            ) {

                formError(
                    'No tienes permiso para modificar el estado de entrega.',
                    'FORBIDDEN',
                    403,
                    $pdo
                );

            }

        }


        // VALIDAR FECHAS DEL EMPLEADO

        try {

            // Si una API anterior omite los nuevos campos,
            // conservar sus fechas actuales.

            $values['Fecha_Ingreso'] = array_key_exists(
                'fecha_ingreso',
                $data
            )
                ? employeeDate($data['fecha_ingreso'])
                : ($old['Fecha_Ingreso'] ?? null);


            $values['Fecha_Termino'] = array_key_exists(
                'fecha_termina',
                $data
            )
                ? employeeDate($data['fecha_termina'])
                : ($old['Fecha_Termino'] ?? null);


            employeeDateRange(
                $values['Fecha_Ingreso'],
                $values['Fecha_Termino']
            );

        } catch (InvalidArgumentException $error) {

            formError(
                $error->getMessage(),
                'INVALID_EMPLOYMENT_DATES',
                422,
                $pdo
            );

        }


        // VALIDAR DEPARTAMENTO

        $stmt = $pdo->prepare("
            SELECT Id_Area
            FROM dbo.Areas WITH (UPDLOCK, HOLDLOCK)
            WHERE Id_Area = :id
        ");

        $stmt->execute([
            'id' => $area
        ]);

        $existingArea = $stmt->fetchColumn();

        $stmt->closeCursor();

        if ($existingArea === false) {

            formError(
                'Departamento inválido.',
                'INVALID_AREA',
                422,
                $pdo
            );

        }


        // VALIDAR SUCURSAL

        if ($branch === null) {

            if (!$old || $old['Id_Sucursal'] !== null) {

                formError(
                    'Selecciona una sucursal válida.',
                    'INVALID_BRANCH',
                    422,
                    $pdo
                );

            }

        } else {

            $stmt = $pdo->prepare("
                SELECT Activo
                FROM dbo.Sucursales WITH (UPDLOCK, HOLDLOCK)
                WHERE Id_Sucursal = :id
            ");

            $stmt->execute([
                'id' => $branch
            ]);

            $active = $stmt->fetchColumn();

            $stmt->closeCursor();

            if (
                $active === false ||
                (
                    (int)$active !== 1 &&
                    (!$old || (int)$old['Id_Sucursal'] !== $branch)
                )
            ) {

                formError(
                    'Selecciona una sucursal activa.',
                    'INVALID_BRANCH',
                    422,
                    $pdo
                );

            }

        }


        // Lista fija, nunca proviene directamente del cliente.

        $columns = array_keys($values);


        if ($editing) {


            // ACTUALIZAR EMPLEADO

            $sets = array_map(
                static function ($col) {
                    return $col . ' = :' . $col;
                },
                $columns
            );

            $stmt = $pdo->prepare(
                'UPDATE dbo.Empleados SET ' .
                implode(', ', $sets) .
                ' WHERE Id_Empleado = :id'
            );

            $stmt->execute(
                $values + ['id' => $id]
            );

            $stmt->closeCursor();


        } else {


            // VALIDAR HORARIO ACTIVO

            $stmt = $pdo->prepare("
                SELECT Activo
                FROM dbo.Turnos WITH (UPDLOCK, HOLDLOCK)
                WHERE Id_Turno = :id
            ");

            $stmt->execute([
                'id' => $shift
            ]);

            $activeShift = $stmt->fetchColumn();

            $stmt->closeCursor();

            if ((int)$activeShift !== 1) {

                formError(
                    'Selecciona un horario activo.',
                    'INVALID_SHIFT',
                    422,
                    $pdo
                );

            }


            // REGISTRAR NUEVO EMPLEADO

            $stmt = $pdo->prepare(
                'INSERT INTO dbo.Empleados (' .
                implode(', ', $columns) .
                ') OUTPUT INSERTED.Id_Empleado VALUES (:' .
                implode(', :', $columns) .
                ')'
            );

            $stmt->execute($values);


            // OBTENER ID GENERADO POR SQL SERVER

            $id = (int)$stmt->fetchColumn();

            $stmt->closeCursor();


            // ASIGNAR HORARIO AL NUEVO EMPLEADO

            $stmt = $pdo->prepare("
                INSERT INTO dbo.Asignacion_Turnos (
                    Id_Empleado,
                    Id_Turno,
                    Fecha_Inicio,
                    Fecha_Fin
                )
                VALUES (
                    :empleado,
                    :turno,
                    :fecha,
                    NULL
                )
            ");

            $stmt->execute([
                'empleado' => $id,
                'turno' => $shift,
                'fecha' => date('Y-m-d')
            ]);

            $stmt->closeCursor();

        }


        // CONFIRMAR TRANSACCIÓN

        $pdo->commit();


        // RESPONDER AL FRONTEND

        answerBackend(
            'success',

            $editing
                ? 'Empleado actualizado correctamente.'
                : 'Empleado registrado correctamente.',

            '',

            [
                'id_empleado' => $id,

                'clave' => $key,

                'nombre' => $name,

                'qr_content' => $key,

                'clave_modificada' => $editing && $old['Clave'] !== $key,

                'fecha_ingreso' => $values['Fecha_Ingreso'],

                'fecha_termina' => $values['Fecha_Termino']
            ],

            $editing ? 200 : 201
        );

        exit;


    } catch (Throwable $error) {


        // ERRORES DE REGISTROS DUPLICADOS EN SQL SERVER

        if (
            $error instanceof PDOException &&
            in_array(
                (int)($error->errorInfo[1] ?? 0),
                [2601, 2627],
                true
            )
        ) {

            formError(
                'La clave o el correo ya está registrado.',
                'DUPLICATE_EMPLOYEE',
                409,
                $pdo
            );

        }


        error_log(
            '[employees/form] ' .
            $error->getMessage()
        );


        formError(
            'No se pudo guardar al empleado.',
            'SAVE_EMPLOYEE_ERROR',
            500,
            $pdo
        );

    }
}