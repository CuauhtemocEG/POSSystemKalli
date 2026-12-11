<?php
/**
 * Webhook de Stripe. Configurar en Stripe → Developers → Webhooks:
 *   URL:     SAAS_PORTAL_URL/webhooks/stripe.php
 *   Eventos: checkout.session.completed, invoice.paid, invoice.payment_failed,
 *            customer.subscription.updated, customer.subscription.deleted
 * y copiar el "Signing secret" (whsec_…) a STRIPE_WEBHOOK_SECRET.
 *
 * Responde 2xx solo si el evento se verificó y procesó; ante un error Stripe reintenta.
 */
define('SAAS_PORTAL', true);
require_once dirname(__DIR__, 2) . '/config.php';

use POS\Saas\Billing\StripeGateway;

header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !SAAS_ENABLED || BILLING_DRIVER !== 'stripe') {
    http_response_code(404);
    exit;
}

$payload = (string) file_get_contents('php://input', false, null, 0, 512 * 1024);

try {
    $event = StripeGateway::verifyWebhook($payload, (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''));
} catch (\Throwable $e) {
    error_log('[stripe-webhook] firma rechazada: ' . $e->getMessage());
    http_response_code(400);
    echo json_encode(['error' => 'invalid_signature']);
    exit;
}

try {
    (new StripeGateway())->handleEvent($event);
    echo json_encode(['received' => true]);
} catch (\Throwable $e) {
    error_log('[stripe-webhook] ' . $event['type'] . ' ' . $event['id'] . ': ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'processing_failed']);
}
