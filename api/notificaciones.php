<?php
/**
 * Notificaciones del usuario actual (según su rol).
 * GET api/notificaciones.php → { success, items: [...], generado }
 */
require_once __DIR__ . '/../auth-check.php';

use POS\Notifications\NotificationFeed;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    $feed = new NotificationFeed(conexion(), static fn(string $m, string $a) => hasPermission($m, $a));
    echo json_encode(['success' => true, 'generado' => time(), 'items' => $feed->items()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[notificaciones] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'items' => []]);
}
