<?php
/**
 * Estado de la sesión PHP (la misma que valida auth-check.php).
 * Lo consulta js/auth.js periódicamente. NO renueva last_activity: consultar
 * el estado no cuenta como actividad del usuario.
 *
 * 200 {"valid":true}  → sesión vigente
 * 401 {"valid":false} → sin sesión o expirada por inactividad
 */
require_once __DIR__ . '/../conexion.php'; // config + session_start con cookie segura

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$autenticado = !empty($_SESSION['authenticated']) && !empty($_SESSION['user_data']);
$ultima      = (int) ($_SESSION['last_activity'] ?? $_SESSION['login_time'] ?? time());
$vigente     = $autenticado && (time() - $ultima) <= SESSION_TIMEOUT;

// Liberar el bloqueo de la sesión cuanto antes (no se escribe nada en ella)
session_write_close();

if (!$vigente) {
    http_response_code(401);
    echo json_encode(['valid' => false, 'reason' => $autenticado ? 'expired' : 'no_session']);
    exit;
}

echo json_encode(['valid' => true, 'expires_in' => SESSION_TIMEOUT - (time() - $ultima)]);
