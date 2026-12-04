<?php
/**
 * analytics_api_example.php - Ejemplo de uso de funciones analíticas en API
 * 
 * Este archivo muestra cómo integrar las funciones analíticas en endpoints API
 * Puede ser usado como referencia para la implementación en api/v1.php
 */

header('Content-Type: application/json');

require_once 'views/conexion.php';
require_once 'views/analytics_helpers.php';

$pdo = conexion();
$action = $_GET['action'] ?? null;

// Respuesta base
$response = [
    'success' => false,
    'data' => null,
    'error' => null,
    'timestamp' => date('Y-m-d H:i:s')
];

try {
    switch ($action) {
        // Obtener comparativa semanal
        case 'weekly_comparison':
            $response['data'] = getWeeklyComparison($pdo);
            $response['success'] = true;
            break;

        // Obtener métricas clave
        case 'key_metrics':
            $response['data'] = getKeyMetrics($pdo);
            $response['success'] = true;
            break;

        // Obtener productos TOP 5
        case 'top_products':
            $response['data'] = getTopProductsWeek($pdo);
            $response['success'] = true;
            break;

        // Obtener análisis de métodos de pago
        case 'payment_methods':
            $response['data'] = getPaymentMethodsAnalysis($pdo);
            $response['success'] = true;
            break;

        // Obtener datos horarios
        case 'hourly_data':
            $response['data'] = getHourlyData($pdo);
            $response['success'] = true;
            break;

        // Obtener insights automáticos
        case 'insights':
            $response['data'] = getInsights($pdo);
            $response['success'] = true;
            break;

        // Obtener reporte completo
        case 'full_report':
            $response['data'] = [
                'weekly_comparison' => getWeeklyComparison($pdo),
                'key_metrics' => getKeyMetrics($pdo),
                'top_products' => getTopProductsWeek($pdo),
                'payment_methods' => getPaymentMethodsAnalysis($pdo),
                'hourly_data' => getHourlyData($pdo),
                'insights' => getInsights($pdo)
            ];
            $response['success'] = true;
            break;

        // Acción no válida
        default:
            $response['error'] = 'Acción no válida';
            http_response_code(400);
    }
} catch (Exception $e) {
    $response['error'] = $e->getMessage();
    $response['success'] = false;
    http_response_code(500);
}

echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
?>
