<?php
/**
 * Inicio de sesión (POST JSON desde login.php).
 *
 * Protecciones:
 *  - Solo POST, solo desde el mismo sitio (Origin/Referer) y con token CSRF de la página de login.
 *  - Límite de intentos por usuario+IP y por IP (LoginThrottle), con bloqueo temporal.
 *  - Mensaje genérico: no revela si el usuario existe o si está desactivado.
 *  - Identificador de sesión nuevo al entrar (evita fijación de sesión).
 *  - La respuesta no incluye tokens ni datos internos del usuario.
 */
require_once __DIR__ . '/../conexion.php';

use POS\Auth\JWTAuth;
use POS\Auth\LoginThrottle;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

function login_responder(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    login_responder(405, ['success' => false, 'message' => 'Método no permitido']);
}

// Mismo sitio: si el navegador manda Origin (o Referer) debe coincidir con el host que atiende
$origen = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
if ($origen !== '') {
    $puerto = parse_url($origen, PHP_URL_PORT);
    $hostOrigen = strtolower((string) parse_url($origen, PHP_URL_HOST)) . ($puerto ? ':' . $puerto : '');
    $hostPropio = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($hostOrigen !== $hostPropio && !cors_allowed_origin($_SERVER['HTTP_ORIGIN'] ?? null)) {
        login_responder(403, ['success' => false, 'message' => 'Origen no permitido']);
    }
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    login_responder(400, ['success' => false, 'message' => 'Solicitud inválida']);
}

$csrf = (string) ($input['csrf'] ?? '');
if ($csrf === '' || empty($_SESSION['login_csrf']) || !hash_equals((string) $_SESSION['login_csrf'], $csrf)) {
    login_responder(419, [
        'success' => false,
        'code'    => 'csrf',
        'message' => 'La página de inicio expiró. Recárgala e inténtalo de nuevo.',
    ]);
}

$login    = trim((string) ($input['login'] ?? ''));
$password = (string) ($input['password'] ?? '');

if ($login === '' || $password === '') {
    login_responder(400, ['success' => false, 'message' => 'Escribe tu usuario y tu contraseña.']);
}
// Límites de longitud: evitan abusar del hash con textos enormes
if (mb_strlen($login) > 100 || strlen($password) > 256) {
    login_responder(400, ['success' => false, 'message' => 'Usuario o contraseña incorrectos.']);
}

$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$throttle = new LoginThrottle();

if (random_int(1, 50) === 1) {
    $throttle->gc();
}

function login_bloqueado(int $segundos): void
{
    header('Retry-After: ' . $segundos);
    login_responder(429, [
        'success'     => false,
        'code'        => 'locked',
        'retry_after' => $segundos,
        'message'     => 'Demasiados intentos fallidos. Espera ' . (int) ceil($segundos / 60) . ' min antes de volver a intentar.',
    ]);
}

$espera = $throttle->lockedFor($login, $ip);
if ($espera > 0) {
    login_bloqueado($espera);
}

try {
    $jwtAuth = new JWTAuth(conexion());
    $result = $jwtAuth->login($login, $password, false);
} catch (Throwable $e) {
    error_log('Error en login: ' . $e->getMessage());
    login_responder(500, ['success' => false, 'message' => 'Error interno del servidor. Inténtalo de nuevo.']);
}

if (empty($result['success'])) {
    $f = $throttle->fail($login, $ip);
    if ($f['locked_for'] > 0) {
        login_bloqueado($f['locked_for']);
    }
    $msg = 'Usuario o contraseña incorrectos.';
    if ($f['remaining'] <= 2) {
        $msg .= $f['remaining'] === 1 ? ' Te queda 1 intento.' : ' Te quedan ' . $f['remaining'] . ' intentos.';
    }
    login_responder(401, ['success' => false, 'code' => 'invalid', 'remaining' => $f['remaining'], 'message' => $msg]);
}

$throttle->clear($login, $ip);

// Sesión nueva y limpia, con identificador nuevo
$_SESSION = [];
session_regenerate_id(true);

$user = $result['user'];
$_SESSION['user_data'] = [
    'user_id'  => $user['id'],
    'username' => $user['username'],
    'nombre'   => $user['nombre_completo'] ?? $user['username'],
    'rol'      => $user['rol_nombre'],
    'permisos' => json_decode((string) $user['permisos'], true),
];
$_SESSION['authenticated']   = true;
$_SESSION['login_time']      = time();
$_SESSION['last_activity']   = time();
$_SESSION['user_checked_at'] = time();
$_SESSION['tenant_slug']     = defined('TENANT_SLUG') ? TENANT_SLUG : null;   // modo SaaS: sesión atada al restaurante

// Token JWT en cookie HttpOnly (lo usan la API v1 y el middleware); nunca viaja en el JSON
setcookie('jwt_refresh_token', '', auth_cookie_options(time() - 3600));
setcookie('jwt_token', $result['access_token'], auth_cookie_options(0));

login_responder(200, [
    'success'  => true,
    'user'     => [
        'nombre_completo' => $user['nombre_completo'] ?? $user['username'],
        'rol'             => $user['rol_nombre'],
    ],
    'redirect' => 'index.php',
]);
