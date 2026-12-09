<?php
/**
 * Vista previa del ticket térmico (auditoría).
 *
 *   GET controllers/ticket_preview.php?orden_id=N
 *
 * Genera exactamente los mismos comandos ESC/POS que controllers/imprimir_termica.php
 * (tipo "ticket") pero NO los envía a la impresora: los devuelve en base64 junto con
 * el ancho de papel configurado para que js/ticket-preview.js los dibuje.
 * Solo lectura: no modifica la orden ni imprime nada.
 */
require_once __DIR__ . '/../auth-check.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');

if (!hasPermission('ordenes', 'ver') && !hasPermission('reportes', 'ver')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Sin permiso para ver tickets']);
    exit;
}

$ordenId = filter_var($_GET['orden_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$ordenId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Orden no válida']);
    exit;
}

// Mismos comandos que la impresora, sin imprimir
$ticketOrdenId = $ordenId;
require __DIR__ . '/_ticket_comandos.php';
header('Content-Type: application/json; charset=utf-8');

if ($ticketBytes === null) {
    http_response_code(str_contains((string)$ticketError, 'no encontrada') ? 404 : 500);
    echo json_encode(['success' => false, 'error' => $ticketError]);
    exit;
}

$info = [];
$paper = 80;
try {
    $stmt = $pdo->prepare('SELECT o.codigo, o.estado, o.creada_en, o.cerrada_en, m.nombre AS mesa FROM ordenes o LEFT JOIN mesas m ON m.id = o.mesa_id WHERE o.id = ?');
    $stmt->execute([$ordenId]);
    $info = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $paper = (int)($pdo->query("SELECT valor FROM configuracion WHERE clave = 'ancho_papel'")->fetchColumn() ?: 80);
} catch (Throwable $e) {
    // Datos informativos opcionales
}

echo json_encode([
    'success'    => true,
    'comandos'   => base64_encode($ticketBytes),
    'ancho_papel'=> in_array($paper, [58, 80], true) ? $paper : 80,
    'orden'      => [
        'id'         => $ordenId,
        'codigo'     => $info['codigo'] ?? '',
        'mesa'       => $info['mesa'] ?? '',
        'estado'     => $info['estado'] ?? '',
        'creada_en'  => $info['creada_en'] ?? null,
        'cerrada_en' => $info['cerrada_en'] ?? null,
    ],
    'generado'   => date('c'),
], JSON_UNESCAPED_UNICODE);
