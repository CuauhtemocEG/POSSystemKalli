<?php
/**
 * Genera los comandos ESC/POS del ticket de una orden SIN imprimir.
 *
 * Debe incluirse en el ámbito global (imprimir_termica.php usa "global $pdo"):
 *   $ticketOrdenId = 123;
 *   require __DIR__ . '/_ticket_comandos.php';
 *   // → $ticketBytes (string|null) y $ticketError (string|null)
 *
 * Usa el mismo generador que la impresora (controllers/imprimir_termica.php, tipo "ticket"),
 * así la vista previa y el correo muestran exactamente lo que sale en papel.
 */
if (!defined('TICKET_PREVIEW')) {
    define('TICKET_PREVIEW', true);
}
$GLOBALS['ticketPreviewInput'] = ['tipo' => 'ticket', 'orden_id' => (int)$ticketOrdenId];

ob_start();
require __DIR__ . '/imprimir_termica.php';
$ticketRaw = json_decode((string)ob_get_clean(), true);
header_remove('Content-Type');

$ticketBytes = null;
$ticketError = null;
if (is_array($ticketRaw) && !empty($ticketRaw['success']) && !empty($ticketRaw['comandos'])) {
    $ticketBytes = base64_decode($ticketRaw['comandos']);
} else {
    $ticketError = $ticketRaw['error'] ?? 'No se pudo generar el ticket';
}
unset($ticketRaw);
