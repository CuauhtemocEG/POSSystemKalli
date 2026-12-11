<?php
require __DIR__ . '/_bootstrap.php';

use POS\Saas\ControlDb;
use POS\Saas\Http;
use POS\Saas\Web;

if (!empty($_SESSION['owner_id'])) {
    Web::redirect(SAAS_PORTAL_URL . '/cuenta.php');
}

$error = null;
$email = strtolower(trim((string) ($_POST['email'] ?? '')));

if (Web::isPost()) {
    Web::checkCsrf();
    $throttle = Web::throttle('owner');
    $ip = Http::clientIp();
    $wait = $throttle->lockedFor($email, $ip);
    if ($wait > 0) {
        $error = 'Demasiados intentos. Espera ' . ceil($wait / 60) . ' min e intenta de nuevo.';
    } else {
        $owner = ControlDb::fetch('SELECT * FROM owners WHERE email = ?', [$email]);
        // Siempre se verifica un hash para no revelar por tiempo de respuesta si el correo existe
        $hash = $owner['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        if ($owner && password_verify((string) ($_POST['password'] ?? ''), $hash)) {
            $throttle->clear($email, $ip);
            if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
                ControlDb::exec('UPDATE owners SET password_hash = ? WHERE id = ?', [password_hash((string) $_POST['password'], PASSWORD_DEFAULT), $owner['id']]);
            }
            Web::loginOwner($owner);
            Web::redirect(SAAS_PORTAL_URL . '/cuenta.php');
        }
        $f = $throttle->fail($email, $ip);
        $error = $f['locked_for'] > 0 ? 'Demasiados intentos. Espera unos minutos.' : 'Correo o contraseña incorrectos.';
    }
}

layout_head('Entrar', 'public', 'entrar');
?>
<main class="auth-wrap">
    <div class="card card-narrow">
        <h1>Entra a tu cuenta</h1>
        <p class="muted">Administra tu suscripción, pagos y llaves de API.</p>
        <?php layout_flash(); ?>
        <?php if ($error): ?><div class="alert alert-error"><?= Web::e($error) ?></div><?php endif; ?>
        <form method="post">
            <?= Web::csrfField() ?>
            <div class="field">
                <label for="email">Correo</label>
                <input class="input" id="email" name="email" type="email" required value="<?= Web::e($email) ?>" autocomplete="username">
            </div>
            <div class="field">
                <label for="password">Contraseña</label>
                <input class="input" id="password" name="password" type="password" required autocomplete="current-password">
            </div>
            <button class="btn btn-primary btn-block" type="submit">Entrar</button>
        </form>
        <p class="small muted mt">¿Buscas el punto de venta de tu restaurante? <a href="acceso.php">Entra aquí</a>.<br>
            ¿Aún no tienes cuenta? <a href="registro.php">Prueba gratis</a>.</p>
    </div>
</main>
<?php layout_foot(); ?>
