<?php
define('SAAS_ADMIN_ZONE', true);
require dirname(__DIR__) . '/_bootstrap.php';

use POS\Saas\ControlDb;
use POS\Saas\Metrics;
use POS\Saas\Web;

Web::requireAdmin();

$f = [
    'request_id' => trim((string) ($_GET['request_id'] ?? '')),
    'tenant'     => (int) ($_GET['tenant'] ?? 0),
    'status'     => (string) ($_GET['status'] ?? ''),
    'path'       => trim((string) ($_GET['path'] ?? '')),
    'ip'         => trim((string) ($_GET['ip'] ?? '')),
    'hours'      => max(1, min(24 * 30, (int) ($_GET['hours'] ?? 24))),
];

$where = ['l.created_at >= ?'];
$params = [date('Y-m-d H:i:s', time() - $f['hours'] * 3600)];
if ($f['request_id'] !== '') {
    $where = ['l.request_id = ?'];
    $params = [$f['request_id']];
}
if ($f['tenant'] > 0) { $where[] = 'l.tenant_id = ?'; $params[] = $f['tenant']; }
if (in_array($f['status'], ['2', '3', '4', '5'], true)) { $where[] = 'l.status BETWEEN ? AND ?'; $params[] = (int) $f['status'] * 100; $params[] = (int) $f['status'] * 100 + 99; }
elseif (ctype_digit($f['status']) && strlen($f['status']) === 3) { $where[] = 'l.status = ?'; $params[] = (int) $f['status']; }
if ($f['path'] !== '') { $where[] = 'l.path LIKE ?'; $params[] = '%' . addcslashes($f['path'], '%_\\') . '%'; }
if ($f['ip'] !== '') { $where[] = 'l.ip = ?'; $params[] = $f['ip']; }

$rows = ControlDb::all(
    'SELECT l.*, t.business_name, k.name AS key_name
       FROM api_request_logs l
       LEFT JOIN tenants t ON t.id = l.tenant_id
       LEFT JOIN api_keys k ON k.id = l.api_key_id
      WHERE ' . implode(' AND ', $where) . ' ORDER BY l.id DESC LIMIT 300',
    $params
);
$health = Metrics::apiHealth(min($f['hours'], 24 * 7));
$top = Metrics::topEndpoints(min($f['hours'], 24 * 7));
$tenants = ControlDb::all("SELECT id, business_name FROM tenants WHERE status <> 'deleted' ORDER BY business_name");

layout_head('API Gateway', 'admin', 'api');
?>
<main class="page">
    <div class="wrap">
        <div class="page-head"><div><h1>API Gateway</h1><p>Bitácora de peticiones · retención <?= (int) GATEWAY_LOG_RETENTION_DAYS ?> días · también en <code>storage/logs/gateway-*.log</code></p></div></div>

        <div class="kpis">
            <div class="kpi"><div class="label">Peticiones</div><div class="value"><?= number_format($health['total']) ?></div><div class="sub">ventana de <?= (int) min($f['hours'], 168) ?> h</div></div>
            <div class="kpi"><div class="label">Tasa de error 5xx</div><div class="value <?= $health['e5xx'] ? 'status-5' : '' ?>"><?= Web::e($health['error_rate']) ?>%</div><div class="sub"><?= (int) $health['e5xx'] ?> errores · <?= (int) $health['e4xx'] ?> 4xx</div></div>
            <div class="kpi"><div class="label">Latencia</div><div class="value"><?= $health['p95_ms'] === null ? '—' : (int) $health['p95_ms'] . ' ms' ?></div><div class="sub">p95 · promedio <?= $health['avg_ms'] === null ? '—' : (int) $health['avg_ms'] . ' ms' ?></div></div>
            <div class="kpi"><div class="label">Seguridad</div><div class="value"><?= (int) $health['denied'] ?></div><div class="sub">401/403 · <?= (int) $health['throttled'] ?> limitadas (429)</div></div>
        </div>

        <?php if ($top): ?>
        <section class="card">
            <h2>Endpoints más usados</h2>
            <div class="table-wrap"><table class="t">
                <thead><tr><th>Endpoint</th><th class="num">Peticiones</th><th class="num">Errores</th><th class="num">Prom. ms</th></tr></thead>
                <tbody><?php foreach ($top as $t): ?>
                    <tr><td><code><?= Web::e($t['method']) ?> <?= Web::e($t['path']) ?></code></td><td class="num"><?= (int) $t['n'] ?></td><td class="num"><?= (int) $t['errors'] ?></td><td class="num"><?= (int) $t['avg_ms'] ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
        </section>
        <?php endif; ?>

        <section class="card">
            <h2>Peticiones</h2>
            <form class="filters" method="get">
                <input class="input" name="request_id" value="<?= Web::e($f['request_id']) ?>" placeholder="Request ID">
                <select class="input" name="tenant">
                    <option value="0">Todos los clientes</option>
                    <?php foreach ($tenants as $t): ?><option value="<?= (int) $t['id'] ?>" <?= $f['tenant'] === (int) $t['id'] ? 'selected' : '' ?>><?= Web::e($t['business_name']) ?></option><?php endforeach; ?>
                </select>
                <select class="input" name="status">
                    <?php foreach (['' => 'Cualquier estado', '2' => '2xx', '4' => '4xx', '5' => '5xx', '401' => '401', '403' => '403', '429' => '429'] as $k => $label): ?>
                        <option value="<?= Web::e($k) ?>" <?= $k === $f['status'] ? 'selected' : '' ?>><?= Web::e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <input class="input" name="path" value="<?= Web::e($f['path']) ?>" placeholder="Ruta contiene…">
                <input class="input" name="ip" value="<?= Web::e($f['ip']) ?>" placeholder="IP">
                <select class="input" name="hours">
                    <?php foreach ([1 => '1 h', 24 => '24 h', 168 => '7 días', 720 => '30 días'] as $k => $label): ?><option value="<?= $k ?>" <?= $k === $f['hours'] ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                </select>
                <button class="btn btn-ghost btn-sm">Filtrar</button>
            </form>
            <div class="table-wrap">
                <table class="t">
                    <thead><tr><th>Hora</th><th>Cliente</th><th>Petición</th><th>Estado</th><th class="num">ms</th><th>Auth</th><th>IP</th><th>Request ID</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $l): ?>
                        <tr>
                            <td class="small"><?= Web::e(substr($l['created_at'], 5, 18)) ?></td>
                            <td class="small"><?= $l['tenant_id'] ? '<a href="cliente.php?id=' . (int) $l['tenant_id'] . '">' . Web::e($l['business_name']) . '</a>' : '<span class="muted">—</span>' ?></td>
                            <td><code><?= Web::e($l['method']) ?> <?= Web::e($l['path']) ?></code><?php if ($l['query']): ?><br><span class="muted small mono">?<?= Web::e($l['query']) ?></span><?php endif; ?></td>
                            <td class="status-<?= (int) floor($l['status'] / 100) ?>"><?= (int) $l['status'] ?><?php if ($l['error_code']): ?><br><span class="small"><?= Web::e($l['error_code']) ?></span><?php endif; ?></td>
                            <td class="num"><?= (int) $l['duration_ms'] ?></td>
                            <td class="small"><?= Web::e($l['auth_type'] ?? '—') ?><?php if ($l['key_name']): ?><br><span class="muted"><?= Web::e($l['key_name']) ?></span><?php endif; ?></td>
                            <td class="small mono"><?= Web::e($l['ip']) ?></td>
                            <td class="small mono"><?= Web::e($l['request_id']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?><tr><td colspan="8" class="empty">Sin peticiones con esos filtros.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>
<?php layout_foot(); ?>
