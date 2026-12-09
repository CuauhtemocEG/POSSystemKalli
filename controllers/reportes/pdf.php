<?php
/**
 * Reportes PDF — endpoint único.
 *
 *   controllers/reportes/pdf.php?tipo=ventas|productos|ordenes|promociones
 *                               &fecha_desde=Y-m-d&fecha_hasta=Y-m-d[&descargar=1]
 *
 * Por defecto se entrega "inline" para verse en el visor de Reportes;
 * con descargar=1 se envía como archivo adjunto.
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../../conexion.php';

use POS\Reports\Pdf\ReportBuilder;
use POS\Reports\SalesReport;

$type = (string)($_GET['tipo'] ?? 'ventas');
if (!isset(ReportBuilder::TYPES[$type])) {
    http_response_code(400);
    exit('Tipo de reporte no válido');
}

try {
    $pdo = conexion();
    $report = new SalesReport($pdo, APP_TIMEZONE);
    $today = $report->today()->format('Y-m-d');
    $from = SalesReport::validDate($_GET['fecha_desde'] ?? null, $today);
    $to = SalesReport::validDate($_GET['fecha_hasta'] ?? null, $from);
    if ($to < $from) {
        [$from, $to] = [$to, $from];
    }
    // Límite razonable: un año por reporte
    if ((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days > 366) {
        http_response_code(400);
        exit('El rango máximo para un reporte PDF es de un año');
    }

    // Datos del negocio (Configuración → Empresa)
    $company = ['nombre' => APP_NAME];
    try {
        $rows = $pdo->query("SELECT clave, valor FROM configuracion WHERE clave IN ('empresa_nombre','empresa_direccion','empresa_telefono','empresa_email','empresa_rfc')")->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($rows as $k => $v) {
            if (trim((string)$v) !== '') {
                $company[substr($k, 8)] = trim((string)$v);
            }
        }
    } catch (Throwable $e) {
        // Sin tabla de configuración: se usa APP_NAME
    }

    $user = $_SESSION['user_data'] ?? [];
    $builder = new ReportBuilder($report, $from, $to, [
        'company'     => $company,
        'generatedBy' => (string)($user['nombre'] ?? $user['username'] ?? ''),
        'logo'        => dirname(__DIR__, 2) . '/assets/img/logo_pdf.jpg',
    ]);
    $pdf = $builder->build($type);
    $content = $pdf->Output('S');
} catch (Throwable $e) {
    error_log('[reportes/pdf] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    exit('No se pudo generar el reporte' . (APP_DEBUG ? ': ' . htmlspecialchars($e->getMessage()) : ''));
}

$filename = ReportBuilder::TYPES[$type][1] . '_' . $from . ($from !== $to ? '_a_' . $to : '') . '.pdf';
$disposition = !empty($_GET['descargar']) ? 'attachment' : 'inline';

header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
header('Content-Length: ' . strlen($content));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $content;
