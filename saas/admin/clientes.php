<?php
define('SAAS_ADMIN_ZONE', true);
require dirname(__DIR__) . '/_bootstrap.php';

use POS\Saas\Billing\Billing;
use POS\Saas\ControlDb;
use POS\Saas\TenantAccess;
use POS\Saas\Web;

Web::requireAdmin();

$q = trim((string) ($_GET['q'] ?? ''));
$state = (string) ($_GET['estado'] ?? '');
$where = ["t.status <> 'deleted'"];
$params = [];
if ($q !== '') {
    $where[] = '(t.business_name LIKE ? OR t.slug LIKE ? OR o.email LIKE ? OR o.name LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like, $like, $like);
}

$rows = ControlDb::all(
    "SELECT t.*, s.status AS sub_status, s.trial_ends_at, s.current_period_end, s.provider, p.name AS plan_name,
            o.name AS owner_name, o.email, o.phone, o.last_login_at,
            (SELECT COALESCE(SUM(amount_cents), 0) FROM payments WHERE tenant_id = t.id AND status = 'paid') AS revenue
       FROM tenants t
       LEFT JOIN subscriptions s ON s.id = (SELECT MAX(id) FROM subscriptions WHERE tenant_id = t.id)
       LEFT JOIN plans p ON p.id = s.plan_id
       LEFT JOIN owners o ON o.tenant_id = t.id
      WHERE " . implode(' AND ', $where) . '
      ORDER BY t.id DESC LIMIT 500',
    $params
);

// El estado de acceso se calcula igual que en cada petición (TenantAccess)
$list = [];
foreach ($rows as $r) {
    $r['access'] = TenantAccess::evaluate($r);
    if ($state === '' || $r['access']['state'] === $state) {
        $list[] = $r;
    }
}

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="clientes-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['id', 'restaurante', 'codigo', 'dueno', 'correo', 'telefono', 'estado', 'plan', 'vence', 'ingresos_mxn', 'alta']);
    foreach ($list as $r) {
        fputcsv($out, [$r['id'], $r['business_name'], $r['slug'], $r['owner_name'], $r['email'], $r['phone'], $r['access']['label'], $r['plan_name'], $r['access']['until'], number_format($r['revenue'] / 100, 2, '.', ''), $r['created_at']]);
    }
    exit;
}

$stateOptions = ['' => 'Todos', 'trial' => 'En prueba', 'active' => 'Activos', 'grace' => 'Pago pendiente', 'trial_ended' => 'Prueba terminada', 'expired' => 'Vencidos', 'canceled' => 'Cancelados', 'suspended' => 'Suspendidos', 'provisioning' => 'Creando'];
layout_head('Clientes', 'admin', 'clientes');
?>
<main class="page">
    <div class="wrap">
        <div class="page-head">
            <div><h1>Clientes</h1><p><?= count($list) ?> restaurante(s)</p></div>
            <a class="btn btn-ghost btn-sm" href="?<?= Web::e(http_build_query(['q' => $q, 'estado' => $state, 'export' => 'csv'])) ?>"><i class="bi bi-download"></i> Exportar CSV</a>
        </div>
        <form class="filters" method="get">
            <input class="input" name="q" value="<?= Web::e($q) ?>" placeholder="Buscar restaurante, código o correo">
            <select class="input" name="estado">
                <?php foreach ($stateOptions as $k => $label): ?><option value="<?= Web::e($k) ?>" <?= $k === $state ? 'selected' : '' ?>><?= Web::e($label) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-ghost btn-sm">Filtrar</button>
        </form>
        <div class="table-wrap">
            <table class="t">
                <thead><tr><th>Restaurante</th><th>Dueño</th><th>Estado</th><th>Plan</th><th>Vence</th><th class="num">Ingresos</th><th>Alta</th></tr></thead>
                <tbody>
                <?php foreach ($list as $r): ?>
                    <tr>
                        <td><a href="cliente.php?id=<?= (int) $r['id'] ?>"><?= Web::e($r['business_name']) ?></a><br><code class="muted small"><?= Web::e($r['slug']) ?></code></td>
                        <td><?= Web::e($r['owner_name']) ?><br><span class="muted small"><?= Web::e($r['email']) ?><?= $r['phone'] ? ' · ' . Web::e($r['phone']) : '' ?></span></td>
                        <td><?= state_badge($r['access']) ?></td>
                        <td><?= Web::e($r['plan_name'] ?? '—') ?><?php if ($r['provider']): ?><br><span class="muted small"><?= Web::e($r['provider']) ?></span><?php endif; ?></td>
                        <td class="small"><?= Web::e(Web::date($r['access']['until'])) ?><?php if ($r['access']['days_left'] !== null && $r['access']['allowed']): ?><br><span class="muted"><?= (int) $r['access']['days_left'] ?> días</span><?php endif; ?></td>
                        <td class="num"><?= Billing::money((int) $r['revenue']) ?></td>
                        <td class="small"><?= Web::e(Web::date($r['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$list): ?><tr><td colspan="7" class="empty">Sin resultados.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
<?php layout_foot(); ?>
