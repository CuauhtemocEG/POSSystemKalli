<?php
/**
 * Metadatos de cada pantalla: ícono, título y subtítulo del encabezado (ui-toolbar).
 * Al agregar una vista nueva, regístrela aquí y en $routes de index.php.
 */
$GLOBALS['APP_PAGES'] = [
    'mesas'          => ['icon' => 'bi-grid-3x3',      'title' => 'Mesas',          'subtitle' => 'Estado del salón y apertura de cuentas'],
    'mesa'           => ['icon' => 'bi-display',       'title' => 'POS de mesa',    'subtitle' => 'Captura y cobro de la orden'],
    'ordenes'        => ['icon' => 'bi-receipt-cutoff','title' => 'Órdenes',        'subtitle' => 'Seguimiento de órdenes por estado'],
    'orden_detalle'  => ['icon' => 'bi-receipt',       'title' => 'Detalle de orden','subtitle' => 'Productos, pagos y estado de la orden'],
    'cocina'         => ['icon' => 'bi-fire',          'title' => 'Cocina',         'subtitle' => 'Comandas pendientes de preparación'],
    'bar'            => ['icon' => 'bi-cup-straw',     'title' => 'Bar',            'subtitle' => 'Bebidas pendientes de preparación'],
    'desayunos'      => ['icon' => 'bi-sunrise',       'title' => 'Desayunos',      'subtitle' => 'Comandas del área de desayunos'],
    'productos'      => ['icon' => 'bi-box-seam',      'title' => 'Catálogo',       'subtitle' => 'Productos, categorías y variedades'],
    'promociones'    => ['icon' => 'bi-tags',          'title' => 'Promociones',    'subtitle' => 'Descuentos y ofertas automáticas'],
    'reportes'       => ['icon' => 'bi-graph-up-arrow','title' => 'Reportes',       'subtitle' => 'Ventas, cortes y comparativas'],
    'usuarios'       => ['icon' => 'bi-people',        'title' => 'Usuarios',       'subtitle' => 'Cuentas, roles y accesos'],
    'configuracion'  => ['icon' => 'bi-gear',          'title' => 'Configuración',  'subtitle' => 'Correo, empresa, impresoras y sistema'],
    'autorizaciones' => ['icon' => 'bi-shield-check',  'title' => 'Autorizaciones', 'subtitle' => 'Solicitudes de cancelación pendientes'],
    'error-403'      => ['icon' => 'bi-shield-lock',   'title' => 'Acceso denegado','subtitle' => ''],
];

if (!function_exists('renderToolbar')) {
    /**
     * Barra de acciones de la página. Sin título: la barra superior ya indica la
     * sección activa. Si la vista no tiene acciones no se dibuja nada.
     *
     * @param array $options actions (HTML), meta (HTML)
     */
    function renderToolbar(array $options = []): void {
        $actions = (string)($options['actions'] ?? '');
        $extra = (string)($options['meta'] ?? '');
        if ($actions === '' && $extra === '') {
            return;
        }
        ?>
        <div class="app-actionbar"><?= $extra ?><?= $actions ?></div>
        <?php
    }
}

if (!function_exists('renderPageActions')) {
    /** Compatibilidad: las vistas que solo pasaban acciones obtienen el encabezado completo */
    function renderPageActions(array $options = []): void {
        renderToolbar($options);
    }
}

if (!function_exists('renderPageHeader')) {
    /** Compatibilidad con el helper anterior */
    function renderPageHeader(array $options = []): void {
        renderToolbar($options);
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars(APP_NAME) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <link rel="icon" href="assets/img/Logo.jpg" type="image/jpeg">

  <!-- PWA -->
  <link rel="manifest" href="manifest.json">
  <meta name="theme-color" content="#1a1a1a">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="<?= htmlspecialchars(APP_SHORT_NAME) ?>">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="msapplication-TileColor" content="#1a1a1a">
  <meta name="msapplication-tap-highlight" content="no">
  <link rel="apple-touch-icon" href="assets/icons/icon-152x152.png">
  <link rel="apple-touch-icon" sizes="152x152" href="assets/icons/icon-152x152.png">
  <link rel="apple-touch-icon" sizes="180x180" href="assets/icons/icon-180x180.png">

  <!-- Tema guardado aplicado antes de pintar (evita el parpadeo oscuro → claro) -->
  <script>
    try { if (localStorage.getItem('kalli-theme') === 'light') document.documentElement.dataset.theme = 'light'; } catch (e) {}
  </script>

  <!-- Configuración pública para JavaScript (proviene del .env; nunca exponer secretos aquí) -->
  <script>
    window.APP_CONFIG = <?= json_encode([
      'name'     => APP_NAME,
      'env'      => APP_ENV,
      'debug'    => APP_DEBUG,
      'baseUrl'  => APP_URL,
      'basePath' => APP_BASE_PATH,
      'locale'   => APP_LOCALE,
      'currency' => APP_CURRENCY,
      'user'     => [
        'nombre' => $_SESSION['user_data']['nombre'] ?? ($_SESSION['user_data']['username'] ?? ''),
        'rol'    => $_SESSION['user_data']['rol'] ?? '',
      ],
      'mesas'    => ['warn' => MESAS_WARN_MINUTES, 'late' => MESAS_LATE_MINUTES, 'refresh' => MESAS_REFRESH_SECONDS],
      'notificaciones' => ['poll' => NOTIF_POLL_SECONDS, 'pollHidden' => NOTIF_POLL_HIDDEN_SECONDS],
      'timezone' => APP_TIMEZONE,
      'version'  => APP_VERSION,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  </script>

  <!-- Recursos locales: la app funciona sin internet (ver assets/vendor/) -->
  <link rel="stylesheet" href="<?= asset('vendor/fonts/fonts.css') ?>">
  <link rel="stylesheet" href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
  <script src="<?= asset('vendor/sweetalert2/sweetalert2.all.min.js') ?>"></script>

  <!-- PWA Script -->
  <script src="<?= versioned('js/pwa.js') ?>"></script>
  
  <!-- Estilos base: tokens → layout → navegación -->
  <link rel="stylesheet" href="<?= asset('css/tokens.css') ?>">
  <link rel="stylesheet" href="<?= asset('css/layout.css') ?>">
  <link rel="stylesheet" href="<?= asset('css/navbar.css') ?>">
  <link rel="stylesheet" href="<?= asset('css/components.css') ?>">
  <!-- Tailwind compilado (npm run build:css). Va al final del <head>, igual que lo inyectaba el CDN -->
  <link rel="stylesheet" href="<?= asset('vendor/tailwind/tailwind.css') ?>">
</head>

<body class="dark app-shell min-h-screen text-white font-montserrat <?= isset($isKioskMode) && $isKioskMode ? 'kiosk-mode' : '' ?>">
  <?php include 'navbar.php'; ?>
  
  <!-- 
    Main Content Container - Sistema de Layout Flexible 
    
    Clases disponibles para las vistas:
    - view-standard: Layout estándar con max-width 1536px (productos, usuarios, etc)
    - view-wide: Layout amplio con max-width 1920px (reportes, dashboards)
    - view-fullscreen: Sin márgenes, fullscreen (mesa, cocina, bar)
    - view-compact: Layout compacto con max-width 1280px
    - view-minimal: Sin padding para control total
  -->
  <main class="app-main min-h-screen" id="main-content">
    <!-- El contenido de las vistas se insertará aquí -->