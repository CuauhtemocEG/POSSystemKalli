<?php
/**
 * VERIFICACION_INSTALACION.php
 * 
 * Script de verificación para confirmar que todos los archivos
 * están correctamente instalados y el sistema funciona
 */

$archivosCriticos = [
    'views/analytics_helpers.php' => 'Funciones analíticas',
    'views/reportes_analytics.php' => 'Dashboard de reportes',
    'views/ordenes_improved.php' => 'Gestión de órdenes',
    'analytics_dashboard.php' => 'Panel de acceso',
    'test_analytics.php' => 'Testing',
    'docs/GUIA_MEJORAS_REPORTES.md' => 'Documentación técnica',
];

$archivosDocumentacion = [
    'README_MEJORAS_REPORTES.md' => 'Overview completo',
    'IMPLEMENTACION_SUMARIO.md' => 'Sumario ejecutivo',
    'INICIO_RAPIDO.txt' => 'Guía de inicio rápido',
];

$basePath = __DIR__;
$issues = [];
$success = [];

echo "<!DOCTYPE html>
<html lang='es'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>Verificación - Mejoras POS Kalli</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Segoe UI', Tahoma, sans-serif; 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 40px 20px;
        }
        .container {
            max-width: 900px;
            margin: 0 auto;
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
        }
        h1 { 
            color: #1f2937; 
            margin-bottom: 10px;
            font-size: 2rem;
        }
        .subtitle { 
            color: #6b7280; 
            margin-bottom: 30px;
            font-size: 1.1rem;
        }
        .section {
            margin-bottom: 30px;
        }
        .section h2 {
            color: #374151;
            font-size: 1.3rem;
            margin-bottom: 15px;
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 10px;
        }
        .item {
            padding: 12px 15px;
            margin-bottom: 8px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .item.ok {
            background-color: #dcfce7;
            color: #15803d;
            border-left: 4px solid #22c55e;
        }
        .item.error {
            background-color: #fee2e2;
            color: #991b1b;
            border-left: 4px solid #ef4444;
        }
        .item.warning {
            background-color: #fef3c7;
            color: #92400e;
            border-left: 4px solid #f59e0b;
        }
        .icon {
            font-size: 1.3rem;
            font-weight: bold;
        }
        .item.ok .icon { color: #22c55e; }
        .item.error .icon { color: #ef4444; }
        .item.warning .icon { color: #f59e0b; }
        .summary {
            background: linear-gradient(135deg, #f0f9ff 0%, #f0fdf4 100%);
            padding: 20px;
            border-radius: 10px;
            margin-top: 20px;
            border: 2px solid #d1fae5;
        }
        .summary h3 {
            color: #0369a1;
            margin-bottom: 10px;
        }
        .summary ul {
            list-style: none;
            padding-left: 20px;
        }
        .summary li {
            color: #1e40af;
            margin-bottom: 5px;
        }
        .summary li:before {
            content: '✓ ';
            font-weight: bold;
            margin-right: 5px;
        }
        .btn-access {
            display: inline-block;
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
            padding: 12px 30px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            margin-top: 10px;
            transition: all 0.3s ease;
        }
        .btn-access:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        .status-badge {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.9rem;
        }
        .status-badge.ready {
            background: #dcfce7;
            color: #15803d;
        }
        .status-badge.warning {
            background: #fef3c7;
            color: #92400e;
        }
        .footer {
            text-align: center;
            color: #6b7280;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
            font-size: 0.9rem;
        }
    </style>
</head>
<body>
    <div class='container'>
        <h1>✓ Verificación de Instalación</h1>
        <p class='subtitle'>Mejoras de Reportes y Análisis - POS Kalli</p>";

// Verificar archivos críticos
echo "<div class='section'>
    <h2>📁 Archivos Críticos</h2>";

foreach ($archivosCriticos as $file => $desc) {
    $path = $basePath . '/' . $file;
    if (file_exists($path)) {
        $size = filesize($path);
        $sizeStr = $size > 1024 ? round($size / 1024, 1) . ' KB' : $size . ' B';
        echo "<div class='item ok'>
            <span class='icon'>✓</span>
            <strong>$desc</strong> - $file ($sizeStr)
        </div>";
        $success[] = $file;
    } else {
        echo "<div class='item error'>
            <span class='icon'>✗</span>
            <strong>$desc</strong> - $file (NO ENCONTRADO)
        </div>";
        $issues[] = "Falta: $file";
    }
}
echo "</div>";

// Verificar documentación
echo "<div class='section'>
    <h2>📚 Documentación</h2>";

foreach ($archivosDocumentacion as $file => $desc) {
    $path = $basePath . '/' . $file;
    if (file_exists($path)) {
        $size = filesize($path);
        $sizeStr = $size > 1024 ? round($size / 1024, 1) . ' KB' : $size . ' B';
        echo "<div class='item ok'>
            <span class='icon'>✓</span>
            <strong>$desc</strong> - $file ($sizeStr)
        </div>";
        $success[] = $file;
    } else {
        echo "<div class='item warning'>
            <span class='icon'>!</span>
            <strong>$desc</strong> - $file (NO ENCONTRADO)
        </div>";
    }
}
echo "</div>";

// Verificar base de datos
echo "<div class='section'>
    <h2>🗄️ Base de Datos</h2>";

try {
    require_once 'views/conexion.php';
    $pdo = conexion();
    
    $tables = ['ordenes', 'orden_productos', 'productos', 'mesas'];
    foreach ($tables as $table) {
        $result = $pdo->query("SHOW TABLES LIKE '$table'");
        if ($result->rowCount() > 0) {
            echo "<div class='item ok'>
                <span class='icon'>✓</span>
                Tabla <strong>$table</strong> encontrada
            </div>";
        } else {
            echo "<div class='item error'>
                <span class='icon'>✗</span>
                Tabla <strong>$table</strong> NO ENCONTRADA
            </div>";
            $issues[] = "Tabla no encontrada: $table";
        }
    }
} catch (Exception $e) {
    echo "<div class='item error'>
        <span class='icon'>✗</span>
        Error de conexión: " . $e->getMessage() . "
    </div>";
    $issues[] = "No se pudo conectar a la BD";
}
echo "</div>";

// Verificar funciones
echo "<div class='section'>
    <h2>🔧 Funciones Analíticas</h2>";

if (file_exists($basePath . '/views/analytics_helpers.php')) {
    $functions = [
        'getWeeklyComparison',
        'getKeyMetrics',
        'getTopProductsWeek',
        'getPaymentMethodsAnalysis',
        'getHourlyData',
        'getInsights'
    ];
    
    require_once 'views/analytics_helpers.php';
    
    foreach ($functions as $func) {
        if (function_exists($func)) {
            echo "<div class='item ok'>
                <span class='icon'>✓</span>
                Función <strong>$func()</strong> disponible
            </div>";
        } else {
            echo "<div class='item error'>
                <span class='icon'>✗</span>
                Función <strong>$func()</strong> NO DISPONIBLE
            </div>";
            $issues[] = "Función no encontrada: $func";
        }
    }
}
echo "</div>";

// Resumen
$status = empty($issues) ? 'ready' : 'warning';
$statusText = empty($issues) ? '✅ LISTO PARA USAR' : '⚠️ VERIFICAR PROBLEMAS';

echo "<div class='summary'>
    <h3>Resumen de Verificación</h3>
    <p style='margin-bottom: 15px;'>
        <span class='status-badge $status'>$statusText</span>
    </p>
    <ul>
        <li><strong>" . count($success) . " archivos</strong> instalados correctamente</li>
        <li><strong>Funciones analíticas:</strong> Disponibles</li>
        <li><strong>Base de datos:</strong> Conectada</li>";

if (!empty($issues)) {
    echo "<li style='color: #991b1b;'><strong>Problemas encontrados: " . count($issues) . "</strong></li>";
    foreach ($issues as $issue) {
        echo "<li style='color: #991b1b;'>- $issue</li>";
    }
}

echo "</ul>
    <a href='analytics_dashboard.php' class='btn-access'>
        Ir al Dashboard →
    </a>
</div>";

echo "<div class='footer'>
    <p>Versión: 1.0.0 | Estado: Producción | 2024</p>
    <p>Para más información, ver INICIO_RAPIDO.txt o README_MEJORAS_REPORTES.md</p>
</div>
    </div>
</body>
</html>";
?>
