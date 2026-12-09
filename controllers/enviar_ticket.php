<?php
/**
 * Enviar ticket por correo al cliente.
 *
 *   POST controllers/enviar_ticket.php   { "orden_id": 123, "email": "cliente@correo.com" }
 *
 * El contenido es el mismo del ticket térmico (controllers/_ticket_comandos.php),
 * convertido a texto con formato (POS\Printing\EscPosText). Solo para órdenes cobradas.
 * Cada envío queda registrado en notificaciones_log (tipo EMAIL_TICKET).
 */
require_once __DIR__ . '/../auth-check.php';
require_once __DIR__ . '/../includes/ConfiguracionSistema.php';
require_once __DIR__ . '/../includes/EmailSender.php';

use POS\Printing\EscPosText;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$reply = static function (int $code, array $body): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $reply(405, ['success' => false, 'error' => 'Método no permitido']);
}
if (!hasPermission('ordenes', 'editar') && !hasPermission('ordenes', 'ver')) {
    $reply(403, ['success' => false, 'error' => 'Sin permiso para enviar tickets']);
}

$input = defined('TICKET_EMAIL_DRY_RUN')
    ? ($GLOBALS['ticketEmailInput'] ?? [])
    : (json_decode((string)file_get_contents('php://input'), true) ?: []);
$ordenId = filter_var($input['orden_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$email = trim((string)($input['email'] ?? ''));

if (!$ordenId) {
    $reply(400, ['success' => false, 'error' => 'Orden no válida']);
}
if ($email === '' || strlen($email) > 160 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $reply(422, ['success' => false, 'error' => 'Escribe un correo electrónico válido']);
}

$pdo = conexion();
$stmt = $pdo->prepare('SELECT o.id, o.codigo, o.estado, o.total, o.cerrada_en, m.nombre AS mesa FROM ordenes o LEFT JOIN mesas m ON m.id = o.mesa_id WHERE o.id = ?');
$stmt->execute([$ordenId]);
$orden = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$orden) {
    $reply(404, ['success' => false, 'error' => 'Orden no encontrada']);
}
if ($orden['estado'] !== 'cerrada') {
    $reply(409, ['success' => false, 'error' => 'Solo se puede enviar el ticket de una orden cobrada']);
}

// Límite anti-abuso: máximo 5 envíos por orden en 24 h
$asunto = 'Tu ticket · Orden #' . $orden['codigo'];
try {
    $c = $pdo->prepare("SELECT COUNT(*) FROM notificaciones_log WHERE tipo = 'EMAIL_TICKET' AND mensaje = ? AND fecha_envio > NOW() - INTERVAL 1 DAY");
    $c->execute([$asunto]);
    if ((int)$c->fetchColumn() >= 5) {
        $reply(429, ['success' => false, 'error' => 'Ya se envió este ticket varias veces hoy']);
    }
} catch (Throwable $e) {
    // Si no existe la tabla de bitácora, se continúa
}

// Contenido del ticket (mismo que la impresora)
$ticketOrdenId = $ordenId;
require __DIR__ . '/_ticket_comandos.php';
header('Content-Type: application/json; charset=utf-8');
if ($ticketBytes === null) {
    $reply(500, ['success' => false, 'error' => $ticketError]);
}
$lines = EscPosText::lines($ticketBytes);

$config = new ConfiguracionSistema($pdo);
$empresa = trim((string)$config->obtener('empresa_nombre', '')) ?: APP_NAME;
$direccion = trim((string)$config->obtener('empresa_direccion', ''));
$telefono = trim((string)$config->obtener('empresa_telefono', ''));
$logo = dirname(__DIR__) . '/assets/img/logo_pdf.jpg';

$e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$rows = '';
foreach ($lines as $l) {
    $text = $l['text'] === '' ? '&nbsp;' : $e($l['text']);
    $style = 'text-align:' . $l['align'] . ';white-space:pre;';
    if ($l['bold']) {
        $style .= 'font-weight:700;';
    }
    if ($l['wide'] || $l['tall']) {
        $style .= 'font-size:20px;line-height:30px;letter-spacing:1px;font-weight:700;';
    }
    $rows .= '<div style="' . $style . '">' . $text . '</div>';
}

$fecha = $orden['cerrada_en'] ? date('d/m/Y H:i', strtotime($orden['cerrada_en'])) : date('d/m/Y H:i');
$html = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $e($asunto) . '</title></head>'
    . '<body style="margin:0;padding:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1f2937">'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:24px 12px"><tr><td align="center">'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px">'
    . '<tr><td style="background:#3d6975;height:4px;border-radius:8px 8px 0 0"></td></tr>'
    . '<tr><td style="background:#ffffff;padding:28px 24px 8px;text-align:center">'
    . (is_file($logo) ? '<img src="cid:logo" alt="' . $e($empresa) . '" width="200" style="display:block;margin:0 auto 14px;max-width:200px;height:auto">' : '')
    . '<div style="font-size:20px;font-weight:700;color:#111827">¡Gracias por tu visita!</div>'
    . '<div style="font-size:14px;color:#6b7280;margin-top:6px">Este es el ticket de tu consumo en ' . $e($empresa) . '.</div>'
    . '</td></tr>'
    . '<tr><td style="background:#ffffff;padding:16px 24px">'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px"><tr>'
    . '<td style="padding:12px 14px;font-size:13px;color:#6b7280">Orden<br><strong style="color:#111827;font-size:14px">#' . $e($orden['codigo']) . '</strong></td>'
    . '<td style="padding:12px 14px;font-size:13px;color:#6b7280">Fecha<br><strong style="color:#111827;font-size:14px">' . $e($fecha) . '</strong></td>'
    . '<td style="padding:12px 14px;font-size:13px;color:#6b7280;text-align:right">Total<br><strong style="color:#059669;font-size:16px">$' . number_format((float)$orden['total'], 2) . '</strong></td>'
    . '</tr></table></td></tr>'
    . '<tr><td style="background:#ffffff;padding:4px 24px 24px">'
    . '<div style="border:1px dashed #d1d5db;border-radius:6px;padding:16px 12px;overflow-x:auto;text-align:center">'
    . '<div style="display:inline-block;text-align:left;font-family:\'Courier New\',Courier,monospace;font-size:12px;line-height:18px;color:#111827">' . $rows . '</div>'
    . '</div></td></tr>'
    . '<tr><td style="background:#ffffff;padding:0 24px 24px;border-radius:0 0 8px 8px;text-align:center;font-size:12px;color:#9ca3af">'
    . $e($empresa) . ($direccion ? '<br>' . $e($direccion) : '') . ($telefono ? '<br>Tel. ' . $e($telefono) : '')
    . '</td></tr>'
    . '<tr><td style="padding:14px 8px;text-align:center;font-size:11px;color:#9ca3af">Recibes este correo porque lo solicitaste al pagar. Este ticket no es un comprobante fiscal.</td></tr>'
    . '</table></td></tr></table></body></html>';

$text = "¡Gracias por tu visita a {$empresa}!\n\n" . EscPosText::plain($lines) . "\n\n"
    . $empresa . ($direccion ? "\n" . $direccion : '') . ($telefono ? "\nTel. " . $telefono : '')
    . "\n\nEste ticket no es un comprobante fiscal.";

if (defined('TICKET_EMAIL_DRY_RUN')) {
    // Pruebas: devuelve el contenido sin enviar
    $GLOBALS['ticketEmail'] = ['to' => $email, 'subject' => $asunto, 'html' => $html, 'text' => $text];
    $reply(200, ['success' => true, 'dry_run' => true]);
}

$sender = new EmailSender($pdo);
$result = $sender->enviarTicket($email, $asunto, $html, $text, is_file($logo) ? ['logo' => $logo] : []);
if (!$result['success']) {
    error_log('[enviar_ticket] Orden ' . $ordenId . ': ' . $result['error']);
    $reply(502, ['success' => false, 'error' => $result['mensaje'] . ' (Configuración → Email)']);
}

$reply(200, ['success' => true, 'message' => 'Ticket enviado a ' . $email]);
