<?php
/**
 * Exporta a CSV el historial de cancelaciones (Autorizaciones → Historial).
 * Solo administrador. Mismos filtros por GET que la vista. No incluye PINs.
 */
require_once __DIR__ . '/../auth-check.php';

use POS\Orders\Cancellations;

if ((getUserInfo()['rol'] ?? '') !== 'administrador') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Solo el administrador puede exportar el historial de cancelaciones.');
}

$fecha = static fn($v, $def) => (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v)) ? $v : $def;
$hoy = date('Y-m-d');
$desde = $fecha($_GET['desde'] ?? null, date('Y-m-d', strtotime('-6 days')));
$hasta = $fecha($_GET['hasta'] ?? null, $hoy);
if ($desde > $hasta) [$desde, $hasta] = [$hasta, $desde];
if (strtotime($hasta) - strtotime($desde) > 366 * 86400) $desde = date('Y-m-d', strtotime($hasta . ' -366 days'));

$filtros = [
    'desde' => $desde,
    'hasta' => $hasta,
    'estado' => array_key_exists($_GET['estado'] ?? '', Cancellations::ESTADOS) ? $_GET['estado'] : '',
    'solicito' => max(0, (int)($_GET['solicito'] ?? 0)),
    'resolvio' => max(0, (int)($_GET['resolvio'] ?? 0)),
    'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80),
];

try {
    $filas = (new Cancellations(conexion()))->history($filtros);
} catch (Throwable $e) {
    error_log('cancelaciones_csv: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('No se pudo generar el archivo.');
}

// Evita que Excel interprete celdas como fórmulas
$celda = static function ($v): string {
    $v = (string)($v ?? '');
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
};

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="cancelaciones_' . $desde . '_' . $hasta . '.csv"');
header('Cache-Control: private, no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel lea los acentos
fputcsv($out, ['Fecha', 'Tipo', 'Resultado', 'Mesa', 'Orden', 'Cantidad', 'Producto', 'Importe', 'Solicitó', 'Motivo',
    'Autorizó / resolvió', 'Resuelto en', 'Tiempo de respuesta (s)', 'Vencía', 'Nota']);
foreach ($filas as $r) {
    fputcsv($out, array_map($celda, [
        $r['fecha'],
        $r['tipo'] === 'pin' ? 'Solicitud con PIN' : 'Acción directa',
        Cancellations::ESTADOS[$r['estado']] ?? $r['estado'],
        $r['mesa'],
        $r['orden_codigo'],
        $r['cantidad'],
        $r['producto'],
        $r['importe'] !== null ? number_format((float)$r['importe'], 2, '.', '') : '',
        $r['solicito'],
        $r['motivo'],
        $r['estado'] === 'expirada' ? '' : $r['resolvio'],
        $r['resuelto_en'],
        $r['responde_seg'],
        $r['expira'],
        $r['nota'],
    ]));
}
fclose($out);
