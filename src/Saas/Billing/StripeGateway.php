<?php
namespace POS\Saas\Billing;

use POS\Saas\Audit;
use POS\Saas\ControlDb;
use POS\Saas\SubscriptionService;
use POS\Saas\TenantRepository;

/**
 * Cobro recurrente con Stripe Checkout (modo subscription) y Customer Portal.
 * Sin SDK: llamadas HTTP directas a la API de Stripe.
 *
 * Los precios salen de la tabla plans (price_data en línea): no hace falta crear
 * productos ni precios en el panel de Stripe. Mensual = month×1, trimestral = month×3, anual = year×1.
 *
 * Webhooks que se procesan (configurar en Stripe → Developers → Webhooks,
 * URL: SAAS_PORTAL_URL/webhooks/stripe.php):
 *   checkout.session.completed, invoice.paid, invoice.payment_failed,
 *   customer.subscription.updated, customer.subscription.deleted
 */
final class StripeGateway implements PaymentGateway
{
    private const API = 'https://api.stripe.com/v1/';
    private const SIGNATURE_TOLERANCE = 300;

    public static function make(): PaymentGateway
    {
        if (STRIPE_SECRET_KEY === '') {
            throw new \RuntimeException('Falta STRIPE_SECRET_KEY en .env');
        }
        return new self();
    }

    public function name(): string
    {
        return 'stripe';
    }

    public function managesCancellation(): bool
    {
        return true;
    }

    public function checkoutUrl(array $tenant, array $owner, array $plan, string $successUrl, string $cancelUrl): string
    {
        $months = (int) $plan['interval_months'];
        $recurring = $months % 12 === 0 ? ['interval' => 'year', 'interval_count' => $months / 12] : ['interval' => 'month', 'interval_count' => $months];
        $meta = ['tenant_id' => (string) $tenant['id'], 'tenant_slug' => (string) $tenant['slug'], 'plan_code' => (string) $plan['code']];

        $params = [
            'mode'                 => 'subscription',
            'client_reference_id'  => (string) $tenant['id'],
            'success_url'          => $successUrl . (strpos($successUrl, '?') === false ? '?' : '&') . 'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url'           => $cancelUrl,
            'locale'               => 'es',
            'allow_promotion_codes' => 'true',
            'metadata'             => $meta,
            'subscription_data'    => ['metadata' => $meta],
            'line_items'           => [[
                'quantity'   => 1,
                'price_data' => [
                    'currency'     => strtolower((string) $plan['currency']),
                    'unit_amount'  => (int) $plan['price_cents'],
                    'recurring'    => $recurring,
                    'product_data' => ['name' => SAAS_PRODUCT_NAME . ' — Plan ' . $plan['name']],
                ],
            ]],
        ];

        if (!empty($tenant['provider_customer_id'])) {
            $params['customer'] = $tenant['provider_customer_id'];
        } else {
            $params['customer_email'] = $owner['email'];
        }

        // Respetar los días de prueba que le quedan (Stripe exige al menos 48 h a futuro)
        if (($tenant['sub_status'] ?? null) === 'trialing' && !empty($tenant['trial_ends_at'])) {
            $trialEnd = strtotime((string) $tenant['trial_ends_at']);
            if ($trialEnd > time() + 49 * 3600) {
                $params['subscription_data']['trial_end'] = $trialEnd;
            }
        }

        $session = $this->request('POST', 'checkout/sessions', $params);
        return (string) $session['url'];
    }

    public function portalUrl(array $tenant, string $returnUrl): ?string
    {
        if (empty($tenant['provider_customer_id'])) {
            return null;
        }
        $session = $this->request('POST', 'billing_portal/sessions', ['customer' => $tenant['provider_customer_id'], 'return_url' => $returnUrl]);
        return (string) $session['url'];
    }

    // ── Webhooks ────────────────────────────────────────────

    /** Verifica la firma Stripe-Signature (HMAC-SHA256 de "t.payload") y devuelve el evento. */
    public static function verifyWebhook(string $payload, string $signatureHeader): array
    {
        if (STRIPE_WEBHOOK_SECRET === '') {
            throw new \RuntimeException('Falta STRIPE_WEBHOOK_SECRET');
        }
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $signatureHeader) as $part) {
            [$k, $v] = array_map('trim', explode('=', $part, 2) + [1 => '']);
            if ($k === 't') {
                $timestamp = (int) $v;
            } elseif ($k === 'v1') {
                $signatures[] = $v;
            }
        }
        if (!$timestamp || !$signatures || abs(time() - $timestamp) > self::SIGNATURE_TOLERANCE) {
            throw new \UnexpectedValueException('Firma de webhook inválida o caducada');
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, STRIPE_WEBHOOK_SECRET);
        foreach ($signatures as $sig) {
            if (hash_equals($expected, $sig)) {
                $event = json_decode($payload, true);
                if (!is_array($event) || empty($event['id']) || empty($event['type'])) {
                    throw new \UnexpectedValueException('Evento inválido');
                }
                return $event;
            }
        }
        throw new \UnexpectedValueException('Firma de webhook inválida');
    }

    /** Procesa un evento ya verificado. Idempotente por event.id (tabla billing_events). */
    public function handleEvent(array $event): void
    {
        $inserted = ControlDb::exec(
            'INSERT IGNORE INTO billing_events (provider, event_id, type, payload) VALUES (\'stripe\', ?, ?, ?)',
            [$event['id'], $event['type'], json_encode($event)]
        );
        if ($inserted === 0) {
            $done = ControlDb::value('SELECT processed_at FROM billing_events WHERE provider = \'stripe\' AND event_id = ?', [$event['id']]);
            if ($done !== null) {
                return; // ya procesado
            }
        }

        $obj = $event['data']['object'] ?? [];
        $tenantId = null;
        try {
            switch ($event['type']) {
                case 'checkout.session.completed':
                    $tenantId = (int) ($obj['metadata']['tenant_id'] ?? $obj['client_reference_id'] ?? 0) ?: null;
                    if ($tenantId && !empty($obj['subscription'])) {
                        $this->syncSubscription($tenantId, $this->request('GET', 'subscriptions/' . rawurlencode((string) $obj['subscription'])), (string) ($obj['customer'] ?? ''));
                    }
                    break;

                case 'invoice.paid':
                    $subId = $this->invoiceSubscriptionId($obj);
                    $tenantId = $this->tenantFor($this->invoiceMetadata($obj), $subId, $obj['customer'] ?? null);
                    if ($tenantId && (int) ($obj['amount_paid'] ?? 0) >= 0 && $subId) {
                        $line = $obj['lines']['data'][0] ?? [];
                        $planCode = $this->invoiceMetadata($obj)['plan_code'] ?? null;
                        $plan = $planCode ? SubscriptionService::planByCode((string) $planCode) : null;
                        $plan = $plan ?? $this->currentPlan($tenantId);
                        if ($plan && (int) ($obj['amount_paid'] ?? 0) > 0) {
                            SubscriptionService::applyPayment(
                                $tenantId, $plan, 'stripe', (string) $obj['id'], (int) $obj['amount_paid'],
                                isset($line['period']['start']) ? date('Y-m-d H:i:s', (int) $line['period']['start']) : null,
                                isset($line['period']['end']) ? date('Y-m-d H:i:s', (int) $line['period']['end']) : null,
                                'Factura ' . ($obj['number'] ?? $obj['id']),
                                ['customer' => $obj['customer'] ?? null, 'subscription' => $subId],
                                'webhook'
                            );
                        }
                    }
                    break;

                case 'invoice.payment_failed':
                    $subId = $this->invoiceSubscriptionId($obj);
                    $tenantId = $this->tenantFor($this->invoiceMetadata($obj), $subId, $obj['customer'] ?? null);
                    if ($tenantId) {
                        SubscriptionService::update($tenantId, ['status' => 'past_due']);
                        ControlDb::exec(
                            'INSERT IGNORE INTO payments (tenant_id, amount_cents, currency, status, provider, provider_ref, notes) VALUES (?, ?, ?, \'failed\', \'stripe\', ?, ?)',
                            [$tenantId, (int) ($obj['amount_due'] ?? 0), strtoupper((string) ($obj['currency'] ?? 'mxn')), 'failed_' . $obj['id'] . '_' . ($obj['attempt_count'] ?? 0), 'Pago rechazado']
                        );
                        Audit::log('webhook', null, $tenantId, 'subscription.payment_failed', ['invoice' => $obj['id']]);
                    }
                    break;

                case 'customer.subscription.updated':
                case 'customer.subscription.deleted':
                    $tenantId = $this->tenantFor($obj['metadata'] ?? [], $obj['id'] ?? null, $obj['customer'] ?? null);
                    if ($tenantId) {
                        $this->syncSubscription($tenantId, $obj, (string) ($obj['customer'] ?? ''));
                    }
                    break;
            }
            ControlDb::exec('UPDATE billing_events SET processed_at = ?, tenant_id = ?, error = NULL WHERE provider = \'stripe\' AND event_id = ?', [ControlDb::now(), $tenantId, $event['id']]);
        } catch (\Throwable $e) {
            ControlDb::exec('UPDATE billing_events SET error = ?, tenant_id = ? WHERE provider = \'stripe\' AND event_id = ?', [mb_substr($e->getMessage(), 0, 250), $tenantId, $event['id']]);
            throw $e;
        }
    }

    /** Copia el estado de la suscripción de Stripe a la suscripción vigente local. */
    private function syncSubscription(int $tenantId, array $s, string $customerId): void
    {
        $item = $s['items']['data'][0] ?? [];
        // En versiones recientes de la API el periodo vive en el item
        $periodStart = $s['current_period_start'] ?? $item['current_period_start'] ?? null;
        $periodEnd = $s['current_period_end'] ?? $item['current_period_end'] ?? null;

        $map = [
            'trialing' => 'trialing', 'active' => 'active', 'past_due' => 'past_due', 'unpaid' => 'past_due',
            'canceled' => 'canceled', 'incomplete_expired' => 'expired', 'paused' => 'past_due',
        ];
        $fields = [
            'provider'                 => 'stripe',
            'provider_subscription_id' => $s['id'] ?? null,
            'cancel_at_period_end'     => !empty($s['cancel_at_period_end']) ? 1 : 0,
        ];
        if ($customerId !== '') {
            $fields['provider_customer_id'] = $customerId;
        }
        if (isset($map[$s['status'] ?? ''])) {
            $fields['status'] = $map[$s['status']];
            // Cancelación programada: mantenemos acceso hasta el fin del periodo
            if ($s['status'] === 'active' && !empty($s['cancel_at_period_end'])) {
                $fields['status'] = 'canceled';
                $fields['canceled_at'] = ControlDb::now();
            }
        }
        if (!empty($s['trial_end'])) {
            $fields['trial_ends_at'] = date('Y-m-d H:i:s', (int) $s['trial_end']);
        }
        if ($periodStart && ($s['status'] ?? '') !== 'trialing') {
            $fields['current_period_start'] = date('Y-m-d H:i:s', (int) $periodStart);
            $fields['current_period_end'] = date('Y-m-d H:i:s', (int) $periodEnd);
        }
        $planCode = $s['metadata']['plan_code'] ?? null;
        if ($planCode && ($plan = SubscriptionService::planByCode((string) $planCode))) {
            $fields['plan_id'] = $plan['id'];
        }
        SubscriptionService::update($tenantId, $fields);
        TenantRepository::forgetId($tenantId);
        Audit::log('webhook', null, $tenantId, 'subscription.synced', ['stripe_status' => $s['status'] ?? null, 'status' => $fields['status'] ?? null]);
    }

    private function invoiceSubscriptionId(array $inv): ?string
    {
        $id = $inv['subscription'] ?? $inv['parent']['subscription_details']['subscription'] ?? null;
        return is_string($id) && $id !== '' ? $id : null;
    }

    private function invoiceMetadata(array $inv): array
    {
        return $inv['subscription_details']['metadata'] ?? $inv['parent']['subscription_details']['metadata'] ?? [];
    }

    private function tenantFor(array $metadata, ?string $subscriptionId, ?string $customerId): ?int
    {
        if (!empty($metadata['tenant_id'])) {
            return (int) $metadata['tenant_id'];
        }
        if ($subscriptionId) {
            $id = ControlDb::value('SELECT tenant_id FROM subscriptions WHERE provider_subscription_id = ? ORDER BY id DESC LIMIT 1', [$subscriptionId]);
            if ($id) {
                return (int) $id;
            }
        }
        if ($customerId) {
            $id = ControlDb::value('SELECT tenant_id FROM subscriptions WHERE provider_customer_id = ? ORDER BY id DESC LIMIT 1', [$customerId]);
            if ($id) {
                return (int) $id;
            }
        }
        return null;
    }

    private function currentPlan(int $tenantId): ?array
    {
        $sub = SubscriptionService::current($tenantId);
        return ($sub && $sub['plan_id']) ? SubscriptionService::planById((int) $sub['plan_id']) : null;
    }

    // ── HTTP ────────────────────────────────────────────────
    private function request(string $method, string $path, array $params = []): array
    {
        $ch = curl_init();
        $url = self::API . $path;
        $headers = ['Authorization: Bearer ' . STRIPE_SECRET_KEY];
        if (STRIPE_API_VERSION !== '') {
            $headers[] = 'Stripe-Version: ' . STRIPE_API_VERSION;
        }
        if ($method === 'GET') {
            $url .= $params ? '?' . http_build_query($params) : '';
        } else {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $headers[] = 'Idempotency-Key: ' . bin2hex(random_bytes(16));
        }
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new \RuntimeException('No se pudo conectar con Stripe: ' . $err);
        }
        $data = json_decode((string) $body, true);
        if ($status >= 400 || !is_array($data)) {
            $msg = $data['error']['message'] ?? ('HTTP ' . $status);
            throw new \RuntimeException('Stripe: ' . $msg);
        }
        return $data;
    }
}
