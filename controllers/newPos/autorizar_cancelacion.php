<?php
/**
 * Autorizar una solicitud de cancelación con su PIN de 6 dígitos.
 * POST pin | codigo_pin, orden_id (opcional: desde la mesa, el PIN debe ser de esa orden)
 *
 * Se limita a 5 intentos fallidos por sesión cada 10 minutos (el PIN es corto).
 */
require_once __DIR__ . '/../../auth-check.php';

use POS\Orders\Cancellations;

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit;
}

$ventana = 600;
$maxFallos = 5;
$ahora = time();
$fallos = array_values(array_filter($_SESSION['pin_cancel_fallos'] ?? [], static fn($t) => $t > $ahora - $ventana));
if (count($fallos) >= $maxFallos) {
    $espera = (int)ceil(($fallos[0] + $ventana - $ahora) / 60);
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => "Demasiados PIN incorrectos. Espera {$espera} min o pide a un administrador que autorice desde su sesión."]);
    exit;
}

$pin = preg_replace('/\D/', '', (string)($_POST['pin'] ?? $_POST['codigo_pin'] ?? ''));
$userId = (int)(getUserInfo()['id'] ?? 0);

try {
    $res = (new Cancellations(conexion()))->authorize($userId, $pin, ((int)($_POST['orden_id'] ?? 0)) ?: null);
    unset($_SESSION['pin_cancel_fallos']);
    echo json_encode([
        'success' => true,
        'message' => "Cancelación autorizada: {$res['cantidad']} × {$res['producto']}",
        'data' => ['detalles' => $res],
        'nuevo_total' => number_format($res['nuevo_total'], 2),
    ]);
} catch (RuntimeException $e) {
    $fallos[] = $ahora;
    $_SESSION['pin_cancel_fallos'] = $fallos;
    $restantes = $maxFallos - count($fallos);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage() . ($restantes > 0 && $restantes < 3 ? " Te quedan {$restantes} intento(s)." : ''),
    ]);
} catch (Throwable $e) {
    error_log('autorizar_cancelacion: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'No se pudo autorizar. Intenta de nuevo.']);
}
