<?php
/**
 * reportes_v2.php - Vista mejorada de reportes usando ReportService
 * 
 * Integración con:
 * - ReportService para datos
 * - ResponseHelper para formato consistente
 * - DateHelper para rangos de período
 * - CalculationService para formato de dinero
 */

// Verificar que PDO está disponible
if (!isset($pdo)) {
    die('❌ PDO no está configurado. Verifica config/conexion.php');
}

// Incluir servicios
require_once __DIR__ . '/../src/Services/ReportService.php';
require_once __DIR__ . '/../src/Services/CalculationService.php';
require_once __DIR__ . '/../src/Helpers/DateHelper.php';
require_once __DIR__ . '/../src/Helpers/ResponseHelper.php';

use Kalli\POS\Services\ReportService;
use Kalli\POS\Services\CalculationService;
use Kalli\POS\Helpers\DateHelper;
use Kalli\POS\Helpers\ResponseHelper;

// Obtener período del query string
$period = $_GET['period'] ?? 'today';
$validPeriods = ['today', 'this_week', 'this_month', 'last_week', 'last_month'];

if (!in_array($period, $validPeriods)) {
    $period = 'today';
}

// Instanciar servicios
try {
    $reportService = new ReportService($pdo);
    $calculationService = new CalculationService(0.16);
    $dateHelper = new DateHelper();

    // Obtener datos
    $salesReport = $reportService->getSalesReport($period);
    $topProducts = $reportService->getTopProducts($period, 10);
    $paymentMethods = $reportService->getPaymentMethodReport($period);
    $categories = $reportService->getCategoryReport($period);
    $tablePerformance = $reportService->getTablePerformanceReport($period);
    $comparison = $reportService->getComparisonReport($period === 'today' ? 'this_week' : $period);
} catch (Exception $e) {
    echo '<div class="alert alert-danger mt-4" role="alert">';
    echo '<h4 class="alert-heading">❌ Error al cargar reportes</h4>';
    echo '<p>' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<hr>';
    echo '<small>Detalles: Verifica que la base de datos tenga datos y que los Services estén configurados correctamente.</small>';
    echo '</div>';
    exit;
}

// Mapeo de períodos a nombres en español
$periodNames = [
    'today' => 'Hoy',
    'this_week' => 'Esta Semana',
    'this_month' => 'Este Mes',
    'last_week' => 'Semana Pasada',
    'last_month' => 'Mes Pasado'
];
$periodName = $periodNames[$period] ?? $period;

?>

<div class="container-fluid mt-4">
    <!-- Encabezado con período y navegación -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h1>Reportes - <span class="text-primary"><?php echo $periodName; ?></span></h1>
            <p class="text-muted">
                Período: <?php echo $salesReport['date_range']['start']; ?> a <?php echo $salesReport['date_range']['end']; ?>
            </p>
        </div>
        <div class="col-md-4 text-end">
            <div class="btn-group" role="group">
                <a href="?page=reportes_v2&period=today" class="btn btn-sm <?php echo $period === 'today' ? 'btn-primary' : 'btn-outline-primary'; ?>">Hoy</a>
                <a href="?page=reportes_v2&period=this_week" class="btn btn-sm <?php echo $period === 'this_week' ? 'btn-primary' : 'btn-outline-primary'; ?>">Semana</a>
                <a href="?page=reportes_v2&period=this_month" class="btn btn-sm <?php echo $period === 'this_month' ? 'btn-primary' : 'btn-outline-primary'; ?>">Mes</a>
                <a href="?page=reportes_v2&period=last_week" class="btn btn-sm <?php echo $period === 'last_week' ? 'btn-primary' : 'btn-outline-primary'; ?>">Semana Pasada</a>
                <a href="?page=reportes_v2&period=last_month" class="btn btn-sm <?php echo $period === 'last_month' ? 'btn-primary' : 'btn-outline-primary'; ?>">Mes Pasado</a>
            </div>
        </div>
    </div>

    <!-- KPIs principales -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card bg-light">
                <div class="card-body">
                    <h6 class="card-title text-muted">Total de Ventas</h6>
                    <h2 class="text-success"><?php echo CalculationService::formatMoney($salesReport['total_sales']); ?></h2>
                    <small class="text-muted">IVA incluido</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-light">
                <div class="card-body">
                    <h6 class="card-title text-muted">Número de Órdenes</h6>
                    <h2 class="text-info"><?php echo $salesReport['order_count']; ?></h2>
                    <small class="text-muted">Órdenes pagadas</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-light">
                <div class="card-body">
                    <h6 class="card-title text-muted">Venta Promedio</h6>
                    <h2 class="text-warning"><?php echo CalculationService::formatMoney($salesReport['average_sale']); ?></h2>
                    <small class="text-muted">Por orden</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-light">
                <div class="card-body">
                    <h6 class="card-title text-muted">Mesas Servidas</h6>
                    <h2 class="text-secondary"><?php echo $salesReport['tables_served']; ?></h2>
                    <small class="text-muted">Mesas activas</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Desglose de IVA -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Desglose de Ventas</h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm">
                        <tr>
                            <td>Subtotal (sin IVA)</td>
                            <td class="text-end"><?php echo CalculationService::formatMoney($salesReport['subtotal']); ?></td>
                        </tr>
                        <tr>
                            <td>IVA (16%)</td>
                            <td class="text-end text-info"><?php echo CalculationService::formatMoney($salesReport['tax']); ?></td>
                        </tr>
                        <tr class="border-top fw-bold">
                            <td>Total</td>
                            <td class="text-end text-success"><?php echo CalculationService::formatMoney($salesReport['total_sales']); ?></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>

        <!-- Comparativa con período anterior -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0">Comparativa vs Período Anterior</h5>
                </div>
                <div class="card-body">
                    <table class="table table-sm">
                        <tr>
                            <td>Ventas Período Actual</td>
                            <td class="text-end"><?php echo CalculationService::formatMoney($comparison['current']['total_sales']); ?></td>
                        </tr>
                        <tr>
                            <td>Ventas Período Anterior</td>
                            <td class="text-end"><?php echo CalculationService::formatMoney($comparison['previous']['total_sales']); ?></td>
                        </tr>
                        <tr class="<?php echo $comparison['sales_improved'] ? 'table-success' : 'table-danger'; ?>">
                            <td>Variación</td>
                            <td class="text-end fw-bold">
                                <?php echo ($comparison['sales_improved'] ? '↑' : '↓') . ' ' . abs($comparison['sales_variation_percent']) . '%'; ?>
                            </td>
                        </tr>
                        <tr>
                            <td>Órdenes Período Actual</td>
                            <td class="text-end"><?php echo $comparison['current']['order_count']; ?></td>
                        </tr>
                        <tr>
                            <td>Órdenes Período Anterior</td>
                            <td class="text-end"><?php echo $comparison['previous']['order_count']; ?></td>
                        </tr>
                        <tr class="<?php echo $comparison['orders_improved'] ? 'table-success' : 'table-danger'; ?>">
                            <td>Variación Órdenes</td>
                            <td class="text-end fw-bold">
                                <?php echo ($comparison['orders_improved'] ? '↑' : '↓') . ' ' . abs($comparison['order_variation_percent']) . '%'; ?>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Métodos de pago -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">Métodos de Pago</h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Método</th>
                                <th class="text-end">Órdenes</th>
                                <th class="text-end">Total</th>
                                <th class="text-end">Promedio</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($paymentMethods as $method): ?>
                            <tr>
                                <td>
                                    <span class="badge bg-info"><?php echo ucfirst($method['payment_method']); ?></span>
                                </td>
                                <td class="text-end"><?php echo $method['order_count']; ?></td>
                                <td class="text-end fw-bold"><?php echo CalculationService::formatMoney($method['total']); ?></td>
                                <td class="text-end"><?php echo CalculationService::formatMoney($method['average']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Categorías más vendidas -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-warning text-dark">
                    <h5 class="mb-0">Ventas por Categoría</h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Categoría</th>
                                <th class="text-end">Items</th>
                                <th class="text-end">Total</th>
                                <th class="text-end">P. Promedio</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $category): ?>
                            <tr>
                                <td><?php echo $category['category']; ?></td>
                                <td class="text-end"><?php echo $category['total_items']; ?></td>
                                <td class="text-end fw-bold"><?php echo CalculationService::formatMoney($category['total_revenue']); ?></td>
                                <td class="text-end"><?php echo CalculationService::formatMoney($category['avg_price']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Top productos -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">Top 10 Productos Más Vendidos</h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Producto</th>
                                <th class="text-end">Precio Unit.</th>
                                <th class="text-end">Órdenes</th>
                                <th class="text-end">Items Vendidos</th>
                                <th class="text-end">Total Generado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $counter = 1; foreach ($topProducts as $product): ?>
                            <tr>
                                <td><?php echo $counter++; ?></td>
                                <td><strong><?php echo $product['nombre']; ?></strong></td>
                                <td class="text-end"><?php echo CalculationService::formatMoney($product['precio']); ?></td>
                                <td class="text-end"><span class="badge bg-secondary"><?php echo $product['quantity_sold']; ?></span></td>
                                <td class="text-end"><?php echo $product['total_items']; ?></td>
                                <td class="text-end fw-bold"><?php echo CalculationService::formatMoney($product['total_revenue']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Desempeño por mesa -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-secondary text-white">
                    <h5 class="mb-0">Desempeño por Mesa</h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Mesa</th>
                                <th class="text-end">Órdenes</th>
                                <th class="text-end">Total Generado</th>
                                <th class="text-end">Venta Promedio</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tablePerformance as $table): ?>
                            <tr>
                                <td><strong><?php echo $table['table_number']; ?></strong></td>
                                <td class="text-end"><span class="badge bg-primary"><?php echo $table['order_count']; ?></span></td>
                                <td class="text-end fw-bold"><?php echo CalculationService::formatMoney($table['total_revenue']); ?></td>
                                <td class="text-end"><?php echo CalculationService::formatMoney($table['average_sale']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Acciones -->
    <div class="row mb-4">
        <div class="col-12">
            <button class="btn btn-primary" onclick="window.print()">
                <i class="fas fa-print"></i> Imprimir Reporte
            </button>
            <button class="btn btn-secondary" onclick="exportarCSV()">
                <i class="fas fa-file-csv"></i> Descargar CSV
            </button>
        </div>
    </div>
</div>

<style>
    .card {
        border-radius: 8px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        transition: transform 0.2s, box-shadow 0.2s;
    }
    
    .card:hover {
        transform: translateY(-4px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    }
    
    .card-header {
        border-radius: 8px 8px 0 0;
        font-weight: 500;
    }
    
    .table-hover tbody tr:hover {
        background-color: #f8f9fa;
    }
    
    @media print {
        .btn-group, button, .btn {
            display: none;
        }
    }
</style>

<script>
function exportarCSV() {
    const table = document.querySelector('table');
    let csv = [];
    
    // Headers
    const headers = Array.from(table.querySelectorAll('thead th'))
        .map(th => th.textContent.trim());
    csv.push(headers.join(','));
    
    // Filas
    Array.from(table.querySelectorAll('tbody tr')).forEach(tr => {
        const row = Array.from(tr.querySelectorAll('td'))
            .map(td => td.textContent.trim())
            .map(text => `"${text}"`);
        csv.push(row.join(','));
    });
    
    // Descargar
    const csvContent = 'data:text/csv;charset=utf-8,' + encodeURIComponent(csv.join('\n'));
    const link = document.createElement('a');
    link.setAttribute('href', csvContent);
    link.setAttribute('download', `reporte_<?php echo $period; ?>_<?php echo date('Y-m-d'); ?>.csv`);
    link.click();
}
</script>
