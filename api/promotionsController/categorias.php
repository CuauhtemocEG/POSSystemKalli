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

try {
    // Obtener todas las categorías únicas de productos
    $stmt = $pdo->query("SELECT DISTINCT categoria FROM productos ORDER BY categoria");
    $categorias = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo json_encode([
        'status' => 'ok',
        'data' => $categorias
    ]);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
}
?>
