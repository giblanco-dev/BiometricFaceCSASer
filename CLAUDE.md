# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Qué es

Módulo de asistencia por reconocimiento facial para la clínica Ser (30-35 colaboradores). Un kiosco web registra Entrada / Salida / Salida Comida / Regreso Comida en la base de Ser-RH (`ser_rh`), y unas pantallas para supervisores enrolan rostros. PHP 8.1 nativo (sin Composer, framework ni autoloader), PDO/MySQL y face-api.js en el navegador. Se adaptó de un sistema de Santa Fe (SICAVP).

Convive con `CaptureAttendanceCSASerV2/`, el programa de escritorio de la huella (C#, .NET Framework 4.7.2, WinForms, DigitalPersona One Touch SDK), instalado en el mismo kiosco. Escribe en la misma tabla con las mismas reglas: `AttendanceService.cs` replica `api/AttendanceService.php`, así que un cambio de reglas va en ambos. No pide contraseña; la conexión está en `conexion.config` (fuera de git). Se compila en Windows con Visual Studio 2022.

## Comandos

No hay build, linter ni pruebas automatizadas. PHP no está instalado en el host; corre en el contenedor `csa_ser-web-1` (`compose.yaml` en `../../`), que monta `code/` en `/var/www/html`.

```bash
# Levantar el entorno (requiere la red externa devnet)
cd ../.. && docker compose up -d

# Chequeo de sintaxis de un archivo
docker exec csa_ser-web-1 php -l /var/www/html/BiometricFaceCSASer/api/BiometricService.php
```

- Kiosco: http://localhost:8081/BiometricFaceCSASer/views/index.php
- Enrolamiento: http://localhost:8081/BiometricFaceCSASer/views/login_supervisor.php

La cámara (`getUserMedia`) solo funciona en HTTPS o `localhost`; por eso el kiosco de producción sirve la aplicación en el propio equipo y solo la base está en el servidor. Pasos en `INSTALACION.md`.

## Arquitectura

1. `static/js/biometrics.js` detecta el rostro, filtra por calidad y envía descriptores de 128 valores: 5 muestras al enrolar, 3 cuadros al verificar. Nunca se envían imágenes.
2. `api/bootstrap.php` da a los endpoints el acceso, la lectura de JSON y las respuestas. Cada endpoint llama a un servicio y traduce sus excepciones a HTTP.
3. `api/BiometricService.php` promedia las muestras y las compara por distancia euclidiana contra todos los `colaborador.face_descriptor`. Acepta solo si la mejor distancia está bajo `MATCH_THRESHOLD` **y** aventaja al segundo por `AMBIGUITY_MARGIN`. Cada intento queda en `bitacora_facial`, para calibrar.
4. `api/AttendanceService.php` aplica las reglas de asistencia e inserta en `asistencia_colaborador`.

**Acceso** (`api/Session.php`): kiosco y supervisor son permisos separados. El kiosco no caduca a propósito; el supervisor caduca a los 15 minutos de inactividad, para que no se pueda enrolar desde un kiosco abierto. El supervisor entra con su cuenta de Ser-RH (`Puesto` 7, `estatus` 0).

**Configuración** (`api/Config.php`): variables de entorno y, si faltan, `config/config.php` (fuera de git).

### Checadas

`asistencia_colaborador` mezcla dos orígenes:

- `origen` es `FACIAL` o `HUELLA`, y `tipo_movimiento` 1 Entrada, 2 Salida, 3 Salida comida, 4 Regreso comida. El índice único `uq_empleado_fecha_tipo` impide repetir un tipo en el día, aunque se use el otro medio.
- Las checadas de la versión anterior del programa de huella tienen `tipo_movimiento` NULL y no tenían límite por día.

El reporte de Ser-RH (`../Ser-RH/app/supervisor/process/clasifica_checadas.php`) usa el tipo cuando existe y deduce por orden las que no lo tienen. Al cambiar los tipos hay que ajustar ambos lados.

Todavía no hay horarios, tolerancias, retardos ni faltas.

### Respuestas a `biometrics.js`

El JavaScript decide el mensaje por las banderas del JSON: `success`, `warning` (aviso amarillo: duplicada, regreso sin salida, mala captura) y `sessionExpired` (vuelve al acceso de supervisor). Sin bandera es un error rojo.

## Detalles a tener en cuenta

- El esquema se cambia con scripts en `bd/`, compatibles con MySQL 8 y MariaDB 10.4.
- Ser-RH usa `estatus = 0` para activo y guarda contraseñas en texto plano.
- El kiosco (`attendance_view.php`) usa Materialize 1.0 y Material Icons copiados de Ser-RH en `static/vendor/`, sin CDN: el kiosco puede no tener internet. El enrolamiento sigue en Bootstrap. `biometrics.js` es compartido y pone clases de Bootstrap (`alert alert-*`, `spinner-border`), que `main_attendance_view.css` define por su cuenta.
- Al modificar `biometrics.js`, subir `?v=N` en `attendance_view.php` y `enroll_view.php`: los kioscos guardan el JS en caché.
- `PDO::ATTR_EMULATE_PREPARES` es `false`: un placeholder con nombre no puede repetirse en una consulta.
- `bd/03_usuario_kiosco.sql` da permisos por columna: si una consulta usa una columna nueva de `colaborador`, hay que agregarla ahí.
- `Models/face-api.js/` es una librería de terceros; no editarla. La app solo usa `dist/face-api.min.js` y `weights/`.
- UI, comentarios y mensajes de error van en español.
