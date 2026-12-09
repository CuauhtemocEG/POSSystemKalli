<?php
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');

// Autenticación (carga config.php + .env y la conexión)
require_once __DIR__ . '/auth-check.php';
require_once __DIR__ . '/conexion.php';
$pdo = conexion();

$userInfo = getUserInfo();

/**
 * Tabla de rutas: page => [vista, permisos aceptados (cualquiera basta)]
 * Para agregar una pantalla nueva basta con registrar aquí su vista y permiso.
 */
$routes = [
    'mesas'          => ['view' => 'mesas',          'can' => [['mesas', 'ver']]],
    'mesa'           => ['view' => 'mesa',           'can' => [['ordenes', 'crear'], ['ordenes', 'ver']], 'kiosk' => true],
    'ordenes'        => ['view' => 'ordenes',        'can' => [['ordenes', 'ver']]],
    'orden_detalle'  => ['view' => 'orden_detalle',  'can' => [['ordenes', 'ver']]],
    'cocina'         => ['view' => 'cocina',         'can' => [['cocina', 'ver']]],
    'bar'            => ['view' => 'bar',            'can' => [['bar', 'ver']]],
    'desayunos'      => ['view' => 'desayunos',      'can' => [['desayunos', 'ver']]],
    'productos'      => ['view' => 'productos',      'can' => [['productos', 'ver']]],
    'promociones'    => ['view' => 'promociones',    'can' => [['promociones', 'ver']]],
    'reportes'       => ['view' => 'reportes',       'can' => [['reportes', 'ver']]],
    'usuarios'       => ['view' => 'usuarios',       'can' => [['usuarios', 'ver']]],
    'configuracion'  => ['view' => 'configuracion',  'can' => [['configuracion', 'ver']]],
    'autorizaciones' => ['view' => 'autorizaciones', 'can' => [['configuracion', 'ver']]],
    'error-403'      => ['view' => 'error-403',      'can' => []],
];

// URLs antiguas que se mantienen por compatibilidad
$aliases = [
    'reportes_v2'      => 'reportes',
    'ordenes_v2'       => 'ordenes',
    'orden_detalle_v2' => 'orden_detalle',
    'detalleOrder'     => 'orden_detalle',
];

$canAccess = static function (array $route): bool {
    if (empty($route['can'])) {
        return true;
    }
    foreach ($route['can'] as [$module, $action]) {
        if (hasPermission($module, $action)) {
            return true;
        }
    }
    return false;
};

$requested = $_GET['page'] ?? null;
$requested = $aliases[$requested] ?? $requested;

if ($requested === null || !isset($routes[$requested])) {
    // Sin página (o desconocida): primera pantalla permitida para el rol del usuario
    $page = 'error-403';
    foreach (['mesas', 'cocina', 'bar', 'desayunos', 'ordenes', 'reportes', 'productos', 'configuracion'] as $candidate) {
        if ($canAccess($routes[$candidate])) {
            $page = $candidate;
            break;
        }
    }
} else {
    $page = $canAccess($routes[$requested]) ? $requested : 'error-403';
}

$route = $routes[$page];
$isKioskMode = !empty($route['kiosk']);

include __DIR__ . '/views/header.php';
?>

<div class="app-view-shell app-view-<?= htmlspecialchars($page) ?> <?= $isKioskMode ? 'is-kiosk' : '' ?>">
<?php include __DIR__ . '/views/' . $route['view'] . '.php'; ?>
</div>

<?php include __DIR__ . '/views/footer.php'; ?>
