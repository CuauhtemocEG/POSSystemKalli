<?php
/**
 * test_analytics.php - Testing de funciones analíticas
 * 
 * Ejecutar: php test_analytics.php
 */

require_once __DIR__ . '/views/conexion.php';
require_once __DIR__ . '/views/analytics_helpers.php';

$pdo = conexion();

echo "\n" . str_repeat("=", 60) . "\n";
echo "TESTING DE FUNCIONES ANALÍTICAS\n";
echo str_repeat("=", 60) . "\n\n";

// Test 1: getWeeklyComparison
echo "TEST 1: getWeeklyComparison()\n";
echo "-" . str_repeat("-", 58) . "\n";
try {
    $result = getWeeklyComparison($pdo);
    echo "✓ Función ejecutada correctamente\n";
    echo "  Ventas esta semana: \$" . $result['actual'] . "\n";
    echo "  Ventas semana pasada: \$" . $result['pasada'] . "\n";
    echo "  Cambio: " . $result['cambio_porcentaje'] . "%\n";
    echo "  Tendencia: " . $result['tendencia'] . " " . $result['direccion'] . "\n";
} catch (Exception $e) {
    echo "✗ ERROR: " . $e->getMessage() . "\n";
}
echo "\n";

// Test 2: getKeyMetrics
echo "TEST 2: getKeyMetrics()\n";
echo "-" . str_repeat("-", 58) . "\n";
try {
    $result = getKeyMetrics($pdo);
    echo "✓ Función ejecutada correctamente\n";
    echo "  Ticket hoy: \$" . $result['ticket_hoy'] . "\n";
    echo "  Ticket semana: \$" . $result['ticket_semana'] . "\n";
    echo "  Órdenes hoy: " . $result['ordenes_hoy'] . "\n";
    echo "  Mesas utilizadas: " . $result['mesas_hoy'] . "\n";
    echo "  Tiempo promedio: " . $result['tiempo_promedio'] . " min\n";
} catch (Exception $e) {
    echo "✗ ERROR: " . $e->getMessage() . "\n";
}
echo "\n";

// Test 3: getTopProductsWeek
echo "TEST 3: getTopProductsWeek()\n";
echo "-" . str_repeat("-", 58) . "\n";
try {
    $result = getTopProductsWeek($pdo);
    echo "✓ Función ejecutada correctamente\n";
    echo "  Productos encontrados: " . count($result) . "\n";
    if (!empty($result)) {
        foreach (array_slice($result, 0, 3) as $i => $producto) {
            echo "  " . ($i+1) . ". " . $producto['nombre'] . " - " . $producto['cantidad'] . " unidades\n";
        }
    }
} catch (Exception $e) {
    echo "✗ ERROR: " . $e->getMessage() . "\n";
}
echo "\n";

// Test 4: getPaymentMethodsAnalysis
echo "TEST 4: getPaymentMethodsAnalysis()\n";
echo "-" . str_repeat("-", 58) . "\n";
try {
    $result = getPaymentMethodsAnalysis($pdo);
    echo "✓ Función ejecutada correctamente\n";
    echo "  Métodos de pago encontrados: " . count($result) . "\n";
    foreach ($result as $metodo) {
        echo "  - " . ucfirst($metodo['metodo_pago']) . ": \$" . $metodo['total'] . " (" . $metodo['cambio_porcentaje'] . "%)\n";
    }
} catch (Exception $e) {
    echo "✗ ERROR: " . $e->getMessage() . "\n";
}
echo "\n";

// Test 5: getHourlyData
echo "TEST 5: getHourlyData()\n";
echo "-" . str_repeat("-", 58) . "\n";
try {
    $result = getHourlyData($pdo);
    echo "✓ Función ejecutada correctamente\n";
    echo "  Horas registradas: " . count($result) . "\n";
    if (!empty($result)) {
        foreach (array_slice($result, 0, 3) as $hora) {
            echo "  " . str_pad($hora['hora'], 2, '0', STR_PAD_LEFT) . ":00 - \$" . $hora['venta_actual'] . "\n";
        }
    }
} catch (Exception $e) {
    echo "✗ ERROR: " . $e->getMessage() . "\n";
}
echo "\n";

// Test 6: getInsights
echo "TEST 6: getInsights()\n";
echo "-" . str_repeat("-", 58) . "\n";
try {
    $result = getInsights($pdo);
    echo "✓ Función ejecutada correctamente\n";
    echo "  Insights generados: " . count($result) . "\n";
    foreach (array_slice($result, 0, 3) as $insight) {
        echo "  - [" . strtoupper($insight['tipo']) . "] " . $insight['titulo'] . "\n";
        echo "    " . $insight['mensaje'] . "\n";
    }
} catch (Exception $e) {
    echo "✗ ERROR: " . $e->getMessage() . "\n";
}
echo "\n";

echo str_repeat("=", 60) . "\n";
echo "TESTS COMPLETADOS\n";
echo str_repeat("=", 60) . "\n\n";
?>
