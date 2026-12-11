<?php
define('SAAS_ADMIN_ZONE', true);
require dirname(__DIR__) . '/_bootstrap.php';

use POS\Saas\Audit;
use POS\Saas\ControlDb;
use POS\Saas\Http;
use POS\Saas\Web;

Web::guardAdminIp();
$error = null;
$email = strtolower(trim((string) ($_POST['email'] ?? '')));

if (Web::isPost()) {
    Web::checkCsrf();
    $throttle = Web::throttle('admin');
    $ip = Http::clientIp();
    if ($throttle->lockedFor($email, $ip) > 0) {
        $error = 'Demasiados intentos. Espera unos minutos.';
    } else {
        $admin = ControlDb::fetch('SELECT * FROM platform_admins WHERE email = ? AND active = 1', [$email]);
        $hash = $admin['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        if ($admin && password_verify((string) ($_POST['password'] ?? ''), $hash)) {
            $throttle->clear($email, $ip);
            Web::loginAdmin($admin);
            Audit::log('admin', (int) $admin['id'], null, 'admin.login');
            Web::redirect(SAAS_PORTAL_URL . '/admin/');
        }
        $throttle->fail($email, $ip);
        Audit::log('system', null, null, 'admin.login_failed', ['email' => $email]);
        $error = 'Credenciales incorrectas.';
    }
}

layout_head('Acceso administrador', 'admin');
?>
<main class="auth-wrap">
    <div class="card card-narrow">
        <h1>Panel de administración</h1>
        <p class="muted">Acceso exclusivo del equipo de <?= Web::e(SAAS_PRODUCT_NAME) ?>.</p>
        <?php if ($error): ?><div class="alert alert-error"><?= Web::e($error) ?></div><?php endif; ?>
        <form method="post">
            <?= Web::csrfField() ?>
            <div class="field"><label for="email">Correo</label><input class="input" id="email" name="email" type="email" required value="<?= Web::e($email) ?>" autocomplete="username"></div>
            <div class="field"><label for="password">Contraseña</label><input class="input" id="password" name="password" type="password" required autocomplete="current-password"></div>
            <button class="btn btn-primary btn-block">Entrar</button>
        </form>
    </div>
</main>
<?php layout_foot(); ?>
