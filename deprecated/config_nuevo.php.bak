<?php
/**
 * POSSystemKalli - Configuración de Aplicación
 * 
 * Este archivo carga variables desde .env y las proporciona
 * al resto de la aplicación usando la función env().
 * 
 * IMPORTANTE: NO USES define() aquí. Usa env() directamente en el código.
 * Las constantes están deprecadas en favor de variables de entorno.
 */

// ═══════════════════════════════════════════════════════════
// CARGAR VARIABLES DE .env
// ═══════════════════════════════════════════════════════════

$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        // Ignorar comentarios y líneas vacías
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        // Parsear línea KEY=VALUE
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim(trim($value), "\"'");
        
        // Solo set si no está ya definido en el entorno
        if (getenv($key) === false) {
            putenv("$key=$value");
        }
    }
}

// ═══════════════════════════════════════════════════════════
// FUNCIÓN env() - Acceder a variables de entorno
// ═══════════════════════════════════════════════════════════

if (!function_exists('env')) {
    /**
     * Obtener variable de entorno
     * 
     * @param string $key Nombre de la variable
     * @param mixed $default Valor por defecto si no existe
     * @return mixed
     * 
     * @example
     *   $appName = env('APP_NAME');
     *   $appDebug = env('APP_DEBUG', false);
     *   $dbPort = (int) env('DB_PORT', 3306);
     */
    function env($key, $default = null) {
        $value = getenv($key);
        return $value === false ? $default : $value;
    }
}

// ═══════════════════════════════════════════════════════════
// ZONA HORARIA
// ═══════════════════════════════════════════════════════════

date_default_timezone_set(env('APP_TIMEZONE', 'America/Mexico_City'));

// ═══════════════════════════════════════════════════════════
// HELPERS - Funciones útiles para trabajar con env()
// ═══════════════════════════════════════════════════════════

if (!function_exists('config')) {
    /**
     * Obtener valor de configuración (alias de env)
     * 
     * @param string $key Nombre de variable
     * @param mixed $default Valor por defecto
     * @return mixed
     */
    function config($key, $default = null) {
        return env($key, $default);
    }
}

if (!function_exists('appDebug')) {
    /**
     * Verificar si APP_DEBUG está activo
     * 
     * @return bool
     */
    function appDebug() {
        $debug = env('APP_DEBUG', false);
        return in_array($debug, [true, 'true', '1', 1], true);
    }
}

if (!function_exists('appProduction')) {
    /**
     * Verificar si estamos en producción
     * 
     * @return bool
     */
    function appProduction() {
        return env('APP_ENV') === 'production';
    }
}

if (!function_exists('appDevelopment')) {
    /**
     * Verificar si estamos en desarrollo
     * 
     * @return bool
     */
    function appDevelopment() {
        return env('APP_ENV') === 'development';
    }
}

// ═══════════════════════════════════════════════════════════
// LOGGING - Solo se usa si APP_DEBUG o LOG_LEVEL lo permiten
// ═══════════════════════════════════════════════════════════

if (!function_exists('logError')) {
    /**
     * Registrar error en logs
     * 
     * @param string $message Mensaje de error
     * @param array $context Contexto adicional
     * @return void
     */
    function logError($message, $context = []) {
        $logFile = env('LOGS_DIR', 'storage/logs') . '/error.log';
        $timestamp = date('Y-m-d H:i:s');
        $entry = "[$timestamp] ERROR: $message";
        
        if (!empty($context)) {
            $entry .= " | Context: " . json_encode($context);
        }
        $entry .= PHP_EOL;
        
        @error_log($entry, 3, $logFile);
    }
}

if (!function_exists('logInfo')) {
    /**
     * Registrar información en logs
     * 
     * @param string $message Mensaje
     * @param array $context Contexto adicional
     * @return void
     */
    function logInfo($message, $context = []) {
        if (appDebug() || env('LOG_LEVEL') === 'info') {
            $logFile = env('LOGS_DIR', 'storage/logs') . '/info.log';
            $timestamp = date('Y-m-d H:i:s');
            $entry = "[$timestamp] INFO: $message";
            
            if (!empty($context)) {
                $entry .= " | " . json_encode($context);
            }
            $entry .= PHP_EOL;
            
            @error_log($entry, 3, $logFile);
        }
    }
}

// ═══════════════════════════════════════════════════════════
// MANEJO DE ERRORES
// ═══════════════════════════════════════════════════════════

if (appDebug()) {
    // En desarrollo, mostrar errores
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    // En producción, registrar en logs
    error_reporting(E_ALL);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', env('LOGS_DIR', 'storage/logs') . '/php_errors.log');
}

// ═══════════════════════════════════════════════════════════
// VERIFICACIONES DE SEGURIDAD
// ═══════════════════════════════════════════════════════════

// Verificar que JWT_SECRET_KEY esté configurado en producción
if (appProduction() && env('JWT_SECRET_KEY') === 'cambiar_en_produccion_valor_seguro_aqui_min_32_chars') {
    logError('SECURITY: JWT_SECRET_KEY no ha sido configurado en producción');
    die('CONFIGURACIÓN ERROR: Debes configurar JWT_SECRET_KEY en .env para producción');
}

// Verificar que las carpetas de storage existen y son escribibles
$requiredDirs = [
    env('LOGS_DIR', 'storage/logs'),
    env('CACHE_DIR', 'storage/cache'),
    env('DOCUMENTS_DIR', 'storage/documents'),
];

foreach ($requiredDirs as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_writable($dir)) {
        logError("WARNING: Directory not writable: $dir");
    }
}

// ═══════════════════════════════════════════════════════════
// CONSTANTES DEPRECADAS (Mantener por compatibilidad)
// NO USAR EN CÓDIGO NUEVO - Usar env() en su lugar
// ═══════════════════════════════════════════════════════════

// DEPRECATED: Usar env('APP_NAME') en su lugar
if (!defined('APP_NAME')) {
    define('APP_NAME', env('APP_NAME', 'Kalli Jaguar POS'));
}

// DEPRECATED: Usar env('DB_HOST') en su lugar
if (!defined('DB_HOST')) {
    define('DB_HOST', env('DB_HOST', 'localhost'));
}

// DEPRECATED: Usar env('DB_NAME') en su lugar
if (!defined('DB_NAME')) {
    define('DB_NAME', env('DB_NAME', 'kallijag_pos'));
}

// DEPRECATED: Usar env('DB_USER') en su lugar
if (!defined('DB_USER')) {
    define('DB_USER', env('DB_USER', 'root'));
}

// DEPRECATED: Usar env('DB_PASS') en su lugar
if (!defined('DB_PASS')) {
    define('DB_PASS', env('DB_PASS', ''));
}

// DEPRECATED: Usar env('APP_URL') en su lugar
if (!defined('APP_URL')) {
    define('APP_URL', env('APP_URL', 'http://localhost:8888'));
}

// DEPRECATED: Usar env('JWT_SECRET_KEY') en su lugar
if (!defined('JWT_SECRET_KEY')) {
    define('JWT_SECRET_KEY', env('JWT_SECRET_KEY'));
}

// DEPRECATED: Usar env('JWT_ALGORITHM') en su lugar
if (!defined('JWT_ALGORITHM')) {
    define('JWT_ALGORITHM', env('JWT_ALGORITHM', 'HS256'));
}

// DEPRECATED: Usar (int) env('JWT_EXPIRATION_TIME', 28800) en su lugar
if (!defined('JWT_EXPIRATION_TIME')) {
    define('JWT_EXPIRATION_TIME', (int) env('JWT_EXPIRATION_TIME', 28800));
}

// DEPRECATED: Usar (int) env('SESSION_TIMEOUT', 28800) en su lugar
if (!defined('SESSION_TIMEOUT')) {
    define('SESSION_TIMEOUT', (int) env('SESSION_TIMEOUT', 28800));
}

// DEPRECATED: Usar (int) env('MAX_LOGIN_ATTEMPTS', 5) en su lugar
if (!defined('MAX_LOGIN_ATTEMPTS')) {
    define('MAX_LOGIN_ATTEMPTS', (int) env('MAX_LOGIN_ATTEMPTS', 5));
}

// DEPRECATED: Usar (int) env('LOGIN_LOCKOUT_TIME', 900) en su lugar
if (!defined('LOGIN_LOCKOUT_TIME')) {
    define('LOGIN_LOCKOUT_TIME', (int) env('LOGIN_LOCKOUT_TIME', 900));
}

// DEPRECATED: Usar env('CORS_ALLOWED_ORIGINS') en su lugar
if (!defined('CORS_ALLOWED_ORIGINS')) {
    $corsEnv = env('CORS_ALLOWED_ORIGINS', 'http://localhost:8888,http://localhost');
    define('CORS_ALLOWED_ORIGINS', array_map('trim', explode(',', $corsEnv)));
}

// ═══════════════════════════════════════════════════════════
// FIN DE CONFIGURACIÓN
// ═══════════════════════════════════════════════════════════

?>
