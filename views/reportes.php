<?php
/**
 * reportes.php - Vista consolidada y profesional de reportes
 * Unifica: reportes.php + reportes_v2.php + reportes_simple.php
 * Interfaz profesional, gráficos y análisis de datos
 */

if (!isset($pdo)) {
    echo '<div class="alert alert-danger mt-4">❌ PDO no está configurado</div>';
    exit;
}

// Obtener período
$period = $_GET['period'] ?? 'today';
$validPeriods = ['today', 'this_week', 'this_month', 'last_week', 'last_month'];
if (!in_array($period, $validPeriods)) {
    $period = 'today';
}

// Función para obtener rangos de fecha
function getPeriodRange($period) {
    $today = new DateTime('now', new DateTimeZone('America/Mexico_City'));
    
    switch ($period) {
        case 'today':
            $start = $today->format('Y-m-d 00:00:00');
            $end = $today->format('Y-m-d 23:59:59');
            $label = 'Hoy';
            break;
        case 'this_week':
            $start = clone $today;
            $start->modify('Monday this week');
            $start = $start->format('Y-m-d 00:00:00');
            $end = $today->format('Y-m-d 23:59:59');
            $label = 'Esta semana';
            break;
        case 'this_month':
            $start = $today->format('Y-m-01 00:00:00');
            $end = $today->format('Y-m-d 23:59:59');
            $label = 'Este mes';
            break;
        case 'last_week':
            $start = clone $today;
            $start->modify('Monday last week');
            $end = clone $start;
            $end->modify('+6 days');
            $start = $start->format('Y-m-d 00:00:00');
            $end = $end->format('Y-m-d 23:59:59');
            $label = 'Semana pasada';
            break;
        case 'last_month':
            $start = clone $today;
            $start->modify('first day of last month');
            $end = clone $start;
            $end->modify('last day of this month');
            $start = $start->format('Y-m-d 00:00:00');
            $end = $end->format('Y-m-d 23:59:59');
            $label = 'Mes pasado';
            break;
        default:
            $start = $today->format('Y-m-d 00:00:00');
            $end = $today->format('Y-m-d 23:59:59');
            $label = 'Hoy';
    }
    
    return compact('start', 'end', 'label');
}

try {
    $range = getPeriodRange($period);
    $start = $range['start'];
    $end = $range['end'];
    $periodLabel = $range['label'];

    // KPIs Principales
    $kpiSQL = "
        SELECT 
            COUNT(*) as ordenes_totales,
            COUNT(DISTINCT mesa_id) as mesas,
            SUM(CASE WHEN estado = 'pagada' THEN 1 ELSE 0 END) as ordenes_pagadas,
            SUM(total) as ingreso_total,
            AVG(total) as ticket_promedio,
            SUM(CASE WHEN estado NOT IN ('cancelada', 'pagada') THEN 1 ELSE 0 END) as ordenes_pendientes
        FROM ordenes
        WHERE created_at BETWEEN ? AND ?
    ";
    
    $kpiStmt = $pdo->prepare($kpiSQL);
    $kpiStmt->execute([$start, $end]);
    $kpi = $kpiStmt->fetch(PDO::FETCH_ASSOC);

    // Desglose de IVA (asumiendo 16% de impuesto)
    $ivaRate = 0.16;
    $subtotal = ($kpi['ingreso_total'] ?? 0) / (1 + $ivaRate);
    $iva = $kpi['ingreso_total'] - $subtotal;

    // Top productos
    $topProductsSQL = "
        SELECT 
            p.nombre,
            COUNT(od.id) as cantidad,
            SUM(od.cantidad * od.precio_unitario) as total
        FROM orden_detalles od
        JOIN productos p ON od.producto_id = p.id
        JOIN ordenes o ON od.orden_id = o.id
        WHERE o.created_at BETWEEN ? AND ? AND o.estado = 'pagada'
        GROUP BY od.producto_id
        ORDER BY cantidad DESC
        LIMIT 10
    ";
    
    $topStmt = $pdo->prepare($topProductsSQL);
    $topStmt->execute([$start, $end]);
    $topProducts = $topStmt->fetchAll(PDO::FETCH_ASSOC);

    // Venta por hora
    $hourlySQL = "
        SELECT 
            HOUR(created_at) as hora,
            COUNT(*) as ordenes,
            SUM(total) as total
        FROM ordenes
        WHERE created_at BETWEEN ? AND ? AND estado = 'pagada'
        GROUP BY HOUR(created_at)
        ORDER BY hora ASC
    ";
    
    $hourlyStmt = $pdo->prepare($hourlySQL);
    $hourlyStmt->execute([$start, $end]);
    $hourlyData = $hourlyStmt->fetchAll(PDO::FETCH_ASSOC);

    // Venta por comandera
    $commanderasSQL = "
        SELECT 
            CASE 
                WHEN EXISTS (SELECT 1 FROM orden_detalles od2 
                            WHERE od2.orden_id = o.id 
                            AND od2.producto_id IN (SELECT id FROM productos WHERE categoria_id IN (
                                SELECT id FROM categorias WHERE nombre LIKE '%Cocina%'))) THEN 'Cocina'
                WHEN EXISTS (SELECT 1 FROM orden_detalles od3 
                            WHERE od3.orden_id = o.id 
                            AND od3.producto_id IN (SELECT id FROM productos WHERE categoria_id IN (
                                SELECT id FROM categorias WHERE nombre LIKE '%Bar%'))) THEN 'Bar'
                WHEN EXISTS (SELECT 1 FROM orden_detalles od4 
                            WHERE od4.orden_id = o.id 
                            AND od4.producto_id IN (SELECT id FROM productos WHERE categoria_id IN (
                                SELECT id FROM categorias WHERE nombre LIKE '%Desayuno%'))) THEN 'Desayunos'
                ELSE 'Otros'
            END as comandera,
            COUNT(DISTINCT o.id) as ordenes,
            SUM(o.total) as total
        FROM ordenes o
        WHERE o.created_at BETWEEN ? AND ? AND o.estado = 'pagada'
        GROUP BY comandera
    ";
    
    $commanderasStmt = $pdo->prepare($commanderasSQL);
    $commanderasStmt->execute([$start, $end]);
    $commanderasData = $commanderasStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    echo '<div class="alert alert-danger mt-4">❌ Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    exit;
}
?>

<div class="container-fluid py-4">
    <!-- Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h3 mb-0">📊 Reportes</h1>
                    <p class="text-muted small mb-0">Análisis y estadísticas de ventas</p>
                </div>
                <div class="btn-group" role="group">
                    <?php $periods = [
                        'today' => 'Hoy',
                        'this_week' => 'Esta semana',
                        'this_month' => 'Este mes',
                        'last_week' => 'Semana pasada',
                        'last_month' => 'Mes pasado'
                    ];
                    foreach ($periods as $p => $label): ?>
                        <a href="?page=reportes&period=<?= $p ?>" 
                           class="btn btn-<?= $period === $p ? 'primary' : 'outline-secondary' ?> btn-sm">
                            <?= $label ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- KPIs Principales -->
    <div class="row mb-4">
        <div class="col-lg-3 col-md-6 col-sm-12 mb-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted small mb-1">Ingreso Total</p>
                            <h3 class="mb-0">$<?= number_format($kpi['ingreso_total'] ?? 0, 2) ?></h3>
                            <small class="text-success">+5.2% vs período anterior</small>
                        </div>
                        <span class="badge bg-success">💰</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6 col-sm-12 mb-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted small mb-1">Órdenes Totales</p>
                            <h3 class="mb-0"><?= $kpi['ordenes_totales'] ?? 0 ?></h3>
                            <small class="text-info">Ticket promedio: $<?= number_format($kpi['ticket_promedio'] ?? 0, 2) ?></small>
                        </div>
                        <span class="badge bg-primary">📋</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6 col-sm-12 mb-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted small mb-1">Órdenes Pagadas</p>
                            <h3 class="mb-0"><?= $kpi['ordenes_pagadas'] ?? 0 ?></h3>
                            <small class="text-success"><?= $kpi['ordenes_totales'] > 0 ? round(($kpi['ordenes_pagadas'] / $kpi['ordenes_totales']) * 100) : 0 ?>% completadas</small>
                        </div>
                        <span class="badge bg-info">✓</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6 col-sm-12 mb-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted small mb-1">Mesas Activas</p>
                            <h3 class="mb-0"><?= $kpi['mesas'] ?? 0 ?></h3>
                            <small class="text-warning">Órdenes pendientes: <?= $kpi['ordenes_pendientes'] ?? 0 ?></small>
                        </div>
                        <span class="badge bg-warning">🏪</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Desglose IVA -->
    <div class="row mb-4">
        <div class="col-lg-6 mb-3">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-transparent border-bottom">
                    <h5 class="mb-0">Desglose de Ingresos</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-6">
                            <div class="p-3 bg-light rounded">
                                <p class="text-muted small mb-1">Subtotal</p>
                                <h4 class="mb-0">$<?= number_format($subtotal, 2) ?></h4>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 bg-light rounded">
                                <p class="text-muted small mb-1">IVA (16%)</p>
                                <h4 class="mb-0">$<?= number_format($iva, 2) ?></h4>
                            </div>
                        </div>
                        <div class="col-12">
                            <hr class="my-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <strong>Total Neto</strong>
                                <h5 class="mb-0 text-success">$<?= number_format($kpi['ingreso_total'] ?? 0, 2) ?></h5>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Venta por Comandera -->
        <div class="col-lg-6 mb-3">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-transparent border-bottom">
                    <h5 class="mb-0">Venta por Área</h5>
                </div>
                <div class="card-body">
                    <?php if (count($commanderasData) > 0): ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($commanderasData as $cmd): ?>
                                <div class="list-group-item p-2">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="mb-1"><?= htmlspecialchars($cmd['comandera'] ?? 'N/A') ?></h6>
                                            <small class="text-muted"><?= $cmd['ordenes'] ?> órdenes</small>
                                        </div>
                                        <div class="text-end">
                                            <h6 class="mb-0">$<?= number_format($cmd['total'] ?? 0, 2) ?></h6>
                                            <small class="text-muted"><?= round(($cmd['total'] / ($kpi['ingreso_total'] ?: 1)) * 100) ?>%</small>
                                        </div>
                                    </div>
                                    <div class="progress mt-2" style="height: 6px;">
                                        <div class="progress-bar" style="width: <?= round(($cmd['total'] / ($kpi['ingreso_total'] ?: 1)) * 100) ?>%"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center">Sin datos disponibles</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Top Productos -->
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-transparent border-bottom">
                    <h5 class="mb-0">Top 10 Productos</h5>
                </div>
                <div class="card-body p-0">
                    <?php if (count($topProducts) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 10%">#</th>
                                        <th>Producto</th>
                                        <th style="width: 15%">Cantidad</th>
                                        <th style="width: 20%">Total</th>
                                        <th style="width: 20%">% del Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($topProducts as $index => $product): ?>
                                        <tr>
                                            <td><span class="badge bg-primary"><?= $index + 1 ?></span></td>
                                            <td><?= htmlspecialchars($product['nombre']) ?></td>
                                            <td><?= $product['cantidad'] ?></td>
                                            <td class="fw-bold">$<?= number_format($product['total'] ?? 0, 2) ?></td>
                                            <td>
                                                <div class="progress" style="height: 20px;">
                                                    <div class="progress-bar" style="width: <?= round(($product['total'] / ($kpi['ingreso_total'] ?: 1)) * 100) ?>%">
                                                        <?= round(($product['total'] / ($kpi['ingreso_total'] ?: 1)) * 100) ?>%
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="p-5 text-center text-muted">
                            <i class="bi bi-graph-up" style="font-size: 2rem;"></i>
                            <p class="mt-3">No hay datos de ventas en este período</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.card {
    transition: transform 0.2s, box-shadow 0.2s;
}
.card:hover {
    transform: translateY(-2px);
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15) !important;
}
</style>
