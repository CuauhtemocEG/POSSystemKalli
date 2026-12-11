<?php
use POS\Saas\Web;

/** Ruta pública con versión para invalidar caché. */
function saas_asset(string $path): string
{
    return APP_BASE_PATH . '/' . versioned($path);
}

/**
 * Cabecera común.
 * $zone: public (landing/registro) · owner (portal del dueño) · admin (panel de la plataforma)
 */
function layout_head(string $title, string $zone = 'public', string $active = ''): void
{
    $p = SAAS_PORTAL_URL;
    $nav = [];
    if ($zone === 'public') {
        $nav = [
            'funciones' => [$p . '/#funciones', 'Funciones'],
            'precios'   => [$p . '/#precios', 'Precios'],
            'faq'       => [$p . '/#faq', 'Preguntas'],
            'entrar'    => [$p . '/entrar.php', 'Entrar'],
        ];
    } elseif ($zone === 'owner') {
        $nav = [
            'cuenta' => [$p . '/cuenta.php', 'Mi cuenta'],
            'api'    => [$p . '/cuenta.php#api', 'API'],
            'salir'  => [$p . '/salir.php', 'Salir'],
        ];
    } elseif ($zone === 'admin') {
        $nav = [
            'dashboard' => [$p . '/admin/', 'Resumen'],
            'clientes'  => [$p . '/admin/clientes.php', 'Clientes'],
            'pagos'     => [$p . '/admin/pagos.php', 'Pagos'],
            'api'       => [$p . '/admin/api.php', 'API Gateway'],
            'salir'     => [$p . '/admin/salir.php', 'Salir'],
        ];
    }
    $brandHref = $zone === 'admin' ? $p . '/admin/' : $p . '/';
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if ($zone !== 'public'): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
    <meta name="theme-color" content="#1a1a1a">
    <title><?= Web::e($title) ?> · <?= Web::e(SAAS_PRODUCT_NAME) ?><?= $zone === 'admin' ? ' Admin' : '' ?></title>
    <meta name="description" content="Punto de venta para restaurantes: mesas, comandas a cocina y bar, cobro y reportes. Prueba gratis <?= (int) SAAS_TRIAL_DAYS ?> días.">
    <link rel="stylesheet" href="<?= Web::e(saas_asset('assets/vendor/fonts/fonts.css')) ?>">
    <link rel="stylesheet" href="<?= Web::e(saas_asset('assets/css/tokens.css')) ?>">
    <link rel="stylesheet" href="<?= Web::e(saas_asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= Web::e(saas_asset('saas/assets/saas.css')) ?>">
</head>
<body>
<header class="topbar">
    <div class="wrap">
        <a class="brand" href="<?= Web::e($brandHref) ?>"><span class="brand-mark"><i class="bi bi-grid-3x3-gap-fill"></i></span><?= Web::e(SAAS_PRODUCT_NAME) ?><?php if ($zone === 'admin'): ?> <span class="badge">Admin</span><?php endif; ?></a>
        <nav class="nav" aria-label="Principal">
            <?php foreach ($nav as $key => [$href, $label]): ?>
                <a href="<?= Web::e($href) ?>" class="<?= $key === $active ? 'active' : '' ?>"><?= Web::e($label) ?></a>
            <?php endforeach; ?>
            <?php if ($zone === 'public' && SAAS_SIGNUP_ENABLED): ?>
                <a class="btn btn-primary btn-sm" href="<?= Web::e($p . '/registro.php') ?>">Prueba gratis</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<?php
}

function layout_flash(): void
{
    foreach (Web::takeFlash() as $f) {
        echo '<div class="alert alert-' . Web::e($f['type']) . '" role="status">' . Web::e($f['message']) . '</div>';
    }
}

function layout_foot(bool $siteFooter = false): void
{
    if ($siteFooter): ?>
<footer class="site">
    <div class="wrap">
        <span>© <?= date('Y') ?> <?= Web::e(SAAS_PRODUCT_NAME) ?>. Hecho en México.</span>
        <span>Soporte: <a href="mailto:<?= Web::e(SAAS_SUPPORT_EMAIL) ?>"><?= Web::e(SAAS_SUPPORT_EMAIL) ?></a></span>
    </div>
</footer>
<?php endif; ?>
<script src="<?= Web::e(saas_asset('saas/assets/saas.js')) ?>"></script>
</body>
</html>
<?php
}

/** Insignia de estado de suscripción. */
function state_badge(array $access): string
{
    return '<span class="badge badge-' . Web::e($access['state']) . '">' . Web::e($access['label']) . '</span>';
}
