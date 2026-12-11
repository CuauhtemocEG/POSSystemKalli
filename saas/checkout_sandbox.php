<?php
/**
 * Pago simulado para desarrollo y demos (BILLING_DRIVER=sandbox).
 * Nunca disponible con APP_ENV=production ni con otro proveedor.
 */
require __DIR__ . '/_bootstrap.php';

use POS\Saas\Billing\Billing;
use POS\Saas\SubscriptionService;
use POS\Saas\Web;

if (BILLING_DRIVER !== 'sandbox' || APP_ENV === 'production') {
    http_response_code(404);
    exit;
}

[$owner, $tenant] = Web::requireOwner();
$plan = SubscriptionService::planByCode((string) ($_POST['plan'] ?? $_GET['plan'] ?? ''));
if (!$plan) {
    Web::redirect(SAAS_PORTAL_URL . '/cuenta.php');
}

if (Web::isPost()) {
    Web::checkCsrf();
    SubscriptionService::applyPayment(
        (int) $tenant['id'], $plan, 'sandbox', 'sbx_' . bin2hex(random_bytes(8)), (int) $plan['price_cents'],
        null, null, 'Pago simulado', [], 'owner', (int) $owner['id']
    );
    Web::redirect(SAAS_PORTAL_URL . '/cuenta.php?pago=ok');
}

layout_head('Pago de prueba', 'owner');
?>
<main class="auth-wrap">
    <div class="card card-narrow">
        <span class="badge badge-grace"><i class="bi bi-cone-striped"></i> Modo de pruebas</span>
        <h1 class="mt-sm">Confirmar pago</h1>
        <p class="muted">No se hará ningún cargo real. En producción este paso lo hace Stripe Checkout.</p>
        <dl class="dl mt">
            <dt>Restaurante</dt><dd><?= Web::e($tenant['business_name']) ?></dd>
            <dt>Plan</dt><dd><?= Web::e($plan['name']) ?></dd>
            <dt>Total</dt><dd><strong><?= Billing::money((int) $plan['price_cents']) ?> MXN</strong></dd>
        </dl>
        <form method="post" class="mt">
            <?= Web::csrfField() ?>
            <input type="hidden" name="plan" value="<?= Web::e($plan['code']) ?>">
            <button class="btn btn-primary btn-block">Simular pago exitoso</button>
        </form>
        <p class="small mt"><a href="cuenta.php?pago=cancelado">Cancelar</a></p>
    </div>
</main>
<?php layout_foot(); ?>
