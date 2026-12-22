<?php
declare(strict_types=1);

namespace Api;

use RuntimeException;

/** Lee la configuración de las variables de entorno y, si faltan, de config/config.php. */
class Config
{
    private static ?array $file = null;

    public static function get(string $key): string
    {
        $value = getenv($key);
        if ($value !== false && $value !== '') {
            return $value;
        }

        if (self::$file === null) {
            $path = __DIR__ . '/../config/config.php';
            self::$file = is_file($path) ? require $path : [];
        }

        $value = (string)(self::$file[$key] ?? '');
        if ($value === '') {
            throw new RuntimeException("Falta configurar $key en config/config.php");
        }

        return $value;
    }
}
