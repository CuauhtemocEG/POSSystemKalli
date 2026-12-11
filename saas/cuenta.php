<?php
require __DIR__ . '/_bootstrap.php';

use POS\Gateway\ApiKeyService;
use POS\Saas\Billing\Billing;
use POS\Saas\ControlDb;
use POS\Saas\SubscriptionService;
use POS\Saas\TenantAccess;
use POS\Saas\TenantRepository;
use POS\Saas\Web;

[$owner, $tenant] = Web::requireOwner();
$tenantId = (int) $tenant['id'];
$self = SAAS_PORTAL_URL . '/cuenta.php';

if (Web::isPost()) {
    Web::checkCsrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        switch ($action) {
            case 'checkout':
                $plan = SubscriptionService::planByCode((string) ($_POST['plan'] ?? ''));
                if (!$plan) {
                    throw new \RuntimeException('Plan no válido.');
                }
                Web::redirect(Billing::gateway()->checkoutUrl($tenant, $owner, $plan, $self . '?pago=ok', $self . '?pago=cancelado'));
                // no break: redirect termina la ejecución

            case 'portal':
                $url = Billing::gateway()->portalUrl($tenant, $self);
                if ($url === null) {
                    throw new \RuntimeException('Aún no tienes un método de pago registrado.');
                }
                Web::redirect($url);

            case 'cancel':
                $gw = Billing::gateway();
                if ($gw->managesCancellation() && $tenant['provider'] === $gw->name()) {
                    $url = $gw->portalUrl($tenant, $self);
                    if ($url) {
                        Web::redirect($url);
                    }
                }
                SubscriptionService::cancelAtPeriodEnd($tenantId, 'owner', (int) $owner['id']);
                Web::flash('info', 'Cancelaste la renovación. Puedes seguir usando el sistema hasta el fin del periodo pagado.');
                break;

            case 'resume':
                if (SubscriptionService::resume($tenantId, 'owner', (int) $owner['id'])) {
                    Web::flash('success', 'Tu suscripción se renovará normalmente.');
                }
                break;

            case 'create_key':
                $name = trim((string) ($_POST['name'] ?? ''));
                $scope = (string) ($_POST['scope'] ?? 'read');
                if ($name === '' || mb_strlen($name) > 80 || !isset(ApiKeyService::SCOPES[$scope])) {
                    throw new \RuntimeException('Escribe un nombre para la llave y elige un permiso válido.');
                }
                $active = (int) ControlDb::value('SELECT COUNT(*) FROM api_keys WHERE tenant_id = ? AND revoked_at IS NULL', [$tenantId]);
                if ($active >= 10) {
                    throw new \RuntimeException('Máximo 10 llaves activas. Revoca alguna que ya no uses.');
                }
                $ips = trim((string) ($_POST['allowed_ips'] ?? ''));
                $key = ApiKeyService::generate($tenantId, $name, [$scope], null, null, $ips !== '' ? mb_substr($ips, 0, 500) : null);
                \POS\Saas\Audit::log('owner', (int) $owner['id'], $tenantId, 'api_key.created', ['id' => $key['id'], 'name' => $name, 'scope' => $scope]);
                $_SESSION['new_api_key'] = $key['plain'];
                Web::redirect($self . '#api');

            case 'revoke_key':
                if (ApiKeyService::revoke((int) ($_POST['key_id'] ?? 0), $tenantId)) {
                    \POS\Saas\Audit::log('owner', (int) $owner['id'], $tenantId, 'api_key.revoked', ['id' => (int) $_POST['key_id']]);
                    Web::flash('success', 'Llave revocada. Las integraciones que la usaban dejarán de funcionar.');
                }
                Web::redirect($self . '#api');
        }
    } catch (\Throwable $e) {
        error_log('[saas] cuenta ' . $action . ': ' . $e->getMessage());
        Web::flash('error', $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo completar la acción.');
    }
    Web::redirect($self);
}

if (($_GET['pago'] ?? '') === 'ok') {
    Web::flash('success', 'Pago recibido. En cuanto el banco lo confirme verás tu plan activo (normalmente en segundos).');
} elseif (($_GET['pago'] ?? '') === 'cancelado') {
    Web::flash('info', 'No se realizó ningún cargo.');
}

$tenant = TenantRepository::findById($tenantId);
$access = TenantAccess::evaluate($tenant);
$plans = SubscriptionService::plans();
$payments = SubscriptionService::payments($tenantId, 20);
$keys = ApiKeyService::listForTenant($tenantId);
$newKey = $_SESSION['new_api_key'] ?? null;
unset($_SESSION['new_api_key']);
$usage = ControlDb::fetch('SELECT COUNT(*) AS total, SUM(status >= 400) AS errors FROM api_request_logs WHERE tenant_id = ? AND created_at >= NOW() - INTERVAL 1 DAY', [$tenantId]);
$posUrl = Web::posUrl($tenant['slug']);
$isPaid = in_array($access['state'], ['active', 'grace'], true) && $tenant['sub_status'] !== 'trialing';
$apiBase = APP_URL . '/api/v1';

layout_head('Mi cuenta', 'owner', 'cuenta');
?>
<main class="page">
    <div class="wrap">
        <div class="page-head">
            <div>
                <h1><?= Web::e($tenant['business_name']) ?></h1>
                <p>Hola, <?= Web::e($owner['name']) ?> · código <code><?= Web::e($tenant['slug']) ?></code></p>
            </div>
            <a class="btn btn-primary" href="<?= Web::e($posUrl) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> Abrir punto de venta</a>
        </div>

        <?php layout_flash(); ?>

        <div class="cols">
            <div>
                <section class="card">
                    <h2>Suscripción <?= state_badge($access) ?></h2>
                    <?php if ($access['state'] === 'trial'): ?>
                        <p>Te quedan <strong><?= (int) $access['days_left'] ?> días</strong> de prueba (hasta el <?= Web::e(Web::date($access['until'])) ?>). Elige tu plan cuando quieras: los días que te quedan no se pierden.</p>
                        <div class="progress" aria-hidden="true"><div class="w-trial" data-pct="<?= max(0, min(100, 100 - (int) round($access['days_left'] * 100 / SAAS_TRIAL_DAYS))) ?>"></div></div>
                    <?php elseif ($access['state'] === 'active'): ?>
                        <p>Plan <strong><?= Web::e($tenant['plan_name'] ?? '—') ?></strong>.
                            <?php if ($tenant['current_period_end']): ?>
                                <?= $tenant['sub_status'] === 'canceled' ? 'Termina' : 'Se renueva' ?> el <strong><?= Web::e(Web::date($tenant['current_period_end'])) ?></strong>.
                            <?php else: ?>Acceso sin fecha de vencimiento.<?php endif; ?>
                        </p>
                    <?php elseif ($access['state'] === 'grace'): ?>
                        <div class="alert alert-warn">No pudimos cobrar tu plan. Tienes hasta el <?= Web::e(Web::date($access['until'])) ?> para actualizar tu pago antes de que el sistema se pause.</div>
                    <?php elseif ($access['state'] === 'provisioning'): ?>
                        <div class="alert alert-info">Estamos preparando tu sistema. Si tarda más de unos minutos, escríbenos a <?= Web::e(SAAS_SUPPORT_EMAIL) ?>.</div>
                    <?php else: ?>
                        <div class="alert alert-error">Tu acceso está pausado (<?= Web::e($access['label']) ?>). Elige un plan para reactivarlo; tus datos siguen guardados.</div>
                    <?php endif; ?>

                    <div class="actions mt">
                        <?php if ($tenant['provider'] === 'stripe' && $tenant['provider_customer_id']): ?>
                            <form method="post" class="inline"><?= Web::csrfField() ?><input type="hidden" name="action" value="portal"><button class="btn btn-ghost btn-sm"><i class="bi bi-credit-card"></i> Método de pago y facturas</button></form>
                        <?php endif; ?>
                        <?php if ($isPaid && $tenant['sub_status'] === 'active' && $tenant['current_period_end']): ?>
                            <form method="post" class="inline" data-confirm="¿Cancelar la renovación? Seguirás teniendo acceso hasta el fin del periodo pagado."><?= Web::csrfField() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-danger btn-sm">Cancelar renovación</button></form>
                        <?php elseif ($tenant['sub_status'] === 'canceled' && $access['allowed']): ?>
                            <form method="post" class="inline"><?= Web::csrfField() ?><input type="hidden" name="action" value="resume"><button class="btn btn-ghost btn-sm">Reanudar renovación</button></form>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="card">
                    <h2><?= $isPaid ? 'Cambiar o renovar plan' : 'Elige tu plan' ?></h2>
                    <div class="plans">
                        <?php foreach ($plans as $pl): $current = $isPaid && (int) $tenant['plan_id'] === (int) $pl['id']; ?>
                            <div class="plan<?= $pl['code'] === 'anual' ? ' featured' : '' ?>">
                                <h3><?= Web::e($pl['name']) ?> <?php if ($current): ?><span class="badge badge-active">Actual</span><?php endif; ?></h3>
                                <p class="price"><?= Billing::money(SubscriptionService::monthlyCents($pl)) ?> <small>/ mes</small></p>
                                <p class="billed"><?= Billing::money((int) $pl['price_cents']) ?> <?= (int) $pl['interval_months'] === 1 ? 'al mes' : 'cada ' . ((int) $pl['interval_months'] === 12 ? 'año' : $pl['interval_months'] . ' meses') ?></p>
                                <form method="post" class="mt">
                                    <?= Web::csrfField() ?>
                                    <input type="hidden" name="action" value="checkout">
                                    <input type="hidden" name="plan" value="<?= Web::e($pl['code']) ?>">
                                    <button class="btn <?= $pl['code'] === 'anual' ? 'btn-primary' : 'btn-ghost' ?> btn-block"><?= $current ? 'Renovar' : 'Elegir ' . Web::e(mb_strtolower($pl['name'])) ?></button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p class="small muted mt">Pago seguro con tarjeta<?= BILLING_DRIVER === 'sandbox' ? ' (modo de pruebas: no se hace ningún cargo real)' : '' ?>. Precios con IVA incluido.</p>
                </section>

                <section class="card" id="api">
                    <h2>API e integraciones</h2>
                    <p class="muted small">Conecta otros sistemas (contabilidad, delivery, BI) con una llave de API. Cada llave solo puede leer o escribir los datos de tu restaurante y cada uso queda registrado.</p>

                    <?php if ($newKey): ?>
                        <div class="alert alert-success">Copia tu llave ahora: por seguridad no la volveremos a mostrar.</div>
                        <div class="keybox"><code id="new-key"><?= Web::e($newKey) ?></code><button type="button" class="btn btn-ghost btn-sm" data-copy="#new-key"><i class="bi bi-clipboard"></i> Copiar</button></div>
                    <?php endif; ?>

                    <form method="post" class="filters mt">
                        <?= Web::csrfField() ?>
                        <input type="hidden" name="action" value="create_key">
                        <input class="input" name="name" placeholder="Nombre (ej. Contabilidad)" maxlength="80" required>
                        <select class="input" name="scope">
                            <?php foreach (ApiKeyService::SCOPES as $code => $label): ?><option value="<?= Web::e($code) ?>"><?= Web::e($label) ?></option><?php endforeach; ?>
                        </select>
                        <input class="input" name="allowed_ips" placeholder="IPs permitidas (opcional)" maxlength="500">
                        <button class="btn btn-primary btn-sm"><i class="bi bi-key"></i> Crear llave</button>
                    </form>

                    <?php if ($keys): ?>
                        <div class="table-wrap">
                            <table class="t">
                                <thead><tr><th>Nombre</th><th>Llave</th><th>Permiso</th><th>Último uso</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($keys as $k): ?>
                                    <tr>
                                        <td><?= Web::e($k['name']) ?><?php if ($k['revoked_at']): ?> <span class="badge badge-canceled">Revocada</span><?php endif; ?></td>
                                        <td><code><?= Web::e($k['prefix']) ?>…</code></td>
                                        <td><?= Web::e(implode(', ', array_map(static fn ($s) => ApiKeyService::SCOPES[$s] ?? $s, $k['scopes']))) ?></td>
                                        <td class="small"><?= Web::e(Web::date($k['last_used_at'], true)) ?><?php if ($k['last_used_ip']): ?><br><span class="muted"><?= Web::e($k['last_used_ip']) ?></span><?php endif; ?></td>
                                        <td><?php if (!$k['revoked_at']): ?>
                                            <form method="post" data-confirm="¿Revocar la llave «<?= Web::e($k['name']) ?>»? Las integraciones que la usan dejarán de funcionar."><?= Web::csrfField() ?><input type="hidden" name="action" value="revoke_key"><input type="hidden" name="key_id" value="<?= (int) $k['id'] ?>"><button class="btn btn-danger btn-sm">Revocar</button></form>
                                        <?php endif; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                    <p class="small muted mt">Uso en las últimas 24 h: <strong><?= (int) ($usage['total'] ?? 0) ?></strong> peticiones, <?= (int) ($usage['errors'] ?? 0) ?> con error · Límite: <?= (int) ($tenant['api_rate_limit_per_min'] ?: GATEWAY_DEFAULT_RATE_LIMIT) ?> por minuto.</p>
                    <pre class="keybox small"><code>curl -H "X-Api-Key: kp_live_…" <?= Web::e($apiBase) ?>/me</code></pre>
                </section>
            </div>

            <aside>
                <section class="card">
                    <h2>Acceso al punto de venta</h2>
                    <dl class="dl">
                        <dt>Dirección</dt><dd><a href="<?= Web::e($posUrl) ?>" target="_blank" rel="noopener"><?= Web::e(preg_replace('#^https?://#', '', $posUrl)) ?></a></dd>
                        <dt>Código</dt><dd><code><?= Web::e($tenant['slug']) ?></code></dd>
                        <dt>Usuario</dt><dd><code>admin</code></dd>
                        <dt>Contraseña</dt><dd class="muted">la de tu registro</dd>
                    </dl>
                    <p class="small muted mt">Dentro del sistema, en <em>Usuarios</em>, crea las cuentas de tus meseros, cajeros, cocina y bar.</p>
                </section>

                <section class="card">
                    <h2>Pagos</h2>
                    <?php if (!$payments): ?>
                        <p class="muted small mb-0">Aún no hay pagos.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="t">
                                <tbody>
                                <?php foreach ($payments as $p): ?>
                                    <tr>
                                        <td class="small"><?= Web::e(Web::date($p['paid_at'] ?? $p['created_at'])) ?><br><span class="muted"><?= Web::e($p['plan_name'] ?? '') ?></span></td>
                                        <td class="num"><?= Billing::money((int) $p['amount_cents'], $p['currency']) ?><br>
                                            <span class="badge badge-<?= $p['status'] === 'paid' ? 'active' : 'expired' ?>"><?= $p['status'] === 'paid' ? 'Pagado' : ($p['status'] === 'failed' ? 'Rechazado' : Web::e($p['status'])) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="card">
                    <h2>¿Necesitas ayuda?</h2>
                    <p class="small mb-0">Escríbenos a <a href="mailto:<?= Web::e(SAAS_SUPPORT_EMAIL) ?>"><?= Web::e(SAAS_SUPPORT_EMAIL) ?></a><?php if (SAAS_SUPPORT_WHATSAPP): ?> o por WhatsApp al <?= Web::e(SAAS_SUPPORT_WHATSAPP) ?><?php endif; ?>.</p>
                </section>
            </aside>
        </div>
    </div>
</main>
<?php layout_foot(); ?>
