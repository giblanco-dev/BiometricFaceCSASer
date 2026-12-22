<?php
declare(strict_types=1);

namespace Api;

/**
 * Dos accesos independientes en la misma sesión:
 *  - kiosco: se abre con KIOSCO_PASSWORD y no caduca, solo se cierra desde logout.php.
 *  - supervisor: usuario de Ser-RH con puesto 7; caduca por inactividad para que nadie
 *    pueda enrolar rostros desde un kiosco que quedó abierto.
 */
class Session
{
    private const LIFETIME = 315360000; // 10 años
    private const SUPERVISOR_IDLE = 900; // 15 minutos

    public static function start(): void
    {
        ini_set('session.gc_maxlifetime', (string)self::LIFETIME);
        // Nombre propio para no compartir sesión con Ser y Ser-RH en el mismo servidor
        session_name('SERBIOMETRICO');
        session_set_cookie_params([
            'lifetime' => self::LIFETIME,
            'path' => '/',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function openKiosk(): void
    {
        session_regenerate_id(true);
        $_SESSION['kiosco'] = true;
    }

    public static function closeKiosk(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function isKiosk(): bool
    {
        return ($_SESSION['kiosco'] ?? false) === true;
    }

    public static function openSupervisor(int $id, string $name): void
    {
        session_regenerate_id(true);
        $_SESSION['supervisor'] = ['id' => $id, 'name' => $name, 'last' => time()];
    }

    public static function closeSupervisor(): void
    {
        unset($_SESSION['supervisor']);
    }

    public static function isSupervisor(): bool
    {
        $last = $_SESSION['supervisor']['last'] ?? 0;
        if (time() - $last > self::SUPERVISOR_IDLE) {
            self::closeSupervisor();
            return false;
        }
        $_SESSION['supervisor']['last'] = time();

        return true;
    }

    public static function supervisorName(): string
    {
        return (string)($_SESSION['supervisor']['name'] ?? '');
    }
}
