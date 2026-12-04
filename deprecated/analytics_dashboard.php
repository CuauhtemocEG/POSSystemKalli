<?php
/**
 * analytics_dashboard.php - Dashboard de acceso rápido a herramientas analíticas
 * 
 * Panel de control principal para ver todas las herramientas de análisis disponibles
 */

// No requiere autenticación por ahora (ajustar según tu sistema)
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Analítico - POS Kalli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root {
            --color-primary: #3b82f6;
            --color-success: #10b981;
            --color-warning: #f59e0b;
            --color-danger: #ef4444;
            --color-dark: #1f2937;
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
            padding: 40px 20px;
        }

        .container-main {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            background: rgba(255, 255, 255, 0.95);
            padding: 40px;
            border-radius: 20px;
            margin-bottom: 40px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
            text-align: center;
        }

        .header h1 {
            color: var(--color-dark);
            font-weight: 800;
            font-size: 2.5rem;
            margin-bottom: 15px;
        }

        .header p {
            color: #6b7280;
            font-size: 1.1rem;
        }

        .tools-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .tool-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            border-top: 4px solid;
            text-decoration: none;
            color: inherit;
            display: flex;
            flex-direction: column;
        }

        .tool-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.2);
            color: inherit;
            text-decoration: none;
        }

        .tool-card.analytics {
            border-top-color: var(--color-primary);
        }

        .tool-card.analytics:hover {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.05), rgba(59, 130, 246, 0.02));
        }

        .tool-card.ordenes {
            border-top-color: var(--color-success);
        }

        .tool-card.ordenes:hover {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.05), rgba(16, 185, 129, 0.02));
        }

        .tool-card.test {
            border-top-color: var(--color-warning);
        }

        .tool-card.test:hover {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.05), rgba(245, 158, 11, 0.02));
        }

        .tool-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
        }

        .tool-card.analytics .tool-icon {
            color: var(--color-primary);
        }

        .tool-card.ordenes .tool-icon {
            color: var(--color-success);
        }

        .tool-card.test .tool-icon {
            color: var(--color-warning);
        }

        .tool-title {
            font-size: 1.3rem;
            font-weight: 700;
            margin-bottom: 10px;
            color: var(--color-dark);
        }

        .tool-description {
            color: #6b7280;
            font-size: 0.95rem;
            line-height: 1.6;
            flex-grow: 1;
            margin-bottom: 15px;
        }

        .tool-features {
            list-style: none;
            padding: 15px 0 0 0;
            border-top: 1px solid #e5e7eb;
            margin-top: 15px;
        }

        .tool-features li {
            color: #6b7280;
            font-size: 0.85rem;
            padding: 5px 0;
            padding-left: 20px;
            position: relative;
        }

        .tool-features li:before {
            content: "✓";
            position: absolute;
            left: 0;
            color: var(--color-success);
            font-weight: bold;
        }

        .btn-access {
            display: inline-block;
            background: linear-gradient(135deg, var(--color-primary), #2563eb);
            color: white;
            padding: 12px 25px;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            font-size: 0.95rem;
            margin-top: auto;
        }

        .tool-card.analytics .btn-access {
            background: linear-gradient(135deg, var(--color-primary), #2563eb);
        }

        .tool-card.ordenes .btn-access {
            background: linear-gradient(135deg, var(--color-success), #059669);
        }

        .tool-card.test .btn-access {
            background: linear-gradient(135deg, var(--color-warning), #d97706);
        }

        .btn-access:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
            color: white;
            text-decoration: none;
        }

        .info-section {
            background: rgba(255, 255, 255, 0.95);
            padding: 30px;
            border-radius: 15px;
            margin-top: 40px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .info-section h2 {
            color: var(--color-dark);
            font-weight: 700;
            margin-bottom: 20px;
        }

        .info-section p {
            color: #6b7280;
            line-height: 1.8;
            margin-bottom: 15px;
        }

        .code-block {
            background: #f3f4f6;
            padding: 15px;
            border-radius: 8px;
            overflow-x: auto;
            margin: 15px 0;
            font-family: 'Courier New', monospace;
            font-size: 0.85rem;
        }

        @media (max-width: 768px) {
            .header h1 {
                font-size: 1.8rem;
            }

            .tools-grid {
                grid-template-columns: 1fr;
            }

            .header {
                padding: 25px;
            }
        }
    </style>
</head>
<body>
    <div class="container-main">
        <!-- Header -->
        <div class="header">
            <h1><i class="bi bi-graph-up"></i> Dashboard Analítico</h1>
            <p>Acceso rápido a herramientas de análisis y reportes profesionales</p>
        </div>

        <!-- Tools Grid -->
        <div class="tools-grid">
            <!-- Reportes Analytics -->
            <a href="views/reportes_analytics.php" class="tool-card analytics">
                <div class="tool-icon">
                    <i class="bi bi-pie-chart"></i>
                </div>
                <div class="tool-title">Reportes Analíticos</div>
                <p class="tool-description">
                    Dashboard completo con gráficos interactivos, comparativas semanales y análisis de ventas
                </p>
                <ul class="tool-features">
                    <li>Comparativa semanal (esta vs pasada)</li>
                    <li>Gráficos interactivos con Chart.js</li>
                    <li>KPIs clave y tendencias</li>
                    <li>Análisis de métodos de pago</li>
                    <li>Productos TOP 5</li>
                    <li>Insights automáticos</li>
                </ul>
                <button class="btn-access">
                    <i class="bi bi-arrow-right"></i> Acceder
                </button>
            </a>

            <!-- Órdenes Mejorado -->
            <a href="views/ordenes_improved.php" class="tool-card ordenes">
                <div class="tool-icon">
                    <i class="bi bi-receipt"></i>
                </div>
                <div class="tool-title">Gestión de Órdenes</div>
                <p class="tool-description">
                    Visor completo de órdenes con filtros avanzados, estadísticas y búsqueda
                </p>
                <ul class="tool-features">
                    <li>Estadísticas rápidas en tiempo real</li>
                    <li>Filtros por periodo y estado</li>
                    <li>Búsqueda avanzada</li>
                    <li>Paginación eficiente</li>
                    <li>Códigos de color por estado</li>
                    <li>Información detallada por orden</li>
                </ul>
                <button class="btn-access">
                    <i class="bi bi-arrow-right"></i> Acceder
                </button>
            </a>

            <!-- Testing -->
            <a href="test_analytics.php" class="tool-card test">
                <div class="tool-icon">
                    <i class="bi bi-bug"></i>
                </div>
                <div class="tool-title">Testing y Validación</div>
                <p class="tool-description">
                    Herramienta de testing para validar que todas las funciones analíticas funcionan correctamente
                </p>
                <ul class="tool-features">
                    <li>Test de getWeeklyComparison()</li>
                    <li>Test de getKeyMetrics()</li>
                    <li>Test de getTopProductsWeek()</li>
                    <li>Test de getPaymentMethodsAnalysis()</li>
                    <li>Test de getHourlyData()</li>
                    <li>Test de getInsights()</li>
                </ul>
                <button class="btn-access">
                    <i class="bi bi-arrow-right"></i> Ejecutar Tests
                </button>
            </a>
        </div>

        <!-- Info Section -->
        <div class="info-section">
            <h2><i class="bi bi-info-circle"></i> Información Técnica</h2>
            
            <p>
                <strong>Ubicación de archivos:</strong>
            </p>
            <div class="code-block">
views/analytics_helpers.php        (Funciones reutilizables)
views/reportes_analytics.php       (Dashboard de reportes)
views/ordenes_improved.php         (Gestión de órdenes)
test_analytics.php                 (Testing)
docs/GUIA_MEJORAS_REPORTES.md     (Documentación)
            </div>

            <p>
                <strong>Integración en el proyecto:</strong>
            </p>
            <p>
                Estos archivos están listos para usar de forma independiente o para ser integrados en tu sistema existente. 
                Ver <a href="docs/GUIA_MEJORAS_REPORTES.md" target="_blank">guía de integración</a> para más detalles.
            </p>

            <p>
                <strong>Dependencias externas:</strong>
            </p>
            <ul>
                <li>Chart.js 4.4.0 (CDN)</li>
                <li>Bootstrap 5.3.0 (CDN)</li>
                <li>Bootstrap Icons 1.11.0 (CDN)</li>
            </ul>

            <p>
                <strong>Requisitos de base de datos:</strong>
            </p>
            <p>
                El sistema utiliza las tablas estándar existentes:
                <code>ordenes, orden_productos, productos, mesas, pagos_parciales</code>
            </p>
            <p>
                No se requieren cambios en la estructura de base de datos.
            </p>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
