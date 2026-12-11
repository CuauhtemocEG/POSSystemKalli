<?php
define('SAAS_ADMIN_ZONE', true);
require dirname(__DIR__) . '/_bootstrap.php';

use POS\Gateway\ApiKeyService;
use POS\Saas\Audit;
use POS\Saas\Billing\Billing;
use POS\Saas\ControlDb;
use POS\Saas\Provisioner;
use POS\Saas\SubscriptionService;
use POS\Saas\TenantAccess;
use POS\Saas\TenantRepository;
use POS\Saas\Web;

$admin = Web::requireAdmin();
$adminId = (int) $admin['id'];
$id = (int) ($_GET['id'] ?? 0);
$tenant = TenantRepository::findById($id);
if (!$tenant || $tenant['status'] === 'deleted') {
    http_response_code(404);
    exit('Cliente no encontrado');
}
$self = SAAS_PORTAL_URL . '/admin/cliente.php?id=' . $id;

if (Web::isPost()) {
    Web::checkCsrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        switch ($action) {
            case 'extend_trial':
                $days = max(1, min(90, (int) ($_POST['days'] ?? 7)));
                if (SubscriptionService::extendTrial($id, $days, 'admin', $adminId)) {
                    Web::flash('success', "Prueba extendida {$days} días.");
                } else {
                    Web::flash('error', 'Tiene un periodo pagado vigente; no aplica extender la prueba.');
                }
                break;

            case 'manual_payment':
                $plan = SubscriptionService::planByCode((string) ($_POST['plan'] ?? ''));
                if (!$plan) {
                    throw new \RuntimeException('Elige un plan.');
                }
                $amount = (int) round(((float) str_replace(',', '', (string) ($_POST['amount'] ?? ''))) * 100);
                if ($amount <= 0) {
                    $amount = (int) $plan['price_cents'];
                }
                $ref = trim((string) ($_POST['reference'] ?? ''));
                SubscriptionService::applyPayment($id, $plan, 'manual', $ref !== '' ? mb_substr($ref, 0, 120) : null, $amount, null, null,
                    mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 255) ?: 'Pago registrado por ' . $admin['email'], [], 'admin', $adminId);
                Web::flash('success', 'Pago registrado y periodo extendido.');
                break;

            case 'suspend':
                $reason = mb_substr(trim((string) ($_POST['reason'] ?? '')), 0, 255);
                ControlDb::exec("UPDATE tenants SET status = 'suspended', suspended_reason = ? WHERE id = ?", [$reason ?: null, $id]);
                TenantRepository::forget($tenant['slug']);
                Audit::log('admin', $adminId, $id, 'tenant.suspended', ['reason' => $reason]);
                Web::flash('success', 'Restaurante suspendido: su equipo ya no puede entrar ni usar la API.');
                break;

            case 'reactivate':
                ControlDb::exec("UPDATE tenants SET status = 'active', suspended_reason = NULL WHERE id = ? AND status = 'suspended'", [$id]);
                TenantRepository::forget($tenant['slug']);
                Audit::log('admin', $adminId, $id, 'tenant.reactivated');
                Web::flash('success', 'Restaurante reactivado.');
                break;

            case 'provision':
                $generated = Provisioner::provision($id);
                Web::flash('success', 'Base de datos lista.' . ($generated ? ' Se creó el usuario admin con contraseña temporal: ' . $generated : ''));
                break;

            case 'cancel':
                SubscriptionService::cancelAtPeriodEnd($id, 'admin', $adminId);
                Web::flash('success', 'Renovación cancelada; conserva acceso hasta el fin del periodo.');
                break;

            case 'revoke_key':
                if (ApiKeyService::revoke((int) ($_POST['key_id'] ?? 0), $id)) {
                    Audit::log('admin', $adminId, $id, 'api_key.revoked', ['id' => (int) $_POST['key_id']]);
                    Web::flash('success', 'Llave revocada.');
                }
                break;
        }
    } catch (\Throwable $e) {
        error_log('[saas-admin] ' . $action . ' tenant ' . $id . ': ' . $e->getMessage());
        Web::flash('error', 'No se pudo completar: ' . $e->getMessage());
    }
    Web::redirect($self);
}

$access = TenantAccess::evaluate($tenant);
$owner = ControlDb::fetch('SELECT * FROM owners WHERE tenant_id = ? ORDER BY id LIMIT 1', [$id]);
$payments = SubscriptionService::payments($id, 50);
$keys = ApiKeyService::listForTenant($id);
$audit = Audit::forTenant($id, 40);
$logs = ControlDb::all('SELECT * FROM api_request_logs WHERE tenant_id = ? ORDER BY id DESC LIMIT 25', [$id]);
$revenue = (int) ControlDb::value("SELECT COALESCE(SUM(amount_cents), 0) FROM payments WHERE tenant_id = ? AND status = 'paid'", [$id]);
$plans = SubscriptionService::plans();

layout_head($tenant['business_name'], 'admin', 'clientes');
?>
<main class="page">
    <div class="wrap">
        <div class="page-head">
            <div>
                <h1><?= Web::e($tenant['business_name']) ?> <?= state_badge($access) ?></h1>
                <p><code><?= Web::e($tenant['slug']) ?></code> · BD <code><?= Web::e($tenant['db_name']) ?></code> · alta <?= Web::e(Web::date($tenant['created_at'], true)) ?></p>
            </div>
            <a class="btn btn-ghost btn-sm" href="clientes.php"><i class="bi bi-arrow-left"></i> Clientes</a>
        </div>
        <?php layout_flash(); ?>

        <div class="cols">
            <div>
                <section class="card">
                    <h2>Suscripción</h2>
                    <dl class="dl">
                        <dt>Estado</dt><dd><?= state_badge($access) ?> <span class="muted small">(<?= Web::e($tenant['sub_status'] ?? 'sin suscripción') ?>)</span></dd>
                        <dt>Plan</dt><dd><?= Web::e($tenant['plan_name'] ?? '—') ?></dd>
                        <dt>Prueba hasta</dt><dd><?= Web::e(Web::date($tenant['trial_ends_at'], true)) ?></dd>
                        <dt>Periodo pagado</dt><dd><?= Web::e(Web::date($tenant['current_period_start'])) ?> → <?= Web::e(Web::date($tenant['current_period_end'])) ?></dd>
                        <dt>Proveedor</dt><dd><?= Web::e($tenant['provider'] ?? '—') ?><?php if ($tenant['provider_customer_id']): ?> · <code class="small"><?= Web::e($tenant['provider_customer_id']) ?></code><?php endif; ?></dd>
                        <dt>Ingresos totales</dt><dd><strong><?= Billing::money($revenue) ?></strong></dd>
                        <?php if ($tenant['suspended_reason']): ?><dt>Motivo suspensión</dt><dd><?= Web::e($tenant['suspended_reason']) ?></dd><?php endif; ?>
                    </dl>
                </section>

                <section class="card">
                    <h2>Registrar pago manual</h2>
                    <p class="muted small">Para transferencias, depósitos o efectivo. Extiende el periodo según el plan.</p>
                    <form method="post" class="filters">
                        <?= Web::csrfField() ?>
                        <input type="hidden" name="action" value="manual_payment">
                        <select class="input" name="plan" required>
                            <?php foreach ($plans as $pl): ?><option value="<?= Web::e($pl['code']) ?>"><?= Web::e($pl['name']) ?> — <?= Billing::money((int) $pl['price_cents']) ?></option><?php endforeach; ?>
                        </select>
                        <input class="input" name="amount" inputmode="decimal" placeholder="Monto (vacío = precio del plan)">
                        <input class="input" name="reference" placeholder="Referencia / folio" maxlength="120">
                        <input class="input" name="notes" placeholder="Notas" maxlength="255">
                        <button class="btn btn-primary btn-sm" data-confirm="¿Registrar el pago?">Registrar pago</button>
                    </form>
                </section>

                <section class="card">
                    <h2>Pagos</h2>
                    <div class="table-wrap">
                        <table class="t">
                            <thead><tr><th>Fecha</th><th>Plan</th><th class="num">Monto</th><th>Estado</th><th>Proveedor</th><th>Periodo</th></tr></thead>
                            <tbody>
                            <?php foreach ($payments as $p): ?>
                                <tr>
                                    <td class="small"><?= Web::e(Web::date($p['paid_at'] ?? $p['created_at'], true)) ?></td>
                                    <td><?= Web::e($p['plan_name'] ?? '—') ?></td>
                                    <td class="num"><?= Billing::money((int) $p['amount_cents'], $p['currency']) ?></td>
                                    <td><span class="badge badge-<?= $p['status'] === 'paid' ? 'active' : 'expired' ?>"><?= Web::e($p['status']) ?></span></td>
                                    <td class="small"><?= Web::e($p['provider']) ?><?php if ($p['provider_ref']): ?><br><code class="muted"><?= Web::e($p['provider_ref']) ?></code><?php endif; ?></td>
                                    <td class="small"><?= Web::e(Web::date($p['period_start'])) ?> → <?= Web::e(Web::date($p['period_end'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$payments): ?><tr><td colspan="6" class="empty">Sin pagos.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="card">
                    <h2>Peticiones a la API (últimas 25)</h2>
                    <div class="table-wrap">
                        <table class="t">
                            <thead><tr><th>Hora</th><th>Petición</th><th>Estado</th><th class="num">ms</th><th>Request ID</th></tr></thead>
                            <tbody>
                            <?php foreach ($logs as $l): ?>
                                <tr>
                                    <td class="small"><?= Web::e(substr($l['created_at'], 5, 14)) ?></td>
                                    <td><code><?= Web::e($l['method']) ?> <?= Web::e($l['path']) ?></code></td>
                                    <td class="status-<?= (int) floor($l['status'] / 100) ?>"><?= (int) $l['status'] ?><?php if ($l['error_code']): ?> <span class="small">(<?= Web::e($l['error_code']) ?>)</span><?php endif; ?></td>
                                    <td class="num"><?= (int) $l['duration_ms'] ?></td>
                                    <td><a class="small mono" href="api.php?request_id=<?= Web::e($l['request_id']) ?>"><?= Web::e(substr($l['request_id'], -10)) ?></a></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$logs): ?><tr><td colspan="5" class="empty">Sin peticiones.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <aside>
                <section class="card">
                    <h2>Dueño</h2>
                    <dl class="dl">
                        <dt>Nombre</dt><dd><?= Web::e($owner['name'] ?? '—') ?></dd>
                        <dt>Correo</dt><dd><a href="mailto:<?= Web::e($owner['email'] ?? '') ?>"><?= Web::e($owner['email'] ?? '—') ?></a></dd>
                        <dt>WhatsApp</dt><dd><?= Web::e($owner['phone'] ?: '—') ?></dd>
                        <dt>Último acceso</dt><dd><?= Web::e(Web::date($owner['last_login_at'] ?? null, true)) ?></dd>
                        <dt>Origen</dt><dd><?= Web::e($tenant['signup_source'] ?? '—') ?> · <?= Web::e($tenant['signup_ip'] ?? '') ?></dd>
                    </dl>
                </section>

                <section class="card">
                    <h2>Acciones</h2>
                    <form method="post" class="filters">
                        <?= Web::csrfField() ?>
                        <input type="hidden" name="action" value="extend_trial">
                        <input class="input w-auto" name="days" type="number" min="1" max="90" value="7" aria-label="Días">
                        <button class="btn btn-ghost btn-sm">Extender prueba</button>
                    </form>
                    <div class="actions">
                        <?php if ($tenant['status'] === 'provisioning'): ?>
                            <form method="post"><?= Web::csrfField() ?><input type="hidden" name="action" value="provision"><button class="btn btn-primary btn-sm">Reintentar creación de BD</button></form>
                        <?php endif; ?>
                        <?php if ($tenant['sub_status'] === 'active' && $tenant['current_period_end']): ?>
                            <form method="post" data-confirm="¿Cancelar la renovación?"><?= Web::csrfField() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-ghost btn-sm">Cancelar renovación</button></form>
                        <?php endif; ?>
                        <?php if ($tenant['status'] === 'suspended'): ?>
                            <form method="post"><?= Web::csrfField() ?><input type="hidden" name="action" value="reactivate"><button class="btn btn-primary btn-sm">Reactivar</button></form>
                        <?php elseif ($tenant['status'] === 'active'): ?>
                            <form method="post" class="filters" data-confirm="¿Suspender? El restaurante no podrá usar el sistema."><?= Web::csrfField() ?><input type="hidden" name="action" value="suspend"><input class="input" name="reason" placeholder="Motivo" maxlength="255"><button class="btn btn-danger btn-sm">Suspender</button></form>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="card">
                    <h2>Llaves de API</h2>
                    <?php if (!$keys): ?><p class="muted small mb-0">Sin llaves.</p><?php endif; ?>
                    <?php foreach ($keys as $k): ?>
                        <div class="small mt-sm">
                            <strong><?= Web::e($k['name']) ?></strong> <code class="muted"><?= Web::e($k['prefix']) ?>…</code>
                            <?php if ($k['revoked_at']): ?><span class="badge badge-canceled">Revocada</span><?php else: ?>
                                <form method="post" class="inline" data-confirm="¿Revocar esta llave?"><?= Web::csrfField() ?><input type="hidden" name="action" value="revoke_key"><input type="hidden" name="key_id" value="<?= (int) $k['id'] ?>"><button class="btn btn-danger btn-sm">Revocar</button></form>
                            <?php endif; ?>
                            <br><span class="muted"><?= Web::e(implode(', ', $k['scopes'])) ?> · último uso <?= Web::e(Web::date($k['last_used_at'], true)) ?></span>
                        </div>
                    <?php endforeach; ?>
                </section>

                <section class="card">
                    <h2>Auditoría</h2>
                    <?php foreach ($audit as $a): ?>
                        <p class="small"><code><?= Web::e($a['action']) ?></code><br><span class="muted"><?= Web::e(Web::date($a['created_at'], true)) ?> · <?= Web::e($a['actor_type']) ?><?= $a['ip'] ? ' · ' . Web::e($a['ip']) : '' ?></span></p>
                    <?php endforeach; ?>
                    <?php if (!$audit): ?><p class="muted small mb-0">Sin eventos.</p><?php endif; ?>
                </section>
            </aside>
        </div>
    </div>
</main>
<?php layout_foot(); ?>
