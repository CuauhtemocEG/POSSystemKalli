<?php
namespace POS\Saas\Billing;

/**
 * Cobro simulado para desarrollo y demos: /saas/checkout_sandbox.php confirma el pago
 * sin tarjeta. Billing::gateway() lo bloquea con APP_ENV=production.
 */
final class SandboxGateway implements PaymentGateway
{
    public static function make(): PaymentGateway
    {
        return new self();
    }

    public function name(): string
    {
        return 'sandbox';
    }

    public function checkoutUrl(array $tenant, array $owner, array $plan, string $successUrl, string $cancelUrl): string
    {
        return SAAS_PORTAL_URL . '/checkout_sandbox.php?plan=' . rawurlencode((string) $plan['code']);
    }

    public function portalUrl(array $tenant, string $returnUrl): ?string
    {
        return null;
    }

    public function managesCancellation(): bool
    {
        return false;
    }
}
