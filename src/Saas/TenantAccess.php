<?php
namespace POS\Saas;

/**
 * Decide si un restaurante puede usar el sistema según su estado y suscripción.
 *
 * Estados resultantes (state):
 *   trial        prueba gratuita vigente
 *   active       pagado y vigente (también "cancelado al final del periodo" mientras dure)
 *   grace        pago vencido o fallido, dentro de SAAS_GRACE_DAYS
 *   trial_ended  terminó la prueba sin pago
 *   expired      venció el periodo pagado y la gracia
 *   canceled     cancelado y fuera del periodo pagado
 *   suspended    suspendido por un administrador
 *   provisioning su BD aún se está creando
 */
final class TenantAccess
{
    public static function evaluate(?array $t, ?int $now = null): array
    {
        $now = $now ?? time();
        if (!$t) {
            return self::result(false, 'not_found');
        }
        if ($t['status'] === 'suspended') {
            return self::result(false, 'suspended');
        }
        if ($t['status'] === 'provisioning') {
            return self::result(false, 'provisioning');
        }
        if ($t['status'] !== 'active') {
            return self::result(false, 'not_found');
        }

        $status = $t['sub_status'] ?? null;
        $periodEnd = self::ts($t['current_period_end'] ?? null);
        $graceEnd = $periodEnd !== null ? $periodEnd + SAAS_GRACE_DAYS * 86400 : null;

        switch ($status) {
            case 'trialing':
                $trialEnd = self::ts($t['trial_ends_at'] ?? null);
                return ($trialEnd !== null && $trialEnd > $now)
                    ? self::result(true, 'trial', $trialEnd, $now)
                    : self::result(false, 'trial_ended', $trialEnd, $now);

            case 'active':
                if ($periodEnd === null || $periodEnd > $now) {
                    return self::result(true, 'active', $periodEnd, $now);
                }
                return $graceEnd > $now
                    ? self::result(true, 'grace', $graceEnd, $now)
                    : self::result(false, 'expired', $periodEnd, $now);

            case 'past_due':
                return ($graceEnd !== null && $graceEnd > $now)
                    ? self::result(true, 'grace', $graceEnd, $now)
                    : self::result(false, 'expired', $periodEnd, $now);

            case 'canceled':
                return ($periodEnd !== null && $periodEnd > $now)
                    ? self::result(true, 'active', $periodEnd, $now)
                    : self::result(false, 'canceled', $periodEnd, $now);

            default: // expired o sin suscripción
                return self::result(false, 'expired', $periodEnd, $now);
        }
    }

    /** Texto para mostrar al usuario. */
    public static function label(string $state): string
    {
        return [
            'trial'        => 'En prueba',
            'active'       => 'Activa',
            'grace'        => 'Pago pendiente',
            'trial_ended'  => 'Prueba terminada',
            'expired'      => 'Vencida',
            'canceled'     => 'Cancelada',
            'suspended'    => 'Suspendida',
            'provisioning' => 'Creando…',
            'not_found'    => 'No encontrada',
        ][$state] ?? $state;
    }

    private static function result(bool $allowed, string $state, ?int $until = null, ?int $now = null): array
    {
        $daysLeft = ($until !== null && $now !== null) ? (int) ceil(($until - $now) / 86400) : null;
        return [
            'allowed'   => $allowed,
            'state'     => $state,
            'label'     => self::label($state),
            'until'     => $until !== null ? date('Y-m-d H:i:s', $until) : null,
            'days_left' => $daysLeft,
        ];
    }

    private static function ts($value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $t = strtotime((string) $value);
        return $t === false ? null : $t;
    }
}
