<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';


// ==========================================
// CATÁLOGO OFICIAL DE PERMISOS
// ==========================================

$catalog = [

    // DASHBOARD

    ['dashboard.ver', 'Dashboard', 'Ver dashboard', 0],


    // EMPLEADOS

    ['empleados.ver', 'Empleados', 'Ver empleados', 0],

    ['empleados.crear', 'Empleados', 'Crear empleados', 0],

    ['empleados.editar', 'Empleados', 'Editar datos generales', 0],

    ['empleados.estado', 'Empleados', 'Activar o dar de baja', 0],

    ['empleados.qr.ver', 'Empleados', 'Ver código QR', 0],

    ['empleados.qr.descargar', 'Empleados', 'Descargar código QR', 0],


    // DEPARTAMENTOS

    ['departamentos.ver', 'Empleados', 'Ver departamentos', 0],

    [
        'departamentos.gestionar',
        'Empleados',
        'Crear, editar y eliminar departamentos',
        0
    ],


    // SUCURSALES

    ['sucursales.ver', 'Empleados', 'Ver sucursales', 0],

    [
        'sucursales.gestionar',
        'Empleados',
        'Crear, editar y eliminar sucursales',
        0
    ],


    // DOCUMENTOS

    [
        'documentos.ver',
        'Expedientes y firmas',
        'Consultar archivos y documentación',
        0
    ],

    ['documentos.subir', 'Expedientes y firmas', 'Subir archivos', 0],

    ['documentos.eliminar', 'Expedientes y firmas', 'Eliminar archivos', 0],

    ['documentos.descargar', 'Expedientes y firmas', 'Descargar archivos', 0],

    [
        'documentos.estado',
        'Expedientes y firmas',
        'Modificar estado de entrega',
        0
    ],


    // FIRMAS

    ['firmas.ver', 'Expedientes y firmas', 'Ver firma registrada', 0],

    ['firmas.editar', 'Expedientes y firmas', 'Registrar o modificar firma', 0],


    // HORARIOS

    ['horarios.ver', 'Horarios', 'Ver horarios', 0],

    ['horarios.editar', 'Horarios', 'Crear y editar turnos', 0],

    ['horarios.asignar', 'Horarios', 'Asignar horarios a empleados', 0],


    // ASISTENCIAS

    ['asistencias.ver', 'Asistencias', 'Ver historial de asistencia', 0],

    ['asistencias.entrada.editar', 'Asistencias', 'Corregir entrada', 0],

    ['asistencias.salida.editar', 'Asistencias', 'Corregir salida', 0],

    [
        'asistencias.auditoria.ver',
        'Asistencias',
        'Ver auditoría de ajustes',
        0
    ],


    // REPORTES

    ['reportes.ver', 'Reportes', 'Consultar reportes', 0],

    ['reportes.descargar', 'Reportes', 'Exportar PDF', 0],

    ['reportes.firmas', 'Reportes', 'Incluir firmas en reportes', 0],


    // ADMINISTRACIÓN

    [
        'usuarios.administrar',
        'Administracion',
        'Administrar cuentas y permisos',
        1
    ],

    [
        'roles.administrar',
        'Administracion',
        'Administrar roles',
        1
    ],


    // IMPORTACIONES

    [
        'upload.importar',
        'Importaciones',
        'Importar practicantes desde Excel',
        0
    ],

    [
        'upload.horarios',
        'Importaciones',
        'Importar asignaciones de horarios',
        0
    ],

    [
        'upload.asistencias',
        'Importaciones',
        'Importar asistencias históricas',
        0
    ]

];


// ==========================================
// VALIDAR MÉTODO Y PERMISOS
// ==========================================

if ($method === 'GET') {

    usersMethod('GET', 'usuarios.administrar');

} else {

    usersMethod('POST', 'roles.administrar');

    // VALIDAR CUERPO Y TOKEN CSRF

    usersBody();

}


$pdo = null;

try {

    $pdo = getConnection();


    // ==========================================
    // CONSULTAR CATÁLOGO DE PERMISOS
    // ==========================================

    if ($method === 'GET') {

        $stmt = $pdo->query("
            SELECT
                codigo,
                grupo,
                nombre,
                reservado
            FROM dbo.permisos
            ORDER BY grupo, nombre
        ");

        $permissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt->closeCursor();

        $registered = [];

        foreach ($permissions as &$permission) {

            $permission['reservado'] = (int)$permission['reservado'];

            $registered[$permission['codigo']] = true;

        }

        unset($permission);


        // DETECTAR PERMISOS FALTANTES

        $missing = [];

        foreach ($catalog as $permission) {

            if (!isset($registered[$permission[0]])) {

                $missing[] = [
                    'codigo' => $permission[0],
                    'grupo' => $permission[1],
                    'nombre' => $permission[2],
                    'reservado' => $permission[3]
                ];

            }

        }


        answerBackend(
            'success',
            'Catálogo de permisos obtenido.',
            '',
            [
                'permisos' => $permissions,
                'faltantes' => $missing,
                'total' => count($permissions),
                'total_catalogo' => count($catalog),
                'total_faltantes' => count($missing)
            ],
            200
        );

        exit;

    }


    // ==========================================
    // SINCRONIZAR PERMISOS
    // ==========================================

    $pdo->beginTransaction();

    $created = [];
    $updated = [];
    $unchanged = [];


    // PREPARAR CONSULTAS

    $find = $pdo->prepare("
        SELECT
            codigo,
            grupo,
            nombre,
            reservado
        FROM dbo.permisos WITH (UPDLOCK, HOLDLOCK)
        WHERE codigo = :codigo
    ");

    $insert = $pdo->prepare("
        INSERT INTO dbo.permisos (
            codigo,
            grupo,
            nombre,
            reservado
        )
        VALUES (
            :codigo,
            :grupo,
            :nombre,
            :reservado
        )
    ");

    $update = $pdo->prepare("
        UPDATE dbo.permisos
        SET
            grupo = :grupo,
            nombre = :nombre,
            reservado = :reservado
        WHERE codigo = :codigo
    ");


    // RECORRER CATÁLOGO OFICIAL

    foreach ($catalog as $permission) {

        [$code, $group, $name, $reserved] = $permission;

        $find->execute([
            'codigo' => $code
        ]);

        $existing = $find->fetch(PDO::FETCH_ASSOC);

        $find->closeCursor();


        // CREAR PERMISO FALTANTE

        if (!$existing) {

            $insert->execute([
                'codigo' => $code,
                'grupo' => $group,
                'nombre' => $name,
                'reservado' => $reserved
            ]);

            $insert->closeCursor();

            $created[] = $code;

            continue;

        }


        // CONSERVAR PROTECCIÓN DE PERMISOS RESERVADOS

        $reserved = max(
            $reserved,
            (int)$existing['reservado']
        );


        // ACTUALIZAR SI EXISTEN CAMBIOS

        if (
            $existing['grupo'] !== $group ||
            $existing['nombre'] !== $name ||
            (int)$existing['reservado'] !== $reserved
        ) {

            $update->execute([
                'codigo' => $code,
                'grupo' => $group,
                'nombre' => $name,
                'reservado' => $reserved
            ]);

            $update->closeCursor();

            $updated[] = [
                'codigo' => $code,
                'antes' => $existing,
                'despues' => [
                    'grupo' => $group,
                    'nombre' => $name,
                    'reservado' => $reserved
                ]
            ];

        } else {

            $unchanged[] = $code;

        }

    }


    // ==========================================
    // REGISTRAR AUDITORÍA
    // ==========================================

    if ($created || $updated) {

        usersAudit(
            $pdo,
            'CATALOGO_PERMISOS_SINCRONIZADO',
            'permisos',
            [
                'creados' => $created,
                'actualizados' => $updated
            ]
        );

    }


    // ==========================================
    // CONFIRMAR TRANSACCIÓN
    // ==========================================

    $pdo->commit();


    // ==========================================
    // RESPONDER AL FRONTEND
    // ==========================================

    answerBackend(
        'success',
        'Catálogo de permisos sincronizado correctamente.',
        '',
        [
            'creados' => $created,
            'actualizados' => $updated,
            'sin_cambios' => $unchanged,
            'total_creados' => count($created),
            'total_actualizados' => count($updated),
            'total_sin_cambios' => count($unchanged)
        ],
        200
    );

} catch (Throwable $error) {

    usersFailure($pdo, $error);

}