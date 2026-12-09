<?php
/**
 * Rechazar una solicitud de cancelación pendiente (solo autorizadores).
 * POST id, motivo (opcional)
 * Las unidades vuelven a quedar activas y la comandera las vuelve a mostrar.
 */
require_once __DIR__ . '/../../auth-check.php';

use POS\Orders\Cancellations;

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}
if (!Cancellations::canAuthorize()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Solo un administrador puede rechazar solicitudes.']);
    exit;
}

try {
    $res = (new Cancellations(conexion()))->reject(
        (int)(getUserInfo()['id'] ?? 0),
        (int)($_POST['id'] ?? 0),
        Cancellations::cleanReason($_POST['motivo'] ?? '')
    );
    echo json_encode(['success' => true, 'message' => "Solicitud rechazada: {$res['cantidad']} × {$res['producto']} sigue en la orden."]);
} catch (RuntimeException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('rechazar_cancelacion: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo rechazar. Intenta de nuevo.']);
}
