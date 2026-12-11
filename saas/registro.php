<?php
require __DIR__ . '/_bootstrap.php';

use POS\Gateway\RateLimiter;
use POS\Saas\ControlDb;
use POS\Saas\Http;
use POS\Saas\Provisioner;
use POS\Saas\SubscriptionService;
use POS\Saas\TenantRepository;
use POS\Saas\TenantResolver;
use POS\Saas\Web;

if (!SAAS_SIGNUP_ENABLED) {
    Web::redirect(SAAS_PORTAL_URL . '/');
}

$planCode = (string) ($_POST['plan'] ?? $_GET['plan'] ?? '');
$plan = $planCode !== '' ? SubscriptionService::planByCode($planCode) : null;
$in = [
    'business_name' => trim((string) ($_POST['business_name'] ?? '')),
    'slug'          => strtolower(trim((string) ($_POST['slug'] ?? ''))),
    'owner_name'    => trim((string) ($_POST['owner_name'] ?? '')),
    'email'         => strtolower(trim((string) ($_POST['email'] ?? ''))),
    'phone'         => trim((string) ($_POST['phone'] ?? '')),
];
$errors = [];

if (Web::isPost()) {
    Web::checkCsrf();
    $password = (string) ($_POST['password'] ?? '');

    // Bots: campo trampa y límite de altas por IP (5 por hora)
    if (($_POST['website'] ?? '') !== '') {
        Web::redirect(SAAS_PORTAL_URL . '/');
    }
    $limit = (new RateLimiter())->hit('signup:' . Http::clientIp(), 5, 3600);
    if (!$limit['allowed']) {
        $errors[] = 'Demasiados registros desde tu conexión. Intenta más tarde o escríbenos a ' . SAAS_SUPPORT_EMAIL . '.';
    }

    if (mb_strlen($in['business_name']) < 2 || mb_strlen($in['business_name']) > 120) {
        $errors[] = 'Escribe el nombre de tu restaurante.';
    }
    if (mb_strlen($in['owner_name']) < 2 || mb_strlen($in['owner_name']) > 120) {
        $errors[] = 'Escribe tu nombre.';
    }
    if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL) || strlen($in['email']) > 190) {
        $errors[] = 'El correo no es válido.';
    } elseif (ControlDb::value('SELECT 1 FROM owners WHERE email = ?', [$in['email']])) {
        $errors[] = 'Ya existe una cuenta con ese correo. ¿Quieres entrar?';
    }
    if ($in['phone'] !== '' && !preg_match('/^[0-9 +()-]{7,20}$/', $in['phone'])) {
        $errors[] = 'El teléfono no es válido.';
    }
    if (strlen($password) < PASSWORD_MIN_LENGTH || strlen($password) > 256) {
        $errors[] = 'La contraseña debe tener al menos ' . PASSWORD_MIN_LENGTH . ' caracteres.';
    }
    if (!TenantResolver::isValidSlug($in['slug']) || TenantResolver::isReserved($in['slug'])) {
        $errors[] = 'La dirección debe tener de 3 a 40 letras minúsculas, números o guiones.';
    } elseif (TenantRepository::slugTaken($in['slug'])) {
        $errors[] = 'La dirección "' . $in['slug'] . '" ya está en uso. Prueba otra.';
    }
    if (empty($_POST['terms'])) {
        $errors[] = 'Debes aceptar los términos del servicio.';
    }

    if (!$errors) {
        try {
            $r = Provisioner::signup($in + ['password' => $password, 'plan_id' => $plan['id'] ?? null, 'source' => 'web']);
            Web::loginOwner(ControlDb::fetch('SELECT * FROM owners WHERE id = ?', [$r['owner_id']]));
            if ($r['provisioned']) {
                Web::flash('success', '¡Listo! Tu prueba de ' . SAAS_TRIAL_DAYS . ' días empezó. Entra a tu punto de venta con el usuario "admin" y la contraseña que acabas de crear.');
            } else {
                Web::flash('warn', 'Tu cuenta se creó, pero estamos terminando de preparar tu sistema. Te avisaremos por correo; si tarda, escríbenos.');
            }
            Web::redirect(SAAS_PORTAL_URL . '/cuenta.php?bienvenida=1');
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = 'El correo o la dirección ya están en uso.';
            } else {
                error_log('[saas] registro: ' . $e->getMessage());
                $errors[] = 'No pudimos crear tu cuenta. Intenta de nuevo en unos minutos.';
            }
        }
    }
}

$suffix = SAAS_BASE_DOMAIN !== '' ? '.' . SAAS_BASE_DOMAIN : '';
layout_head('Crea tu cuenta', 'public');
?>
<main class="auth-wrap">
    <div class="card card-narrow">
        <h1>Prueba <?= Web::e(SAAS_PRODUCT_NAME) ?> gratis</h1>
        <p class="muted"><?= (int) SAAS_TRIAL_DAYS ?> días con todas las funciones. Sin tarjeta.<?php if ($plan): ?> Plan elegido: <strong><?= Web::e($plan['name']) ?></strong>.<?php endif; ?></p>

        <?php foreach ($errors as $err): ?>
            <div class="alert alert-error"><?= Web::e($err) ?></div>
        <?php endforeach; ?>

        <form method="post" novalidate>
            <?= Web::csrfField() ?>
            <input type="hidden" name="plan" value="<?= Web::e($plan['code'] ?? '') ?>">
            <div class="hp" aria-hidden="true"><label>Sitio web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

            <div class="field">
                <label for="business_name">Nombre del restaurante</label>
                <input class="input" id="business_name" name="business_name" required maxlength="120" value="<?= Web::e($in['business_name']) ?>" autocomplete="organization">
            </div>
            <div class="field">
                <label for="slug">Dirección de tu sistema</label>
                <div class="prefix">
                    <input class="input" id="slug" name="slug" required maxlength="40" pattern="[a-z0-9-]{3,40}" value="<?= Web::e($in['slug']) ?>" autocomplete="off" spellcheck="false">
                    <?php if ($suffix !== ''): ?><span><?= Web::e($suffix) ?></span><?php endif; ?>
                </div>
                <span class="hint">Es el código con el que tu equipo entra al sistema. Letras minúsculas, números y guiones.</span>
            </div>
            <div class="row2">
                <div class="field">
                    <label for="owner_name">Tu nombre</label>
                    <input class="input" id="owner_name" name="owner_name" required maxlength="120" value="<?= Web::e($in['owner_name']) ?>" autocomplete="name">
                </div>
                <div class="field">
                    <label for="phone">WhatsApp <span class="muted">(opcional)</span></label>
                    <input class="input" id="phone" name="phone" maxlength="20" value="<?= Web::e($in['phone']) ?>" autocomplete="tel" inputmode="tel">
                </div>
            </div>
            <div class="field">
                <label for="email">Correo</label>
                <input class="input" id="email" name="email" type="email" required maxlength="190" value="<?= Web::e($in['email']) ?>" autocomplete="email">
            </div>
            <div class="field">
                <label for="password">Contraseña</label>
                <input class="input" id="password" name="password" type="password" required minlength="<?= (int) PASSWORD_MIN_LENGTH ?>" maxlength="256" autocomplete="new-password">
                <span class="hint">Mínimo <?= (int) PASSWORD_MIN_LENGTH ?> caracteres. La usarás en este portal y como usuario "admin" de tu punto de venta.</span>
            </div>
            <label class="check"><input type="checkbox" name="terms" value="1" required> <span>Acepto los términos del servicio y el aviso de privacidad.</span></label>
            <button class="btn btn-primary btn-block btn-lg" type="submit">Crear mi cuenta</button>
        </form>
        <p class="small muted mt">¿Ya tienes cuenta? <a href="entrar.php">Entra aquí</a></p>
    </div>
</main>
<?php layout_foot(); ?>
