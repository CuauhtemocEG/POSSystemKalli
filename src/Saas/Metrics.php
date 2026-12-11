<?php
namespace POS\Saas;

/** Indicadores del negocio SaaS para el panel de administración. */
final class Metrics
{
    /** Restaurantes agrupados por estado de acceso (trial, active, grace, expired…). */
    public static function tenantsByState(): array
    {
        $counts = [];
        foreach (self::allTenants() as $t) {
            $state = TenantAccess::evaluate($t)['state'];
            $counts[$state] = ($counts[$state] ?? 0) + 1;
        }
        return $counts;
    }

    /**
     * MRR: ingreso mensual recurrente = suma del precio mensual equivalente de cada
     * suscripción pagada vigente que se va a renovar (no cuenta pruebas ni cancelaciones).
     */
    public static function mrrCents(): int
    {
        $rows = ControlDb::all(
            "SELECT p.price_cents, p.interval_months
               FROM subscriptions s
               JOIN plans p ON p.id = s.plan_id
               JOIN tenants t ON t.id = s.tenant_id AND t.status = 'active'
              WHERE s.id IN (SELECT MAX(id) FROM subscriptions GROUP BY tenant_id)
                AND s.status IN ('active', 'past_due')
                AND (s.current_period_end IS NULL OR s.current_period_end > NOW() - INTERVAL ? DAY)",
            [SAAS_GRACE_DAYS]
        );
        $total = 0;
        foreach ($rows as $r) {
            $total += (int) round($r['price_cents'] / max(1, (int) $r['interval_months']));
        }
        return $total;
    }

    public static function revenueCents(string $from, string $to): int
    {
        return (int) ControlDb::value("SELECT COALESCE(SUM(amount_cents), 0) FROM payments WHERE status = 'paid' AND paid_at >= ? AND paid_at < ?", [$from, $to]);
    }

    public static function signups(int $days): int
    {
        return (int) ControlDb::value('SELECT COUNT(*) FROM tenants WHERE status <> \'deleted\' AND created_at >= NOW() - INTERVAL ? DAY', [$days]);
    }

    /** Conversión: de los restaurantes cuya prueba ya terminó, cuántos pagaron alguna vez. */
    public static function trialConversion(): ?float
    {
        $row = ControlDb::fetch(
            "SELECT COUNT(*) AS finished,
                    SUM(EXISTS(SELECT 1 FROM payments p WHERE p.tenant_id = t.id AND p.status = 'paid')) AS paid
               FROM tenants t
              WHERE t.status <> 'deleted' AND t.created_at <= NOW() - INTERVAL ? DAY",
            [SAAS_TRIAL_DAYS]
        );
        return ($row && (int) $row['finished'] > 0) ? round((int) $row['paid'] * 100 / (int) $row['finished'], 1) : null;
    }

    /** Cancelaciones en los últimos N días. */
    public static function churned(int $days): int
    {
        return (int) ControlDb::value("SELECT COUNT(*) FROM subscriptions WHERE canceled_at >= NOW() - INTERVAL ? DAY", [$days]);
    }

    /** Altas por día (últimos N días) para la gráfica. */
    public static function signupsPerDay(int $days): array
    {
        $rows = ControlDb::all('SELECT DATE(created_at) AS d, COUNT(*) AS n FROM tenants WHERE created_at >= CURDATE() - INTERVAL ? DAY GROUP BY DATE(created_at)', [$days - 1]);
        $map = array_column($rows, 'n', 'd');
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $out[$d] = (int) ($map[$d] ?? 0);
        }
        return $out;
    }

    public static function trialsEndingSoon(int $days): array
    {
        return ControlDb::all(
            "SELECT t.id, t.slug, t.business_name, s.trial_ends_at, o.email
               FROM tenants t
               JOIN subscriptions s ON s.id = (SELECT MAX(id) FROM subscriptions WHERE tenant_id = t.id)
               LEFT JOIN owners o ON o.tenant_id = t.id
              WHERE t.status = 'active' AND s.status = 'trialing'
                AND s.trial_ends_at BETWEEN NOW() AND NOW() + INTERVAL ? DAY
              ORDER BY s.trial_ends_at",
            [$days]
        );
    }

    /** Salud de la API en la ventana indicada: volumen, errores y latencias. */
    public static function apiHealth(int $hours = 24): array
    {
        $since = date('Y-m-d H:i:s', time() - $hours * 3600);
        $row = ControlDb::fetch(
            'SELECT COUNT(*) AS total,
                    SUM(status >= 500) AS e5xx,
                    SUM(status >= 400 AND status < 500) AS e4xx,
                    SUM(status = 429) AS throttled,
                    SUM(status IN (401, 403)) AS denied,
                    AVG(duration_ms) AS avg_ms
               FROM api_request_logs WHERE created_at >= ?',
            [$since]
        ) ?? [];
        $total = (int) ($row['total'] ?? 0);
        $p95 = null;
        if ($total > 0) {
            $offset = (int) floor($total * 0.95);
            $offset = min($offset, $total - 1);
            $p95 = (int) ControlDb::value('SELECT duration_ms FROM api_request_logs WHERE created_at >= ? ORDER BY duration_ms LIMIT 1 OFFSET ' . $offset, [$since]);
        }
        return [
            'total'      => $total,
            'e5xx'       => (int) ($row['e5xx'] ?? 0),
            'e4xx'       => (int) ($row['e4xx'] ?? 0),
            'throttled'  => (int) ($row['throttled'] ?? 0),
            'denied'     => (int) ($row['denied'] ?? 0),
            'avg_ms'     => $total ? (int) round((float) $row['avg_ms']) : null,
            'p95_ms'     => $p95,
            'error_rate' => $total ? round(((int) $row['e5xx']) * 100 / $total, 2) : 0.0,
        ];
    }

    public static function topEndpoints(int $hours = 24, int $limit = 8): array
    {
        return ControlDb::all(
            'SELECT method, path, COUNT(*) AS n, ROUND(AVG(duration_ms)) AS avg_ms, SUM(status >= 400) AS errors
               FROM api_request_logs WHERE created_at >= ?
              GROUP BY method, path ORDER BY n DESC LIMIT ' . max(1, min(50, $limit)),
            [date('Y-m-d H:i:s', time() - $hours * 3600)]
        );
    }

    private static function allTenants(): array
    {
        return ControlDb::all(
            "SELECT t.*, s.status AS sub_status, s.trial_ends_at, s.current_period_end
               FROM tenants t
               LEFT JOIN subscriptions s ON s.id = (SELECT MAX(id) FROM subscriptions WHERE tenant_id = t.id)
              WHERE t.status <> 'deleted'"
        );
    }
}
