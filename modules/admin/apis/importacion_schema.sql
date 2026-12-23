-- Ejecutar en proyecto_asistencia. No modifica las tablas existentes.
CREATE TABLE IF NOT EXISTS Importacion_Lotes (
 Id_Lote BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 Nombre_Archivo VARCHAR(255) NOT NULL,
 Encabezados_JSON LONGTEXT NOT NULL,
 Total_Filas INT UNSIGNED NOT NULL DEFAULT 0,
 Creado_En TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS Importacion_Registros (
 Id_Registro BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 Id_Lote BIGINT UNSIGNED NOT NULL,
 Numero_Fila INT UNSIGNED NOT NULL,
 Id_Empleado INT UNSIGNED NULL,
 Clave_Empleado VARCHAR(30) NULL,
 Nombre VARCHAR(160) NULL,
 Fecha_Ingreso DATE NULL,
 Fecha_Termino DATE NULL,
 Horas_Pendientes DECIMAL(10,2) NULL,
 Expediente_Completo TINYINT(1) NULL,
 Datos_JSON LONGTEXT NOT NULL,
 Creado_En TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_lote_fila (Id_Lote, Numero_Fila),
 INDEX idx_import_empleado (Id_Empleado),
 CONSTRAINT fk_import_lote FOREIGN KEY (Id_Lote) REFERENCES Importacion_Lotes(Id_Lote) ON DELETE CASCADE,
 CONSTRAINT fk_import_empleado FOREIGN KEY (Id_Empleado) REFERENCES Empleados(Id_Empleado) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
