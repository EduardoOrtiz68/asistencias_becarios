-- =====================================================
-- BASE DE DATOS: SISTEMA DE CONTROL DE ASISTENCIAS
-- Compatible con MySQL / MariaDB (XAMPP)
-- =====================================================

SET NAMES utf8mb4;

-- =====================================================
-- 1. USUARIOS DEL SISTEMA
-- =====================================================

CREATE TABLE IF NOT EXISTS users (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre_usuario VARCHAR(30) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 2. AREAS O DEPARTAMENTOS
-- =====================================================

CREATE TABLE IF NOT EXISTS Areas (
    Id_Area INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    Nombre VARCHAR(60) NOT NULL UNIQUE
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 3. EMPLEADOS
-- =====================================================

CREATE TABLE IF NOT EXISTS Empleados (
    Id_Empleado INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    Clave VARCHAR(30) NOT NULL UNIQUE,
    Id_Area INT UNSIGNED NOT NULL,
    Nombre_Empleado VARCHAR(120) NOT NULL,
    Email VARCHAR(120) NULL UNIQUE,
    Activo BOOLEAN NOT NULL DEFAULT TRUE,

    Creado_En TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    Actualizado_En TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_empleado_area
        FOREIGN KEY (Id_Area)
        REFERENCES Areas(Id_Area)
        ON UPDATE CASCADE
        ON DELETE RESTRICT

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 4. TURNOS Y HORARIOS
-- =====================================================

CREATE TABLE IF NOT EXISTS Turnos (
    Id_Turno INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    Nombre VARCHAR(60) NOT NULL UNIQUE,
    Hora_Entrada TIME NOT NULL,
    Hora_Salida TIME NOT NULL,

    Minutos_Tolerancia_Default TINYINT UNSIGNED
        NOT NULL DEFAULT 10,

    Activo BOOLEAN NOT NULL DEFAULT TRUE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 5. ASIGNACION DE TURNOS
-- =====================================================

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


-- =====================================================
-- 6. PUNTOS O METODOS DE REGISTRO
-- =====================================================

CREATE TABLE IF NOT EXISTS Puntos_Registro (
    Id_Punto INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    Nombre VARCHAR(80) NOT NULL UNIQUE,

    Tipo_Metodo ENUM(
        'QR',
        'NFC',
        'RFID',
        'PIN',
        'APP',
        'BIOMETRICO',
        'MANUAL'
    ) NOT NULL,

    Ubicacion VARCHAR(120) NULL,

    Activo BOOLEAN NOT NULL DEFAULT TRUE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 7. REGISTRO DE LLEGADAS Y SALIDAS
-- =====================================================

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

    Creado_En TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    Actualizado_En TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP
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


-- =====================================================
-- 8. AUDITORIA DE ASISTENCIAS
-- =====================================================

CREATE TABLE IF NOT EXISTS Auditoria_Asistencias (
    Id_Auditoria BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    Id_Llegada BIGINT UNSIGNED NOT NULL,

    Modificado_Por VARCHAR(120) NULL,

    Campo_Modificado VARCHAR(60) NULL,

    Valor_Anterior VARCHAR(255) NULL,

    Valor_Nuevo VARCHAR(255) NULL,

    Comentario TEXT NOT NULL,

    Creado_En TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_auditoria_llegada
        FOREIGN KEY (Id_Llegada)
        REFERENCES Llegadas(Id_Llegada)
        ON DELETE CASCADE,

    INDEX idx_auditoria_llegada (
        Id_Llegada
    )

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 9. INCIDENCIAS Y JUSTIFICACIONES
-- =====================================================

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

    Creado_En TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_incidencia_empleado
        FOREIGN KEY (Id_Empleado)
        REFERENCES Empleados(Id_Empleado)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT chk_incidencia_fechas
        CHECK (
            Fecha_Fin >= Fecha_Inicio
        ),

    INDEX idx_incidencia_empleado_fecha (
        Id_Empleado,
        Fecha_Inicio,
        Fecha_Fin
    )

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- FIN DE LA ESTRUCTURA DE LA BASE DE DATOS
-- =====================================================