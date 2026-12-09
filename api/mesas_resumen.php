<?php
/**
 * Estado del salón para la vista de Mesas.
 * GET api/mesas_resumen.php → { success, mesas: [...], promociones: [...], generado }
 */
require_once __DIR__ . '/../auth-check.php';

use POS\Floor\FloorStatus;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!hasPermission('mesas', 'ver')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Sin permiso']);
    exit;
}

try {
    $floor = new FloorStatus(conexion());
    echo json_encode([
        'success'     => true,
        'generado'    => date('c'),
        'mesas'       => $floor->tables(),
        'promociones' => $floor->activePromotions(),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[mesas_resumen] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo cargar el estado de las mesas']);
}
