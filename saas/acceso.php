<?php
/**
 * Entrada al punto de venta de un restaurante cuando no se usan subdominios:
 * el equipo escribe el código del restaurante y se guarda en una cookie firmada.
 * Con SAAS_BASE_DOMAIN se redirige directo a https://codigo.dominio/.
 */
require __DIR__ . '/_bootstrap.php';

use POS\Saas\TenantRepository;
use POS\Saas\TenantResolver;
use POS\Saas\Web;

$code = strtolower(trim((string) ($_POST['codigo'] ?? $_GET['r'] ?? '')));
$error = null;

if ($code !== '') {
    if (Web::isPost()) {
        Web::checkCsrf();
    }
    $tenant = TenantResolver::isValidSlug($code) ? TenantRepository::findBySlug($code, false) : null;
    if ($tenant && $tenant['status'] !== 'deleted') {
        if (SAAS_BASE_DOMAIN !== '') {
            Web::redirect(Web::posUrl($tenant['slug']));
        }
        TenantResolver::setCookie($tenant['slug']);
        Web::redirect(APP_URL . '/login.php');
    }
    $error = 'No encontramos un restaurante con ese código.';
}

layout_head('Entrar al punto de venta', 'public');
?>
<main class="auth-wrap">
    <div class="card card-narrow">
        <h1>Entrar al punto de venta</h1>
        <p class="muted">Escribe el código de tu restaurante. Lo encuentras en el correo de bienvenida o te lo da tu encargado.</p>
        <?php if ($error): ?><div class="alert alert-error"><?= Web::e($error) ?></div><?php endif; ?>
        <form method="post">
            <?= Web::csrfField() ?>
            <div class="field">
                <label for="codigo">Código del restaurante</label>
                <input class="input" id="codigo" name="codigo" required maxlength="40" value="<?= Web::e($code) ?>" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="mi-restaurante">
            </div>
            <button class="btn btn-primary btn-block" type="submit">Continuar</button>
        </form>
        <p class="small muted mt">¿Eres el dueño? <a href="entrar.php">Administra tu cuenta</a>.</p>
    </div>
</main>
<?php layout_foot(); ?>
