<?php
define('SAAS_ADMIN_ZONE', true);
require dirname(__DIR__) . '/_bootstrap.php';

use POS\Saas\Billing\Billing;
use POS\Saas\ControlDb;
use POS\Saas\Metrics;
use POS\Saas\TenantAccess;
use POS\Saas\Web;

$admin = Web::requireAdmin();

$states = Metrics::tenantsByState();
$total = array_sum($states);
$mrr = Metrics::mrrCents();
$monthStart = date('Y-m-01 00:00:00');
$revenueMonth = Metrics::revenueCents($monthStart, date('Y-m-d H:i:s', strtotime('+1 day')));
$revenuePrev = Metrics::revenueCents(date('Y-m-01 00:00:00', strtotime('first day of last month')), $monthStart);
$conversion = Metrics::trialConversion();
$perDay = Metrics::signupsPerDay(30);
$maxDay = max(1, max($perDay));
$ending = Metrics::trialsEndingSoon(7);
$api = Metrics::apiHealth(24);
$recent = ControlDb::all(
    "SELECT t.*, s.status AS sub_status, s.trial_ends_at, s.current_period_end, p.name AS plan_name, o.email
       FROM tenants t
       LEFT JOIN subscriptions s ON s.id = (SELECT MAX(id) FROM subscriptions WHERE tenant_id = t.id)
       LEFT JOIN plans p ON p.id = s.plan_id
       LEFT JOIN owners o ON o.tenant_id = t.id
      WHERE t.status <> 'deleted' ORDER BY t.id DESC LIMIT 8"
);
$payments = ControlDb::all("SELECT p.*, t.business_name, t.id AS tid, pl.name AS plan_name FROM payments p JOIN tenants t ON t.id = p.tenant_id LEFT JOIN plans pl ON pl.id = p.plan_id ORDER BY p.id DESC LIMIT 6");

layout_head('Resumen', 'admin', 'dashboard');
?>
<main class="page">
    <div class="wrap">
        <div class="page-head">
            <div><h1>Resumen</h1><p>Hola, <?= Web::e($admin['name']) ?> · <?= Web::e(Web::date(date('Y-m-d H:i:s'), true)) ?></p></div>
            <a class="btn btn-ghost" href="clientes.php"><i class="bi bi-people"></i> Ver clientes</a>
        </div>

        <div class="kpis">
            <div class="kpi"><div class="label">MRR</div><div class="value"><?= Billing::money($mrr) ?></div><div class="sub">ARR <?= Billing::money($mrr * 12) ?></div></div>
            <div class="kpi"><div class="label">Cobrado este mes</div><div class="value"><?= Billing::money($revenueMonth) ?></div><div class="sub">Mes anterior <?= Billing::money($revenuePrev) ?></div></div>
            <div class="kpi"><div class="label">Clientes de pago</div><div class="value"><?= (int) (($states['active'] ?? 0) + ($states['grace'] ?? 0)) ?></div><div class="sub"><?= (int) ($states['grace'] ?? 0) ?> con pago pendiente</div></div>
            <div class="kpi"><div class="label">En prueba</div><div class="value"><?= (int) ($states['trial'] ?? 0) ?></div><div class="sub"><?= count($ending) ?> terminan en 7 días</div></div>
            <div class="kpi"><div class="label">Conversión prueba → pago</div><div class="value"><?= $conversion === null ? '—' : Web::e($conversion) . '%' ?></div><div class="sub">de pruebas ya terminadas</div></div>
            <div class="kpi"><div class="label">Bajas (30 días)</div><div class="value"><?= Metrics::churned(30) ?></div><div class="sub"><?= (int) (($states['expired'] ?? 0) + ($states['trial_ended'] ?? 0) + ($states['canceled'] ?? 0)) ?> inactivos en total</div></div>
        </div>

        <div class="cols">
            <div>
                <section class="card">
                    <h2>Altas de los últimos 30 días <span class="muted small">(<?= array_sum($perDay) ?>)</span></h2>
                    <div class="bars" role="img" aria-label="Altas por día">
                        <?php foreach ($perDay as $day => $n): ?>
                            <div data-vertical data-pct="<?= $n === 0 ? 2 : round($n * 100 / $maxDay) ?>" title="<?= Web::e(Web::date($day)) ?>: <?= (int) $n ?>"></div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="card">
                    <h2>Altas recientes</h2>
                    <div class="table-wrap">
                        <table class="t">
                            <thead><tr><th>Restaurante</th><th>Estado</th><th>Plan</th><th>Alta</th></tr></thead>
                            <tbody>
                            <?php foreach ($recent as $t): $acc = TenantAccess::evaluate($t); ?>
                                <tr>
                                    <td><a href="cliente.php?id=<?= (int) $t['id'] ?>"><?= Web::e($t['business_name']) ?></a><br><span class="muted small"><?= Web::e($t['email'] ?? '') ?></span></td>
                                    <td><?= state_badge($acc) ?></td>
                                    <td><?= Web::e($t['plan_name'] ?? '—') ?></td>
                                    <td class="small"><?= Web::e(Web::date($t['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$recent): ?><tr><td colspan="4" class="empty">Aún no hay clientes.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <aside>
                <section class="card">
                    <h2>Pruebas por terminar</h2>
                    <?php if (!$ending): ?><p class="muted small mb-0">Ninguna en los próximos 7 días.</p><?php endif; ?>
                    <?php foreach ($ending as $t): ?>
                        <p class="small"><a href="cliente.php?id=<?= (int) $t['id'] ?>"><?= Web::e($t['business_name']) ?></a><br><span class="muted">termina <?= Web::e(Web::date($t['trial_ends_at'], true)) ?> · <?= Web::e($t['email']) ?></span></p>
                    <?php endforeach; ?>
                </section>

                <section class="card">
                    <h2>API Gateway (24 h)</h2>
                    <dl class="dl">
                        <dt>Peticiones</dt><dd><?= number_format($api['total']) ?></dd>
                        <dt>Errores 5xx</dt><dd class="<?= $api['e5xx'] ? 'status-5' : '' ?>"><?= (int) $api['e5xx'] ?> (<?= Web::e($api['error_rate']) ?>%)</dd>
                        <dt>Rechazadas 401/403</dt><dd><?= (int) $api['denied'] ?></dd>
                        <dt>Limitadas 429</dt><dd><?= (int) $api['throttled'] ?></dd>
                        <dt>Latencia p95</dt><dd><?= $api['p95_ms'] === null ? '—' : (int) $api['p95_ms'] . ' ms' ?></dd>
                    </dl>
                    <a class="btn btn-ghost btn-sm mt" href="api.php">Ver bitácora</a>
                </section>

                <section class="card">
                    <h2>Últimos pagos</h2>
                    <?php if (!$payments): ?><p class="muted small mb-0">Sin pagos todavía.</p><?php endif; ?>
                    <?php foreach ($payments as $p): ?>
                        <p class="small"><a href="cliente.php?id=<?= (int) $p['tid'] ?>"><?= Web::e($p['business_name']) ?></a> · <strong><?= Billing::money((int) $p['amount_cents'], $p['currency']) ?></strong>
                            <span class="badge badge-<?= $p['status'] === 'paid' ? 'active' : 'expired' ?>"><?= Web::e($p['status']) ?></span><br>
                            <span class="muted"><?= Web::e(Web::date($p['paid_at'] ?? $p['created_at'], true)) ?> · <?= Web::e($p['provider']) ?></span></p>
                    <?php endforeach; ?>
                </section>
            </aside>
        </div>
    </div>
</main>
<?php layout_foot(); ?>
