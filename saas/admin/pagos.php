<?php
define('SAAS_ADMIN_ZONE', true);
require dirname(__DIR__) . '/_bootstrap.php';

use POS\Saas\Billing\Billing;
use POS\Saas\ControlDb;
use POS\Saas\Web;

Web::requireAdmin();

$status = (string) ($_GET['estado'] ?? '');
$from = (string) ($_GET['desde'] ?? date('Y-m-01'));
$to = (string) ($_GET['hasta'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $from = date('Y-m-01'); }
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) { $to = date('Y-m-d'); }

$where = ['p.created_at >= ?', 'p.created_at < ? + INTERVAL 1 DAY'];
$params = [$from . ' 00:00:00', $to];
if (in_array($status, ['paid', 'failed', 'pending', 'refunded'], true)) {
    $where[] = 'p.status = ?';
    $params[] = $status;
}
$rows = ControlDb::all(
    'SELECT p.*, t.business_name, t.slug, pl.name AS plan_name
       FROM payments p JOIN tenants t ON t.id = p.tenant_id LEFT JOIN plans pl ON pl.id = p.plan_id
      WHERE ' . implode(' AND ', $where) . ' ORDER BY p.id DESC LIMIT 1000',
    $params
);
$paidTotal = 0;
$byPlan = [];
foreach ($rows as $r) {
    if ($r['status'] === 'paid') {
        $paidTotal += (int) $r['amount_cents'];
        $byPlan[$r['plan_name'] ?? '—'] = ($byPlan[$r['plan_name'] ?? '—'] ?? 0) + (int) $r['amount_cents'];
    }
}

layout_head('Pagos', 'admin', 'pagos');
?>
<main class="page">
    <div class="wrap">
        <div class="page-head"><div><h1>Pagos</h1><p><?= count($rows) ?> movimiento(s) · cobrado <strong><?= Billing::money($paidTotal) ?></strong></p></div></div>
        <form class="filters" method="get">
            <input class="input" type="date" name="desde" value="<?= Web::e($from) ?>" aria-label="Desde">
            <input class="input" type="date" name="hasta" value="<?= Web::e($to) ?>" aria-label="Hasta">
            <select class="input" name="estado">
                <?php foreach (['' => 'Todos', 'paid' => 'Pagados', 'failed' => 'Rechazados', 'pending' => 'Pendientes', 'refunded' => 'Reembolsados'] as $k => $label): ?>
                    <option value="<?= Web::e($k) ?>" <?= $k === $status ? 'selected' : '' ?>><?= Web::e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-ghost btn-sm">Filtrar</button>
        </form>
        <?php if ($byPlan): ?>
            <div class="kpis">
                <?php foreach ($byPlan as $name => $cents): ?><div class="kpi"><div class="label"><?= Web::e($name) ?></div><div class="value"><?= Billing::money($cents) ?></div></div><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="table-wrap">
            <table class="t">
                <thead><tr><th>Fecha</th><th>Restaurante</th><th>Plan</th><th class="num">Monto</th><th>Estado</th><th>Proveedor</th><th>Referencia</th><th>Notas</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $p): ?>
                    <tr>
                        <td class="small"><?= Web::e(Web::date($p['paid_at'] ?? $p['created_at'], true)) ?></td>
                        <td><a href="cliente.php?id=<?= (int) $p['tenant_id'] ?>"><?= Web::e($p['business_name']) ?></a></td>
                        <td><?= Web::e($p['plan_name'] ?? '—') ?></td>
                        <td class="num"><?= Billing::money((int) $p['amount_cents'], $p['currency']) ?></td>
                        <td><span class="badge badge-<?= $p['status'] === 'paid' ? 'active' : 'expired' ?>"><?= Web::e($p['status']) ?></span></td>
                        <td><?= Web::e($p['provider']) ?></td>
                        <td><code class="small"><?= Web::e($p['provider_ref'] ?? '') ?></code></td>
                        <td class="small"><?= Web::e($p['notes'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="8" class="empty">Sin pagos en el periodo.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
<?php layout_foot(); ?>
