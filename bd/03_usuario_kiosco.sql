-- Usuario de MySQL para el kiosco, con permisos mínimos. Ejecutar como administrador
-- en el servidor de la intranet, DESPUÉS de 01_asistencia_facial.sql.
-- Reemplazar IP_DEL_KIOSCO y CONTRASEÑA (y ser_rh, si la base tiene otro nombre).
CREATE USER 'kiosco_facial'@'IP_DEL_KIOSCO' IDENTIFIED BY 'CONTRASEÑA';

GRANT SELECT (ID_Empleado, NOMBRE_COMPLETO, Puesto, User, pass, estatus, biometric, face_descriptor, face_fecha),
      UPDATE (face_descriptor, face_fecha)
      ON ser_rh.colaborador TO 'kiosco_facial'@'IP_DEL_KIOSCO';
GRANT SELECT ON ser_rh.puesto TO 'kiosco_facial'@'IP_DEL_KIOSCO';
GRANT SELECT, INSERT ON ser_rh.asistencia_colaborador TO 'kiosco_facial'@'IP_DEL_KIOSCO';
GRANT INSERT ON ser_rh.bitacora_facial TO 'kiosco_facial'@'IP_DEL_KIOSCO';
