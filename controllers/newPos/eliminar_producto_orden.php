<?php
/**
 * Quitar un producto enviado de la orden, en cualquier etapa (solo administrador).
 * POST orden_id, orden_producto_id, razon
 * No borra el registro: cancela todas sus unidades, cierra sus PIN abiertos,
 * recalcula el total y lo deja en historial_ordenes (PRODUCTO_ELIMINADO).
 */
require_once __DIR__ . '/../../auth-check.php';

use POS\Orders\Cancellations;

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}
if (!Cancellations::isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Solo el administrador puede quitar productos sin PIN.']);
    exit;
}

try {
    $res = (new Cancellations(conexion()))->removeItem(
        (int)(getUserInfo()['id'] ?? 0),
        (int)($_POST['orden_id'] ?? 0),
        (int)($_POST['orden_producto_id'] ?? 0),
        Cancellations::cleanReason($_POST['razon'] ?? '')
    );
    echo json_encode([
        'success' => true,
        'message' => "Se quitó {$res['cantidad']} × {$res['producto']} de la orden.",
        'nuevo_total' => $res['nuevo_total'],
    ]);
} catch (RuntimeException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('eliminar_producto_orden: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo quitar el producto. Intenta de nuevo.']);
}
