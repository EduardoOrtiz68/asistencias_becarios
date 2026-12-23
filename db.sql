CREATE TABLE IF NOT EXISTS users ( 
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
     nombre_usuario VARCHAR(30) NOT NULL UNIQUE, 
     password VARCHAR(255) NOT NULL, 
     creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP 
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
 
-- 1. Areas o departamentos
CREATE TABLE IF NOT EXISTS Areas (
    Id_Area INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    Nombre VARCHAR(60) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS Sucursales (
    Id_Sucursal INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    Nombre VARCHAR(100) NOT NULL UNIQUE,
    Activo BOOLEAN NOT NULL DEFAULT TRUE,
    Creado_En TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Actualizado_En TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Empleados

CREATE TABLE IF NOT EXISTS Empleados (

    Id_Empleado INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    Clave VARCHAR(30) NOT NULL UNIQUE,

    Id_Area INT UNSIGNED NOT NULL,

    Nombre_Empleado VARCHAR(120) NOT NULL,

    Email VARCHAR(120) NULL UNIQUE,

    Activo BOOLEAN NOT NULL DEFAULT TRUE,

    Creado_En TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    Actualizado_En TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 
    CONSTRAINT fk_empleado_area FOREIGN KEY (Id_Area)

        REFERENCES Areas(Id_Area)

        ON UPDATE CASCADE

        ON DELETE RESTRICT

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- 1. Agregar columnas de firma (JSON), horas requeridas, documentos, estudios y observaciones
ALTER TABLE Empleados
    ADD COLUMN Firma_JSON JSON NULL AFTER Email,
    ADD COLUMN Horas_Requeridas DECIMAL(5,2) NULL AFTER Firma_JSON,
    ADD COLUMN Expediente_Entregado BOOLEAN NOT NULL DEFAULT FALSE AFTER Horas_Requeridas,
    ADD COLUMN Seguro_Medico_Entregado BOOLEAN NOT NULL DEFAULT FALSE AFTER Expediente_Entregado,
    ADD COLUMN Carta_Escolar_Entregada BOOLEAN NOT NULL DEFAULT FALSE AFTER Seguro_Medico_Entregado,
    ADD COLUMN Institucion VARCHAR(150) NULL AFTER Carta_Escolar_Entregada,
    ADD COLUMN Escolaridad VARCHAR(100) NULL AFTER Institucion,
    ADD COLUMN Observaciones TEXT NULL AFTER Escolaridad,
    ADD COLUMN Id_Sucursal INT UNSIGNED NULL AFTER Id_Area;

-- 2. Vincular Id_Sucursal con Sucursales
ALTER TABLE Empleados
    ADD CONSTRAINT fk_empleado_sucursal
        FOREIGN KEY (Id_Sucursal) REFERENCES Sucursales(Id_Sucursal)
        ON UPDATE CASCADE
        ON DELETE RESTRICT;

ALTER TABLE Empleados
    ADD COLUMN Fecha_Ingreso DATE NULL,
    ADD COLUMN Fecha_Termino DATE NULL;
 
-- 4. Catalogo de turnos / horarios base
CREATE TABLE IF NOT EXISTS Turnos (
    Id_Turno INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    Nombre VARCHAR(60) NOT NULL UNIQUE,
    Hora_Entrada TIME NOT NULL,
    Hora_Salida TIME NOT NULL,
    Minutos_Tolerancia_Default TINYINT UNSIGNED NOT NULL DEFAULT 10,
    Activo BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
 -- 1. Agregar columnas de hora de entrada por día (Lunes a Domingo)
ALTER TABLE Turnos
    ADD COLUMN Lun_Entrada TIME NULL AFTER Hora_Salida,
    ADD COLUMN Mar_Entrada TIME NULL AFTER Lun_Entrada,
    ADD COLUMN Mie_Entrada TIME NULL AFTER Mar_Entrada,
    ADD COLUMN Jue_Entrada TIME NULL AFTER Mie_Entrada,
    ADD COLUMN Vie_Entrada TIME NULL AFTER Jue_Entrada,
    ADD COLUMN Sab_Entrada TIME NULL AFTER Vie_Entrada,
    ADD COLUMN Dom_Entrada TIME NULL AFTER Sab_Entrada;

-- 2. Opcional: agregar tolerancia o salida personalizada por día
ALTER TABLE Turnos
    ADD COLUMN Lun_Salida TIME NULL AFTER Dom_Entrada,
    ADD COLUMN Mar_Salida TIME NULL AFTER Lun_Salida,
    ADD COLUMN Mie_Salida TIME NULL AFTER Mar_Salida,
    ADD COLUMN Jue_Salida TIME NULL AFTER Mie_Salida,
    ADD COLUMN Vie_Salida TIME NULL AFTER Jue_Salida,
    ADD COLUMN Sab_Salida TIME NULL AFTER Vie_Salida,
    ADD COLUMN Dom_Salida TIME NULL AFTER Sab_Salida;

-- 3. Modificar una columna existente (ejemplo: ampliar Nombre y ajustar tolerancia por defecto)
ALTER TABLE Turnos
    MODIFY COLUMN Nombre VARCHAR(100) NOT NULL,
    MODIFY COLUMN Minutos_Tolerancia_Default TINYINT UNSIGNED NOT NULL DEFAULT 15;

-- 4. Renombrar una columna (MySQL 8.0+)
ALTER TABLE Turnos
    RENAME COLUMN Minutos_Tolerancia_Default TO Tolerancia_Min_Default;

-- 5. Historial de turnos asignados a cada usuario

CREATE TABLE IF NOT EXISTS Asignacion_Turnos (

    Id_Asignacion INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    Id_Empleado INT UNSIGNED NOT NULL,

    Id_Turno INT UNSIGNED NOT NULL,

    Fecha_Inicio DATE NOT NULL,

    Fecha_Fin DATE NULL,

    CONSTRAINT fk_asig_empleado
        FOREIGN KEY (Id_Empleado)
        REFERENCES Empleados(Id_Empleado)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_asig_turno
        FOREIGN KEY (Id_Turno)
        REFERENCES Turnos(Id_Turno)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT chk_asig_fechas
        CHECK (
            Fecha_Fin IS NULL
            OR Fecha_Fin >= Fecha_Inicio
        ),

    INDEX idx_empleado_vigencia (
        Id_Empleado,
        Fecha_Inicio,
        Fecha_Fin
    )

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;

DROP FOREIGN KEY fk_asig_usuario,

CHANGE COLUMN Id_Usuario Id_Empleado
    INT UNSIGNED NOT NULL,

ADD CONSTRAINT fk_asig_empleado
    FOREIGN KEY (Id_Empleado)
    REFERENCES Empleados(Id_Empleado)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,

ADD INDEX idx_empleado_vigencia (
    Id_Empleado,
    Fecha_Inicio,
    Fecha_Fin
);
-- 6. Puntos o metodos de registro
CREATE TABLE IF NOT EXISTS Puntos_Registro (

    Id_Punto INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    Nombre VARCHAR(80) NOT NULL UNIQUE,

    Tipo_Metodo ENUM('QR', 'NFC', 'RFID', 'PIN', 'APP', 'BIOMETRICO', 'MANUAL') NOT NULL,

    Ubicacion VARCHAR(120) NULL,

    Activo BOOLEAN NOT NULL DEFAULT TRUE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
 
-- 7. Registro principal de asistencias (llegadas y salidas)

CREATE TABLE IF NOT EXISTS Llegadas (

    Id_Llegada BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    Id_Empleado INT UNSIGNED NOT NULL,

    Id_Turno INT UNSIGNED NULL,

    Id_Punto INT UNSIGNED NULL,

    Fecha_Llegada DATETIME NOT NULL,

    Fecha_Salida DATETIME NULL,

    Llegada_A_Tiempo BOOLEAN NULL,

    Minutos_Tolerancia_Dados TINYINT UNSIGNED
        NOT NULL DEFAULT 0,

    Creado_En TIMESTAMP
        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    Actualizado_En TIMESTAMP
        NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,


    CONSTRAINT fk_llegada_empleado
        FOREIGN KEY (Id_Empleado)
        REFERENCES Empleados(Id_Empleado)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,


    CONSTRAINT fk_llegada_turno
        FOREIGN KEY (Id_Turno)
        REFERENCES Turnos(Id_Turno)
        ON UPDATE CASCADE
        ON DELETE SET NULL,


    CONSTRAINT fk_llegada_punto
        FOREIGN KEY (Id_Punto)
        REFERENCES Puntos_Registro(Id_Punto)
        ON UPDATE CASCADE
        ON DELETE SET NULL,


    CONSTRAINT chk_salida_posterior
        CHECK (
            Fecha_Salida IS NULL
            OR Fecha_Salida >= Fecha_Llegada
        ),


    INDEX idx_llegada_empleado_fecha (
        Id_Empleado,
        Fecha_Llegada
    ),

    INDEX idx_llegada_fecha (
        Fecha_Llegada
    )

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;
 
-- 8. Auditoria y modificaciones manuales / correcciones
CREATE TABLE IF NOT EXISTS Auditoria_Asistencias (

    Id_Auditoria BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    Id_Llegada BIGINT UNSIGNED NOT NULL,
 
    Modificado_Por VARCHAR(120) NULL, -- Usuario admin, RR.HH. o proceso que hizo el ajuste

    Campo_Modificado VARCHAR(60) NULL, -- Ej. 'Fecha_Salida', 'Llegada_A_Tiempo'

    Valor_Anterior VARCHAR(255) NULL,

    Valor_Nuevo VARCHAR(255) NULL,

    Comentario TEXT NOT NULL, -- Motivo obligatorio de la modificacion

    Creado_En TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 
    CONSTRAINT fk_auditoria_llegada FOREIGN KEY (Id_Llegada)

        REFERENCES Llegadas(Id_Llegada)

        ON DELETE CASCADE,

    INDEX idx_auditoria_llegada (Id_Llegada)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
 
-- 9. Faltas justificadas, vacaciones, permisos o incapacidades

CREATE TABLE IF NOT EXISTS Incidencias_Justificaciones (

    Id_Incidencia BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    Id_Empleado INT UNSIGNED NOT NULL,

    Tipo ENUM(
        'VACACIONES',
        'PERMISO_CON_GOCE',
        'PERMISO_SIN_GOCE',
        'INCAPACIDAD',
        'COMISION',
        'FALTA_JUSTIFICADA'
    ) NOT NULL,

    Fecha_Inicio DATE NOT NULL,

    Fecha_Fin DATE NOT NULL,

    Estatus ENUM(
        'PENDIENTE',
        'APROBADA',
        'RECHAZADA'
    ) NOT NULL DEFAULT 'PENDIENTE',

    Motivo VARCHAR(255) NULL,

    Creado_En TIMESTAMP
        NOT NULL DEFAULT CURRENT_TIMESTAMP,


    CONSTRAINT fk_incidencia_empleado
        FOREIGN KEY (Id_Empleado)
        REFERENCES Empleados(Id_Empleado)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,


    CONSTRAINT chk_incidencia_fechas
        CHECK (Fecha_Fin >= Fecha_Inicio),


    INDEX idx_incidencia_empleado_fecha (
        Id_Empleado,
        Fecha_Inicio,
        Fecha_Fin
    )

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;
 
CREATE TABLE IF NOT EXISTS archivos_empleados (
    Id_Archivo BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    Id_Empleado INT UNSIGNED NOT NULL,

    Tipo ENUM(
        'EXPEDIENTE',
        'SEGURO_MEDICO',
        'CARTA_ESCOLAR'
    ) NOT NULL,

    Nombre_Original VARCHAR(255) NOT NULL,

    Ruta VARCHAR(255) NOT NULL UNIQUE,

    Mime VARCHAR(80) NOT NULL,

    Tamano_Bytes INT UNSIGNED NOT NULL,

    Creado_En TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_archivo_empleado
        FOREIGN KEY (Id_Empleado)
        REFERENCES Empleados(Id_Empleado)
        ON UPDATE RESTRICT
        ON DELETE RESTRICT,

    INDEX idx_archivos_empleado_tipo (
        Id_Empleado,
        Tipo
    )
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;