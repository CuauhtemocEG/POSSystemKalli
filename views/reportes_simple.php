<?php
/**
 * reportes_simple.php - Vista simplificada de reportes
 * Versión sin dependencia de ReportService
 * Funciona directamente con la base de datos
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
            break;
        case 'this_week':
            $start = clone $today;
            $start->modify('Monday this week');
            $start = $start->format('Y-m-d 00:00:00');
            $end = $today->format('Y-m-d 23:59:59');
            break;
        case 'this_month':
            $start = $today->format('Y-m-01 00:00:00');
            $end = $today->format('Y-m-d 23:59:59');
            break;
        case 'last_week':
            $start = clone $today;
            $start->modify('Monday last week');
            $end = clone $start;
            $end->modify('+6 days');
            $start = $start->format('Y-m-d 00:00:00');
            $end = $end->format('Y-m-d 23:59:59');
            break;
        case 'last_month':
            $start = clone $today;
            $start->modify('first day of last month');
            $end = clone $start;
            $end->modify('last day of this month');
            $start = $start->format('Y-m-01 00:00:00');
            $end = $end->format('Y-m-d 23:59:59');
            break;
        default:
            $start = $today->format('Y-m-d 00:00:00');
            $end = $today->format('Y-m-d 23:59:59');
    }
    
    return ['start' => $start, 'end' => $end];
}

// Obtener datos
$dateRange = getPeriodRange($period);
$periodNames = [
    'today' => 'Hoy',
    'this_week' => 'Esta Semana',
    'this_month' => 'Este Mes',
    'last_week' => 'Semana Pasada',
    'last_month' => 'Mes Pasado'
];

try {
    // Reporte de ventas
    $sql = "SELECT 
                COUNT(*) as order_count,
                SUM(total) as total_sales,
                AVG(total) as average_sale
            FROM ordenes
            WHERE estado = 'pagada' 
            AND created_at >= ? 
            AND created_at <= ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$dateRange['start'], $dateRange['end']]);
    $salesReport = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $orderCount = (int)($salesReport['order_count'] ?? 0);
    $totalSales = (float)($salesReport['total_sales'] ?? 0);
    $averageSale = (float)($salesReport['average_sale'] ?? 0);
    $subtotal = $totalSales / 1.16;
    $tax = $totalSales - $subtotal;
    
} catch (Exception $e) {
    echo '<div class="alert alert-danger mt-4">';
    echo '<h4>❌ Error al cargar datos</h4>';
    echo '<p>'. htmlspecialchars($e->getMessage()) . '</p>';
    echo '</div>';
    exit;
}

?>

<div class="container-fluid mt-4">
    <!-- Encabezado -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h1 class="mb-0">📊 Reportes - <span class="text-primary"><?php echo $periodNames[$period] ?? $period; ?></span></h1>
            <small class="text-muted">Período: <?php echo $dateRange['start']; ?> a <?php echo $dateRange['end']; ?></small>
        </div>
        <div class="col-md-4 text-end">
            <div class="btn-group" role="group" style="flex-wrap: wrap;">
                <a href="?page=reportes_v2&period=today" class="btn btn-sm <?php echo $period === 'today' ? 'btn-primary' : 'btn-outline-primary'; ?>">Hoy</a>
                <a href="?page=reportes_v2&period=this_week" class="btn btn-sm <?php echo $period === 'this_week' ? 'btn-primary' : 'btn-outline-primary'; ?>">Semana</a>
                <a href="?page=reportes_v2&period=this_month" class="btn btn-sm <?php echo $period === 'this_month' ? 'btn-primary' : 'btn-outline-primary'; ?>">Mes</a>
            </div>
        </div>
    </div>

    <!-- KPIs -->
    <div class="row mb-4">
        <div class="col-md-3 mb-3">
            <div class="card text-white bg-primary">
                <div class="card-body">
                    <h6 class="card-title">Total Ventas</h6>
                    <h3 class="mb-0">${<?php echo number_format($totalSales, 2); ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card text-white bg-info">
                <div class="card-body">
                    <h6 class="card-title">Órdenes</h6>
                    <h3 class="mb-0"><?php echo $orderCount; ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card text-white bg-success">
                <div class="card-body">
                    <h6 class="card-title">Promedio/Orden</h6>
                    <h3 class="mb-0">${<?php echo number_format($averageSale, 2); ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card text-white bg-warning">
                <div class="card-body">
                    <h6 class="card-title">IVA (16%)</h6>
                    <h3 class="mb-0">${<?php echo number_format($tax, 2); ?></h3>
                </div>
            </div>
        </div>
    </div>

    <!-- Desglose -->
    <div class="row">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-light">
                    <h5 class="mb-0">💰 Desglose de Ventas</h5>
                </div>
                <div class="card-body">
                    <table class="table mb-0">
                        <tbody>
                            <tr>
                                <td><strong>Subtotal (sin IVA)</strong></td>
                                <td class="text-end">${<?php echo number_format($subtotal, 2); ?></td>
                            </tr>
                            <tr class="table-info">
                                <td><strong>IVA (16%)</strong></td>
                                <td class="text-end"><strong>${<?php echo number_format($tax, 2); ?></strong></td>
                            </tr>
                            <tr class="table-success">
                                <td><strong>TOTAL</strong></td>
                                <td class="text-end"><strong>${<?php echo number_format($totalSales, 2); ?></strong></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-5 text-center text-muted">
        <small>Los reportes se actualizan en tiempo real. Órdenes pagadas en el período seleccionado.</small>
    </div>
</div>

<style>
.card {
    border: none;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    transition: transform 0.2s;
}

.card:hover {
    transform: translateY(-2px);
}

.btn-group {
    display: flex;
    gap: 5px;
}
</style>
