<?php
/**
 * Cancelar una orden abierta completa (solo autorizadores).
 *
 * GET  orden_id           → resumen para el diálogo de confirmación
 * POST orden_id, razon    → cancela: conserva los productos marcados como cancelados,
 *                           cierra solicitudes de PIN abiertas, libera la mesa y
 *                           registra quién, cuándo y por qué en historial_ordenes.
 */
require_once __DIR__ . '/../../auth-check.php';

use POS\Orders\Cancellations;

header('Content-Type: application/json; charset=utf-8');

if (!Cancellations::canAuthorize()) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'success' => false, 'msg' => 'Solo un administrador puede cancelar órdenes.']);
    exit;
}

$pdo = conexion();
$svc = new Cancellations($pdo);
$ordenId = (int)($_REQUEST['orden_id'] ?? 0);
if (!$ordenId) {
    echo json_encode(['status' => 'error', 'success' => false, 'msg' => 'Orden no válida']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = $svc->orderSummary($ordenId);
    echo json_encode($s ? ['success' => true, 'resumen' => [
        'estado' => $s['estado'], 'codigo' => $s['codigo'], 'mesa' => $s['mesa'],
        'unidades' => (int)$s['unidades'], 'importe' => (float)$s['importe'], 'preparadas' => (int)$s['preparadas'],
        'pagos' => (int)$s['pagos'], 'solicitudes' => (int)$s['solicitudes'],
    ]] : ['success' => false, 'msg' => 'La orden no existe.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'success' => false, 'msg' => 'Método no permitido']);
    exit;
}

try {
    $res = $svc->cancelOrder((int)(getUserInfo()['id'] ?? 0), $ordenId, Cancellations::cleanReason($_POST['razon'] ?? ''));
    echo json_encode(['status' => 'ok', 'success' => true, 'msg' => 'Orden cancelada', 'data' => $res]);
} catch (RuntimeException $e) {
    echo json_encode(['status' => 'error', 'success' => false, 'msg' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('cancelar_orden: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'success' => false, 'msg' => 'No se pudo cancelar la orden. Intenta de nuevo.']);
}
