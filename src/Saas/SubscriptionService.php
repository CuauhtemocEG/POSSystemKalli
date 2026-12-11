<?php
namespace POS\Saas;

/**
 * Reglas de suscripción: planes, pagos que extienden el periodo, prueba, cancelación.
 * La fila más reciente de subscriptions es la vigente; se actualiza en sitio.
 */
final class SubscriptionService
{
    public static function plans(bool $activeOnly = true): array
    {
        return ControlDb::all('SELECT * FROM plans' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort_order, id');
    }

    public static function planByCode(string $code): ?array
    {
        return ControlDb::fetch('SELECT * FROM plans WHERE code = ? AND active = 1', [$code]);
    }

    public static function planById(int $id): ?array
    {
        return ControlDb::fetch('SELECT * FROM plans WHERE id = ?', [$id]);
    }

    public static function current(int $tenantId): ?array
    {
        return ControlDb::fetch('SELECT * FROM subscriptions WHERE tenant_id = ? ORDER BY id DESC LIMIT 1', [$tenantId]);
    }

    /** Precio mensual equivalente en centavos (para mostrar y para el MRR). */
    public static function monthlyCents(array $plan): int
    {
        return (int) round($plan['price_cents'] / max(1, (int) $plan['interval_months']));
    }

    /**
     * Registra un pago cobrado y deja la suscripción activa hasta el fin del periodo.
     * Idempotente por (provider, provider_ref): un webhook repetido no extiende dos veces.
     * Sin fechas explícitas, el periodo empieza al terminar el vigente (renovación anticipada)
     * o ahora, y dura interval_months del plan.
     */
    public static function applyPayment(int $tenantId, array $plan, string $provider, ?string $providerRef, int $amountCents, ?string $periodStart = null, ?string $periodEnd = null, ?string $notes = null, array $providerIds = [], string $actorType = 'system', ?int $actorId = null): ?int
    {
        $pdo = ControlDb::pdo();
        $pdo->beginTransaction();
        try {
            if ($providerRef !== null && ControlDb::value('SELECT id FROM payments WHERE provider = ? AND provider_ref = ?', [$provider, $providerRef])) {
                $pdo->rollBack();
                return null; // ya aplicado
            }

            $sub = ControlDb::fetch('SELECT * FROM subscriptions WHERE tenant_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE', [$tenantId]);

            if ($periodStart === null || $periodEnd === null) {
                $start = time();
                if ($sub && in_array($sub['status'], ['active', 'canceled', 'past_due'], true) && $sub['current_period_end'] && strtotime($sub['current_period_end']) > $start) {
                    $start = strtotime($sub['current_period_end']);
                }
                $periodStart = date('Y-m-d H:i:s', $start);
                $periodEnd = self::addMonths($periodStart, (int) $plan['interval_months']);
            }

            if ($sub) {
                ControlDb::exec(
                    'UPDATE subscriptions SET plan_id = ?, status = \'active\', current_period_start = ?, current_period_end = ?,
                            cancel_at_period_end = 0, canceled_at = NULL, provider = ?,
                            provider_customer_id = COALESCE(?, provider_customer_id),
                            provider_subscription_id = COALESCE(?, provider_subscription_id)
                      WHERE id = ?',
                    [$plan['id'], $periodStart, $periodEnd, $provider, $providerIds['customer'] ?? null, $providerIds['subscription'] ?? null, $sub['id']]
                );
                $subId = (int) $sub['id'];
            } else {
                $subId = ControlDb::insert(
                    'INSERT INTO subscriptions (tenant_id, plan_id, status, current_period_start, current_period_end, provider, provider_customer_id, provider_subscription_id)
                     VALUES (?, ?, \'active\', ?, ?, ?, ?, ?)',
                    [$tenantId, $plan['id'], $periodStart, $periodEnd, $provider, $providerIds['customer'] ?? null, $providerIds['subscription'] ?? null]
                );
            }

            $paymentId = ControlDb::insert(
                'INSERT INTO payments (tenant_id, subscription_id, plan_id, amount_cents, currency, status, provider, provider_ref, period_start, period_end, notes, paid_at)
                 VALUES (?, ?, ?, ?, ?, \'paid\', ?, ?, ?, ?, ?, ?)',
                [$tenantId, $subId, $plan['id'], $amountCents, $plan['currency'] ?? 'MXN', $provider, $providerRef, $periodStart, $periodEnd, $notes, ControlDb::now()]
            );
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        TenantRepository::forgetId($tenantId);
        Audit::log($actorType, $actorId, $tenantId, 'subscription.paid', [
            'plan' => $plan['code'], 'amount_cents' => $amountCents, 'provider' => $provider, 'until' => $periodEnd,
        ]);
        return $paymentId;
    }

    /** Actualiza campos permitidos de la suscripción vigente. */
    public static function update(int $tenantId, array $fields): void
    {
        $allowed = ['plan_id', 'status', 'trial_ends_at', 'current_period_start', 'current_period_end', 'cancel_at_period_end',
                    'provider', 'provider_customer_id', 'provider_subscription_id', 'canceled_at'];
        $sets = [];
        $params = [];
        foreach ($fields as $k => $v) {
            if (in_array($k, $allowed, true)) {
                $sets[] = "$k = ?";
                $params[] = $v;
            }
        }
        if (!$sets) {
            return;
        }
        $params[] = $tenantId;
        ControlDb::exec('UPDATE subscriptions SET ' . implode(', ', $sets) . ' WHERE id = (SELECT id FROM (SELECT MAX(id) AS id FROM subscriptions WHERE tenant_id = ?) x)', $params);
        TenantRepository::forgetId($tenantId);
    }

    /** Extiende (o reabre) la prueba gratuita. No aplica si ya hay un periodo pagado vigente. */
    public static function extendTrial(int $tenantId, int $days, string $actorType, ?int $actorId): bool
    {
        $sub = self::current($tenantId);
        if ($sub && $sub['status'] === 'active' && $sub['current_period_end'] && strtotime($sub['current_period_end']) > time()) {
            return false;
        }
        $base = ($sub && $sub['status'] === 'trialing' && $sub['trial_ends_at'] && strtotime($sub['trial_ends_at']) > time())
            ? strtotime($sub['trial_ends_at']) : time();
        $until = date('Y-m-d H:i:s', $base + $days * 86400);
        if ($sub) {
            self::update($tenantId, ['status' => 'trialing', 'trial_ends_at' => $until, 'canceled_at' => null]);
        } else {
            ControlDb::insert('INSERT INTO subscriptions (tenant_id, status, trial_ends_at) VALUES (?, \'trialing\', ?)', [$tenantId, $until]);
            TenantRepository::forgetId($tenantId);
        }
        Audit::log($actorType, $actorId, $tenantId, 'subscription.trial_extended', ['days' => $days, 'until' => $until]);
        return true;
    }

    /** Cancela al final del periodo pagado (el acceso sigue hasta current_period_end). */
    public static function cancelAtPeriodEnd(int $tenantId, string $actorType, ?int $actorId): void
    {
        self::update($tenantId, ['status' => 'canceled', 'cancel_at_period_end' => 1, 'canceled_at' => ControlDb::now()]);
        Audit::log($actorType, $actorId, $tenantId, 'subscription.canceled', []);
    }

    /** Revierte una cancelación programada mientras el periodo siga vigente. */
    public static function resume(int $tenantId, string $actorType, ?int $actorId): bool
    {
        $sub = self::current($tenantId);
        if (!$sub || $sub['status'] !== 'canceled' || !$sub['current_period_end'] || strtotime($sub['current_period_end']) <= time()) {
            return false;
        }
        self::update($tenantId, ['status' => 'active', 'cancel_at_period_end' => 0, 'canceled_at' => null]);
        Audit::log($actorType, $actorId, $tenantId, 'subscription.resumed', []);
        return true;
    }

    /** Suma meses sin desbordar (31-ene + 1 mes = 28/29-feb, no 3-mar). */
    public static function addMonths(string $datetime, int $months): string
    {
        $d = new \DateTimeImmutable($datetime);
        $day = (int) $d->format('d');
        $target = $d->modify('first day of this month')->modify("+{$months} months");
        $day = min($day, (int) $target->format('t'));
        return $target->setDate((int) $target->format('Y'), (int) $target->format('m'), $day)->format('Y-m-d H:i:s');
    }

    public static function payments(int $tenantId, int $limit = 50): array
    {
        return ControlDb::all('SELECT p.*, pl.name AS plan_name FROM payments p LEFT JOIN plans pl ON pl.id = p.plan_id WHERE p.tenant_id = ? ORDER BY p.id DESC LIMIT ' . max(1, min(500, $limit)), [$tenantId]);
    }
}
