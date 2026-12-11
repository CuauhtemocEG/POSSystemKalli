<?php
namespace POS\Saas\Billing;

/** Proveedor de cobro. Implementaciones: StripeGateway (producción) y SandboxGateway (desarrollo). */
interface PaymentGateway
{
    public function name(): string;

    /** URL a la que se envía al dueño para pagar el plan. */
    public function checkoutUrl(array $tenant, array $owner, array $plan, string $successUrl, string $cancelUrl): string;

    /** URL para administrar método de pago / cancelar en el proveedor (null si no aplica). */
    public function portalUrl(array $tenant, string $returnUrl): ?string;

    /** ¿La cancelación la hace el proveedor (portal) o la app? */
    public function managesCancellation(): bool;

    public static function make(): PaymentGateway;
}
