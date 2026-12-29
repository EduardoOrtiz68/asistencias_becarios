SET NOCOUNT ON;
SET XACT_ABORT ON;

-- Crea la base de datos si no existe (ajusta el nombre si lo deseas)
IF DB_ID(N'control_asistencias') IS NULL
BEGIN
    CREATE DATABASE [control_asistencias];
END
GO

USE [control_asistencias];
GO

BEGIN TRANSACTION;

-- 1. Catalogos base
CREATE TABLE dbo.Areas (
    Id_Area INT IDENTITY(1,1) NOT NULL,
    Nombre NVARCHAR(60) NOT NULL,
    CONSTRAINT PK_Areas PRIMARY KEY CLUSTERED (Id_Area),
    CONSTRAINT UQ_Areas_Nombre UNIQUE (Nombre)
);

CREATE TABLE dbo.Sucursales (
    Id_Sucursal INT IDENTITY(1,1) NOT NULL,
    Nombre NVARCHAR(100) NOT NULL,
    Activo BIT NOT NULL CONSTRAINT DF_Sucursales_Activo DEFAULT (1),
    Creado_En DATETIME2(0) NOT NULL CONSTRAINT DF_Sucursales_Creado_En DEFAULT (SYSUTCDATETIME()),
    Actualizado_En DATETIME2(0) NOT NULL CONSTRAINT DF_Sucursales_Actualizado_En DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT PK_Sucursales PRIMARY KEY CLUSTERED (Id_Sucursal),
    CONSTRAINT UQ_Sucursales_Nombre UNIQUE (Nombre)
);

CREATE TABLE dbo.roles (
    id_rol INT IDENTITY(1,1) NOT NULL,
    nombre NVARCHAR(60) NOT NULL,
    descripcion NVARCHAR(255) NOT NULL CONSTRAINT DF_roles_descripcion DEFAULT (N''),
    creado_en DATETIME2(0) NOT NULL CONSTRAINT DF_roles_creado_en DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT PK_roles PRIMARY KEY CLUSTERED (id_rol),
    CONSTRAINT UQ_roles_nombre UNIQUE (nombre)
);

CREATE TABLE dbo.permisos (
    codigo NVARCHAR(80) NOT NULL,
    grupo NVARCHAR(70) NOT NULL,
    nombre NVARCHAR(120) NOT NULL,
    reservado BIT NOT NULL CONSTRAINT DF_permisos_reservado DEFAULT (0),
    CONSTRAINT PK_permisos PRIMARY KEY CLUSTERED (codigo)
);

CREATE TABLE dbo.roles_permisos (
    id_rol INT NOT NULL,
    codigo NVARCHAR(80) NOT NULL,
    CONSTRAINT PK_roles_permisos PRIMARY KEY CLUSTERED (id_rol, codigo),
    CONSTRAINT FK_roles_permisos_rol FOREIGN KEY (id_rol)
        REFERENCES dbo.roles (id_rol) ON DELETE CASCADE,
    CONSTRAINT FK_roles_permisos_permiso FOREIGN KEY (codigo)
        REFERENCES dbo.permisos (codigo) ON DELETE NO ACTION
);

-- 2. Usuarios y permisos overrides
CREATE TABLE dbo.users (
    user_id INT IDENTITY(1,1) NOT NULL,
    nombre_usuario NVARCHAR(30) NOT NULL,
    password NVARCHAR(255) NOT NULL,
    creado_en DATETIME2(0) NOT NULL CONSTRAINT DF_users_creado_en DEFAULT (SYSUTCDATETIME()),
    id_rol INT NULL,
    activo BIT NOT NULL CONSTRAINT DF_users_activo DEFAULT (1),
    es_superadmin BIT NOT NULL CONSTRAINT DF_users_es_superadmin DEFAULT (0),
    auth_version INT NOT NULL CONSTRAINT DF_users_auth_version DEFAULT (1),
    CONSTRAINT PK_users PRIMARY KEY CLUSTERED (user_id),
    CONSTRAINT UQ_users_nombre_usuario UNIQUE (nombre_usuario),
    CONSTRAINT FK_users_rol FOREIGN KEY (id_rol)
        REFERENCES dbo.roles (id_rol) ON DELETE NO ACTION
);

CREATE TABLE dbo.usuarios_permisos (
    user_id INT NOT NULL,
    codigo NVARCHAR(80) NOT NULL,
    permitido BIT NOT NULL,
    CONSTRAINT PK_usuarios_permisos PRIMARY KEY CLUSTERED (user_id, codigo),
    CONSTRAINT FK_usuarios_permisos_user FOREIGN KEY (user_id)
        REFERENCES dbo.users (user_id) ON DELETE CASCADE,
    CONSTRAINT FK_usuarios_permisos_permiso FOREIGN KEY (codigo)
        REFERENCES dbo.permisos (codigo) ON DELETE NO ACTION
);

CREATE TABLE dbo.auditoria_usuarios (
    id_auditoria BIGINT IDENTITY(1,1) NOT NULL,
    actor_id INT NOT NULL,
    actor_nombre NVARCHAR(30) NOT NULL,
    accion NVARCHAR(50) NOT NULL,
    objetivo NVARCHAR(80) NOT NULL,
    detalle NVARCHAR(MAX) NOT NULL,
    creado_en DATETIME2(0) NOT NULL CONSTRAINT DF_auditoria_usuarios_creado_en DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT PK_auditoria_usuarios PRIMARY KEY CLUSTERED (id_auditoria)
);

CREATE NONCLUSTERED INDEX IX_auditoria_usuarios_fecha
    ON dbo.auditoria_usuarios (creado_en);

-- 3. Empleados (con columnas agregadas y DECIMAL(7,2) final)
CREATE TABLE dbo.Empleados (
    Id_Empleado INT IDENTITY(1,1) NOT NULL,
    Clave NVARCHAR(30) NOT NULL,
    Id_Area INT NOT NULL,
    Id_Sucursal INT NULL,
    Nombre_Empleado NVARCHAR(120) NOT NULL,
    Email NVARCHAR(120) NULL,
    Firma_JSON NVARCHAR(MAX) NULL,
    Horas_Requeridas DECIMAL(7,2) NULL,
    Expediente_Entregado BIT NOT NULL CONSTRAINT DF_Empleados_Expediente DEFAULT (0),
    Seguro_Medico_Entregado BIT NOT NULL CONSTRAINT DF_Empleados_Seguro DEFAULT (0),
    Carta_Escolar_Entregada BIT NOT NULL CONSTRAINT DF_Empleados_Carta DEFAULT (0),
    Institucion NVARCHAR(150) NULL,
    Escolaridad NVARCHAR(100) NULL,
    Observaciones NVARCHAR(MAX) NULL,
    Fecha_Ingreso DATE NULL,
    Fecha_Termino DATE NULL,
    Activo BIT NOT NULL CONSTRAINT DF_Empleados_Activo DEFAULT (1),
    Creado_En DATETIME2(0) NOT NULL CONSTRAINT DF_Empleados_Creado_En DEFAULT (SYSUTCDATETIME()),
    Actualizado_En DATETIME2(0) NOT NULL CONSTRAINT DF_Empleados_Actualizado_En DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT PK_Empleados PRIMARY KEY CLUSTERED (Id_Empleado),
    CONSTRAINT UQ_Empleados_Clave UNIQUE (Clave),
    CONSTRAINT FK_empleado_area FOREIGN KEY (Id_Area)
        REFERENCES dbo.Areas (Id_Area) ON DELETE NO ACTION,
    CONSTRAINT FK_empleado_sucursal FOREIGN KEY (Id_Sucursal)
        REFERENCES dbo.Sucursales (Id_Sucursal) ON DELETE NO ACTION,
    CONSTRAINT CHK_Empleados_Firma_JSON CHECK (Firma_JSON IS NULL OR ISJSON(Firma_JSON) = 1)
);

CREATE UNIQUE NONCLUSTERED INDEX UQ_Empleados_Email_NotNull
    ON dbo.Empleados (Email)
    WHERE Email IS NOT NULL;

-- 4. Turnos (con columnas por dia y Tolerancia_Min_Default)
CREATE TABLE dbo.Turnos (
    Id_Turno INT IDENTITY(1,1) NOT NULL,
    Nombre NVARCHAR(100) NOT NULL,
    Hora_Entrada TIME(0) NOT NULL,
    Hora_Salida TIME(0) NOT NULL,
    Lun_Entrada TIME(0) NULL,
    Mar_Entrada TIME(0) NULL,
    Mie_Entrada TIME(0) NULL,
    Jue_Entrada TIME(0) NULL,
    Vie_Entrada TIME(0) NULL,
    Sab_Entrada TIME(0) NULL,
    Dom_Entrada TIME(0) NULL,
    Lun_Salida TIME(0) NULL,
    Mar_Salida TIME(0) NULL,
    Mie_Salida TIME(0) NULL,
    Jue_Salida TIME(0) NULL,
    Vie_Salida TIME(0) NULL,
    Sab_Salida TIME(0) NULL,
    Dom_Salida TIME(0) NULL,
    Tolerancia_Min_Default TINYINT NOT NULL CONSTRAINT DF_Turnos_Tolerancia DEFAULT (15),
    Activo BIT NOT NULL CONSTRAINT DF_Turnos_Activo DEFAULT (1),
    CONSTRAINT PK_Turnos PRIMARY KEY CLUSTERED (Id_Turno),
    CONSTRAINT UQ_Turnos_Nombre UNIQUE (Nombre)
);

-- 5. Asignacion de turnos (ya con Id_Empleado)
CREATE TABLE dbo.Asignacion_Turnos (
    Id_Asignacion INT IDENTITY(1,1) NOT NULL,
    Id_Empleado INT NOT NULL,
    Id_Turno INT NOT NULL,
    Fecha_Inicio DATE NOT NULL,
    Fecha_Fin DATE NULL,
    CONSTRAINT PK_Asignacion_Turnos PRIMARY KEY CLUSTERED (Id_Asignacion),
    CONSTRAINT FK_asig_empleado FOREIGN KEY (Id_Empleado)
        REFERENCES dbo.Empleados (Id_Empleado) ON DELETE NO ACTION,
    CONSTRAINT FK_asig_turno FOREIGN KEY (Id_Turno)
        REFERENCES dbo.Turnos (Id_Turno) ON DELETE NO ACTION,
    CONSTRAINT CHK_asig_fechas CHECK (Fecha_Fin IS NULL OR Fecha_Fin >= Fecha_Inicio)
);

CREATE NONCLUSTERED INDEX IX_empleado_vigencia
    ON dbo.Asignacion_Turnos (Id_Empleado, Fecha_Inicio, Fecha_Fin);

-- 6. Puntos de registro (ENUM -> CHECK)
CREATE TABLE dbo.Puntos_Registro (
    Id_Punto INT IDENTITY(1,1) NOT NULL,
    Nombre NVARCHAR(80) NOT NULL,
    Tipo_Metodo NVARCHAR(20) NOT NULL,
    Ubicacion NVARCHAR(120) NULL,
    Activo BIT NOT NULL CONSTRAINT DF_Puntos_Registro_Activo DEFAULT (1),
    CONSTRAINT PK_Puntos_Registro PRIMARY KEY CLUSTERED (Id_Punto),
    CONSTRAINT UQ_Puntos_Registro_Nombre UNIQUE (Nombre),
    CONSTRAINT CHK_Puntos_Tipo_Metodo CHECK (
        Tipo_Metodo IN (N'QR', N'NFC', N'RFID', N'PIN', N'APP', N'BIOMETRICO', N'MANUAL')
    )
);

-- 7. Llegadas
CREATE TABLE dbo.Llegadas (
    Id_Llegada BIGINT IDENTITY(1,1) NOT NULL,
    Id_Empleado INT NOT NULL,
    Id_Turno INT NULL,
    Id_Punto INT NULL,
    Fecha_Llegada DATETIME2(0) NOT NULL,
    Fecha_Salida DATETIME2(0) NULL,
    Llegada_A_Tiempo BIT NULL,
    Minutos_Tolerancia_Dados TINYINT NOT NULL CONSTRAINT DF_Llegadas_Tolerancia DEFAULT (0),
    Creado_En DATETIME2(0) NOT NULL CONSTRAINT DF_Llegadas_Creado_En DEFAULT (SYSUTCDATETIME()),
    Actualizado_En DATETIME2(0) NOT NULL CONSTRAINT DF_Llegadas_Actualizado_En DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT PK_Llegadas PRIMARY KEY CLUSTERED (Id_Llegada),
    CONSTRAINT FK_llegada_empleado FOREIGN KEY (Id_Empleado)
        REFERENCES dbo.Empleados (Id_Empleado) ON DELETE NO ACTION,
    CONSTRAINT FK_llegada_turno FOREIGN KEY (Id_Turno)
        REFERENCES dbo.Turnos (Id_Turno) ON DELETE SET NULL,
    CONSTRAINT FK_llegada_punto FOREIGN KEY (Id_Punto)
        REFERENCES dbo.Puntos_Registro (Id_Punto) ON DELETE SET NULL,
    CONSTRAINT CHK_salida_posterior CHECK (Fecha_Salida IS NULL OR Fecha_Salida >= Fecha_Llegada)
);

CREATE NONCLUSTERED INDEX IX_llegada_empleado_fecha
    ON dbo.Llegadas (Id_Empleado, Fecha_Llegada);

CREATE NONCLUSTERED INDEX IX_llegada_fecha
    ON dbo.Llegadas (Fecha_Llegada);

-- 8. Auditoria de asistencias
CREATE TABLE dbo.Auditoria_Asistencias (
    Id_Auditoria BIGINT IDENTITY(1,1) NOT NULL,
    Id_Llegada BIGINT NOT NULL,
    Modificado_Por NVARCHAR(120) NULL,
    Campo_Modificado NVARCHAR(60) NULL,
    Valor_Anterior NVARCHAR(255) NULL,
    Valor_Nuevo NVARCHAR(255) NULL,
    Comentario NVARCHAR(MAX) NOT NULL,
    Creado_En DATETIME2(0) NOT NULL CONSTRAINT DF_Auditoria_Asistencias_Creado_En DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT PK_Auditoria_Asistencias PRIMARY KEY CLUSTERED (Id_Auditoria),
    CONSTRAINT FK_auditoria_llegada FOREIGN KEY (Id_Llegada)
        REFERENCES dbo.Llegadas (Id_Llegada) ON DELETE CASCADE
);

CREATE NONCLUSTERED INDEX IX_auditoria_llegada
    ON dbo.Auditoria_Asistencias (Id_Llegada);

-- 9. Incidencias y justificaciones
CREATE TABLE dbo.Incidencias_Justificaciones (
    Id_Incidencia BIGINT IDENTITY(1,1) NOT NULL,
    Id_Empleado INT NOT NULL,
    Tipo NVARCHAR(30) NOT NULL,
    Fecha_Inicio DATE NOT NULL,
    Fecha_Fin DATE NOT NULL,
    Estatus NVARCHAR(20) NOT NULL CONSTRAINT DF_Incidencias_Estatus DEFAULT (N'PENDIENTE'),
    Motivo NVARCHAR(255) NULL,
    Creado_En DATETIME2(0) NOT NULL CONSTRAINT DF_Incidencias_Creado_En DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT PK_Incidencias_Justificaciones PRIMARY KEY CLUSTERED (Id_Incidencia),
    CONSTRAINT FK_incidencia_empleado FOREIGN KEY (Id_Empleado)
        REFERENCES dbo.Empleados (Id_Empleado) ON DELETE NO ACTION,
    CONSTRAINT CHK_incidencia_fechas CHECK (Fecha_Fin >= Fecha_Inicio),
    CONSTRAINT CHK_Incidencias_Tipo CHECK (
        Tipo IN (
            N'VACACIONES', N'PERMISO_CON_GOCE', N'PERMISO_SIN_GOCE',
            N'INCAPACIDAD', N'COMISION', N'FALTA_JUSTIFICADA'
        )
    ),
    CONSTRAINT CHK_Incidencias_Estatus CHECK (
        Estatus IN (N'PENDIENTE', N'APROBADA', N'RECHAZADA')
    )
);

CREATE NONCLUSTERED INDEX IX_incidencia_empleado_fecha
    ON dbo.Incidencias_Justificaciones (Id_Empleado, Fecha_Inicio, Fecha_Fin);

-- 10. Archivos de empleados
CREATE TABLE dbo.archivos_empleados (
    Id_Archivo BIGINT IDENTITY(1,1) NOT NULL,
    Id_Empleado INT NOT NULL,
    Tipo NVARCHAR(30) NOT NULL,
    Nombre_Original NVARCHAR(255) NOT NULL,
    Ruta NVARCHAR(255) NOT NULL,
    Mime NVARCHAR(80) NOT NULL,
    Tamano_Bytes BIGINT NOT NULL,
    Creado_En DATETIME2(0) NOT NULL CONSTRAINT DF_archivos_empleados_Creado_En DEFAULT (SYSUTCDATETIME()),
    CONSTRAINT PK_archivos_empleados PRIMARY KEY CLUSTERED (Id_Archivo),
    CONSTRAINT UQ_archivos_empleados_Ruta UNIQUE (Ruta),
    CONSTRAINT FK_archivo_empleado FOREIGN KEY (Id_Empleado)
        REFERENCES dbo.Empleados (Id_Empleado) ON DELETE NO ACTION,
    CONSTRAINT CHK_archivos_Tipo CHECK (
        Tipo IN (N'EXPEDIENTE', N'SEGURO_MEDICO', N'CARTA_ESCOLAR')
    )
);

CREATE NONCLUSTERED INDEX IX_archivos_empleado_tipo
    ON dbo.archivos_empleados (Id_Empleado, Tipo);

-- Catalogo inicial de permisos (incluye upload.importar, upload.horarios y upload.asistencias)
MERGE dbo.permisos AS target
USING (VALUES
    (N'dashboard.ver', N'Dashboard', N'Ver dashboard', CAST(0 AS BIT)),
    (N'empleados.ver', N'Empleados', N'Ver empleados', CAST(0 AS BIT)),
    (N'empleados.crear', N'Empleados', N'Crear empleados', CAST(0 AS BIT)),
    (N'empleados.editar', N'Empleados', N'Editar datos generales', CAST(0 AS BIT)),
    (N'empleados.estado', N'Empleados', N'Activar o dar de baja', CAST(0 AS BIT)),
    (N'empleados.qr.ver', N'Empleados', N'Ver codigo QR', CAST(0 AS BIT)),
    (N'empleados.qr.descargar', N'Empleados', N'Descargar codigo QR', CAST(0 AS BIT)),
    (N'departamentos.ver', N'Empleados', N'Ver departamentos', CAST(0 AS BIT)),
    (N'departamentos.gestionar', N'Empleados', N'Crear, editar y eliminar departamentos', CAST(0 AS BIT)),
    (N'sucursales.ver', N'Empleados', N'Ver sucursales', CAST(0 AS BIT)),
    (N'sucursales.gestionar', N'Empleados', N'Crear, editar y eliminar sucursales', CAST(0 AS BIT)),
    (N'documentos.ver', N'Expedientes y firmas', N'Consultar archivos y documentacion', CAST(0 AS BIT)),
    (N'documentos.subir', N'Expedientes y firmas', N'Subir archivos', CAST(0 AS BIT)),
    (N'documentos.eliminar', N'Expedientes y firmas', N'Eliminar archivos', CAST(0 AS BIT)),
    (N'documentos.descargar', N'Expedientes y firmas', N'Descargar archivos', CAST(0 AS BIT)),
    (N'documentos.estado', N'Expedientes y firmas', N'Modificar estado de entrega', CAST(0 AS BIT)),
    (N'firmas.ver', N'Expedientes y firmas', N'Ver firma registrada', CAST(0 AS BIT)),
    (N'firmas.editar', N'Expedientes y firmas', N'Registrar o modificar firma', CAST(0 AS BIT)),
    (N'horarios.ver', N'Horarios', N'Ver horarios', CAST(0 AS BIT)),
    (N'horarios.editar', N'Horarios', N'Crear y editar turnos', CAST(0 AS BIT)),
    (N'horarios.asignar', N'Horarios', N'Asignar horarios a empleados', CAST(0 AS BIT)),
    (N'asistencias.ver', N'Asistencias', N'Ver historial de asistencia', CAST(0 AS BIT)),
    (N'asistencias.entrada.editar', N'Asistencias', N'Corregir entrada', CAST(0 AS BIT)),
    (N'asistencias.salida.editar', N'Asistencias', N'Corregir salida', CAST(0 AS BIT)),
    (N'asistencias.auditoria.ver', N'Asistencias', N'Ver auditoria de ajustes', CAST(0 AS BIT)),
    (N'reportes.ver', N'Reportes', N'Consultar reportes', CAST(0 AS BIT)),
    (N'reportes.descargar', N'Reportes', N'Exportar PDF', CAST(0 AS BIT)),
    (N'reportes.firmas', N'Reportes', N'Incluir firmas en reportes', CAST(0 AS BIT)),
    (N'usuarios.administrar', N'Administracion', N'Administrar cuentas y permisos', CAST(1 AS BIT)),
    (N'roles.administrar', N'Administracion', N'Administrar roles', CAST(1 AS BIT)),
    (N'upload.importar', N'Importaciones', N'Importar practicantes desde Excel', CAST(0 AS BIT)),
    (N'upload.horarios', N'Importaciones', N'Importar asignaciones de horarios', CAST(0 AS BIT)),
    (N'upload.asistencias', N'Importaciones', N'Importar asistencias historicas', CAST(0 AS BIT))
) AS src (codigo, grupo, nombre, reservado)
ON target.codigo = src.codigo
WHEN MATCHED THEN
    UPDATE SET
        target.grupo = src.grupo,
        target.nombre = src.nombre,
        target.reservado = src.reservado
WHEN NOT MATCHED THEN
    INSERT (codigo, grupo, nombre, reservado)
    VALUES (src.codigo, src.grupo, src.nombre, src.reservado);

-- Roles base
INSERT INTO dbo.roles (nombre, descripcion)
SELECT v.nombre, v.descripcion
FROM (VALUES
    (N'Recursos humanos', N'Gestiona empleados, expedientes, horarios y asistencias'),
    (N'Supervisor', N'Consulta personal y corrige entradas y salidas'),
    (N'Consulta', N'Solo consulta informacion general'),
    (N'Sin acceso', N'Sin permisos asignados')
) AS v(nombre, descripcion)
WHERE NOT EXISTS (SELECT 1 FROM dbo.roles r WHERE r.nombre = v.nombre);

-- Asignacion inicial de permisos a roles
INSERT INTO dbo.roles_permisos (id_rol, codigo)
SELECT r.id_rol, p.codigo
FROM dbo.roles r
CROSS JOIN dbo.permisos p
WHERE (
        r.nombre = N'Recursos humanos' AND p.reservado = 0
    )
    OR (
        r.nombre = N'Supervisor' AND p.codigo IN (
            N'dashboard.ver', N'empleados.ver', N'departamentos.ver', N'sucursales.ver',
            N'horarios.ver', N'asistencias.ver', N'asistencias.entrada.editar',
            N'asistencias.salida.editar', N'asistencias.auditoria.ver', N'reportes.ver'
        )
    )
    OR (
        r.nombre = N'Consulta' AND p.codigo IN (
            N'dashboard.ver', N'empleados.ver', N'departamentos.ver',
            N'sucursales.ver', N'horarios.ver', N'asistencias.ver', N'reportes.ver'
        )
    )
    AND NOT EXISTS (
        SELECT 1 FROM dbo.roles_permisos rp WHERE rp.id_rol = r.id_rol AND rp.codigo = p.codigo
    );

-- Usuarios sin rol -> Sin acceso
UPDATE dbo.users
SET id_rol = (SELECT id_rol FROM dbo.roles WHERE nombre = N'Sin acceso')
WHERE id_rol IS NULL;

COMMIT TRANSACTION;
GO


USE control_asistencias;

INSERT INTO dbo.permisos (codigo, grupo, nombre, reservado)
SELECT v.codigo, v.grupo, v.nombre, v.reservado
FROM (VALUES
    (N'empleados.crear', N'Empleados', N'Crear empleados', 0),
    (N'empleados.editar', N'Empleados', N'Editar datos generales', 0)
) AS v(codigo, grupo, nombre, reservado)
WHERE NOT EXISTS (
    SELECT 1
    FROM dbo.permisos p
    WHERE p.codigo = v.codigo
);


USE control_asistencias;

IF COL_LENGTH('dbo.Sucursales', 'Zona_Horaria') IS NULL
BEGIN
    ALTER TABLE dbo.Sucursales
    ADD Zona_Horaria NVARCHAR(100) NOT NULL
        CONSTRAINT DF_Sucursales_Zona_Horaria
        DEFAULT (N'America/Mexico_City') WITH VALUES;
END;