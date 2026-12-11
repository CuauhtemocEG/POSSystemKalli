<?php
/**
 * Refresco AJAX de Autorizaciones: libera las solicitudes vencidas y
 * devuelve el HTML de la lista (mismo parcial que la carga inicial).
 */
require_once __DIR__ . '/../../auth-check.php';

use POS\Orders\Cancellations;

header('Content-Type: application/json; charset=utf-8');

if (($_POST['ajax_update'] ?? '') !== '1') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Petición inválida']);
    exit;
}
if (!hasPermission('configuracion', 'ver')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acceso denegado']);
    exit;
}

try {
    $cx = new Cancellations(conexion());
    $cx->expire();
    $solicitudes = $cx->pending();
    $verHistorial = (getUserInfo()['rol'] ?? '') === 'administrador';
    $historial = $verHistorial ? $cx->recent() : [];
    $esAutorizador = Cancellations::canAuthorize();
    $verPin = Cancellations::canSeePin();

    ob_start();
    require __DIR__ . '/../../views/partials/autorizaciones_lista.php';
    $html = ob_get_clean();

    echo json_encode([
        'success' => true,
        'html' => $html,
        'total_solicitudes' => count($solicitudes),
        'timestamp' => date('Y-m-d H:i:s'),
    ]);
} catch (Throwable $e) {
    error_log('actualizar_autorizaciones: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudieron cargar las solicitudes']);
}
