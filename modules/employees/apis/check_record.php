<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../../config/db.php';
require_once __DIR__ . '/../../../config/response.php';


// RESPONDER ERRORES

function attendanceError(
    string $message,
    string $code,
    ?PDO $pdo = null
): void {

    if ($pdo !== null && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    answerBackend(
        'error',
        $message,
        $code
    );

    exit;
}


// 1. VALIDAR METODO HTTP
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {

    attendanceError(
        'Método no permitido. Usa POST.',
        'METHOD_NOT_ALLOWED'
    );

}


// 2. OBTENER DATOS
$input = json_decode(
    file_get_contents('php://input'),
    true
);

if (!is_array($input)) {
    attendanceError(
        'Datos inválidos.',
        'INVALID_JSON'
    );
}

$source = $input['source'] ?? '';
if (!in_array($source, ['qr', 'credentials'], true)) {
    attendanceError(
        'Método de registro inválido.',
        'INVALID_SOURCE'
    );
}


// 3. VALIDAR DATOS
if ($source === 'qr') {
    $codigo = $input['codigo'] ?? '';
    if (!is_string($codigo)) {
        attendanceError(
            'Código QR inválido.',
            'INVALID_QR'
        );

    }

    $codigo = trim($codigo);

    if ($codigo === '' || mb_strlen($codigo) > 30) {

        attendanceError(
            'Código QR inválido.',
            'INVALID_QR'
        );

    }

} else {

    $usuario = $input['usuario'] ?? '';
    $password = $input['password'] ?? '';

    if (
        !is_string($usuario) ||
        !is_string($password) ||
        trim($usuario) === '' ||
        $password === ''
    ) {

        attendanceError(
            'Completa las credenciales.',
            'INVALID_CREDENTIALS'
        );

    }

    $usuario = trim($usuario);

}


$pdo = null;

try {

    $pdo = getConnection();

    $pdo->beginTransaction();


    // 4. BUSCAR EMPLEADO MEDIANTE QR

    if ($source === 'qr') {

        $sql = "
            SELECT TOP (1)
                E.Id_Empleado,
                E.Clave,
                E.Nombre_Empleado,
                E.Activo,
                E.Id_Sucursal,
                S.Nombre AS Sucursal,
                S.Zona_Horaria
            FROM dbo.Empleados E WITH (UPDLOCK, HOLDLOCK)
            LEFT JOIN dbo.Sucursales S
                ON S.Id_Sucursal = E.Id_Sucursal
            WHERE E.Clave = :codigo
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            ':codigo' => $codigo
        ]);

        $employee = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        if (!$employee) {

            attendanceError(
                'El código QR no pertenece a un empleado registrado.',
                'EMPLOYEE_NOT_FOUND',
                $pdo
            );

        }

    } else {


        // 5. BUSCAR EMPLEADO MEDIANTE CREDENCIALES

        $sql = "
            SELECT TOP (1)
                U.user_id,
                U.nombre_usuario,
                U.password,
                E.Id_Empleado,
                E.Clave,
                E.Nombre_Empleado,
                E.Activo,
                E.Id_Sucursal,
                S.Nombre AS Sucursal,
                S.Zona_Horaria
            FROM dbo.users U WITH (UPDLOCK, HOLDLOCK)
            INNER JOIN dbo.Empleados E WITH (UPDLOCK, HOLDLOCK)
                ON E.Id_Empleado = U.Id_Empleado
            LEFT JOIN dbo.Sucursales S
                ON S.Id_Sucursal = E.Id_Sucursal
            WHERE U.nombre_usuario = :usuario
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            ':usuario' => $usuario
        ]);

        $employee = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        if (
            !$employee ||
            !password_verify(
                $password,
                $employee['password']
            )
        ) {

            attendanceError(
                'Usuario o contraseña incorrectos.',
                'INVALID_CREDENTIALS',
                $pdo
            );

        }

    }


    // 6. VERIFICAR ESTADO DEL EMPLEADO

    if ((int) $employee['Activo'] !== 1) {

        attendanceError(
            'El empleado se encuentra inactivo.',
            'EMPLOYEE_INACTIVE',
            $pdo
        );

    }

    $idEmpleado = (int) $employee['Id_Empleado'];


    // 7. OBTENER FECHA Y HORA LOCAL DE LA SUCURSAL

    // El servidor proporciona el instante real. La sucursal determina
    // la zona horaria, sin confiar en el reloj del navegador.
    // Los empleados antiguos sin sucursal usan Ciudad de México.

    $zonaHoraria = $employee['Zona_Horaria'] ?? 'America/Mexico_City';

    if ($zonaHoraria === '') {
        $zonaHoraria = 'America/Mexico_City';
    }

    if (!in_array($zonaHoraria, DateTimeZone::listIdentifiers(), true)) {
        attendanceError(
            'La zona horaria de la sucursal no es válida. Solicita una revisión al administrador.',
            'INVALID_BRANCH_TIMEZONE',
            $pdo
        );
    }

    $zona = new DateTimeZone($zonaHoraria);

    $ahora = new DateTimeImmutable('now', $zona);

    // SQL Server usa DATETIME2(0). Conservar el formato de hora local
    // empleado por los módulos de revisión y reportes.

    $fechaActual = $ahora->format('Y-m-d');

    $fechaLlegada = $ahora->format('Y-m-d H:i:s');


    // 8.1 VERIFICAR SI YA EXISTE UNA ASISTENCIA HOY
    $inicioDia = $ahora
        ->setTime(0, 0, 0)
        ->format('Y-m-d H:i:s');

    $finDia = $ahora
        ->setTime(0, 0, 0)
        ->modify('+1 day')
        ->format('Y-m-d H:i:s');


    $stmt = $pdo->prepare("
        SELECT TOP (2)
            Id_Llegada,
            Id_Turno,
            Fecha_Llegada,
            Fecha_Salida,
            Llegada_A_Tiempo,
            Minutos_Tolerancia_Dados
        FROM dbo.Llegadas WITH (UPDLOCK, HOLDLOCK)
        WHERE Id_Empleado = :id_empleado
        AND Fecha_Llegada >= :inicio_dia
        AND Fecha_Llegada < :fin_dia
        ORDER BY Fecha_Llegada DESC, Id_Llegada DESC
    ");

    $stmt->execute([
        ':id_empleado' => $idEmpleado,
        ':inicio_dia' => $inicioDia,
        ':fin_dia' => $finDia
    ]);

    $registrosHoy = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();


    // VERIFICAR REGISTROS INCONSISTENTES

    if (count($registrosHoy) > 1) {

        attendanceError(
            'Existen varias entradas registradas hoy. Solicita una revisión al administrador.',
            'MULTIPLE_ATTENDANCES',
            $pdo
        );

    }


    // OBTENER ASISTENCIA DEL DIA

    $asistencia = $registrosHoy[0] ?? null;


    // SI EXISTE UNA ASISTENCIA, REGISTRAR SALIDA

    if ($asistencia !== null) {


        // VERIFICAR SI YA REGISTRO SU SALIDA

        if ($asistencia['Fecha_Salida'] !== null) {

            attendanceError(
                'Ya registraste tu entrada y salida del día de hoy.',
                'ATTENDANCE_COMPLETED',
                $pdo
            );

        }


        // OBTENER FECHA DE ENTRADA ORIGINAL

        $entrada = new DateTimeImmutable(
            $asistencia['Fecha_Llegada'],
            $ahora->getTimezone()
        );

        if ($entrada > $ahora) {

            attendanceError(
                'La fecha de entrada registrada no es válida.',
                'INVALID_ATTENDANCE_DATE',
                $pdo
            );

        }


        // OBTENER FECHA DE SALIDA

        $fechaSalida = $ahora->format('Y-m-d H:i:s');


        // CALCULAR TIEMPO TRABAJADO

        $segundosTrabajados =
            $ahora->getTimestamp() -
            $entrada->getTimestamp();

        $minutosTrabajados = intdiv(
            $segundosTrabajados,
            60
        );

        $horas = intdiv($minutosTrabajados, 60);

        $minutos = $minutosTrabajados % 60;


        // ACTUALIZAR REGISTRO DE ASISTENCIA

        $stmt = $pdo->prepare("
            UPDATE dbo.Llegadas
            SET Fecha_Salida = :fecha_salida
            WHERE Id_Llegada = :id_llegada
            AND Id_Empleado = :id_empleado
            AND Fecha_Salida IS NULL
        ");

        $stmt->execute([
            ':fecha_salida' => $fechaSalida,
            ':id_llegada' => $asistencia['Id_Llegada'],
            ':id_empleado' => $idEmpleado
        ]);


        // VERIFICAR QUE SE ACTUALIZO EL REGISTRO

        if ($stmt->rowCount() !== 1) {

            attendanceError(
                'No se pudo registrar la salida.',
                'UPDATE_ATTENDANCE_ERROR',
                $pdo
            );

        }


        // CONFIRMAR TRANSACCION

        $stmt->closeCursor();
        $pdo->commit();


        // RESPONDER AL FRONTEND

        answerBackend(
            'success',
            'Hasta luego, ' .
            $employee['Nombre_Empleado'] .
            '. Tu salida fue registrada correctamente. ' .
            "Tiempo registrado: $horas horas y $minutos minutos.",
            '',
            [
                'tipo_registro' => 'salida',

                'id_llegada' => (int)
                    $asistencia['Id_Llegada'],

                'id_empleado' => $idEmpleado,

                'clave' => $employee['Clave'],

                'nombre' => $employee['Nombre_Empleado'],

                'id_turno' => $asistencia['Id_Turno'] === null
                    ? null
                    : (int)$asistencia['Id_Turno'],

                'fecha_llegada' => $asistencia['Fecha_Llegada'],

                'fecha_salida' => $fechaSalida,

                'llegada_a_tiempo' =>
                    $asistencia['Llegada_A_Tiempo'] === null
                        ? null
                        : (int)$asistencia['Llegada_A_Tiempo'],

                'segundos_trabajados' => $segundosTrabajados,

                'minutos_trabajados' => $minutosTrabajados,

                'horas_trabajadas' => $horas,

                'minutos_restantes' => $minutos,

                'zona_horaria' => $zonaHoraria,
                'id_sucursal' => $employee['Id_Sucursal'] === null
                    ? null
                    : (int)$employee['Id_Sucursal'],
                'sucursal' => $employee['Sucursal'],
                'hora_actual' => $ahora->format('H:i:s'),
                'fecha_hora_local' => $ahora->format(DateTimeInterface::ATOM),

                'metodo' => $source
            ]
        );

        exit;

    }

    // SI NO EXISTE UNA ASISTENCIA HOY,
    // CONTINUAR CON EL REGISTRO NORMAL DE ENTRADA.


    // 8. EVITAR REGISTROS DUPLICADOS

    $stmt = $pdo->prepare("
        SELECT TOP (1) Id_Llegada
        FROM dbo.Llegadas
        WHERE Id_Empleado = :id_empleado
        AND Fecha_Llegada >= :fecha_limite
        AND Fecha_Llegada <= :fecha_actual
    ");

    $stmt->execute([
        ':id_empleado' => $idEmpleado,

        ':fecha_limite' => $ahora
            ->modify('-60 seconds')
            ->format('Y-m-d H:i:s'),

        ':fecha_actual' => $fechaLlegada
    ]);

    if ($stmt->fetchColumn() !== false) {

        attendanceError(
            'Tu asistencia ya fue registrada recientemente.',
            'DUPLICATE_ATTENDANCE',
            $pdo
        );

    }


    $stmt->closeCursor();


    // 9. OBTENER HORARIO VIGENTE DEL EMPLEADO

    $stmt = $pdo->prepare("
        SELECT TOP (1)
            T.Id_Turno,
            T.Nombre,
            T.Hora_Entrada,
            T.Hora_Salida,
            T.Tolerancia_Min_Default AS Minutos_Tolerancia_Default
        FROM dbo.Asignacion_Turnos AT
        INNER JOIN dbo.Turnos T
            ON T.Id_Turno = AT.Id_Turno
        WHERE AT.Id_Empleado = :id_empleado
        AND AT.Fecha_Inicio <= :fecha_inicio
        AND (
            AT.Fecha_Fin IS NULL
            OR AT.Fecha_Fin >= :fecha_fin
        )
        ORDER BY
            AT.Fecha_Inicio DESC,
            AT.Id_Asignacion DESC
    ");

    $stmt->execute([
        ':id_empleado' => $idEmpleado,
        ':fecha_inicio' => $fechaActual,
        ':fecha_fin' => $fechaActual
    ]);

    $turno = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();


    // 10. CALCULAR TOLERANCIA

    $idTurno = null;
    $nombreTurno = null;
    $minutosTolerancia = 0;
    $llegadaATiempo = null;
    $minutosRetardo = null;
    $horaEntrada = null;
    $horaLimite = null;

    if ($turno) {

        $idTurno = (int) $turno['Id_Turno'];

        $nombreTurno = $turno['Nombre'];

        $minutosTolerancia = (int)
            $turno['Minutos_Tolerancia_Default'];


        // Hora en la que debe entrar el empleado.

        $horaEntrada = new DateTimeImmutable(
            $fechaActual . ' ' . $turno['Hora_Entrada'],
            $ahora->getTimezone()
        );


        // Hora máxima permitida con tolerancia.

        $horaLimite = $horaEntrada->modify(
            '+' . $minutosTolerancia . ' minutes'
        );


        // Verificar si llegó a tiempo.

        $llegadaATiempo = (
            $ahora->getTimestamp() <= $horaLimite->getTimestamp()
        ) ? 1 : 0;


        // Calcular minutos transcurridos después
        // del límite de tolerancia.

        $segundosRetardo =
            $ahora->getTimestamp() -
            $horaLimite->getTimestamp();

        $minutosRetardo = max(
            0,
            (int) ceil($segundosRetardo / 60)
        );

    }


    // 11. REGISTRAR ASISTENCIA

    $sql = "
        INSERT INTO dbo.Llegadas (
            Id_Empleado,
            Id_Turno,
            Id_Punto,
            Fecha_Llegada,
            Fecha_Salida,
            Llegada_A_Tiempo,
            Minutos_Tolerancia_Dados
        )
        OUTPUT INSERTED.Id_Llegada
        VALUES (
            :id_empleado,
            :id_turno,
            NULL,
            :fecha_llegada,
            NULL,
            :llegada_a_tiempo,
            :minutos_tolerancia
        )
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':id_empleado' => $idEmpleado,
        ':id_turno' => $idTurno,
        ':fecha_llegada' => $fechaLlegada,
        ':llegada_a_tiempo' => $llegadaATiempo,
        ':minutos_tolerancia' => $minutosTolerancia
    ]);

    $idLlegada = (int) $stmt->fetchColumn();
    $stmt->closeCursor();

    $pdo->commit();


    // 12. PREPARAR MENSAJE

    $message = 'Bienvenido, ' .
        $employee['Nombre_Empleado'];

    if ($llegadaATiempo === 0) {

        $message .= '. Tu llegada fue registrada con retardo.';

    } elseif ($llegadaATiempo === 1) {

        $message .= '. Tu llegada fue registrada correctamente.';

    } else {

        $message .= '. Llegada registrada, pero no tienes un horario asignado.';

    }


    // 13. RESPUESTA

    answerBackend(
        'success',
        $message,
        '',
        [
            'id_llegada' => $idLlegada,

            'id_empleado' => $idEmpleado,

            'clave' => $employee['Clave'],

            'nombre' => $employee['Nombre_Empleado'],

            'id_turno' => $idTurno,

            'nombre_turno' => $nombreTurno,

            'fecha_llegada' => $fechaLlegada,

            'hora_entrada' => $horaEntrada !== null
                ? $horaEntrada->format('H:i:s')
                : null,

            'hora_limite' => $horaLimite !== null
                ? $horaLimite->format('H:i:s')
                : null,

            'llegada_a_tiempo' => $llegadaATiempo,

            'minutos_tolerancia_dados' => $minutosTolerancia,

            'minutos_retardo' => $minutosRetardo,

            'zona_horaria' => $zonaHoraria,
            'id_sucursal' => $employee['Id_Sucursal'] === null
                ? null
                : (int)$employee['Id_Sucursal'],
            'sucursal' => $employee['Sucursal'],
            'hora_actual' => $ahora->format('H:i:s'),
            'fecha_hora_local' => $ahora->format(DateTimeInterface::ATOM),

            'metodo' => $source
        ]
    );

    exit;

} catch (Throwable $error) {

    if ($pdo !== null && $pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log(
        'Error al registrar asistencia: ' .
        $error->getMessage()
    );

    answerBackend(
        'error',
        'No se pudo registrar la asistencia.',
        'ATTENDANCE_ERROR'
    );

    exit;

}