<?php
/**
 * Cola de preparación de una comandera.
 * GET controllers/comanda_ajax.php?area=cocina|bar|desayunos
 *
 * Reemplaza a cocina_ajax.php / bar_ajax.php / desayunos_ajax.php (que se conservan
 * por compatibilidad) con datos agrupados por comanda y en pocas consultas.
 */
require_once __DIR__ . '/../auth-check.php';

use POS\Kitchen\KitchenQueue;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$area = $_GET['area'] ?? '';
if (KitchenQueue::categoryFor($area) === null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Área inválida']);
    exit;
}

if (!hasPermission($area, 'ver')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Sin permiso para esta comandera']);
    exit;
}

try {
    $pdo = conexion();
    try {
        (new \POS\Orders\Cancellations($pdo))->expire();
    } catch (Throwable $e) {
        error_log('comanda_ajax expire: ' . $e->getMessage());
    }
    $queue = (new KitchenQueue($pdo))->queue($area);
    echo json_encode(['success' => true] + $queue, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[comanda_ajax] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo cargar la comandera']);
}
