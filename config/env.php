<?php
/**
 * Cargador de variables de entorno (.env)
 *
 * - Lee el archivo .env de la raíz del proyecto una sola vez.
 * - No sobrescribe variables ya definidas por el servidor (Apache/Docker/CI),
 *   así producción puede inyectar valores sin tocar el archivo.
 * - env() convierte automáticamente true/false/null/empty y números.
 *
 * Uso:
 *   require_once __DIR__ . '/config/env.php';
 *   $host = env('DB_HOST', 'localhost');
 */

if (!class_exists('Env')) {
    final class Env
    {
        private static bool $loaded = false;

        /** @var array<string,string> */
        private static array $values = [];

        public static function load(string $path): void
        {
            if (self::$loaded) {
                return;
            }
            self::$loaded = true;

            if (!is_readable($path)) {
                return;
            }

            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                    continue;
                }

                if (strncmp($line, 'export ', 7) === 0) {
                    $line = substr($line, 7);
                }

                [$key, $value] = explode('=', $line, 2);
                $key = trim($key);
                $value = self::parseValue(trim($value));

                // Las variables reales del entorno tienen prioridad sobre el archivo
                if (getenv($key) !== false) {
                    self::$values[$key] = getenv($key);
                    continue;
                }

                self::$values[$key] = $value;
                putenv("$key=$value");
                $_ENV[$key] = $value;
            }
        }

        private static function parseValue(string $value): string
        {
            if ($value === '') {
                return '';
            }

            $quote = $value[0];
            if (($quote === '"' || $quote === "'") && ($end = strpos($value, $quote, 1)) !== false) {
                $inner = substr($value, 1, $end - 1);
                return $quote === '"' ? str_replace(['\\n', '\\"'], ["\n", '"'], $inner) : $inner;
            }

            // Comentario en línea: VALOR # comentario
            $hash = strpos($value, ' #');
            if ($hash !== false) {
                $value = substr($value, 0, $hash);
            }

            return trim($value);
        }

        public static function get(string $key, $default = null)
        {
            $value = getenv($key);
            if ($value === false) {
                $value = self::$values[$key] ?? $_ENV[$key] ?? $_SERVER[$key] ?? null;
            }
            if ($value === null) {
                return $default;
            }

            switch (strtolower((string)$value)) {
                case 'true':
                case '(true)':
                    return true;
                case 'false':
                case '(false)':
                    return false;
                case 'null':
                case '(null)':
                    return null;
                case 'empty':
                case '(empty)':
                    return '';
            }

            return $value;
        }

        /** Lista separada por comas → array sin vacíos */
        public static function list(string $key, array $default = []): array
        {
            $value = self::get($key);
            if ($value === null || $value === '') {
                return $default;
            }
            return array_values(array_filter(array_map('trim', explode(',', (string)$value)), 'strlen'));
        }
    }
}

if (!function_exists('env')) {
    function env(string $key, $default = null)
    {
        return Env::get($key, $default);
    }
}

if (!function_exists('env_list')) {
    function env_list(string $key, array $default = []): array
    {
        return Env::list($key, $default);
    }
}

Env::load(dirname(__DIR__) . '/.env');
