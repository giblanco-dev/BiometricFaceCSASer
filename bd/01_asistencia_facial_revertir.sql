-- Deshace 01_asistencia_facial.sql. Borra los rostros enrolados, la bitácora y
-- el tipo de movimiento; las checadas (empleado, fecha y hora) se conservan.
DROP TABLE bitacora_facial;
ALTER TABLE colaborador DROP COLUMN face_descriptor, DROP COLUMN face_fecha;
ALTER TABLE asistencia_colaborador
    DROP INDEX uq_empleado_fecha_tipo, DROP COLUMN tipo_movimiento, DROP COLUMN origen;
