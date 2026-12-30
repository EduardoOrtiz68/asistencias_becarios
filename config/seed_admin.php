<?php
declare(strict_types=1);

/**
 * Inicializador del sistema.
 *
 * Crea el catálogo de permisos y la cuenta superadministradora.
 * Compatible con SQL Server.
 */
require_once __DIR__ . '/db.php';


// ==========================================
// PROTEGER EJECUCIÓN DEL SCRIPT
// ==========================================
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo puede ejecutarse desde la consola.');
}


// ==========================================
// CONFIGURACIÓN
// ==========================================
$username = 'admin';
$envPassword = getenv('ADMIN_PASSWORD');
$plainPassword = $envPassword === false
    ? ''
    : $envPassword;


// ==========================================
// CATÁLOGO OFICIAL DE PERMISOS
// ==========================================
$permissions = [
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

    // ADMINISTRACIÓN (PERMISOS RESERVADOS)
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


$pdo = null;
try {

    // ==========================================
    // VALIDAR CONTRASEÑA
    // ==========================================
    if (
        $plainPassword !== '' &&
        (
            strlen($plainPassword) < 12 ||
            strlen($plainPassword) > 72 ||
            strpos($plainPassword, "\0") !== false
        )
    ) {

        throw new RuntimeException(
            'La contraseña debe tener entre 12 y 72 bytes.'
        );

    }


    // ==========================================
    // CONECTAR A SQL SERVER
    // ==========================================
    $pdo = getConnection();
    $pdo->beginTransaction();


    // ==========================================
    // CREAR CATÁLOGO DE PERMISOS
    // ==========================================
    $createdPermissions = 0;
    $updatedPermissions = 0;
    $existingPermissions = 0;


    $findPermission = $pdo->prepare("
        SELECT codigo, reservado
        FROM dbo.permisos WITH (UPDLOCK, HOLDLOCK)
        WHERE codigo = :codigo
    ");


    $insertPermission = $pdo->prepare("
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


    $protectPermission = $pdo->prepare("
        UPDATE dbo.permisos
        SET reservado = 1
        WHERE codigo = :codigo
    ");


    foreach ($permissions as $permission) {
        [$code, $group, $name, $reserved] = $permission;


        // BUSCAR PERMISO EXISTENTE
        $findPermission->execute([
            'codigo' => $code
        ]);
        $existing = $findPermission->fetch(PDO::FETCH_ASSOC);
        $findPermission->closeCursor();

        // AGREGAR PERMISO FALTANTE
        if (!$existing) {
            $insertPermission->execute([
                'codigo' => $code,
                'grupo' => $group,
                'nombre' => $name,
                'reservado' => $reserved
            ]);

            $insertPermission->closeCursor();
            $createdPermissions++;
            continue;
        }


        // GARANTIZAR PROTECCIÓN DE PERMISOS RESERVADOS
        if (
            $reserved === 1 &&
            (int)$existing['reservado'] !== 1
        ) {

            $protectPermission->execute([
                'codigo' => $code
            ]);

            $protectPermission->closeCursor();

            $updatedPermissions++;

        } else {

            $existingPermissions++;

        }

    }


    // ==========================================
    // BUSCAR CUENTA ADMINISTRADORA
    // ==========================================
    $stmt = $pdo->prepare("
        SELECT TOP (1)
            user_id,
            nombre_usuario,
            password,
            activo,
            es_superadmin,
            auth_version
        FROM dbo.users WITH (UPDLOCK, HOLDLOCK)
        WHERE nombre_usuario = :username
    ");

    $stmt->execute([
        'username' => $username
    ]);

    $existingAdmin = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();


    // ==========================================
    // ACTUALIZAR ADMINISTRADOR EXISTENTE
    // ==========================================
    if ($existingAdmin) {
        $userId = (int)$existingAdmin['user_id'];
        // EVITAR CONSERVAR LA CONTRASEÑA PREDETERMINADA
        if (
            $plainPassword === '' &&
            password_verify('admin', $existingAdmin['password'])
        ) {

            throw new RuntimeException(
                'La cuenta admin todavía utiliza la contraseña predeterminada. ' .
                'Define una nueva contraseña en ADMIN_PASSWORD.'
            );

        }


        $changePassword = (
            $plainPassword !== '' &&
            !password_verify(
                $plainPassword,
                $existingAdmin['password']
            )
        );


        $invalidate = (
            (int)$existingAdmin['activo'] !== 1 ||
            (int)$existingAdmin['es_superadmin'] !== 1 ||
            $changePassword
        );


        $sql = "
            UPDATE dbo.users
            SET
                activo = 1,
                es_superadmin = 1,
                auth_version = auth_version + :invalidate
        ";

        $params = [
            'invalidate' => $invalidate ? 1 : 0
        ];


        // ACTUALIZAR CONTRASEÑA SI FUE PROPORCIONADA
        if ($changePassword) {

            $hashedPassword = password_hash(
                $plainPassword,
                PASSWORD_DEFAULT
            );

            if ($hashedPassword === false) {

                throw new RuntimeException(
                    'No se pudo generar el hash de la contraseña.'
                );

            }

            $sql .= ', password = :password';

            $params['password'] = $hashedPassword;

        }


        $sql .= ' WHERE user_id = :id';
        $params['id'] = $userId;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $stmt->closeCursor();


        $adminMessage = 'Administrador existente actualizado.';
    } else {


        // ==========================================
        // CREAR NUEVO SUPERADMINISTRADOR
        // ==========================================
        if ($plainPassword === '') {

            throw new RuntimeException(
                'Define una contraseña mediante ADMIN_PASSWORD.'
            );

        }


        $hashedPassword = password_hash(
            $plainPassword,
            PASSWORD_DEFAULT
        );

        if ($hashedPassword === false) {

            throw new RuntimeException(
                'No se pudo generar el hash de la contraseña.'
            );

        }


        $stmt = $pdo->prepare("
            INSERT INTO dbo.users (
                nombre_usuario,
                password,
                activo,
                es_superadmin,
                auth_version
            )
            OUTPUT INSERTED.user_id
            VALUES (
                :username,
                :password,
                1,
                1,
                1
            )
        ");

        $stmt->execute([
            'username' => $username,
            'password' => $hashedPassword
        ]);


        $userId = (int)$stmt->fetchColumn();

        $stmt->closeCursor();

        if ($userId <= 0) {

            throw new RuntimeException(
                'No se pudo obtener el ID del administrador.'
            );

        }


        $adminMessage = 'Superadministrador creado correctamente.';

    }


    // ==========================================
    // CONTAR TODOS LOS PERMISOS
    // ==========================================
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM dbo.permisos
    ");

    $totalPermissions = (int)$stmt->fetchColumn();

    $stmt->closeCursor();


    // ==========================================
    // CONFIRMAR TRANSACCIÓN
    // ==========================================
    $pdo->commit();


    // ==========================================
    // MOSTRAR RESULTADOS
    // ==========================================
    echo "\n==========================================\n";
    echo " SISTEMA INICIALIZADO CORRECTAMENTE\n";
    echo "==========================================\n\n";

    echo $adminMessage . "\n\n";

    echo "ID administrador: " . $userId . "\n";
    echo "Usuario: " . $username . "\n";
    echo "Estado: Activo\n";
    echo "Superadministrador: Sí\n\n";
    echo "Permisos nuevos: " . $createdPermissions . "\n";
    echo "Permisos protegidos: " . $updatedPermissions . "\n";
    echo "Permisos existentes: " . $existingPermissions . "\n";
    echo "Total de permisos: " . $totalPermissions . "\n";

    echo "\n==========================================\n";

    exit(0);


} catch (Throwable $error) {
    if ($pdo !== null && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo "\nError al inicializar el sistema:\n";
    echo $error->getMessage() . "\n";
    exit(1);

}