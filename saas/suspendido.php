<?php
/** Pantalla para el equipo del restaurante cuando la suscripción no permite el acceso. */
require __DIR__ . '/_bootstrap.php';

use POS\Saas\TenantAccess;
use POS\Saas\TenantRepository;
use POS\Saas\TenantResolver;
use POS\Saas\Web;

$slug = strtolower((string) ($_GET['r'] ?? ''));
$tenant = TenantResolver::isValidSlug($slug) ? TenantRepository::findBySlug($slug) : null;
$access = TenantAccess::evaluate($tenant);

if ($tenant && $access['allowed']) {
    Web::redirect(Web::posUrl($tenant['slug']));
}

$messages = [
    'trial_ended'  => 'La prueba gratuita terminó.',
    'expired'      => 'La suscripción venció.',
    'canceled'     => 'La suscripción fue cancelada.',
    'suspended'    => 'La cuenta está suspendida.',
    'provisioning' => 'Estamos terminando de preparar el sistema. Intenta en unos minutos.',
];
layout_head('Acceso pausado', 'public');
?>
<main class="auth-wrap">
    <div class="card card-narrow text-center">
        <h1><i class="bi bi-pause-circle"></i> Acceso pausado</h1>
        <?php if ($tenant): ?>
            <p><strong><?= Web::e($tenant['business_name']) ?></strong>: <?= Web::e($messages[$access['state']] ?? 'El acceso no está disponible.') ?></p>
            <p class="muted">Tus datos están guardados. El dueño puede reactivar el servicio desde su cuenta.</p>
            <a class="btn btn-primary" href="entrar.php">Soy el dueño: reactivar</a>
        <?php else: ?>
            <p class="muted">No encontramos el restaurante.</p>
            <a class="btn btn-ghost" href="acceso.php">Escribir otro código</a>
        <?php endif; ?>
        <p class="small muted mt">¿Dudas? Escríbenos a <a href="mailto:<?= Web::e(SAAS_SUPPORT_EMAIL) ?>"><?= Web::e(SAAS_SUPPORT_EMAIL) ?></a></p>
    </div>
</main>
<?php layout_foot(); ?>
