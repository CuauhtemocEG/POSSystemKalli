<?php
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');

// Verificar autenticación
require_once 'auth-check.php';

// Conexión a base de datos global
require_once 'conexion.php';
$pdo = conexion();

$page = $_GET['page'] ?? 'mesas';
$userInfo = getUserInfo();

$kioskPages = ['mesa'];
$isKioskMode = in_array($page, $kioskPages);

// Verificar permisos por página
switch ($page) {
    case 'usuarios':
        if (!hasPermission('usuarios', 'ver')) {
            $page = 'error-403';
        }
        break;
    case 'productos':
        if (!hasPermission('productos', 'ver')) {
            $page = 'error-403';
        }
        break;
    case 'promociones':
        if (!hasPermission('promociones', 'ver')) {
            $page = 'error-403';
        }
    case 'ordenes':
        if (!hasPermission('ordenes', 'ver')) {
            $page = 'error-403';
        }
        break;
    case 'cocina':
        if (!hasPermission('cocina', 'ver')) {
            $page = 'error-403';
        }
        break;
    case 'bar':
        if (!hasPermission('bar', 'ver')) {
            $page = 'error-403';
        }
        break;
    case 'desayunos':
        if (!hasPermission('desayunos', 'ver')) {
            $page = 'error-403';
        }
        break;
    case 'mesas':
        if (!hasPermission('mesas', 'ver')) {
            $page = 'error-403';
        }
        break;
    case 'reportes':
        if (!hasPermission('reportes', 'ver')) {
            $page = 'error-403';
        }
        break;
    case 'configuracion':
        if (!hasPermission('configuracion', 'ver')) {
            $page = 'error-403';
        }
        break;
    case 'autorizaciones':
        if (!hasPermission('configuracion', 'ver')) {
            $page = 'error-403';
        }
        break;
}

include 'views/header.php';
?>

<div class="app-view-shell app-view-<?= htmlspecialchars($page) ?> <?= $isKioskMode ? 'is-kiosk' : '' ?>">
<?php
switch ($page) {
    case 'mesas':
        if (hasPermission('mesas', 'ver')) {
            include 'views/mesas.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'mesa':
        if (hasPermission('ordenes', 'crear') || hasPermission('ordenes', 'ver')) {
            include 'views/mesa.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'productos':
        if (hasPermission('productos', 'ver')) {
            include 'views/productos.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'promociones':
        if (hasPermission('promociones', 'ver')) {
            include 'views/promociones.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'cocina':
        if (hasPermission('cocina', 'ver')) {
            include 'views/cocina.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'ordenes':
        if (hasPermission('ordenes', 'ver')) {
            include 'views/ordenes.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'bar':
        if (hasPermission('bar', 'ver')) {
            include 'views/bar.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'desayunos':
        if (hasPermission('desayunos', 'ver')) {
            include 'views/desayunos.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'detalleOrder':
        if (hasPermission('ordenes', 'ver')) {
            include 'views/orden_detalle.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'usuarios':
        if (hasPermission('usuarios', 'ver')) {
            include 'views/usuarios.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'reportes':
        if (hasPermission('reportes', 'ver')) {
            include 'views/reportes.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'reportes_v2':
        if (hasPermission('reportes', 'ver')) {
            include 'views/reportes_simple.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'ordenes_v2':
        if (hasPermission('ordenes', 'ver')) {
            include 'views/ordenes_simple.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'orden_detalle_v2':
        if (hasPermission('ordenes', 'ver')) {
            include 'views/orden_detalle_v2.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'configuracion':
        if (hasPermission('configuracion', 'ver')) {
            include 'views/configuracion.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'autorizaciones':
        if (hasPermission('configuracion', 'ver')) {
            include 'views/autorizaciones.php';
        } else {
            include 'views/error-403.php';
        }
        break;
    case 'error-403':
        include 'views/error-403.php';
        break;
    default:
        include 'views/mesas.php';
}
?>
</div>
  <link rel="stylesheet" href="assets/css/professional-operations.css?v=20261203b">
  <link rel="stylesheet" href="assets/css/frontend-shell.css?v=20261203b">
  <link rel="stylesheet" href="assets/css/frontend-views.css?v=20261203b">
  </main>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="js/auth.js"></script>
</body>

</html>