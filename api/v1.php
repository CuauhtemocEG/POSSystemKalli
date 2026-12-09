<?php
/**
 * POSSystemKalli API Router v1
 * 
 * Router centralizado para mapear HTTP requests a controllers
 * Base URL: /api/v1
 * 
 * Routing pattern:
 * GET    /resource           → ResourceController@list()
 * GET    /resource/:id       → ResourceController@get(:id)
 * POST   /resource           → ResourceController@create()
 * PUT    /resource/:id       → ResourceController@update(:id)
 * DELETE /resource/:id       → ResourceController@delete(:id)
 * POST   /resource/:id/action → ResourceController@action(:id)
 * GET    /resource/:id/action → ResourceController@action(:id)
 * 
 * @package Kalli\POS\API
 */

require_once __DIR__ . '/../config.php';

// CORS Headers (solo se refleja el origen si está en CORS_ALLOWED_ORIGINS del .env)
$allowedOrigin = cors_allowed_origin($_SERVER['HTTP_ORIGIN'] ?? null);
if ($allowedOrigin !== null) {
    header('Access-Control-Allow-Origin: ' . $allowedOrigin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Set response content type
header('Content-Type: application/json; charset=utf-8');

// Get request method and path
$method = $_SERVER['REQUEST_METHOD'];
$request_uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Remove /api/v1 prefix
$path = preg_replace('#^/api/v1#', '', $request_uri);

// Remove trailing slash
$path = rtrim($path, '/');

// Parse route segments
$segments = array_filter(explode('/', $path));
$segments = array_values($segments); // Re-index array

// Extract resource and IDs
$resource = $segments[0] ?? null;
$id1 = $segments[1] ?? null;
$action = $segments[2] ?? null;
$id2 = $segments[3] ?? null;

if (!$resource) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'error' => 'API endpoint not found',
        'timestamp' => time()
    ]);
    exit;
}

// Map resources to controllers
$resource_controller_map = [
    'orders' => 'OrderController',
    'tables' => 'TableController',
    'products' => 'ProductController',
    'kitchen' => 'KitchenController',
    'bar' => 'BarController',
    'breakfast' => 'BreakfastController',
    'printer' => 'PrinterController',
    'promotions' => 'PromotionController',
    'reports' => 'ReportController',
    'users' => 'UserController',
    'settings' => 'SettingsController',
    'auth' => 'AuthController',
];

$controller_class = $resource_controller_map[$resource] ?? null;

if (!$controller_class) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'error' => "Resource '$resource' not found",
        'timestamp' => time()
    ]);
    exit;
}

try {
    // Load config and dependencies
    require_once __DIR__ . '/../config.php';
    require_once __DIR__ . '/../conexion.php';
    require_once __DIR__ . '/../auth-check.php';
    
    // Load controller
    $controller_path = __DIR__ . '/../src/Controllers/' . $controller_class . '.php';
    if (!file_exists($controller_path)) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => "Controller '$controller_class' not found",
            'timestamp' => time()
        ]);
        exit;
    }
    
    require_once $controller_path;
    
    $controller_fqn = 'Kalli\\POS\\Controllers\\' . $controller_class;
    if (!class_exists($controller_fqn)) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => "Controller class not found: $controller_fqn",
            'timestamp' => time()
        ]);
        exit;
    }
    
    $controller = new $controller_fqn();
    
    // Determine method to call based on HTTP method and route
    $method_to_call = determinMethod($method, $id1, $action, $id2);
    
    // Build parameters for method call
    $params = [];
    if ($id1) {
        $params[] = $id1;
    }
    if ($id2) {
        $params[] = $id2;
    }
    
    // Call controller method
    if (!method_exists($controller, $method_to_call)) {
        http_response_code(405);
        echo json_encode([
            'success' => false,
            'error' => "Method $method_to_call not allowed for resource $resource",
            'timestamp' => time()
        ]);
        exit;
    }
    
    // Call the method with parameters
    call_user_func_array([$controller, $method_to_call], $params);
    
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => env('APP_DEBUG') ? $e->getMessage() : 'Internal server error',
        'timestamp' => time()
    ]);
    exit;
}

/**
 * Determine which controller method to call based on HTTP method and route
 * 
 * @param string $http_method HTTP method (GET, POST, PUT, DELETE)
 * @param string|null $id1 First ID segment
 * @param string|null $action Action name (custom method)
 * @param string|null $id2 Second ID segment
 * @return string Method name to call
 */
function determinMethod($http_method, $id1 = null, $action = null, $id2 = null) {
    // POST /resource/:id/action → action() method
    // GET /resource/:id/action → action() method
    if ($id1 && $action && !$id2) {
        // Convert snake_case action to camelCase method
        $method_name = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $action))));
        return $method_name;
    }
    
    // POST /resource/:id/action/:id2 → action() method with both IDs
    if ($id1 && $action && $id2) {
        $method_name = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $action))));
        return $method_name;
    }
    
    // Standard REST conventions
    switch ($http_method) {
        case 'GET':
            return $id1 ? 'get' : 'list';
        case 'POST':
            return 'create';
        case 'PUT':
        case 'PATCH':
            return 'update';
        case 'DELETE':
            return 'delete';
        default:
            return 'list';
    }
}

?>
