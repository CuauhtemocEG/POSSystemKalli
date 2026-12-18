<?php
/**
 * reportes.php — Reportes de ventas
 *
 * Conserva todo el contenido del reporte anterior (deprecated/views_old/reportes-old.php):
 * resumen con promociones, ventas hoy/semana/mes, corte de caja por método de pago,
 * ventas por día, top productos, ventas por mesa, promociones aplicadas, órdenes
 * activas, órdenes cerradas, reportes PDF y cierre rápido del día.
 *
 * Nuevo: comparativa semanal lunes–domingo contra la semana anterior, con gráficas.
 *
 * Datos: POS\Reports\SalesReport (src/Reports/SalesReport.php)
 * Parámetros: fecha_desde, fecha_hasta (Y-m-d), semana (lunes Y-m-d), pc (página de órdenes cerradas)
 */

use POS\Reports\SalesReport;

if (!isset($pdo)) {
    echo '<div class="ui-alert">PDO no está configurado</div>';
    return;
}

$report = new SalesReport($pdo, APP_TIMEZONE);
$today = $report->today();
$todayStr = $today->format('Y-m-d');

// ── Rango seleccionado ──────────────────────────────────────
$desde = SalesReport::validDate($_GET['fecha_desde'] ?? null, $todayStr);
$hasta = SalesReport::validDate($_GET['fecha_hasta'] ?? null, $desde);
if ($hasta < $desde) {
    [$desde, $hasta] = [$hasta, $desde];
}

$thisMonday = $report->mondayOf($today);
$presets = [
    'hoy'        => ['Hoy', $todayStr, $todayStr],
    'ayer'       => ['Ayer', $today->modify('-1 day')->format('Y-m-d'), $today->modify('-1 day')->format('Y-m-d')],
    'semana'     => ['Esta semana', $thisMonday->format('Y-m-d'), $thisMonday->modify('+6 days')->format('Y-m-d')],
    'semana_ant' => ['Semana pasada', $thisMonday->modify('-7 days')->format('Y-m-d'), $thisMonday->modify('-1 day')->format('Y-m-d')],
    'mes'        => ['Este mes', $today->format('Y-m-01'), $today->format('Y-m-t')],
    'mes_ant'    => ['Mes pasado', $today->modify('first day of last month')->format('Y-m-d'), $today->modify('last day of last month')->format('Y-m-d')],
];
$activePreset = null;
foreach ($presets as $key => [$label, $pFrom, $pTo]) {
    if ($pFrom === $desde && $pTo === $hasta) {
        $activePreset = $key;
        break;
    }
}
$rangeLabel = $desde === $hasta
    ? date('d/m/Y', strtotime($desde))
    : date('d/m/Y', strtotime($desde)) . ' – ' . date('d/m/Y', strtotime($hasta));
if ($activePreset) {
    $rangeLabel = $presets[$activePreset][0] . ' · ' . $rangeLabel;
}

// ── Semana comercial (lunes–domingo) ────────────────────────
$weekStart = $report->mondayOf($report->date(SalesReport::validDate($_GET['semana'] ?? null, $hasta)));

$url = function (array $changes = []) use ($desde, $hasta, $weekStart): string {
    $params = array_merge([
        'page' => 'reportes',
        'fecha_desde' => $desde,
        'fecha_hasta' => $hasta,
        'semana' => $weekStart->format('Y-m-d'),
    ], $changes);
    return '?' . http_build_query(array_filter($params, static fn($v) => $v !== null && $v !== ''));
};

try {
    $weekFrom     = $thisMonday->format('Y-m-d');
    $weekTo       = $thisMonday->modify('+6 days')->format('Y-m-d');
    $summary      = $report->summary($desde, $hasta);
    $openCount    = $report->openOrdersCount();
    $todaySum     = $report->summary($todayStr, $todayStr);
    $weekSum      = $report->summary($weekFrom, $weekTo);
    $monthSum     = $report->summary($today->format('Y-m-01'), $today->format('Y-m-t'));
    $methods      = $report->paymentMethods($desde, $hasta);
    $methodsToday = $report->paymentMethods($todayStr, $todayStr);
    $methodsWeek  = $report->paymentMethods($weekFrom, $weekTo);
    $methodsMonth = $report->paymentMethods($today->format('Y-m-01'), $today->format('Y-m-t'));
    $week         = $report->weekComparison($weekStart);
    $daily        = $report->dailySales($desde, $hasta);
    $hourly       = $report->hourlySales($desde, $hasta);
    $topProducts  = $report->topProducts($desde, $hasta, REPORTES_TOP_PRODUCTS);
    $byTable      = $report->salesByTable($desde, $hasta);
    $promos       = $report->appliedPromotions($desde, $hasta);
    $discounts    = $report->discountSummary($desde, $hasta);
    $promoOrders  = $report->promotionOrders($desde, $hasta);
    $manualOrders = $report->manualDiscountOrders($desde, $hasta);
    $manualByPct  = $report->manualDiscountsByPercent($desde, $hasta);
    $openOrders   = $report->openOrders();
    $closedPage   = max(1, (int)($_GET['pc'] ?? 1));
    $closed       = $report->closedOrders($desde, $hasta, $closedPage, REPORTES_CLOSED_PER_PAGE);
    $byType       = $report->productsByType($desde, $hasta);
    // Auditoría de cancelaciones: solo administrador (igual que la bitácora de Autorizaciones)
    $cancels      = (($userInfo['rol'] ?? '') === 'administrador') ? $report->cancellations($desde, $hasta) : null;
} catch (Throwable $e) {
    error_log('[reportes] ' . $e->getMessage());
    echo '<div class="ui-alert">No se pudieron cargar los reportes. ' . (APP_DEBUG ? htmlspecialchars($e->getMessage()) : 'Intenta de nuevo.') . '</div>';
    return;
}

// ── Helpers de presentación ─────────────────────────────────
$money = static fn($v): string => '$' . number_format((float)$v, 2);
$delta = static function (?float $pct): string {
    if ($pct === null) {
        return '<span class="ui-delta is-flat" title="Sin ventas en el período de comparación">— sin base</span>';
    }
    $cls = $pct > 0.05 ? 'is-up' : ($pct < -0.05 ? 'is-down' : 'is-flat');
    $icon = $pct > 0.05 ? 'bi-arrow-up-right' : ($pct < -0.05 ? 'bi-arrow-down-right' : 'bi-dash');
    return '<span class="ui-delta ' . $cls . '"><i class="bi ' . $icon . '"></i>' . number_format(abs($pct), 1) . '%</span>';
};
$methodIcons = ['efectivo' => 'bi-cash-coin', 'debito' => 'bi-credit-card', 'credito' => 'bi-credit-card-2-front', 'transferencia' => 'bi-bank', 'tarjeta' => 'bi-credit-card'];
$methodsTotal = array_sum(array_column($methods, 'total')) ?: 1;
$closedPages = max(1, (int)ceil($closed['total'] / REPORTES_CLOSED_PER_PAGE));
$maxTable = max(array_map('floatval', array_column($byTable, 'total')) ?: [0]) ?: 1;
$weekLabel = static fn(array $w): string => date('d/m', strtotime($w['desde'])) . ' – ' . date('d/m', strtotime($w['hasta']));

// Reportes PDF (controllers/reportes/pdf.php) del rango seleccionado
$pdfRange = ['desde' => $desde, 'hasta' => $hasta, 'label' => $rangeLabel];

// Datos para gráficas
$methodKeys = array_keys($week['actual']['metodos'] + $week['anterior']['metodos']);
$chartData = [
    'weekDays'     => SalesReport::WEEKDAYS,
    'weekLabels'   => ['actual' => 'Semana ' . $weekLabel($week['actual']), 'anterior' => 'Semana ' . $weekLabel($week['anterior'])],
    'weekSales'    => [array_column($week['actual']['dias'], 'total'), array_column($week['anterior']['dias'], 'total')],
    'weekOrders'   => [array_column($week['actual']['dias'], 'ordenes'), array_column($week['anterior']['dias'], 'ordenes')],
    'weekHours'    => [array_column($week['actual']['hours'], 'total'), array_column($week['anterior']['hours'], 'total')],
    'methodLabels' => array_map(static fn($k) => SalesReport::PAYMENT_LABELS[$k] ?? ucfirst($k), $methodKeys),
    'methodWeek'   => [
        array_map(static fn($k) => $week['actual']['metodos'][$k]['total'] ?? 0, $methodKeys),
        array_map(static fn($k) => $week['anterior']['metodos'][$k]['total'] ?? 0, $methodKeys),
    ],
    'dailyLabels'  => array_map(static fn($d) => date('d/m', strtotime($d['fecha'])), $daily),
    'dailySales'   => array_column($daily, 'total'),
    'dailyOrders'  => array_column($daily, 'ordenes'),
    'hourly'       => array_column($hourly, 'total'),
    'hourlyOrders' => array_column($hourly, 'ordenes'),
    'singleDay'    => $desde === $hasta,
];
?>

<div class="ui-page" id="reportes">

    <!-- Encabezado -->
    <div class="app-actionbar">
        <span class="app-actionbar-label"><i class="bi bi-calendar3"></i> <?= htmlspecialchars($rangeLabel) ?></span>
        <div class="ui-actions">
            <button type="button" class="ui-btn ui-btn--success" onclick="Reportes.abrirCierre()">
                <i class="bi bi-cash-stack"></i> Cierre rápido
            </button>
            <button type="button" class="ui-btn ui-btn--primary" onclick="ReportesPdf.abrir()">
                <i class="bi bi-file-earmark-pdf"></i> Reportes PDF
            </button>
        </div>
    </div>

    <!-- Filtros -->
    <section class="ui-card">
        <div class="ui-card-body" style="display:flex;flex-direction:column;gap:14px">
            <nav class="ui-segmented" aria-label="Períodos rápidos">
                <?php foreach ($presets as $key => [$label, $pFrom, $pTo]): ?>
                    <a href="<?= htmlspecialchars($url(['fecha_desde' => $pFrom, 'fecha_hasta' => $pTo, 'semana' => null])) ?>"
                       class="<?= $activePreset === $key ? 'is-active' : '' ?>"><?= $label ?></a>
                <?php endforeach; ?>
            </nav>
            <form class="ui-filter" method="get">
                <input type="hidden" name="page" value="reportes">
                <div class="ui-field">
                    <label for="fecha-desde">Desde</label>
                    <input class="ui-input" type="date" id="fecha-desde" name="fecha_desde" value="<?= $desde ?>">
                </div>
                <div class="ui-field">
                    <label for="fecha-hasta">Hasta</label>
                    <input class="ui-input" type="date" id="fecha-hasta" name="fecha_hasta" value="<?= $hasta ?>">
                </div>
                <button class="ui-btn ui-btn--primary" type="submit"><i class="bi bi-funnel"></i> Aplicar</button>
                <a class="ui-btn" href="?page=reportes"><i class="bi bi-arrow-counterclockwise"></i> Limpiar</a>
            </form>
        </div>
    </section>

    <!-- Resumen del período: subtotal − promociones = total cobrado -->
    <div class="ui-section-title">
        <h2>Análisis de ventas</h2>
        <p><?= htmlspecialchars($rangeLabel) ?> · órdenes cerradas</p>
    </div>
    <section class="ui-equation">
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Total de venta</p>
                <p class="ui-stat-value"><?= $money($summary['subtotal']) ?></p>
                <p class="ui-stat-hint">Antes de promociones</p>
            </div>
            <span class="ui-stat-icon ui-tone-accent"><i class="bi bi-receipt"></i></span>
        </div>
        <div class="ui-equation-op">−</div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Descuentos</p>
                <p class="ui-stat-value"><?= $money($summary['descuento']) ?></p>
                <p class="ui-stat-hint">
                    Promociones <?= $money($discounts['promo_monto']) ?> · Manuales <?= $money($discounts['manual_monto']) ?><?= $discounts['otros_monto'] > 0 ? ' · Otros ' . $money($discounts['otros_monto']) : '' ?>
                    · <?= $summary['subtotal'] > 0 ? number_format($summary['descuento'] / $summary['subtotal'] * 100, 1) : '0.0' ?>% de la venta
                </p>
            </div>
            <span class="ui-stat-icon ui-tone-warning"><i class="bi bi-gift"></i></span>
        </div>
        <div class="ui-equation-op">=</div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Total real cobrado</p>
                <p class="ui-stat-value"><?= $money($summary['total']) ?></p>
                <p class="ui-stat-hint"><?= (int)$summary['ordenes'] ?> órdenes · ticket <?= $money($summary['ticket']) ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-success"><i class="bi bi-cash-stack"></i></span>
        </div>
    </section>

    <section class="ui-stats" aria-label="Panorama">
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Órdenes activas</p>
                <p class="ui-stat-value"><?= $openCount ?></p>
                <p class="ui-stat-hint">Abiertas en este momento</p>
            </div>
            <span class="ui-stat-icon ui-tone-danger"><i class="bi bi-hourglass-split"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Ventas hoy</p>
                <p class="ui-stat-value"><?= $money($todaySum['total']) ?></p>
                <p class="ui-stat-hint"><?= (int)$todaySum['ordenes'] ?> órdenes · desc. <?= $money($todaySum['descuento']) ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-success"><i class="bi bi-calendar-day"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Esta semana (lun–dom)</p>
                <p class="ui-stat-value"><?= $money($weekSum['total']) ?></p>
                <p class="ui-stat-hint"><?= (int)$weekSum['ordenes'] ?> órdenes · desc. <?= $money($weekSum['descuento']) ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-accent"><i class="bi bi-calendar-week"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Este mes</p>
                <p class="ui-stat-value"><?= $money($monthSum['total']) ?></p>
                <p class="ui-stat-hint"><?= (int)$monthSum['ordenes'] ?> órdenes · desc. <?= $money($monthSum['descuento']) ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-warning"><i class="bi bi-calendar-month"></i></span>
        </div>
    </section>

    <!-- Comparativa semanal lunes–domingo -->
    <div class="ui-section-title" id="semanal">
        <h2>Comparativa semanal (lunes a domingo)</h2>
        <div class="ui-actions">
            <a class="ui-btn ui-btn--icon" href="<?= htmlspecialchars($url(['semana' => $weekStart->modify('-7 days')->format('Y-m-d')])) ?>#semanal" aria-label="Semana anterior"><i class="bi bi-chevron-left"></i></a>
            <span class="ui-badge ui-badge--info"><?= $weekLabel($week['actual']) ?> vs <?= $weekLabel($week['anterior']) ?></span>
            <a class="ui-btn ui-btn--icon" href="<?= htmlspecialchars($url(['semana' => $weekStart->modify('+7 days')->format('Y-m-d')])) ?>#semanal" aria-label="Semana siguiente"><i class="bi bi-chevron-right"></i></a>
        </div>
    </div>
    <section class="ui-stats" style="grid-template-columns:repeat(auto-fit,minmax(200px,1fr))">
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Ventas de la semana</p>
                <p class="ui-stat-value"><?= $money($week['actual']['total']) ?></p>
                <p class="ui-stat-hint"><?= $delta($week['variacion']['total']) ?> vs <?= $money($week['anterior']['total']) ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-success"><i class="bi bi-cash-stack"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Órdenes</p>
                <p class="ui-stat-value"><?= (int)$week['actual']['ordenes'] ?></p>
                <p class="ui-stat-hint"><?= $delta($week['variacion']['ordenes']) ?> vs <?= (int)$week['anterior']['ordenes'] ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-accent"><i class="bi bi-receipt"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Ticket promedio</p>
                <p class="ui-stat-value"><?= $money($week['actual']['ticket']) ?></p>
                <p class="ui-stat-hint"><?= $delta($week['variacion']['ticket']) ?> vs <?= $money($week['anterior']['ticket']) ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-warning"><i class="bi bi-graph-up"></i></span>
        </div>
    </section>

    <div class="ui-grid-2">
        <section class="ui-card">
            <div class="ui-card-header"><h2>Ventas por día</h2><small>Lunes a domingo</small></div>
            <div class="ui-card-body"><div class="ui-chart"><canvas id="chart-week-sales" role="img" aria-label="Ventas por día, semana actual contra anterior"></canvas></div></div>
        </section>
        <section class="ui-card">
            <div class="ui-card-header"><h2>Órdenes por día</h2><small>Lunes a domingo</small></div>
            <div class="ui-card-body"><div class="ui-chart"><canvas id="chart-week-orders" role="img" aria-label="Órdenes por día, semana actual contra anterior"></canvas></div></div>
        </section>
        <section class="ui-card">
            <div class="ui-card-header"><h2>Métodos de pago</h2><small>Semana actual vs anterior</small></div>
            <div class="ui-card-body"><div class="ui-chart"><canvas id="chart-week-methods" role="img" aria-label="Métodos de pago por semana"></canvas></div></div>
        </section>
        <section class="ui-card">
            <div class="ui-card-header"><h2>Ventas por hora</h2><small>Acumulado de cada semana</small></div>
            <div class="ui-card-body"><div class="ui-chart"><canvas id="chart-week-hours" role="img" aria-label="Ventas por hora, semana actual contra anterior"></canvas></div></div>
        </section>
    </div>

    <section class="ui-card">
        <div class="ui-card-header"><h2>Detalle semanal</h2><small>Cada día contra el mismo día de la semana anterior</small></div>
        <div class="ui-table-wrap">
            <table class="ui-table ui-table--stack">
                <thead>
                    <tr>
                        <th>Día</th>
                        <th class="is-num">Ventas</th>
                        <th class="is-num">Semana anterior</th>
                        <th>Variación</th>
                        <th class="is-num">Órdenes</th>
                        <th class="is-num">Ticket</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($week['actual']['dias'] as $i => $d):
                        $prev = $week['anterior']['dias'][$i];
                        $pct = $prev['total'] > 0 ? ($d['total'] - $prev['total']) / $prev['total'] * 100 : ($d['total'] > 0 ? null : 0.0);
                    ?>
                        <tr>
                            <td data-label="Día" class="is-strong"><span><?= $d['dia'] ?> <span class="is-muted"><?= date('d/m', strtotime($d['fecha'])) ?></span></span></td>
                            <td data-label="Ventas" class="is-num is-strong"><?= $money($d['total']) ?></td>
                            <td data-label="Semana anterior" class="is-num is-muted"><?= $money($prev['total']) ?></td>
                            <td data-label="Variación"><?= $delta($pct) ?></td>
                            <td data-label="Órdenes" class="is-num"><span><?= (int)$d['ordenes'] ?> <span class="is-muted">/ <?= (int)$prev['ordenes'] ?></span></span></td>
                            <td data-label="Ticket" class="is-num"><?= $money($d['ticket']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Corte de caja: métodos de pago del rango -->
    <div class="ui-section-title">
        <h2>Corte de caja por método de pago</h2>
        <p><?= htmlspecialchars($rangeLabel) ?> · incluye cuentas divididas</p>
    </div>
    <section class="ui-stats" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr))">
        <?php foreach ($methods as $m): $pct = round($m['total'] / $methodsTotal * 100); ?>
            <div class="ui-stat" style="flex-direction:column;align-items:stretch">
                <div style="display:flex;justify-content:space-between;gap:8px">
                    <div>
                        <p class="ui-stat-label"><?= htmlspecialchars($m['nombre']) ?></p>
                        <p class="ui-stat-value"><?= $money($m['total']) ?></p>
                        <p class="ui-stat-hint"><?= $m['ordenes'] ?> pagos</p>
                    </div>
                    <span class="ui-stat-icon ui-tone-accent"><i class="bi <?= $methodIcons[$m['metodo']] ?? 'bi-wallet2' ?>"></i></span>
                </div>
                <div class="ui-bar"><div class="ui-bar-track"><div class="ui-bar-fill" style="width:<?= $pct ?>%"></div></div><span class="ui-bar-value"><?= $pct ?>%</span></div>
            </div>
        <?php endforeach; ?>
    </section>

    <div class="ui-grid-2">
        <section class="ui-card">
            <div class="ui-card-header"><h2>Estadísticas por método</h2><small><?= htmlspecialchars($rangeLabel) ?></small></div>
            <div class="ui-table-wrap">
                <table class="ui-table ui-table--stack">
                    <thead><tr><th>Método</th><th class="is-num">Pagos</th><th class="is-num">Total</th><th class="is-num">Promedio</th><th class="is-num">Mín / Máx</th></tr></thead>
                    <tbody>
                        <?php foreach ($methods as $m): ?>
                            <tr>
                                <td data-label="Método" class="is-strong"><?= htmlspecialchars($m['nombre']) ?></td>
                                <td data-label="Pagos" class="is-num"><?= $m['ordenes'] ?></td>
                                <td data-label="Total" class="is-num is-strong"><?= $money($m['total']) ?></td>
                                <td data-label="Promedio" class="is-num"><?= $money($m['promedio']) ?></td>
                                <td data-label="Mín / Máx" class="is-num is-muted"><?= $money($m['minimo']) ?> / <?= $money($m['maximo']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <section class="ui-card">
            <div class="ui-card-header"><h2>Comparativa por período</h2><small>Hoy · semana (lun–dom) · mes</small></div>
            <div class="ui-table-wrap">
                <table class="ui-table ui-table--stack">
                    <thead><tr><th>Método</th><th class="is-num">Hoy</th><th class="is-num">Semana</th><th class="is-num">Mes</th></tr></thead>
                    <tbody>
                        <?php foreach ($methodsMonth as $key => $m): ?>
                            <tr>
                                <td data-label="Método" class="is-strong"><?= htmlspecialchars($m['nombre']) ?></td>
                                <td data-label="Hoy" class="is-num"><?= $money($methodsToday[$key]['total'] ?? 0) ?></td>
                                <td data-label="Semana" class="is-num"><?= $money($methodsWeek[$key]['total'] ?? 0) ?></td>
                                <td data-label="Mes" class="is-num is-strong"><?= $money($m['total']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <!-- Rendimiento del rango -->
    <div class="ui-section-title">
        <h2>Rendimiento de ventas</h2>
        <p><?= htmlspecialchars($rangeLabel) ?></p>
    </div>
    <div class="ui-grid-2">
        <section class="ui-card">
            <div class="ui-card-header">
                <h2><?= $chartData['singleDay'] ? 'Ventas por hora' : 'Monto de ventas por día' ?></h2>
                <small><?= $money($summary['total']) ?></small>
            </div>
            <div class="ui-card-body"><div class="ui-chart"><canvas id="chart-range-sales" role="img" aria-label="Ventas del rango"></canvas></div></div>
        </section>
        <section class="ui-card">
            <div class="ui-card-header">
                <h2><?= $chartData['singleDay'] ? 'Órdenes por hora' : 'Órdenes por día' ?></h2>
                <small><?= (int)$summary['ordenes'] ?> órdenes</small>
            </div>
            <div class="ui-card-body"><div class="ui-chart"><canvas id="chart-range-orders" role="img" aria-label="Órdenes del rango"></canvas></div></div>
        </section>
    </div>

    <div class="ui-grid-2">
        <section class="ui-card">
            <div class="ui-card-header"><h2>Top <?= REPORTES_TOP_PRODUCTS ?> productos</h2><small>Unidades netas (sin cancelados)</small></div>
            <?php if ($topProducts): $maxUnits = max(array_map('intval', array_column($topProducts, 'unidades'))) ?: 1; ?>
                <div class="ui-table-wrap">
                    <table class="ui-table ui-table--stack">
                        <thead><tr><th>#</th><th>Producto</th><th class="is-num">Unidades</th><th class="is-num">Ingresos</th></tr></thead>
                        <tbody>
                            <?php foreach ($topProducts as $i => $p): ?>
                                <tr>
                                    <td data-label="Posición"><span class="ui-badge ui-badge--info"><?= $i + 1 ?></span></td>
                                    <td data-label="Producto" class="is-strong">
                                        <span style="display:block;min-width:0">
                                            <?= htmlspecialchars($p['nombre']) ?>
                                            <span class="ui-bar" style="margin-top:6px;max-width:220px"><span class="ui-bar-track"><span class="ui-bar-fill" style="display:block;width:<?= round($p['unidades'] / $maxUnits * 100) ?>%"></span></span></span>
                                        </span>
                                    </td>
                                    <td data-label="Unidades" class="is-num"><?= (int)$p['unidades'] ?></td>
                                    <td data-label="Ingresos" class="is-num is-strong"><?= $money($p['ingresos']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="ui-empty"><i class="bi bi-bar-chart"></i>Sin productos vendidos en este período</div>
            <?php endif; ?>
        </section>

        <section class="ui-card">
            <div class="ui-card-header"><h2>Ventas por mesa</h2><small><?= count($byTable) ?> mesas</small></div>
            <?php if ($byTable): ?>
                <div class="ui-table-wrap">
                    <table class="ui-table ui-table--stack">
                        <thead><tr><th>Mesa</th><th class="is-num">Órdenes</th><th class="is-num">Total</th><th>Participación</th></tr></thead>
                        <tbody>
                            <?php foreach ($byTable as $t): $share = $summary['total'] > 0 ? round($t['total'] / $summary['total'] * 100) : 0; ?>
                                <tr>
                                    <td data-label="Mesa" class="is-strong"><?= htmlspecialchars($t['mesa']) ?></td>
                                    <td data-label="Órdenes" class="is-num"><?= (int)$t['ordenes'] ?></td>
                                    <td data-label="Total" class="is-num is-strong"><?= $money($t['total']) ?></td>
                                    <td data-label="Participación"><div class="ui-bar"><div class="ui-bar-track"><div class="ui-bar-fill" style="width:<?= $share ?>%"></div></div><span class="ui-bar-value"><?= $share ?>%</span></div></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="ui-empty"><i class="bi bi-grid-3x3"></i>Sin ventas en este período</div>
            <?php endif; ?>
        </section>
    </div>

    <!-- Promociones y descuentos manuales -->
    <div class="ui-section-title" id="descuentos">
        <h2>Promociones y descuentos</h2>
        <p><?= htmlspecialchars($rangeLabel) ?> · una orden puede tener promoción y descuento manual a la vez</p>
    </div>
    <section class="ui-stats" aria-label="Descuentos">
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Promociones</p>
                <p class="ui-stat-value"><?= $money($discounts['promo_monto']) ?></p>
                <p class="ui-stat-hint"><?= $discounts['promo_ordenes'] ?> orden(es) · <?= count($promos) ?> promoción(es) distinta(s)</p>
            </div>
            <span class="ui-stat-icon ui-tone-warning"><i class="bi bi-gift"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Descuentos manuales</p>
                <p class="ui-stat-value"><?= $money($discounts['manual_monto']) ?></p>
                <p class="ui-stat-hint"><?= $discounts['manual_ordenes'] ?> orden(es)<?= $manualByPct ? ' · ' . htmlspecialchars(implode(', ', array_map(static fn($g) => SalesReport::percentLabel($g['porcentaje']), $manualByPct))) : '' ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-accent"><i class="bi bi-percent"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Otros ajustes</p>
                <p class="ui-stat-value"><?= $money($discounts['otros_monto']) ?></p>
                <p class="ui-stat-hint"><?= $discounts['otros_ordenes'] ? $discounts['otros_ordenes'] . ' orden(es) · personal o cuentas divididas' : 'Sin ajustes fuera de promociones y manuales' ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-neutral"><i class="bi bi-sliders"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Total descontado</p>
                <p class="ui-stat-value"><?= $money($discounts['total']) ?></p>
                <p class="ui-stat-hint"><?= $summary['subtotal'] > 0 ? number_format($discounts['total'] / $summary['subtotal'] * 100, 1) : '0.0' ?>% del total de venta</p>
            </div>
            <span class="ui-stat-icon ui-tone-danger"><i class="bi bi-tags"></i></span>
        </div>
    </section>

    <!-- Promociones aplicadas -->
    <section class="ui-card">
        <div class="ui-card-header"><h2>Promociones aplicadas</h2><small><?= $discounts['promo_ordenes'] ?> orden(es) · <?= $money($discounts['promo_monto']) ?></small></div>
        <?php if ($promos): ?>
            <div class="ui-table-wrap">
                <table class="ui-table ui-table--stack">
                    <thead><tr><th>Promoción</th><th>Tipo</th><th class="is-num">Órdenes</th><th class="is-num">Descuento</th><th class="is-num">Promedio por orden</th></tr></thead>
                    <tbody>
                        <?php foreach ($promos as $p): ?>
                            <tr>
                                <td data-label="Promoción" class="is-strong"><?= htmlspecialchars($p['nombre']) ?></td>
                                <td data-label="Tipo"><span class="ui-badge ui-badge--warning"><?= htmlspecialchars(str_replace('_', ' ', $p['tipo'])) ?></span></td>
                                <td data-label="Órdenes" class="is-num"><?= (int)$p['ordenes'] ?></td>
                                <td data-label="Descuento" class="is-num is-strong"><?= $money($p['descuento']) ?></td>
                                <td data-label="Promedio por orden" class="is-num"><?= $money((int)$p['ordenes'] ? $p['descuento'] / (int)$p['ordenes'] : 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="ui-table-wrap">
                <table class="ui-table ui-table--stack">
                    <thead><tr><th>Orden</th><th>Cuándo</th><th>Mesa</th><th>Mesero</th><th>Promociones</th><th class="is-num">Subtotal</th><th class="is-num">Descuento</th><th class="is-num">Cobrado</th><th><span class="sr-only">Acción</span></th></tr></thead>
                    <tbody>
                        <?php foreach ($promoOrders as $o): ?>
                            <tr>
                                <td data-label="Orden" class="is-strong">#<?= htmlspecialchars($o['codigo']) ?></td>
                                <td data-label="Cuándo" class="is-muted"><?= date('d/m H:i', strtotime($o['creada_en'])) ?></td>
                                <td data-label="Mesa"><?= htmlspecialchars($o['mesa'] ?? '—') ?></td>
                                <td data-label="Mesero"><?= htmlspecialchars($o['mesero'] ?? '—') ?></td>
                                <td data-label="Promociones"><?= htmlspecialchars($o['promociones']) ?></td>
                                <td data-label="Subtotal" class="is-num"><?= $money($o['subtotal']) ?></td>
                                <td data-label="Descuento" class="is-num is-strong">−<?= $money($o['descuento']) ?></td>
                                <td data-label="Cobrado" class="is-num"><?= $money($o['total']) ?></td>
                                <td data-label=""><a class="ui-btn ui-btn--icon" href="?page=orden_detalle&id=<?= (int)$o['id'] ?>" title="Ver detalle" aria-label="Ver detalle"><i class="bi bi-eye"></i></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="ui-empty"><i class="bi bi-gift"></i>No se aplicaron promociones en este período</div>
        <?php endif; ?>
    </section>

    <!-- Descuentos manuales -->
    <section class="ui-card">
        <div class="ui-card-header"><h2>Descuentos manuales</h2><small><?= $discounts['manual_ordenes'] ?> orden(es) · <?= $money($discounts['manual_monto']) ?></small></div>
        <?php if ($manualOrders): ?>
            <div class="ui-table-wrap">
                <table class="ui-table ui-table--stack">
                    <thead><tr><th>Porcentaje</th><th class="is-num">Órdenes</th><th class="is-num">Descuento</th></tr></thead>
                    <tbody>
                        <?php foreach ($manualByPct as $g): ?>
                            <tr>
                                <td data-label="Porcentaje"><span class="ui-badge ui-badge--info"><i class="bi bi-percent"></i> <?= SalesReport::percentLabel($g['porcentaje']) ?></span></td>
                                <td data-label="Órdenes" class="is-num"><?= (int)$g['ordenes'] ?></td>
                                <td data-label="Descuento" class="is-num is-strong"><?= $money($g['descuento']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="ui-table-wrap">
                <table class="ui-table ui-table--stack">
                    <thead><tr><th>Orden</th><th>Cuándo</th><th>Mesa</th><th>Mesero</th><th>Aplicó</th><th class="is-num">%</th><th class="is-num">Subtotal</th><th class="is-num">Descuento</th><th class="is-num">Cobrado</th><th><span class="sr-only">Acción</span></th></tr></thead>
                    <tbody>
                        <?php foreach ($manualOrders as $o): ?>
                            <tr>
                                <td data-label="Orden" class="is-strong">#<?= htmlspecialchars($o['codigo']) ?></td>
                                <td data-label="Cuándo" class="is-muted"><?= date('d/m H:i', strtotime($o['creada_en'])) ?></td>
                                <td data-label="Mesa"><?= htmlspecialchars($o['mesa'] ?? '—') ?></td>
                                <td data-label="Mesero"><?= htmlspecialchars($o['mesero'] ?? '—') ?></td>
                                <td data-label="Aplicó"><?= $o['aplico'] ? htmlspecialchars($o['aplico']) : '<span class="is-muted">Sin registro</span>' ?></td>
                                <td data-label="%" class="is-num"><?= SalesReport::percentLabel($o['porcentaje']) ?></td>
                                <td data-label="Subtotal" class="is-num"><?= $money($o['subtotal']) ?></td>
                                <td data-label="Descuento" class="is-num is-strong">−<?= $money($o['descuento']) ?></td>
                                <td data-label="Cobrado" class="is-num"><?= $money($o['total']) ?></td>
                                <td data-label=""><a class="ui-btn ui-btn--icon" href="?page=orden_detalle&id=<?= (int)$o['id'] ?>" title="Ver detalle" aria-label="Ver detalle"><i class="bi bi-eye"></i></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="ui-empty"><i class="bi bi-percent"></i>No se aplicaron descuentos manuales en este período</div>
        <?php endif; ?>
    </section>

    <?php if ($cancels):
        $cxTotal = $cancels['ordenes']['no_cobrado'] + $cancels['productos']['importe'];
        $cxNombres = ['CANCELACION_AUTORIZADA' => ['PIN', 'Productos cancelados con PIN'], 'CANCELACION_DIRECTA' => ['Directas', 'Cancelaciones directas'], 'PRODUCTO_ELIMINADO' => ['Admin', 'Productos quitados por el administrador'], 'ORDEN_CANCELADA' => ['Órdenes', 'Órdenes completas canceladas']];
    ?>
    <!-- Cancelaciones y auditoría (solo administrador) -->
    <div class="ui-section-title" id="cancelaciones">
        <h2>Cancelaciones y auditoría</h2>
        <p><?= htmlspecialchars($rangeLabel) ?> · solo administrador</p>
    </div>
    <section class="ui-stats" aria-label="Cancelaciones">
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Órdenes canceladas</p>
                <p class="ui-stat-value"><?= $cancels['ordenes']['n'] ?></p>
                <p class="ui-stat-hint"><?= $money($cancels['ordenes']['no_cobrado']) ?> no cobrado<?= $cancels['ordenes']['sin_registro'] ? ' · ' . $cancels['ordenes']['sin_registro'] . ' sin registro' : '' ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-danger"><i class="bi bi-x-octagon"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Productos cancelados</p>
                <p class="ui-stat-value"><?= $cancels['productos']['unidades'] ?></p>
                <p class="ui-stat-hint"><?= $money($cancels['productos']['importe']) ?> en órdenes que siguieron</p>
            </div>
            <span class="ui-stat-icon ui-tone-warning"><i class="bi bi-slash-circle"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Merma (ya preparado)</p>
                <p class="ui-stat-value"><?= $money($cancels['merma']['importe']) ?></p>
                <p class="ui-stat-hint"><?= $cancels['merma']['unidades'] ?> unidad(es) preparadas y canceladas</p>
            </div>
            <span class="ui-stat-icon ui-tone-warning"><i class="bi bi-fire"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Total no cobrado</p>
                <p class="ui-stat-value"><?= $money($cxTotal) ?></p>
                <p class="ui-stat-hint">Órdenes + productos cancelados</p>
            </div>
            <span class="ui-stat-icon ui-tone-accent"><i class="bi bi-calculator"></i></span>
        </div>
    </section>

    <div class="ui-grid-2">
        <section class="ui-card">
            <div class="ui-card-header"><h2>Por responsable</h2><small>PIN · directas · quitados por admin · órdenes</small></div>
            <?php if ($cancels['responsables']): ?>
                <div class="ui-table-wrap">
                    <table class="ui-table ui-table--stack">
                        <thead><tr><th>Usuario</th><?php foreach ($cxNombres as [$n, $t]): ?><th class="is-num" title="<?= $t ?>"><?= $n ?></th><?php endforeach; ?><th class="is-num">Total</th></tr></thead>
                        <tbody>
                            <?php foreach ($cancels['responsables'] as $r): ?>
                                <tr>
                                    <td data-label="Usuario" class="is-strong"><?= htmlspecialchars($r['usuario']) ?></td>
                                    <?php foreach ($cxNombres as $k => [, $n]): ?><td data-label="<?= $n ?>" class="is-num<?= $r[$k] ? '' : ' is-muted' ?>"><?= (int)$r[$k] ?></td><?php endforeach; ?>
                                    <td data-label="Total" class="is-num is-strong"><?= (int)$r['total'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="ui-empty"><i class="bi bi-shield-check"></i>Sin cancelaciones registradas en este período</div>
            <?php endif; ?>
        </section>

        <section class="ui-card">
            <div class="ui-card-header"><h2>Motivos más frecuentes</h2><small>Productos y órdenes</small></div>
            <?php if ($cancels['motivos']): $maxMot = max($cancels['motivos']) ?: 1; ?>
                <div class="ui-card-body rp-motivos">
                    <?php foreach ($cancels['motivos'] as $motivo => $n): ?>
                        <div class="ui-bar">
                            <span class="rp-motivo" title="<?= htmlspecialchars($motivo) ?>"><?= htmlspecialchars(mb_strtoupper(mb_substr($motivo, 0, 1)) . mb_substr($motivo, 1)) ?></span>
                            <div class="ui-bar-track"><div class="ui-bar-fill" style="width:<?= round($n / $maxMot * 100) ?>%"></div></div>
                            <span class="ui-bar-value"><?= (int)$n ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="ui-empty"><i class="bi bi-chat-left-quote"></i>Sin motivos registrados en este período</div>
            <?php endif; ?>
        </section>
    </div>

    <section class="ui-card">
        <div class="ui-card-header"><h2>Órdenes canceladas</h2><small><?= $cancels['ordenes']['n'] ?> en el período</small></div>
        <?php if ($cancels['lista']): ?>
            <div class="ui-table-wrap">
                <table class="ui-table ui-table--stack">
                    <thead><tr><th>Código</th><th>Mesa</th><th>Canceló</th><th>Motivo</th><th>Cuándo</th><th class="is-num">No cobrado</th><th><span class="sr-only">Acción</span></th></tr></thead>
                    <tbody>
                        <?php foreach ($cancels['lista'] as $o):
                            $mot = $o['detalle'] !== null ? \POS\Orders\Cancellations::motivoDe((string)$o['detalle']) : null; ?>
                            <tr>
                                <td data-label="Código" class="is-strong">#<?= htmlspecialchars($o['codigo']) ?></td>
                                <td data-label="Mesa"><?= htmlspecialchars($o['mesa'] ?? '—') ?></td>
                                <td data-label="Canceló"><?= $o['cancelo'] ? htmlspecialchars($o['cancelo']) : '<span class="is-muted">Sin registro</span>' ?></td>
                                <td data-label="Motivo">
                                    <?php if ($o['detalle'] === null): ?>
                                        <span class="ui-badge ui-badge--neutral"><i class="bi bi-question-octagon"></i> Versión anterior</span>
                                    <?php else: ?>
                                        <?= htmlspecialchars($mot ?? '—') ?>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Cuándo" class="is-muted"><?= date('d/m H:i', strtotime($o['cerrada_en'] ?? $o['creada_en'])) ?></td>
                                <td data-label="No cobrado" class="is-num is-strong"><?= $money($o['no_cobrado']) ?></td>
                                <td data-label=""><a class="ui-btn ui-btn--icon" href="?page=orden_detalle&id=<?= (int)$o['id'] ?>" title="Ver detalle" aria-label="Ver detalle"><i class="bi bi-eye"></i></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="ui-empty"><i class="bi bi-check2-circle"></i>No se cancelaron órdenes en este período</div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- Órdenes activas -->
    <section class="ui-card">
        <div class="ui-card-header"><h2>Órdenes activas</h2><small><?= count($openOrders) ?> abiertas</small></div>
        <?php if ($openOrders): ?>
            <div class="ui-table-wrap">
                <table class="ui-table ui-table--stack">
                    <thead><tr><th>Código</th><th>Mesa</th><th class="is-num">Productos</th><th>Tiempo abierta</th><th class="is-num">Total actual</th><th><span class="sr-only">Acción</span></th></tr></thead>
                    <tbody>
                        <?php foreach ($openOrders as $o):
                            $mins = (int)$o['minutos'];
                            $tone = $mins > 120 ? 'danger' : ($mins > 60 ? 'warning' : 'success');
                        ?>
                            <tr>
                                <td data-label="Código" class="is-strong">#<?= htmlspecialchars($o['codigo']) ?></td>
                                <td data-label="Mesa"><?= htmlspecialchars($o['mesa']) ?></td>
                                <td data-label="Productos" class="is-num"><?= (int)$o['productos'] ?></td>
                                <td data-label="Tiempo abierta"><span class="ui-badge ui-badge--<?= $tone ?>"><i class="bi bi-clock"></i> <?= intdiv($mins, 60) ? intdiv($mins, 60) . ' h ' : '' ?><?= $mins % 60 ?> min</span></td>
                                <td data-label="Total actual" class="is-num is-strong"><?= $money($o['total']) ?></td>
                                <td data-label=""><a class="ui-btn" href="index.php?page=mesa&id=<?= (int)$o['mesa_id'] ?>"><i class="bi bi-box-arrow-up-right"></i> Abrir</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="ui-empty"><i class="bi bi-check2-circle"></i>No hay órdenes abiertas</div>
        <?php endif; ?>
    </section>

    <!-- Órdenes cerradas -->
    <section class="ui-card" id="cerradas">
        <div class="ui-card-header"><h2>Órdenes cerradas</h2><small><?= (int)$closed['total'] ?> en el período</small></div>
        <?php if ($closed['rows']): ?>
            <div class="ui-table-wrap">
                <table class="ui-table ui-table--stack">
                    <thead><tr><th>Código</th><th>Mesa</th><th class="is-num">Productos</th><th>Duración</th><th>Método</th><th>Cierre</th><th class="is-num">Total</th><th><span class="sr-only">Acción</span></th></tr></thead>
                    <tbody>
                        <?php foreach ($closed['rows'] as $o): ?>
                            <tr>
                                <td data-label="Código" class="is-strong">#<?= htmlspecialchars($o['codigo']) ?></td>
                                <td data-label="Mesa"><?= htmlspecialchars($o['mesa'] ?? 'N/A') ?></td>
                                <td data-label="Productos" class="is-num"><?= (int)$o['productos'] ?></td>
                                <td data-label="Duración" class="is-muted"><?= $o['minutos'] !== null ? (int)$o['minutos'] . ' min' : '—' ?></td>
                                <td data-label="Método">
                                    <?php if ((int)$o['pagos_parciales'] > 0): ?>
                                        <span class="ui-badge ui-badge--neutral"><i class="bi bi-people"></i> Dividida</span>
                                    <?php else: ?>
                                        <span class="ui-badge ui-badge--info"><?= htmlspecialchars(SalesReport::PAYMENT_LABELS[strtolower((string)$o['metodo_pago'])] ?? ($o['metodo_pago'] ?: 'Sin método')) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Cierre" class="is-muted"><?= date('d/m H:i', strtotime($o['cerrada_en'] ?? $o['creada_en'])) ?></td>
                                <td data-label="Total" class="is-num is-strong"><?= $money($o['total']) ?></td>
                                <td data-label=""><a class="ui-btn ui-btn--icon" href="?page=orden_detalle&id=<?= (int)$o['id'] ?>" title="Ver detalle" aria-label="Ver detalle"><i class="bi bi-eye"></i></a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($closedPages > 1): ?>
                <nav class="ui-pagination" aria-label="Paginación de órdenes cerradas">
                    <?php if ($closedPage > 1): ?>
                        <a href="<?= htmlspecialchars($url(['pc' => $closedPage - 1])) ?>#cerradas" aria-label="Anterior"><i class="bi bi-chevron-left"></i></a>
                    <?php endif; ?>
                    <?php for ($i = max(1, $closedPage - 2); $i <= min($closedPages, $closedPage + 2); $i++): ?>
                        <?php if ($i === $closedPage): ?>
                            <span class="is-active" aria-current="page"><?= $i ?></span>
                        <?php else: ?>
                            <a href="<?= htmlspecialchars($url(['pc' => $i])) ?>#cerradas"><?= $i ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    <?php if ($closedPage < $closedPages): ?>
                        <a href="<?= htmlspecialchars($url(['pc' => $closedPage + 1])) ?>#cerradas" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php else: ?>
            <div class="ui-empty"><i class="bi bi-inbox"></i>No hay órdenes cerradas en este período</div>
        <?php endif; ?>
    </section>
</div>

<!-- Modal: Cierre rápido -->
<div class="ui-modal" id="modal-cierre" role="dialog" aria-modal="true" aria-labelledby="cierre-titulo">
    <div class="ui-modal-dialog">
        <div class="ui-modal-header">
            <div>
                <h2 id="cierre-titulo">Cierre rápido</h2>
                <small style="color:rgb(var(--k-400))"><?= htmlspecialchars($rangeLabel) ?> · datos automáticos + gastos manuales</small>
            </div>
            <button type="button" class="ui-btn ui-btn--icon" onclick="Reportes.cerrarCierre()" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="ui-modal-body">
            <div class="ui-stats" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr))">
                <div class="ui-stat"><div><p class="ui-stat-label">Venta total cobrada</p><p class="ui-stat-value" id="cierre-venta-total">$0.00</p></div></div>
                <div class="ui-stat"><div><p class="ui-stat-label">Tarjeta (débito + crédito)</p><p class="ui-stat-value" id="cierre-venta-tarjeta">$0.00</p></div></div>
                <div class="ui-stat"><div><p class="ui-stat-label">Transferencia</p><p class="ui-stat-value" id="cierre-transferencia">$0.00</p></div></div>
            </div>

            <div class="ui-card"><div class="ui-card-body ui-filter" style="justify-content:space-between;align-items:center">
                <div>
                    <strong style="color:rgb(var(--k-100))">Propina</strong>
                    <p class="ui-stat-hint" style="margin:0">Consultar el total en la terminal</p>
                </div>
                <div class="ui-field" style="flex:0 1 160px">
                    <label for="cierre-propina">Monto</label>
                    <input class="ui-input" type="number" id="cierre-propina" step="0.01" min="0" value="0" inputmode="decimal" style="text-align:right">
                </div>
            </div></div>

            <div class="ui-card">
                <div class="ui-card-header">
                    <h2>Gastos</h2>
                    <button type="button" class="ui-btn ui-btn--warning" onclick="Reportes.agregarGasto()"><i class="bi bi-plus-lg"></i> Agregar gasto</button>
                </div>
                <div class="ui-card-body" id="gastos-lista" style="display:flex;flex-direction:column;gap:8px"></div>
                <div class="ui-card-header" style="border-top:1px solid rgb(var(--k-700));border-bottom:0">
                    <span style="color:rgb(var(--k-300))">Total gastos</span>
                    <strong id="cierre-total-gastos" style="color:rgb(var(--t-amber))">$0.00</strong>
                </div>
            </div>

            <!-- Mismo bloque que imprime el ticket de corte (controllers/imprimir_termica.php, cierre_rapido) -->
            <details class="ui-card">
                <summary class="ui-card-header" style="cursor:pointer;list-style:none"><h2><i class="bi bi-tags"></i> Promociones y descuentos · <?= $money($discounts['total']) ?></h2><i class="bi bi-chevron-down"></i></summary>
                <div class="ui-card-body">
                    <?php if ($discounts['total'] <= 0): ?>
                        <div class="ui-empty" style="padding:16px">Sin promociones ni descuentos en este período</div>
                    <?php else: ?>
                        <dl class="ui-kv">
                            <?php if ($discounts['promo_ordenes']): ?>
                                <div><dt><strong>Promociones (<?= $discounts['promo_ordenes'] ?> órd.)</strong></dt><dd><strong>−<?= $money($discounts['promo_monto']) ?></strong></dd></div>
                                <?php foreach ($promos as $p): ?>
                                    <div><dt>&nbsp;&nbsp;<?= htmlspecialchars($p['nombre']) ?> (<?= (int)$p['ordenes'] ?>)</dt><dd>−<?= $money($p['descuento']) ?></dd></div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <?php if ($discounts['manual_ordenes']): ?>
                                <div><dt><strong>Descuento manual (<?= $discounts['manual_ordenes'] ?> órd.)</strong></dt><dd><strong>−<?= $money($discounts['manual_monto']) ?></strong></dd></div>
                                <?php foreach ($manualByPct as $g): ?>
                                    <div><dt>&nbsp;&nbsp;<?= SalesReport::percentLabel($g['porcentaje']) ?> (<?= (int)$g['ordenes'] ?>)</dt><dd>−<?= $money($g['descuento']) ?></dd></div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <?php if ($discounts['otros_ordenes']): ?>
                                <div><dt><strong>Otros ajustes (<?= $discounts['otros_ordenes'] ?> órd.)</strong></dt><dd><strong>−<?= $money($discounts['otros_monto']) ?></strong></dd></div>
                            <?php endif; ?>
                        </dl>
                    <?php endif; ?>
                </div>
            </details>

            <details class="ui-card">
                <summary class="ui-card-header" style="cursor:pointer;list-style:none"><h2><i class="bi bi-grid-3x3-gap"></i> Productos vendidos por tipo</h2><i class="bi bi-chevron-down"></i></summary>
                <div class="ui-card-body" id="productos-cierre-lista"></div>
            </details>

            <div class="ui-stat" style="border-color:rgb(16 185 129 / 0.45);background:rgb(16 185 129 / 0.08)">
                <div style="min-width:0">
                    <p class="ui-stat-label">Efectivo esperado</p>
                    <p class="ui-stat-hint" id="cierre-formula" style="margin:2px 0 0;overflow-wrap:anywhere">Venta − tarjeta − transferencia − propina − gastos</p>
                </div>
                <p class="ui-stat-value" id="cierre-efectivo" style="color:rgb(var(--t-emerald));flex:0 0 auto">$0.00</p>
            </div>
        </div>
        <div class="ui-modal-footer">
            <button type="button" class="ui-btn" onclick="Reportes.cerrarCierre()">Cerrar</button>
            <button type="button" class="ui-btn ui-btn--primary" onclick="Reportes.imprimirCierre()"><i class="bi bi-printer"></i> Imprimir térmica</button>
        </div>
    </div>
</div>

<!-- Modal: Visor de reportes PDF -->
<div class="ui-modal pdfv" id="modal-pdf" role="dialog" aria-modal="true" aria-labelledby="pdfv-titulo">
    <div class="ui-modal-dialog pdfv-dialog">
        <div class="ui-modal-header pdfv-header">
            <div class="pdfv-heading">
                <span class="pdfv-icon"><i class="bi bi-file-earmark-pdf"></i></span>
                <div>
                    <h2 id="pdfv-titulo">Reportes PDF</h2>
                    <small><?= htmlspecialchars($rangeLabel) ?></small>
                </div>
            </div>
            <button type="button" class="ui-btn ui-btn--icon" data-pdfv-close aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
        </div>
        <nav class="pdfv-tabs" role="tablist" aria-label="Tipo de reporte">
            <button type="button" role="tab" data-tipo="ventas"><i class="bi bi-graph-up-arrow"></i><span>Resumen de ventas<small>KPIs, tendencias y hallazgos</small></span></button>
            <button type="button" role="tab" data-tipo="productos"><i class="bi bi-box-seam"></i><span>Productos y corte<small>Corte de caja, ABC, sin venta</small></span></button>
            <button type="button" role="tab" data-tipo="ordenes"><i class="bi bi-receipt"></i><span>Órdenes<small>Detalle, meseros y métodos</small></span></button>
            <button type="button" role="tab" data-tipo="promociones"><i class="bi bi-tags"></i><span>Promociones<small>Descuentos e impacto</small></span></button>
        </nav>
        <div class="pdfv-body">
            <div class="pdfv-loading" id="pdfv-loading"><i class="bi bi-arrow-repeat"></i><span>Generando reporte…</span></div>
            <iframe id="pdfv-frame" title="Vista previa del reporte"></iframe>
            <div class="pdfv-fallback" id="pdfv-fallback" hidden>
                <i class="bi bi-file-earmark-pdf"></i>
                <strong>Este dispositivo no muestra PDF dentro de la página</strong>
                <span>Ábrelo en una pestaña nueva o descárgalo.</span>
            </div>
        </div>
        <div class="ui-modal-footer pdfv-footer">
            <span class="pdfv-name" id="pdfv-name"></span>
            <a class="ui-btn" id="pdfv-open" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> <span>Abrir en pestaña</span></a>
            <a class="ui-btn ui-btn--primary" id="pdfv-download"><i class="bi bi-download"></i> <span>Descargar</span></a>
        </div>
    </div>
</div>

<script>
window.ReportesPdf = (function () {
    const range = <?= json_encode($pdfRange, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
    const names = { ventas: 'Resumen de ventas', productos: 'Productos y corte de caja', ordenes: 'Órdenes del período', promociones: 'Promociones y descuentos' };
    const $ = id => document.getElementById(id);
    // Android Chrome y algunos navegadores móviles no muestran PDF dentro de un iframe
    const inline = navigator.pdfViewerEnabled !== false;
    let current = null;

    const url = (tipo, descargar) => 'controllers/reportes/pdf.php?' + new URLSearchParams(Object.assign(
        { tipo, fecha_desde: range.desde, fecha_hasta: range.hasta }, descargar ? { descargar: 1 } : {}
    ));

    function mostrar(tipo) {
        if (!names[tipo]) tipo = 'ventas';
        current = tipo;
        document.querySelectorAll('#modal-pdf [data-tipo]').forEach(b => b.setAttribute('aria-selected', String(b.dataset.tipo === tipo)));
        $('pdfv-name').textContent = names[tipo];
        $('pdfv-open').href = url(tipo, false);
        $('pdfv-download').href = url(tipo, true);
        $('pdfv-fallback').hidden = inline;
        $('pdfv-frame').hidden = !inline;
        if (inline) {
            $('pdfv-loading').hidden = false;
            $('pdfv-frame').src = url(tipo, false) + '#view=FitH&navpanes=0';
        } else {
            $('pdfv-loading').hidden = true;
        }
        try { localStorage.setItem('kalli.reportePdf', tipo); } catch (e) {}
    }

    function abrir(tipo) {
        let last = null;
        try { last = localStorage.getItem('kalli.reportePdf'); } catch (e) {}
        $('modal-pdf').classList.add('open');
        document.body.classList.add('menu-open');
        mostrar(tipo || last || 'ventas');
    }

    function cerrar() {
        $('modal-pdf').classList.remove('open');
        document.body.classList.remove('menu-open');
        $('pdfv-frame').removeAttribute('src');
        current = null;
    }

    document.addEventListener('DOMContentLoaded', () => {
        const modal = $('modal-pdf');
        modal.addEventListener('click', e => {
            if (e.target === modal || e.target.closest('[data-pdfv-close]')) return cerrar();
            const tab = e.target.closest('[data-tipo]');
            if (tab && tab.dataset.tipo !== current) mostrar(tab.dataset.tipo);
        });
        $('pdfv-frame').addEventListener('load', () => { $('pdfv-loading').hidden = true; });
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && modal.classList.contains('open')) cerrar(); });
    });

    return { abrir, cerrar };
})();
</script>

<script src="<?= asset('vendor/chartjs/chart.umd.min.js') ?>"></script>
<script>
window.Reportes = (function () {
    const data = <?= json_encode($chartData, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
    const cierre = <?= json_encode([
        'ventaTotal'    => (float)$summary['total'],
        'ventaTarjeta'  => (float)(($methods['debito']['total'] ?? 0) + ($methods['credito']['total'] ?? 0) + ($methods['tarjeta']['total'] ?? 0)),
        'transferencia' => (float)($methods['transferencia']['total'] ?? 0),
        'desde'         => $desde,
        'hasta'         => $hasta,
        'vendidos'      => (object)$byType['vendidos'],
        'cancelados'    => (object)$byType['cancelados'],
    ], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;

    const fmt = new Intl.NumberFormat(window.APP_CONFIG.locale, { style: 'currency', currency: window.APP_CONFIG.currency });
    const money = v => fmt.format(Number(v) || 0);
    const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const $ = id => document.getElementById(id);

    // ── Gráficas ── (el canvas no entiende var(); se leen los tokens de tokens.css)
    function token(name, alpha) {
        const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
        return alpha === undefined ? `rgb(${v})` : `rgb(${v} / ${alpha})`;
    }

    const charts = [];

    function initCharts() {
        if (typeof Chart === 'undefined') return;
        const current = token('--accent-400'), currentFill = token('--accent-500', 0.85), currentArea = token('--accent-500', 0.15);
        const previous = token('--k-500'), previousFill = token('--k-600', 0.9);
        const grid = token('--k-700', 0.6);

        Chart.defaults.color = token('--k-400');
        Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
        Chart.defaults.maintainAspectRatio = false;
        Chart.defaults.plugins.legend.labels.boxWidth = 12;
        Chart.defaults.plugins.tooltip.backgroundColor = token('--k-950', 0.95);

        const moneyAxis = { ticks: { callback: v => '$' + Number(v).toLocaleString(window.APP_CONFIG.locale) }, grid: { color: grid }, beginAtZero: true };
        const countAxis = { ticks: { precision: 0 }, grid: { color: grid }, beginAtZero: true };
        const xAxis = { grid: { display: false } };
        const moneyTip = { callbacks: { label: c => `${c.dataset.label}: ${money(c.parsed.y ?? c.parsed.x)}` } };
        const lblNow = data.weekLabels.actual, lblPrev = data.weekLabels.anterior;
        charts.forEach(c => c.destroy());
        charts.length = 0;
        const make = (id, config) => { const el = $(id); if (el) charts.push(new Chart(el, config)); };
        const hh = h => String(h).padStart(2, '0') + 'h';

        make('chart-week-sales', {
            type: 'bar',
            data: { labels: data.weekDays, datasets: [
                { label: lblNow, data: data.weekSales[0], backgroundColor: currentFill, borderRadius: 6 },
                { label: lblPrev, data: data.weekSales[1], backgroundColor: previousFill, borderRadius: 6 },
            ] },
            options: { scales: { x: xAxis, y: moneyAxis }, plugins: { tooltip: moneyTip } },
        });

        make('chart-week-orders', {
            type: 'line',
            data: { labels: data.weekDays, datasets: [
                { label: lblNow, data: data.weekOrders[0], borderColor: current, backgroundColor: currentArea, fill: true, tension: 0.35, pointRadius: 4 },
                { label: lblPrev, data: data.weekOrders[1], borderColor: previous, borderDash: [6, 4], tension: 0.35, pointRadius: 3 },
            ] },
            options: { scales: { x: xAxis, y: countAxis } },
        });

        make('chart-week-methods', {
            type: 'bar',
            data: { labels: data.methodLabels, datasets: [
                { label: lblNow, data: data.methodWeek[0], backgroundColor: currentFill, borderRadius: 6 },
                { label: lblPrev, data: data.methodWeek[1], backgroundColor: previousFill, borderRadius: 6 },
            ] },
            options: { indexAxis: 'y', scales: { x: moneyAxis, y: { grid: { display: false } } }, plugins: { tooltip: moneyTip } },
        });

        // Ventas por hora: solo el intervalo con actividad (8–23 h si no hubo ventas)
        const active = data.weekHours[0].map((v, i) => (v || data.weekHours[1][i]) ? i : -1).filter(i => i >= 0);
        const h0 = active.length ? Math.max(0, active[0] - 1) : 8;
        const h1 = active.length ? Math.min(23, active[active.length - 1] + 1) : 23;
        const hours = Array.from({ length: h1 - h0 + 1 }, (_, i) => h0 + i);
        make('chart-week-hours', {
            type: 'line',
            data: { labels: hours.map(hh), datasets: [
                { label: lblNow, data: hours.map(h => data.weekHours[0][h]), borderColor: current, backgroundColor: currentArea, fill: true, tension: 0.35, pointRadius: 2 },
                { label: lblPrev, data: hours.map(h => data.weekHours[1][h]), borderColor: previous, borderDash: [6, 4], tension: 0.35, pointRadius: 2 },
            ] },
            options: { scales: { x: xAxis, y: moneyAxis }, plugins: { tooltip: moneyTip } },
        });

        // Rango seleccionado: por hora si es un solo día, por día si son varios
        let labels, sales, orders;
        if (data.singleDay) {
            const hs = Array.from({ length: 24 }, (_, i) => i).filter(h => h >= 8 || data.hourly[h] || data.hourlyOrders[h]);
            labels = hs.map(hh);
            sales = hs.map(h => data.hourly[h]);
            orders = hs.map(h => data.hourlyOrders[h]);
        } else {
            labels = data.dailyLabels;
            sales = data.dailySales;
            orders = data.dailyOrders;
        }
        make('chart-range-sales', {
            type: 'bar',
            data: { labels, datasets: [{ label: 'Ventas', data: sales, backgroundColor: currentFill, borderRadius: 5 }] },
            options: { scales: { x: xAxis, y: moneyAxis }, plugins: { legend: { display: false }, tooltip: moneyTip } },
        });
        make('chart-range-orders', {
            type: 'line',
            data: { labels, datasets: [{ label: 'Órdenes', data: orders, borderColor: current, backgroundColor: currentArea, fill: true, tension: 0.3, pointRadius: 3 }] },
            options: { scales: { x: xAxis, y: countAxis }, plugins: { legend: { display: false } } },
        });
    }

    // ── Cierre rápido ──
    function gastos() {
        return Array.from(document.querySelectorAll('.gasto-row')).map(row => ({
            concepto: row.querySelector('.gasto-concepto').value.trim(),
            monto: parseFloat(row.querySelector('.gasto-monto').value) || 0,
        }));
    }

    function calcular() {
        const totalGastos = gastos().reduce((s, g) => s + g.monto, 0);
        const propina = parseFloat($('cierre-propina').value) || 0;
        const efectivo = cierre.ventaTotal - cierre.ventaTarjeta - cierre.transferencia - propina - totalGastos;
        $('cierre-total-gastos').textContent = money(totalGastos);
        $('cierre-efectivo').textContent = money(efectivo);
        $('cierre-formula').textContent = `${money(cierre.ventaTotal)} − tarjeta ${money(cierre.ventaTarjeta)} − transf. ${money(cierre.transferencia)} − propina ${money(propina)} − gastos ${money(totalGastos)}`;
        return { totalGastos, propina, efectivo };
    }

    function agregarGasto(concepto = '', monto = '') {
        const row = document.createElement('div');
        row.className = 'gasto-row ui-filter';
        row.innerHTML = `
            <input class="ui-input gasto-concepto" type="text" placeholder="Concepto" aria-label="Concepto del gasto" style="flex:2 1 160px" value="${esc(concepto)}">
            <input class="ui-input gasto-monto" type="number" step="0.01" min="0" inputmode="decimal" placeholder="0.00" aria-label="Monto del gasto" style="flex:1 1 100px;text-align:right" value="${esc(monto)}">
            <button type="button" class="ui-btn ui-btn--icon ui-btn--danger" aria-label="Eliminar gasto"><i class="bi bi-trash"></i></button>`;
        row.querySelector('button').addEventListener('click', () => { row.remove(); calcular(); });
        row.querySelectorAll('input').forEach(i => i.addEventListener('input', calcular));
        $('gastos-lista').appendChild(row);
    }

    function renderProductos() {
        const group = (obj, cancelled) => Object.entries(obj).map(([tipo, prods]) => `
            <div style="margin-bottom:12px">
                <div style="display:flex;justify-content:space-between;color:${cancelled ? 'rgb(var(--t-rose))' : 'rgb(var(--accent-300))'};font-weight:700;font-size:.78rem;text-transform:uppercase">
                    <span>${esc(tipo)}</span><span>${prods.reduce((s, p) => s + p.cantidad, 0)} pzas</span>
                </div>
                <dl class="ui-kv">${prods.map(p => `<div><dt>${esc(p.nombre)}</dt><dd>${p.cantidad}</dd></div>`).join('')}</dl>
            </div>`).join('');
        const sold = group(cierre.vendidos, false);
        const cancelled = group(cierre.cancelados, true);
        $('productos-cierre-lista').innerHTML =
            (sold || '<div class="ui-empty" style="padding:16px">Sin productos vendidos en este período</div>') +
            (cancelled ? `<p style="margin:12px 0 6px;color:rgb(var(--t-rose));font-weight:700;font-size:.75rem"><i class="bi bi-x-circle"></i> CANCELADOS</p>${cancelled}` : '');
    }

    function abrirCierre() {
        $('cierre-venta-total').textContent = money(cierre.ventaTotal);
        $('cierre-venta-tarjeta').textContent = money(cierre.ventaTarjeta);
        $('cierre-transferencia').textContent = money(cierre.transferencia);
        $('cierre-propina').value = '0';
        $('gastos-lista').innerHTML = '';
        agregarGasto();
        renderProductos();
        calcular();
        $('modal-cierre').classList.add('open');
        document.body.classList.add('menu-open');
    }

    function cerrarCierre() {
        $('modal-cierre').classList.remove('open');
        document.body.classList.remove('menu-open');
    }

    async function imprimirCierre() {
        const lista = gastos().filter(g => g.concepto !== '' || g.monto > 0);
        const { totalGastos, propina, efectivo } = calcular();
        Swal.fire({ title: 'Imprimiendo cierre…', text: 'Enviando ticket a la impresora térmica', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        try {
            const res = await fetch('controllers/imprimir_termica.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    tipo: 'cierre_rapido',
                    fecha_desde: cierre.desde,
                    fecha_hasta: cierre.hasta,
                    venta_total: cierre.ventaTotal,
                    venta_tarjeta: cierre.ventaTarjeta,
                    transferencia: cierre.transferencia,
                    gastos: lista,
                    total_gastos: totalGastos,
                    efectivo,
                    propina,
                    productos_por_tipo: cierre.vendidos,
                    productos_cancelados_por_tipo: cierre.cancelados,
                }),
            });
            const r = await res.json();
            Swal.fire(r.success
                ? { icon: 'success', title: 'Ticket impreso', text: r.message || 'Cierre enviado a la impresora' }
                : { icon: 'error', title: 'Error al imprimir', text: r.message || r.error || 'No se pudo imprimir el cierre' });
        } catch (e) {
            console.error('Cierre rápido:', e);
            Swal.fire({ icon: 'error', title: 'Error de conexión', text: 'No se pudo conectar con el servidor de impresión' });
        }
    }

    // Las gráficas leen los colores de los tokens al crearse: se redibujan al cambiar de tema
    document.addEventListener('kalli:theme', () => initCharts());

    document.addEventListener('DOMContentLoaded', () => {
        initCharts();
        $('cierre-propina').addEventListener('input', calcular);
        $('modal-cierre').addEventListener('click', e => { if (e.target.id === 'modal-cierre') cerrarCierre(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && $('modal-cierre').classList.contains('open')) cerrarCierre(); });
        document.addEventListener('click', e => {
            document.querySelectorAll('.ui-dropdown[open]').forEach(d => { if (!d.contains(e.target)) d.removeAttribute('open'); });
        });
    });

    return { abrirCierre, cerrarCierre, agregarGasto, imprimirCierre };
})();
</script>
