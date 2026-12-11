<?php
/**
 * Configuración central de Kalli Jaguar POS
 *
 * Todos los valores se leen del archivo .env (ver .env.example).
 * Los valores por defecto de aquí solo existen para que la app arranque
 * en un entorno local de MAMP sin .env; en producción defínalos siempre.
 */

if (defined('APP_CONFIG_LOADED')) {
    return;
}
define('APP_CONFIG_LOADED', true);

require_once __DIR__ . '/config/env.php';

define('APP_ROOT', __DIR__);

// ── Aplicación ──────────────────────────────────────────────
// MAMP en macOS usa puertos no estándar; Windows/Linux usan 80/3306
$esMac = PHP_OS_FAMILY === 'Darwin';

define('APP_NAME', env('APP_NAME', 'Kalli Jaguar POS'));
define('APP_SHORT_NAME', env('APP_SHORT_NAME', 'Kalli POS'));
define('APP_VERSION', (string) env('APP_VERSION', '1.0.0'));
define('APP_ENV', env('APP_ENV', 'production'));
define('APP_DEBUG', (bool) env('APP_DEBUG', false));
define('APP_URL', rtrim((string) env('APP_URL', $esMac ? 'http://localhost:8888/POSSystemKalli' : 'http://localhost/POSSystemKalli'), '/'));
// Ruta base pública, p. ej. "/POSSystemKalli" (vacía si la app vive en la raíz del dominio)
define('APP_BASE_PATH', rtrim((string) (parse_url(APP_URL, PHP_URL_PATH) ?? ''), '/'));
define('APP_TIMEZONE', env('APP_TIMEZONE', 'America/Mexico_City'));
define('APP_LOCALE', env('APP_LOCALE', 'es-MX'));
define('APP_CURRENCY', env('APP_CURRENCY', 'MXN'));
// Versión de assets para invalidar caché del navegador al desplegar
define('ASSET_VERSION', (string) env('ASSET_VERSION', APP_VERSION));

// ── Base de datos ───────────────────────────────────────────
$dbHost = (string) env('DB_HOST', 'localhost');
$dbPort = env('DB_PORT', $esMac ? '8889' : '3306');
// Compatibilidad con el formato antiguo DB_HOST=localhost:8889
if (strpos($dbHost, ':') !== false) {
    [$dbHost, $dbPort] = explode(':', $dbHost, 2);
}
define('DB_HOST', $dbHost);
define('DB_PORT', (string) $dbPort);
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', (string) env('DB_PASS', $esMac ? 'root' : ''));
define('DB_CHARSET', env('DB_CHARSET', 'utf8mb4'));
unset($dbHost, $dbPort);

// ── SaaS / API Gateway ──────────────────────────────────────
// Con SAAS_ENABLED=true identifica el restaurante de la petición (TENANT_*)
// y la app usa su BD; con false se usa DB_NAME como siempre.
require_once __DIR__ . '/config/saas.php';
// En modo SaaS sin restaurante identificado queda vacío (falla cerrado, nunca usa otra BD)
define('DB_NAME', SAAS_ENABLED ? (string) (TENANT_DB_NAME ?? '') : env('DB_NAME', 'kallijaguarpos'));

// ── Seguridad / JWT ─────────────────────────────────────────
// En modo SaaS cada restaurante firma sus tokens con una llave propia derivada,
// así un token de un restaurante no sirve en otro.
$jwtBase = (string) env('JWT_SECRET_KEY', 'kalli_jaguar_pos_2025_secret_key_super_secure');
define('JWT_SECRET_KEY', TENANT_SLUG !== null ? hash_hmac('sha256', 'jwt|' . TENANT_SLUG, $jwtBase) : $jwtBase);
unset($jwtBase);
define('JWT_ALGORITHM', env('JWT_ALGORITHM', 'HS256'));
define('JWT_EXPIRATION_TIME', (int) env('JWT_EXPIRATION_TIME', 8 * 60 * 60));   // 8 horas
define('JWT_REFRESH_TIME', (int) env('JWT_REFRESH_TIME', 7 * 24 * 60 * 60));    // 7 días

if (APP_ENV === 'production' && strlen(JWT_SECRET_KEY) < 32) {
    error_log('[config] JWT_SECRET_KEY es demasiado corto para producción (mínimo 32 caracteres).');
}

// ── Sesiones y login ────────────────────────────────────────
define('SESSION_TIMEOUT', (int) env('SESSION_TIMEOUT', 8 * 60 * 60));
define('MAX_LOGIN_ATTEMPTS', (int) env('MAX_LOGIN_ATTEMPTS', 5));
define('LOGIN_LOCKOUT_TIME', (int) env('LOGIN_LOCKOUT_TIME', 15 * 60));
define('PASSWORD_MIN_LENGTH', max(4, (int) env('PASSWORD_MIN_LENGTH', 8)));

// ── Logs ────────────────────────────────────────────────────
define('LOG_AUTH_ATTEMPTS', (bool) env('LOG_AUTH_ATTEMPTS', true));
define('LOG_USER_ACTIONS', (bool) env('LOG_USER_ACTIONS', true));

// ── Rutas públicas (no requieren sesión) ────────────────────
define('PUBLIC_ROUTES', env_list('PUBLIC_ROUTES', [
    '/login.php',
    '/auth/login.php',
    '/auth/logout.php',
    '/auth/verify-token.php',
    '/assets/',
    '/vendor/',
]));

// ── CORS ────────────────────────────────────────────────────
define('CORS_ALLOWED_ORIGINS', env_list('CORS_ALLOWED_ORIGINS', [
    'http://localhost:8888',
    'http://localhost',
]));

// ── Correo (respaldo cuando la configuración en BD está vacía) ──
define('MAIL_HOST', (string) env('MAIL_HOST', 'smtp.titan.com'));
define('MAIL_PORT', (int) env('MAIL_PORT', 465));
define('MAIL_USERNAME', (string) env('MAIL_USERNAME', ''));
define('MAIL_PASSWORD', (string) env('MAIL_PASSWORD', ''));
define('MAIL_FROM_ADDRESS', (string) env('MAIL_FROM_ADDRESS', 'no-reply@restaurant.com'));
define('MAIL_FROM_NAME', (string) env('MAIL_FROM_NAME', APP_NAME));

// ── Operación ───────────────────────────────────────────────
// Solicitudes de cancelación: segundos antes de que caduquen
define('CANCEL_REQUEST_TTL', (int) env('CANCEL_REQUEST_TTL', 600));

// Mesas: semáforo de tiempo (minutos) y actualización (segundos)
define('MESAS_WARN_MINUTES', (int) env('MESAS_WARN_MINUTES', 60));
define('MESAS_LATE_MINUTES', (int) env('MESAS_LATE_MINUTES', 120));
define('MESAS_REFRESH_SECONDS', (int) env('MESAS_REFRESH_SECONDS', 15));

// Comanderas (KDS): semáforo por área (minutos) y actualización (segundos)
define('KDS_REFRESH_SECONDS', (int) env('KDS_REFRESH_SECONDS', 10));
define('KDS_THRESHOLDS', [
    'cocina'    => ['warn' => (int) env('KDS_COCINA_WARN_MINUTES', 10),    'late' => (int) env('KDS_COCINA_LATE_MINUTES', 20)],
    'bar'       => ['warn' => (int) env('KDS_BAR_WARN_MINUTES', 5),        'late' => (int) env('KDS_BAR_LATE_MINUTES', 10)],
    'desayunos' => ['warn' => (int) env('KDS_DESAYUNOS_WARN_MINUTES', 10), 'late' => (int) env('KDS_DESAYUNOS_LATE_MINUTES', 20)],
]);

// Notificaciones (campana)
define('NOTIF_POLL_SECONDS', (int) env('NOTIF_POLL_SECONDS', 20));
define('NOTIF_POLL_HIDDEN_SECONDS', (int) env('NOTIF_POLL_HIDDEN_SECONDS', 45));
define('NOTIF_DELAY_MINUTES', (int) env('NOTIF_DELAY_MINUTES', 90));

// Listados
define('ORDENES_PER_PAGE', max(1, (int) env('ORDENES_PER_PAGE', 20)));
define('REPORTES_CLOSED_PER_PAGE', max(1, (int) env('REPORTES_CLOSED_PER_PAGE', 10)));
define('REPORTES_TOP_PRODUCTS', max(1, (int) env('REPORTES_TOP_PRODUCTS', 10)));

// Imágenes de productos
define('PRODUCT_IMAGE_MAX_MB', (int) env('PRODUCT_IMAGE_MAX_MB', 20));
define('PRODUCT_IMAGE_TYPES', array_map('strtolower', env_list('PRODUCT_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'gif', 'webp'])));

// Módulos de la API v1 (src/Controllers, en desarrollo)
define('COCINA_AUTO_PRINT', (bool) env('COCINA_AUTO_PRINT', true));

// ── Errores según entorno ───────────────────────────────────
// Solo se ocultan en producción; no se fuerzan a mostrarse porque varios
// endpoints JSON silencian warnings antes de incluir este archivo.
if (!APP_DEBUG) {
    ini_set('display_errors', '0');
}
ini_set('log_errors', '1');

date_default_timezone_set(APP_TIMEZONE);

/** URL absoluta dentro de la app: app_url('controllers/x.php') */
if (!function_exists('app_url')) {
    function app_url(string $path = ''): string
    {
        return APP_URL . '/' . ltrim($path, '/');
    }
}

/**
 * Ruta pública con versión para invalidar caché del navegador.
 * La versión es la fecha de modificación del archivo, así cada cambio se descarga solo.
 *   asset('css/app.css')      → assets/css/app.css?v=1733270000
 *   versioned('js/mesas.js')  → js/mesas.js?v=1733270000
 */
if (!function_exists('versioned')) {
    function versioned(string $path): string
    {
        $path = ltrim($path, '/');
        $file = APP_ROOT . '/' . $path;
        $version = is_file($file) ? (string) filemtime($file) : ASSET_VERSION;
        return $path . '?v=' . rawurlencode($version);
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        return versioned('assets/' . ltrim($path, '/'));
    }
}

/** Devuelve el origen permitido para CORS o null si no está en la lista */
if (!function_exists('cors_allowed_origin')) {
    function cors_allowed_origin(?string $origin): ?string
    {
        if ($origin === null || $origin === '') {
            return null;
        }
        return in_array($origin, CORS_ALLOWED_ORIGINS, true) ? $origin : null;
    }
}

// ── Sesión segura ───────────────────────────────────────────
/** ¿La petición llegó por HTTPS (directo o detrás de un proxy/túnel)? */
if (!function_exists('app_is_https')) {
    function app_is_https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}

/** Opciones comunes para las cookies de autenticación. */
if (!function_exists('auth_cookie_options')) {
    function auth_cookie_options(int $expires = 0): array
    {
        return [
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => app_is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }
}

// Inicializar sesión si no está iniciada, con cookie protegida:
//  - HttpOnly: JavaScript no puede leer el identificador de sesión.
//  - SameSite=Lax: otros sitios no pueden enviar peticiones POST con la sesión del usuario.
//  - Secure cuando se entra por HTTPS.
//  - Modo estricto: no se aceptan identificadores de sesión inventados (fijación de sesión).
//  - La sesión vive en el servidor lo mismo que SESSION_TIMEOUT (antes PHP la borraba a los 24 min).
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string) max(1440, SESSION_TIMEOUT));
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => app_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
