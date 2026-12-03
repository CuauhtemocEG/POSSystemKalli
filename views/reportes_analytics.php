<?php
/**
 * reportes_improved.php - Reportes mejorados con análisis y gráficos profesionales
 * 
 * Características:
 * - Comparativa semanal (esta semana vs pasada)
 * - Gráficos interactivos (Chart.js)
 * - KPIs analíticos
 * - Insights automáticos
 * - Análisis por horarios y métodos de pago
 */

// Incluir funciones analíticas
require_once __DIR__ . '/analytics_helpers.php';

// Manejar filtros de fecha
$fechaHoySistema = date('Y-m-d');
$fechaDesde = $_GET['fecha_desde'] ?? $fechaHoySistema;
$fechaHasta = $_GET['fecha_hasta'] ?? $fechaHoySistema;

// Obtener datos analíticos
$comparativaWeb = getWeeklyComparison($pdo);
$metricsWeb = getKeyMetrics($pdo);
$topProductosWeb = getTopProductsWeek($pdo);
$metodoPagoWeb = getPaymentMethodsAnalysis($pdo);
$hourlyDataWeb = getHourlyData($pdo);
$insightsWeb = getInsights($pdo);

// Datos para gráfico de ventas diarias
$condicionGrafico = "creada_en >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
$ventasDiarias = $pdo->query("
    SELECT 
        DATE(creada_en) as fecha,
        COUNT(*) as ordenes,
        COALESCE(SUM(total), 0) as ventas
    FROM ordenes 
    WHERE estado = 'cerrada' 
    AND $condicionGrafico
    GROUP BY DATE(creada_en)
    ORDER BY fecha ASC
")->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes Analíticos - POS Kalli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.js"></script>
    <style>
        :root {
            --color-primary: #3b82f6;
            --color-success: #10b981;
            --color-warning: #f59e0b;
            --color-danger: #ef4444;
            --color-dark: #1f2937;
            --color-light: #f3f4f6;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            padding: 20px;
        }

        .container-main {
            max-width: 1400px;
            margin: 0 auto;
        }

        .header {
            background: rgba(255, 255, 255, 0.95);
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            color: var(--color-dark);
            font-weight: 700;
            font-size: 2.5rem;
            margin-bottom: 10px;
        }

        .header p {
            color: #6b7280;
            font-size: 1.1rem;
        }

        .card-metric {
            background: rgba(255, 255, 255, 0.95);
            border: none;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .card-metric:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.12);
        }

        .metric-value {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--color-primary);
            margin: 10px 0;
        }

        .metric-label {
            color: #6b7280;
            font-size: 0.95rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 600;
        }

        .metric-change {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            margin-top: 10px;
        }

        .metric-change.up {
            background-color: rgba(16, 185, 129, 0.1);
            color: var(--color-success);
        }

        .metric-change.down {
            background-color: rgba(239, 68, 68, 0.1);
            color: var(--color-danger);
        }

        .metric-change.stable {
            background-color: rgba(107, 114, 128, 0.1);
            color: #6b7280;
        }

        .chart-container {
            position: relative;
            height: 350px;
            margin-bottom: 30px;
        }

        .insight-card {
            background: rgba(255, 255, 255, 0.95);
            border-left: 5px solid;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
        }

        .insight-card.success {
            border-left-color: var(--color-success);
            background-color: rgba(16, 185, 129, 0.05);
        }

        .insight-card.warning {
            border-left-color: var(--color-warning);
            background-color: rgba(245, 158, 11, 0.05);
        }

        .insight-card.info {
            border-left-color: var(--color-primary);
            background-color: rgba(59, 130, 246, 0.05);
        }

        .insight-titulo {
            font-weight: 700;
            font-size: 1.1rem;
            margin-bottom: 8px;
            color: var(--color-dark);
        }

        .insight-mensaje {
            color: #6b7280;
            font-size: 0.95rem;
            margin-bottom: 10px;
        }

        .insight-accion {
            display: inline-block;
            background: var(--color-primary);
            color: white;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            text-decoration: none;
            transition: background-color 0.3s ease;
        }

        .insight-accion:hover {
            background-color: #2563eb;
            text-decoration: none;
            color: white;
        }

        .table-custom {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }

        .table-custom th {
            background-color: #f3f4f6;
            font-weight: 700;
            color: var(--color-dark);
            border: none;
            padding: 15px;
        }

        .table-custom td {
            padding: 15px;
            border-color: #e5e7eb;
        }

        .table-custom tbody tr:hover {
            background-color: #f9fafb;
        }

        .badge-method {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .badge-method.efectivo { background-color: rgba(34, 197, 94, 0.15); color: #22c55e; }
        .badge-method.tarjeta { background-color: rgba(59, 130, 246, 0.15); color: var(--color-primary); }
        .badge-method.debito { background-color: rgba(139, 92, 246, 0.15); color: #a78bfa; }
        .badge-method.transferencia { background-color: rgba(249, 115, 22, 0.15); color: #f97316; }

        .comparativa-wrapper {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .filter-section {
            background: rgba(255, 255, 255, 0.95);
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 30px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }

        .btn-primary-custom {
            background: var(--color-primary);
            color: white;
            border: none;
            padding: 10px 25px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }

        .btn-primary-custom:hover {
            background: #2563eb;
        }

        @media (max-width: 768px) {
            .header h1 {
                font-size: 1.8rem;
            }

            .metric-value {
                font-size: 1.8rem;
            }

            .chart-container {
                height: 250px;
            }
        }
    </style>
</head>
<body>
    <div class="container-main">
        <!-- Header -->
        <div class="header">
            <h1><i class="bi bi-graph-up"></i> Reportes Analíticos</h1>
            <p>Análisis completo de ventas, tendencias y métricas clave</p>
        </div>

        <!-- Filtros -->
        <div class="filter-section">
            <div class="row align-items-end">
                <div class="col-md-3 mb-3">
                    <label class="form-label fw-600">Desde</label>
                    <input type="date" id="fecha-desde" class="form-control" value="<?= htmlspecialchars($fechaDesde) ?>">
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label fw-600">Hasta</label>
                    <input type="date" id="fecha-hasta" class="form-control" value="<?= htmlspecialchars($fechaHasta) ?>">
                </div>
                <div class="col-md-6 mb-3">
                    <button onclick="aplicarFiltros()" class="btn-primary-custom w-100">
                        <i class="bi bi-funnel"></i> Aplicar Filtros
                    </button>
                </div>
            </div>
        </div>

        <!-- Comparativa Semanal -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card-metric">
                    <div class="metric-label">Ventas Esta Semana</div>
                    <div class="metric-value">$<?= number_format($comparativaWeb['actual'], 2) ?></div>
                    <div class="metric-label" style="margin-top: 15px;">Órdenes: <?= $comparativaWeb['ordenes_actual'] ?></div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card-metric">
                    <div class="metric-label">Ventas Semana Pasada</div>
                    <div class="metric-value">$<?= number_format($comparativaWeb['pasada'], 2) ?></div>
                    <div class="metric-label" style="margin-top: 15px;">Órdenes: <?= $comparativaWeb['ordenes_pasada'] ?></div>
                </div>
            </div>
        </div>

        <!-- Cambio Porcentual -->
        <div class="row mb-4">
            <div class="col-md-12">
                <div class="card-metric">
                    <div class="metric-label">Cambio Semanal</div>
                    <div style="font-size: 2.5rem; font-weight: 700; margin: 10px 0;">
                        <?= $comparativaWeb['direccion'] ?> <?= abs($comparativaWeb['cambio_porcentaje']) ?>%
                    </div>
                    <div class="metric-change <?= strtolower($comparativaWeb['tendencia']) ?>">
                        <?php 
                        $textoTendencia = match($comparativaWeb['tendencia']) {
                            'up' => 'Crecimiento positivo',
                            'down' => 'Decremento',
                            'stable' => 'Sin cambios'
                        };
                        echo $textoTendencia;
                        ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Insights Automáticos -->
        <div class="row mb-4">
            <div class="col-md-12">
                <h3 style="color: white; margin-bottom: 20px;">📊 Insights Automáticos</h3>
                <?php foreach ($insightsWeb as $insight): ?>
                    <div class="insight-card <?= strtolower($insight['tipo']) ?>">
                        <div class="insight-titulo"><?= $insight['titulo'] ?></div>
                        <div class="insight-mensaje"><?= $insight['mensaje'] ?></div>
                        <a href="#" class="insight-accion"><?= $insight['accion'] ?></a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- KPIs Clave -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="card-metric">
                    <div class="metric-label">Ticket Promedio Hoy</div>
                    <div class="metric-value">$<?= number_format($metricsWeb['ticket_hoy'], 2) ?></div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card-metric">
                    <div class="metric-label">Ticket Promedio Semana</div>
                    <div class="metric-value">$<?= number_format($metricsWeb['ticket_semana'], 2) ?></div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card-metric">
                    <div class="metric-label">Mesas Utilizadas Hoy</div>
                    <div class="metric-value"><?= $metricsWeb['mesas_hoy'] ?></div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card-metric">
                    <div class="metric-label">Tiempo Promedio</div>
                    <div class="metric-value"><?= $metricsWeb['tiempo_promedio'] ?> min</div>
                </div>
            </div>
        </div>

        <!-- Gráfico de Ventas Diarias -->
        <div class="row mb-4">
            <div class="col-md-12">
                <div class="card-metric">
                    <h5 style="margin-bottom: 20px; color: var(--color-dark);">Tendencia de Ventas (Últimos 30 días)</h5>
                    <div class="chart-container">
                        <canvas id="chartVentasDiarias"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Gráfico de Comparativa Horaria -->
        <div class="row mb-4">
            <div class="col-md-12">
                <div class="card-metric">
                    <h5 style="margin-bottom: 20px; color: var(--color-dark);">Comparativa Horaria (Esta Semana vs Pasada)</h5>
                    <div class="chart-container">
                        <canvas id="chartHorario"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Gráfico Métodos de Pago -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card-metric">
                    <h5 style="margin-bottom: 20px; color: var(--color-dark);">Distribución por Método de Pago</h5>
                    <div class="chart-container">
                        <canvas id="chartMetodosPago"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card-metric">
                    <h5 style="margin-bottom: 20px; color: var(--color-dark);">Cambio en Métodos de Pago</h5>
                    <div class="chart-container">
                        <canvas id="chartCambioMetodos"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Productos TOP 5 -->
        <div class="row mb-4">
            <div class="col-md-12">
                <div class="table-custom">
                    <h5 style="padding: 20px; padding-bottom: 0; color: var(--color-dark); margin-bottom: 15px;">
                        🏆 Productos Top 5 Esta Semana
                    </h5>
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th style="text-align: center;">Cantidad</th>
                                <th style="text-align: center;">Órdenes</th>
                                <th style="text-align: right;">Ingresos</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($topProductosWeb as $producto): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($producto['nombre']) ?></strong></td>
                                <td style="text-align: center;"><?= $producto['cantidad'] ?></td>
                                <td style="text-align: center;"><?= $producto['ordenes'] ?></td>
                                <td style="text-align: right;"><strong>$<?= number_format($producto['ingresos'], 2) ?></strong></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Métodos de Pago Detallado -->
        <div class="row mb-4">
            <div class="col-md-12">
                <div class="table-custom">
                    <h5 style="padding: 20px; padding-bottom: 0; color: var(--color-dark); margin-bottom: 15px;">
                        💳 Análisis de Métodos de Pago
                    </h5>
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Método</th>
                                <th style="text-align: center;">Órdenes</th>
                                <th style="text-align: right;">Semana Actual</th>
                                <th style="text-align: right;">Semana Pasada</th>
                                <th style="text-align: center;">Cambio</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($metodoPagoWeb as $metodo): ?>
                            <tr>
                                <td>
                                    <span class="badge-method <?= strtolower($metodo['metodo_pago']) ?>">
                                        <?= ucfirst($metodo['metodo_pago']) ?>
                                    </span>
                                </td>
                                <td style="text-align: center;"><?= $metodo['ordenes'] ?></td>
                                <td style="text-align: right;"><strong>$<?= number_format($metodo['total'], 2) ?></strong></td>
                                <td style="text-align: right;">$<?= number_format($metodo['total_pasada'], 2) ?></td>
                                <td style="text-align: center;">
                                    <span class="metric-change <?= strtolower($metodo['tendencia']) === '↑' ? 'up' : (strtolower($metodo['tendencia']) === '↓' ? 'down' : 'stable') ?>">
                                        <?= $metodo['tendencia'] ?> <?= abs($metodo['cambio_porcentaje']) ?>%
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Datos para gráficos
        const ventasDiarias = <?= json_encode($ventasDiarias) ?>;
        const hourlyData = <?= json_encode($hourlyDataWeb) ?>;
        const metodoPagos = <?= json_encode($metodoPagoWeb) ?>;

        // Gráfico de Ventas Diarias
        const ctxVentas = document.getElementById('chartVentasDiarias').getContext('2d');
        new Chart(ctxVentas, {
            type: 'line',
            data: {
                labels: ventasDiarias.map(d => new Date(d.fecha).toLocaleDateString('es-ES', {month: 'short', day: 'numeric'})),
                datasets: [{
                    label: 'Ventas',
                    data: ventasDiarias.map(d => parseFloat(d.ventas)),
                    borderColor: '#3b82f6',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4,
                    pointRadius: 5,
                    pointBackgroundColor: '#3b82f6',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointHoverRadius: 7
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        labels: { color: '#6b7280', font: { size: 12, weight: '600' } }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { color: '#6b7280', callback: function(value) { return '$' + value.toLocaleString(); } },
                        grid: { color: 'rgba(107, 114, 128, 0.1)' }
                    },
                    x: {
                        ticks: { color: '#6b7280' },
                        grid: { color: 'rgba(107, 114, 128, 0.1)' }
                    }
                }
            }
        });

        // Gráfico Horario
        const ctxHorario = document.getElementById('chartHorario').getContext('2d');
        new Chart(ctxHorario, {
            type: 'bar',
            data: {
                labels: hourlyData.map(d => d.hora + ':00'),
                datasets: [
                    {
                        label: 'Esta Semana',
                        data: hourlyData.map(d => parseFloat(d.venta_actual)),
                        backgroundColor: '#3b82f6'
                    },
                    {
                        label: 'Semana Pasada',
                        data: hourlyData.map(d => parseFloat(d.venta_pasada)),
                        backgroundColor: '#d1d5db'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        labels: { color: '#6b7280', font: { size: 12, weight: '600' } }
                    }
                },
                scales: {
                    y: {
                        ticks: { color: '#6b7280', callback: function(value) { return '$' + value.toLocaleString(); } },
                        grid: { color: 'rgba(107, 114, 128, 0.1)' }
                    },
                    x: {
                        ticks: { color: '#6b7280' },
                        grid: { color: 'rgba(107, 114, 128, 0.1)' }
                    }
                }
            }
        });

        // Gráfico Métodos de Pago (Pie)
        const ctxMetodos = document.getElementById('chartMetodosPago').getContext('2d');
        new Chart(ctxMetodos, {
            type: 'doughnut',
            data: {
                labels: metodoPagos.map(m => m.metodo_pago.charAt(0).toUpperCase() + m.metodo_pago.slice(1)),
                datasets: [{
                    data: metodoPagos.map(m => parseFloat(m.total)),
                    backgroundColor: ['#10b981', '#3b82f6', '#8b5cf6', '#f97316', '#ef4444'],
                    borderColor: '#fff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        labels: { color: '#6b7280', font: { size: 12, weight: '600' } }
                    }
                }
            }
        });

        // Gráfico Cambio en Métodos
        const ctxCambio = document.getElementById('chartCambioMetodos').getContext('2d');
        new Chart(ctxCambio, {
            type: 'bar',
            data: {
                labels: metodoPagos.map(m => m.metodo_pago.charAt(0).toUpperCase() + m.metodo_pago.slice(1)),
                datasets: [{
                    label: 'Cambio %',
                    data: metodoPagos.map(m => m.cambio_porcentaje),
                    backgroundColor: metodoPagos.map(m => m.cambio_porcentaje > 0 ? '#10b981' : (m.cambio_porcentaje < 0 ? '#ef4444' : '#6b7280'))
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    x: {
                        ticks: { color: '#6b7280', callback: function(value) { return value + '%'; } },
                        grid: { color: 'rgba(107, 114, 128, 0.1)' }
                    },
                    y: {
                        ticks: { color: '#6b7280' },
                        grid: { display: false }
                    }
                }
            }
        });

        function aplicarFiltros() {
            const desde = document.getElementById('fecha-desde').value;
            const hasta = document.getElementById('fecha-hasta').value;
            const url = new URL(window.location);
            url.searchParams.set('fecha_desde', desde);
            url.searchParams.set('fecha_hasta', hasta);
            window.location = url.toString();
        }
    </script>
</body>
</html>
