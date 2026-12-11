<?php
/**
 * Cerrar sesión: revoca el token JWT, borra la sesión y las cookies.
 * Si se abre desde el navegador regresa a login.php; si se llama por fetch responde JSON.
 */
require_once __DIR__ . '/../conexion.php';

use POS\Auth\JWTAuth;

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Revocar el token en la tabla sesiones para que no pueda reutilizarse
if (!empty($_COOKIE['jwt_token'])) {
    try {
        (new JWTAuth(conexion()))->logout((string) $_COOKIE['jwt_token']);
    } catch (Throwable $e) {
        error_log('Error al revocar token en logout: ' . $e->getMessage());
    }
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000, 'path' => $p['path'], 'domain' => $p['domain'],
        'secure' => $p['secure'], 'httponly' => $p['httponly'], 'samesite' => $p['samesite'] ?: 'Lax',
    ]);
}
session_destroy();

foreach (['jwt_token', 'jwt_refresh_token', 'remember_me'] as $c) {
    setcookie($c, '', auth_cookie_options(time() - 3600));
}
foreach (['user_role', 'user_id'] as $c) {
    setcookie($c, '', time() - 3600, '/');
}

$quiereJson = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
    || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

if ($quiereJson) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true, 'message' => 'Sesión cerrada', 'redirect' => 'login.php?message=logout_success']);
    exit;
}

$motivo = ($_GET['motivo'] ?? '') === 'inactividad' ? 'expired' : 'logout_success';
header('Location: ' . APP_BASE_PATH . '/login.php?message=' . $motivo);
exit;
