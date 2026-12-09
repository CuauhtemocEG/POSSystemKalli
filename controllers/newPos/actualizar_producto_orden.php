<?php
require_once __DIR__ . '/../../auth-check.php';
header('Content-Type: application/json; charset=utf-8');
$pdo = conexion();

$producto_id = intval($_POST['producto_id'] ?? 0);
$cantidad = intval($_POST['cantidad'] ?? 1);
$orden_id = intval($_POST['orden_id'] ?? 0);
$orden_producto_id = intval($_POST['orden_producto_id'] ?? 0); // ID del registro en orden_productos

if ((!$producto_id && !$orden_producto_id) || !$orden_id) {
    echo json_encode(['status'=>'error', 'msg'=>'Datos incompletos']);
    exit;
}

// Función para actualizar el total de la orden
function actualizarTotalOrden($pdo, $orden_id) {
    // 🔒 PROTECCIÓN: Verificar si la orden tiene división de cuenta con pagos
    $stmt_check = $pdo->prepare("SELECT division_cuenta, estado_division FROM ordenes WHERE id = ?");
    $stmt_check->execute([$orden_id]);
    $orden_info = $stmt_check->fetch();
    
    if ($orden_info && $orden_info['division_cuenta'] == 1) {
        // Verificar si ya hay pagos registrados
        $stmt_pagos = $pdo->prepare("SELECT COUNT(*) FROM pagos_parciales WHERE orden_id = ?");
        $stmt_pagos->execute([$orden_id]);
        $tiene_pagos = $stmt_pagos->fetchColumn() > 0;
        
        if ($tiene_pagos) {
            // ⚠️ NO actualizar el total si ya hay pagos parciales registrados
            // Esto previene desincronización entre pagos y total
            $stmt_total = $pdo->prepare("SELECT total FROM ordenes WHERE id = ?");
            $stmt_total->execute([$orden_id]);
            return $stmt_total->fetchColumn();
        }
    }
    
    try {
        // Intentar con campo cancelado
        $total_query = $pdo->prepare("
            SELECT COALESCE(SUM((op.cantidad - COALESCE(op.cancelado, 0)) * p.precio), 0) as total
            FROM orden_productos op 
            JOIN productos p ON op.producto_id = p.id 
            WHERE op.orden_id = ?
        ");
        $total_query->execute([$orden_id]);
        $total = $total_query->fetchColumn() ?? 0;
    } catch (Exception $e) {
        // Sin campo cancelado
        $total_query = $pdo->prepare("
            SELECT SUM(op.cantidad * p.precio) as total
            FROM orden_productos op 
            JOIN productos p ON op.producto_id = p.id 
            WHERE op.orden_id = ?
        ");
        $total_query->execute([$orden_id]);
        $total = $total_query->fetchColumn() ?? 0;
    }
    
    $update_orden = $pdo->prepare("UPDATE ordenes SET total = ? WHERE id = ?");
    $update_orden->execute([$total, $orden_id]);
    
    return $total;
}

try {
    // Localizar el renglón exacto (orden_producto_id) y validar el cambio.
    // Los productos ya enviados a cocina/bar solo se reducen con el flujo de cancelación
    // (PIN o administrador) para que quede registro; aquí solo se pueden aumentar.
    if ($orden_producto_id > 0) {
        $stmt = $pdo->prepare("SELECT op.*, o.estado AS orden_estado FROM orden_productos op JOIN ordenes o ON o.id = op.orden_id WHERE op.id = ? AND op.orden_id = ?");
        $stmt->execute([$orden_producto_id, $orden_id]);
    } else {
        $stmt = $pdo->prepare("SELECT op.*, o.estado AS orden_estado FROM orden_productos op JOIN ordenes o ON o.id = op.orden_id WHERE op.orden_id = ? AND op.producto_id = ? ORDER BY op.id DESC LIMIT 1");
        $stmt->execute([$orden_id, $producto_id]);
    }
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        echo json_encode(['status' => 'error', 'msg' => 'El producto ya no está en la orden']);
        exit;
    }
    if ($row['orden_estado'] !== 'abierta') {
        echo json_encode(['status' => 'error', 'msg' => 'La orden ya no está abierta']);
        exit;
    }
    $orden_producto_id = (int)$row['id'];
    $actual = (int)$row['cantidad'];
    $comprometidas = (int)$row['preparado'] + (int)$row['cancelado'] + (int)$row['pendiente_cancelacion'];

    if ((int)$row['confirmado'] === 1 && $cantidad < $actual) {
        echo json_encode(['status' => 'error', 'code' => 'usar_cancelacion', 'cantidad' => $actual,
            'msg' => 'Este producto ya se envió a cocina/bar. Para quitar unidades usa «Cancelar».']);
        exit;
    }
    if ($cantidad > 0 && $cantidad < $comprometidas) {
        echo json_encode(['status' => 'error', 'cantidad' => $actual, 'msg' => "No puede ser menor a {$comprometidas} (preparadas o canceladas)."]);
        exit;
    }

    if ($cantidad <= 0) {
        $pdo->prepare("DELETE FROM orden_productos WHERE id = ? AND orden_id = ? AND confirmado = 0")->execute([$orden_producto_id, $orden_id]);
    } else {
        $pdo->prepare("UPDATE orden_productos SET cantidad = ? WHERE id = ? AND orden_id = ?")->execute([$cantidad, $orden_producto_id, $orden_id]);
    }

    // Actualizar el total de la orden
    $total = actualizarTotalOrden($pdo, $orden_id);

    echo json_encode(['status'=>'ok', 'success' => true, 'total' => $total]);
    
} catch (Exception $e) {
    error_log('actualizar_producto_orden: ' . $e->getMessage());
    echo json_encode(['status'=>'error', 'msg'=>'No se pudo actualizar el producto']);
}
?>