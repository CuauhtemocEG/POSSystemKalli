<?php
/**
 * Middleware de verificación de autenticación
 * Incluir este archivo en todas las páginas que requieren autenticación
 */

// Headers anti-caché para evitar problemas al cambiar de usuario
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT'); // Fecha en el pasado

require_once __DIR__ . '/conexion.php';

// Inicializar sesión si no está iniciada
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Requiere una sesión real creada por auth/login.php; no se otorga acceso por defecto
if (!isset($_SESSION['user_data']) || !isset($_SESSION['authenticated']) || !$_SESSION['authenticated']) {
    $esPeticionApi = (
        (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
        (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) ||
        strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false ||
        strpos($_SERVER['REQUEST_URI'] ?? '', '/controllers/') !== false
    );

    if ($esPeticionApi) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Sesión no válida, inicia sesión nuevamente']);
    } else {
        // Ruta relativa al dominio: funciona igual por localhost, IP de la red o VPN (Tailscale)
        header('Location: ' . APP_BASE_PATH . '/login.php');
    }
    exit;
}

// Modo SaaS: la sesión pertenece a un solo restaurante. Si la cookie de sesión llega
// con otro restaurante (otro subdominio o se cambió de restaurante), se cierra.
if (defined('SAAS_ENABLED') && SAAS_ENABLED && ($_SESSION['tenant_slug'] ?? null) !== TENANT_SLUG) {
    $_SESSION = [];
    session_destroy();
    if (\POS\Saas\Http::wantsJson()) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'La sesión no corresponde a este restaurante, inicia sesión nuevamente']);
    } else {
        header('Location: ' . APP_BASE_PATH . '/login.php');
    }
    exit;
}

// Cierre por inactividad: si pasaron más de SESSION_TIMEOUT segundos sin ninguna petición
// (ni siquiera la actualización automática de una pantalla abierta), se pide iniciar sesión de nuevo.
$ultimaActividad = (int) ($_SESSION['last_activity'] ?? $_SESSION['login_time'] ?? time());
if (time() - $ultimaActividad > SESSION_TIMEOUT) {
    $_SESSION = [];
    session_destroy();
    $esApi = strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false
        || strpos($_SERVER['REQUEST_URI'] ?? '', '/controllers/') !== false
        || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
        || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    if ($esApi) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Tu sesión expiró por inactividad']);
    } else {
        header('Location: ' . APP_BASE_PATH . '/login.php?message=expired');
    }
    exit;
}
$_SESSION['last_activity'] = time();

// Cabeceras de seguridad para todas las páginas y controladores autenticados
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');          // no se puede incrustar en sitios ajenos (clickjacking)
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

// Revalidar contra la base de datos cada 60 s: si el usuario fue desactivado se cierra su
// sesión, y si le cambiaron el rol los permisos se actualizan sin volver a iniciar sesión.
if (time() - (int)($_SESSION['user_checked_at'] ?? 0) > 60) {
    try {
        $chk = conexion()->prepare("SELECT u.activo, u.username, u.nombre_completo, r.nombre AS rol FROM usuarios u JOIN roles r ON u.rol_id = r.id WHERE u.id = ?");
        $chk->execute([(int)($_SESSION['user_data']['user_id'] ?? 0)]);
        $fresh = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$fresh || !(int)$fresh['activo']) {
            $_SESSION = [];
            session_destroy();
            $esApi = strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false
                || strpos($_SERVER['REQUEST_URI'] ?? '', '/controllers/') !== false
                || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
            if ($esApi) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Tu usuario fue desactivado']);
            } else {
                header('Location: ' . APP_BASE_PATH . '/login.php');
            }
            exit;
        }
        $_SESSION['user_data']['rol'] = $fresh['rol'];
        $_SESSION['user_data']['username'] = $fresh['username'];
        $_SESSION['user_data']['nombre'] = $fresh['nombre_completo'];
        $_SESSION['user_checked_at'] = time();
    } catch (Throwable $e) {
        error_log('[auth-check] revalidación: ' . $e->getMessage());
    }
}

// Asegurar que $_SESSION['usuario_id'] esté disponible para compatibilidad con código legacy
if (isset($_SESSION['user_data']['user_id'])) {
    $_SESSION['usuario_id'] = $_SESSION['user_data']['user_id'];
}

// Crear un pseudo AuthMiddleware para compatibilidad
class SimpleAuthMiddleware {
    public function getCurrentUser() {
        return $_SESSION['user_data'] ?? null;
    }
    
    public function checkPermission($module, $action, $redirect = false) {
        return true; // Permitir acceso completo
    }
    
    public function hasRole($role) {
        $user = $this->getCurrentUser();
        return $user && isset($user['rol']) && $user['rol'] === $role;
    }
    
    public function authenticate() {
        return true; // Siempre autenticado
    }
}

$authMiddleware = new SimpleAuthMiddleware();

// Función helper para obtener usuario actual
function getCurrentUser() {
    global $authMiddleware;
    return $authMiddleware->getCurrentUser();
}

// Función helper para verificar permisos
function hasPermission($module, $action = 'ver') {
    // Obtener información del usuario actual
    $user = getUserInfo();
    $rol = $user['rol'] ?? 'mesero';
    
    // Definir permisos por rol según especificaciones del cliente
    $permisos = [
        'administrador' => [
            'mesas' => ['ver', 'crear', 'editar', 'eliminar', 'cambiar'],
            'ordenes' => ['ver', 'crear', 'editar', 'eliminar'],
            'productos' => ['ver', 'crear', 'editar', 'eliminar'],
            'reportes' => ['ver', 'crear', 'editar', 'eliminar', 'exportar'],
            'cocina' => ['ver', 'crear', 'editar', 'eliminar'],
            'bar' => ['ver', 'crear', 'editar', 'eliminar'],
            'desayunos' => ['ver', 'crear', 'editar', 'eliminar'],
            'configuracion' => ['ver', 'crear', 'editar', 'eliminar'],
            'promociones' => ['ver', 'crear', 'editar', 'eliminar'],
            'usuarios' => ['ver', 'crear', 'editar', 'eliminar']
        ],
        'mesero' => [
            'mesas' => ['ver', 'editar', 'cambiar'],
            'ordenes' => ['crear', 'editar'],
            'productos' => [],
            'reportes' => [],
            'cocina' => [],
            'bar' => [],
            'configuracion' => [],
            'usuarios' => []
        ],
        'cocinero' => [
            'mesas' => [],
            'ordenes' => [],
            'productos' => [],
            'reportes' => [],
            'cocina' => ['ver'],
            'bar' => [],
            'configuracion' => [],
            'usuarios' => []
        ],
        'bartender' => [
            'mesas' => [],
            'ordenes' => [],
            'productos' => [],
            'reportes' => [],
            'cocina' => [],
            'bar' => ['ver'],
            'configuracion' => [],
            'usuarios' => []
        ],
        'cajero' => [
            'mesas' => ['ver', 'cambiar'],
            'ordenes' => ['ver'], 
            'productos' => [],
            'reportes' => ['ver'],
            'cocina' => ['ver'],
            'bar' => ['ver'],
            'desayunos' => ['ver'],
            'configuracion' => ['ver','editar'],
            'usuarios' => []
        ],
        'Antojitos' => [
            'mesas' => [],
            'ordenes' => [],
            'productos' => [],
            'reportes' => [],
            'cocina' => [],
            'desayunos' => ['ver'],
            'bar' => [],
            'configuracion' => [],
            'usuarios' => []
        ]
    ];
    
    // Verificar si el rol existe
    if (!isset($permisos[$rol])) {
        return false;
    }
    
    // Verificar si el módulo existe para el rol
    if (!isset($permisos[$rol][$module])) {
        return false;
    }
    
    // Verificar si tiene el permiso específico
    return in_array($action, $permisos[$rol][$module]);
}

// Función helper para verificar rol
function hasRole($role) {
    global $authMiddleware;
    return $authMiddleware->hasRole($role);
}

// Función helper para obtener información del usuario para mostrar en UI
function getUserInfo() {
    $user = getCurrentUser();

    if (!$user) {
        // No debería ocurrir: el bloqueo de arriba ya exige una sesión válida
        return ['id' => null, 'username' => null, 'rol' => null, 'permisos' => []];
    }

    return [
        'id' => $user['user_id'],
        'username' => $user['username'],
        'rol' => $user['rol'],
        'permisos' => $user['permisos']
    ];
}

// Variables de compatibilidad para controladores
$_SESSION['user_id'] = $_SESSION['user_data']['user_id'];
$_SESSION['role'] = $_SESSION['user_data']['rol'];
$_SESSION['username'] = $_SESSION['user_data']['username'];
