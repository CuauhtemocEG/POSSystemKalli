<?php
require_once __DIR__ . '/../../auth-check.php';   // sesión obligatoria (antes era público)
require_once __DIR__ . '/../../conexion.php';
header('Content-Type: application/json');

if (!hasPermission('promociones', 'ver')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'msg' => 'Sin permiso']);
    exit;
}

$pdo = conexion();

$search = $_GET['search'] ?? '';

try {
    if ($search) {
        $stmt = $pdo->prepare("
            SELECT id, nombre, precio, categoria, imagen 
            FROM productos 
            WHERE nombre LIKE ? 
            ORDER BY nombre ASC
            LIMIT 200
        ");
        $stmt->execute(['%' . $search . '%']);
    } else {
        $stmt = $pdo->query("
            SELECT id, nombre, precio, categoria, imagen 
            FROM productos 
            ORDER BY nombre ASC
            LIMIT 200
        ");
    }
    
    $productos = $stmt->fetchAll();
    
    echo json_encode([
        'status' => 'ok',
        'data' => $productos
    ]);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
}
?>
