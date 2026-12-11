<?php
/**
 * Solicitar la cancelación de unidades de un producto de la orden.
 * POST orden_id, orden_producto_id, cantidad_cancelar, razon
 *
 * Siempre crea una solicitud con PIN (también para el administrador): el PIN se
 * envía por email a los administradores y aparece en Autorizaciones. Nunca se
 * devuelve al solicitante; se escribe en la mesa o en Autorizaciones.
 */
require_once __DIR__ . '/../../auth-check.php';
require_once __DIR__ . '/../../includes/ConfiguracionSistema.php';
require_once __DIR__ . '/../../includes/EmailSender.php';

use POS\Orders\Cancellations;

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}
if (!hasPermission('ordenes', 'editar') && !Cancellations::canAuthorize()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'No tienes permiso para cancelar productos.']);
    exit;
}

$pdo = conexion();
$userId = (int)(getUserInfo()['id'] ?? 0);
$ordenId = (int)($_POST['orden_id'] ?? 0);
$opId = (int)($_POST['orden_producto_id'] ?? 0);
$qty = (int)($_POST['cantidad_cancelar'] ?? 0);
$razon = Cancellations::cleanReason($_POST['razon'] ?? '');

if (!$ordenId || !$opId) {
    echo json_encode(['success' => false, 'message' => 'Datos incompletos']);
    exit;
}

try {
    $config = new ConfiguracionSistema($pdo);
    $res = (new Cancellations($pdo))->request($userId, $ordenId, $opId, $qty, $razon, $config->tiempoExpiracionPIN());
} catch (RuntimeException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
} catch (Throwable $e) {
    error_log('solicitar_cancelacion: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo registrar la cancelación. Intenta de nuevo.']);
    exit;
}

$unid = $res['cantidad'] === 1 ? '1 unidad' : "{$res['cantidad']} unidades";

// Respuesta inmediata al mesero; el correo se envía después para no hacerle esperar al SMTP.
$payload = json_encode([
    'success' => true,
    'message' => "Solicitud enviada: {$unid} de {$res['producto']}.",
    'detalle' => "Escribe el PIN del administrador en los próximos {$res['minutos']} min. Mientras tanto la cocina no preparará esas unidades.",
    'cantidad_cancelar' => $res['cantidad'],
    'minutos' => $res['minutos'],
]);

ignore_user_abort(true);
header('Content-Length: ' . strlen($payload));
header('Connection: close');
echo $payload;
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
}
session_write_close();

try {
    $sender = new EmailSender($pdo);
    if ($sender->pinPorEmailHabilitado() && $sender->emailConfigurado()) {
        $envio = $sender->enviarPinCancelacion($ordenId, $res['producto'], $res['mesa'], $res['pin'], $res['minutos'], $razon);
        if (empty($envio['success'])) {
            error_log('PIN de cancelación no enviado por email (orden ' . $ordenId . '): ' . ($envio['message'] ?? ''));
        }
    }
} catch (Throwable $e) {
    error_log('PIN de cancelación: ' . $e->getMessage());
}
