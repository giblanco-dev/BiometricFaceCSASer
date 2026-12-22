-- Asistencia facial en la base de Ser-RH.
-- Ejecutar UNA sola vez, con respaldo previo, seleccionando antes la base:
--   mysqldump ... ser_rh > respaldo.sql
--   mysql ... ser_rh < 01_asistencia_facial.sql
-- Compatible con MySQL 8 y MariaDB 10.4.

-- Las checadas de la huella no indican tipo: quedan con tipo_movimiento NULL y
-- origen HUELLA por omisión, así que el programa de la huella no necesita cambios por esto.
-- El índice único permite una sola checada facial de cada tipo por día (los NULL no chocan).
ALTER TABLE asistencia_colaborador
    ADD COLUMN tipo_movimiento TINYINT NULL COMMENT '1 Entrada, 2 Salida, 3 Salida comida, 4 Regreso comida; NULL = huella',
    ADD COLUMN origen ENUM('HUELLA','FACIAL') NOT NULL DEFAULT 'HUELLA',
    ADD UNIQUE KEY uq_empleado_fecha_tipo (id_empleado, fecha_registro, tipo_movimiento);

ALTER TABLE colaborador
    ADD COLUMN face_descriptor TEXT NULL COMMENT 'Vector facial de 128 valores en JSON',
    ADD COLUMN face_fecha DATETIME NULL COMMENT 'Último enrolamiento facial';

-- Cada intento de verificación, para calibrar los umbrales con datos reales.
CREATE TABLE bitacora_facial (
    id_bitacora INT NOT NULL AUTO_INCREMENT,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tipo_movimiento TINYINT NOT NULL,
    resultado ENUM('COINCIDE','AMBIGUO','NO_COINCIDE') NOT NULL,
    cuadros TINYINT NOT NULL,
    mejor_empleado INT NULL,
    mejor_distancia DECIMAL(6,4) NULL,
    segundo_empleado INT NULL,
    segunda_distancia DECIMAL(6,4) NULL,
    PRIMARY KEY (id_bitacora),
    KEY idx_fecha (fecha)
) ENGINE=InnoDB;
