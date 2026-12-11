<?php
namespace POS\Saas\Billing;

/** Devuelve el proveedor de cobro configurado en BILLING_DRIVER. */
final class Billing
{
    public static function gateway(): PaymentGateway
    {
        if (BILLING_DRIVER === 'stripe') {
            return StripeGateway::make();
        }
        if (APP_ENV === 'production') {
            throw new \RuntimeException('BILLING_DRIVER=sandbox no está permitido en producción. Configure Stripe.');
        }
        return SandboxGateway::make();
    }

    public static function money(int $cents, string $currency = 'MXN'): string
    {
        $amount = number_format($cents / 100, ($cents % 100) === 0 ? 0 : 2, '.', ',');
        return '$' . $amount . ($currency !== 'MXN' ? ' ' . $currency : '');
    }
}
