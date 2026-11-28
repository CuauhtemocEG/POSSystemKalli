<?php
/**
 * POSSystemKalli API Entry Point
 * 
 * Router que maneja versionamiento de API
 * 
 * URL patterns:
 * /api/v1/resource          → routes to v1.php
 * /api/v2/resource          → routes to v2.php (future)
 * /api/resource             → defaults to v1
 * 
 * @package Kalli\POS\API
 */

// Get request path
$request_uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Detect API version from URL
preg_match('#/api/v(\d+)#', $request_uri, $version_match);
$api_version = $version_match[1] ?? '1';

// Route to appropriate version handler
switch ($api_version) {
    case '1':
        require_once __DIR__ . '/v1.php';
        break;
    case '2':
        // Future: v2 compatibility
        header('HTTP/1.1 404 Not Found');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'error' => 'API v2 is not yet available',
            'available_versions' => ['v1'],
            'timestamp' => time()
        ]);
        exit;
    default:
        // Unsupported version
        header('HTTP/1.1 400 Bad Request');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'error' => "Unsupported API version: v$api_version",
            'available_versions' => ['v1'],
            'timestamp' => time()
        ]);
        exit;
}

?>
