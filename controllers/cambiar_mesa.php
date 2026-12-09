<?php
/**
 * Controlador: Cambiar Mesa
 *
 * Permite mover la orden abierta de una mesa (origen) a otra mesa
 * disponible (destino), sin necesidad de cerrar y crear una orden nueva.
 *
 * Uso típico: el cliente se cambia de mesa (ej. de A-1 a A-2) y el
 * mesero actualiza la asignación directamente desde la vista de mesas.
 *
 * POST /controllers/cambiar_mesa.php
 *   mesa_origen_id  (int, requerido) - Mesa que actualmente tiene la orden
 *   mesa_destino_id (int, requerido) - Mesa libre a la que se moverá la orden
 */

require_once '../auth-check.php';
require_once '../conexion.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

// 'cambiar' = mover una orden entre mesas (administrador, mesero y cajero)
if (!hasPermission('mesas', 'cambiar')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'No tienes permiso para cambiar mesas']);
    exit;
}

$mesaOrigenId = intval($_POST['mesa_origen_id'] ?? 0);
$mesaDestinoId = intval($_POST['mesa_destino_id'] ?? 0);

if ($mesaOrigenId <= 0 || $mesaDestinoId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Debes indicar la mesa de origen y la mesa destino']);
    exit;
}

if ($mesaOrigenId === $mesaDestinoId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Selecciona una mesa diferente a la actual']);
    exit;
}

$pdo = null;

try {
    $pdo = conexion();
    $pdo->beginTransaction();

    // Bloquear la mesa de origen y su orden abierta (si existe) para evitar condiciones de carrera
    $stmtOrigen = $pdo->prepare("
        SELECT m.id, m.nombre, o.id AS orden_id
        FROM mesas m
        LEFT JOIN ordenes o ON o.mesa_id = m.id AND o.estado = 'abierta'
        WHERE m.id = ?
        FOR UPDATE
    ");
    $stmtOrigen->execute([$mesaOrigenId]);
    $origen = $stmtOrigen->fetch(PDO::FETCH_ASSOC);

    if (!$origen) {
        throw new Exception('La mesa de origen no existe');
    }

    if (empty($origen['orden_id'])) {
        throw new Exception('La mesa seleccionada ya no tiene una orden abierta');
    }

    // Bloquear la mesa destino y verificar que esté disponible
    $stmtDestino = $pdo->prepare("
        SELECT m.id, m.nombre,
               (SELECT COUNT(*) FROM ordenes o WHERE o.mesa_id = m.id AND o.estado = 'abierta') AS ordenes_abiertas
        FROM mesas m
        WHERE m.id = ?
        FOR UPDATE
    ");
    $stmtDestino->execute([$mesaDestinoId]);
    $destino = $stmtDestino->fetch(PDO::FETCH_ASSOC);

    if (!$destino) {
        throw new Exception('La mesa destino no existe');
    }

    if ((int)$destino['ordenes_abiertas'] > 0) {
        throw new Exception('La mesa destino ya está ocupada por otra orden');
    }

    $ordenId = (int)$origen['orden_id'];

    $pdo->prepare("UPDATE ordenes SET mesa_id = ? WHERE id = ?")
        ->execute([$mesaDestinoId, $ordenId]);

    $pdo->prepare("UPDATE mesas SET estado = 'cerrada' WHERE id = ?")
        ->execute([$mesaDestinoId]);

    $pdo->prepare("UPDATE mesas SET estado = 'disponible' WHERE id = ?")
        ->execute([$mesaOrigenId]);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'orden_id' => $ordenId,
        'mesa_origen_id' => $mesaOrigenId,
        'mesa_origen_nombre' => $origen['nombre'],
        'mesa_destino_id' => $mesaDestinoId,
        'mesa_destino_nombre' => $destino['nombre'],
        'message' => 'Orden movida de "' . $origen['nombre'] . '" a "' . $destino['nombre'] . '"'
    ]);
} catch (Exception $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
