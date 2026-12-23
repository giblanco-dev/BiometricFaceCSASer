# Instalación

## 1. Base de datos (servidor de la intranet)

1. Respaldar `ser_rh`.
2. Ejecutar `bd/01_asistencia_facial.sql` una sola vez. Se deshace con `bd/01_asistencia_facial_revertir.sql`.
3. Revisar los festivos y ejecutar `bd/02_calendario_2027.sql`.
4. Publicar los cambios de Ser-RH: `reporte_asis.php` y `clasifica_checadas.php` en `app/supervisor/process/`. **Siempre después del paso 2**: el reporte usa las columnas nuevas.
5. Completar y ejecutar `bd/03_usuario_kiosco.sql`. MySQL debe aceptar conexiones desde la IP del kiosco (`bind-address` y firewall, puerto 3306).

## 2. Kiosco

1. Instalar Apache con PHP 8.1 o superior y la extensión `pdo_mysql`.
2. Copiar esta carpeta sin `CaptureAttendanceCSASerV2/` al directorio web.
3. Copiar `config/config.example.php` como `config/config.php` y completarlo: `DB_HOST` es la IP del servidor de la intranet.
4. Configurar Apache para escuchar solo en el propio equipo (`Listen 127.0.0.1:80`) y con `AllowOverride All`, para que funcionen los `.htaccess` de `config/` y `bd/`.
5. Abrir siempre con `http://localhost/...`. Con la IP o el nombre del equipo, el navegador bloquea la cámara.

El kiosco necesita internet: Bootstrap, SweetAlert2 y los iconos se cargan desde CDN.

- Asistencia: `views/index.php` (contraseña `KIOSCO_PASSWORD`).
- Enrolamiento: `views/login_supervisor.php` (usuario de Ser-RH con puesto Supervisor).

## 3. Programa de huella (mismo kiosco)

Requiere el paso 1.2: usa las columnas nuevas de `asistencia_colaborador`.

1. En `CaptureAttendanceCSASerV2/CaptureAttendanceCSASer/`, copiar `conexion.example.config` como `conexion.config` y completarlo. Sirve la cuenta `kiosco_facial` de `bd/03_usuario_kiosco.sql`.
2. Abrir `CaptureAttendanceCSASer.sln` en Visual Studio 2022 (con el One Touch SDK instalado), restaurar NuGet y compilar en Release.
3. Copiar todo `bin/Release/` al kiosco, incluido `conexion.config`, y crear un acceso directo.

Los errores técnicos quedan en `%LOCALAPPDATA%\AsistenciaHuellaSER\errores.log`.

## 4. Calibrar el reconocimiento

Después de una o dos semanas, revisar las distancias reales y ajustar `MATCH_THRESHOLD` y `AMBIGUITY_MARGIN` en `api/BiometricService.php`:

```sql
SELECT resultado, COUNT(*), AVG(mejor_distancia), MAX(mejor_distancia), MIN(segunda_distancia)
  FROM bitacora_facial GROUP BY resultado;
```
[Code](https://github.com/giblanco-dev/BiometricFaceCSASer.git)

``` php
$ServerName = "";
$Username = "rh_ser";
$Password = "s3r&rh2O26";
$NameBD = "ser_rh";
```
