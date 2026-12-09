<?php
/**
 * Protección común de los reportes PDF:
 *  - exige una sesión válida con permiso de reportes
 *  - valida fecha_desde / fecha_hasta (Y-m-d) ANTES de que los scripts las usen,
 *    ya que los reportes heredados las interpolan en SQL.
 */
require_once __DIR__ . '/../../auth-check.php';

if (!hasPermission('reportes', 'ver')) {
    http_response_code(403);
    exit('Sin permiso para ver reportes');
}

foreach (['fecha_desde', 'fecha_hasta'] as $param) {
    if (!isset($_GET[$param])) {
        continue;
    }
    $value = (string) $_GET[$param];
    $parts = explode('-', $value);
    $valid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0]);
    if (!$valid) {
        http_response_code(400);
        exit('Fecha inválida: ' . htmlspecialchars($param));
    }
}

// Montos numéricos que la vista envía para el corte de caja
foreach (['efectivo', 'debito', 'credito', 'transferencia', 'tarjeta'] as $param) {
    if (isset($_GET[$param])) {
        $_GET[$param] = (string) (float) $_GET[$param];
    }
}
