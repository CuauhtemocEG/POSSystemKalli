<?php
/**
 * ReportService - Servicio de Reportes
 * 
 * Genera reportes de ventas, productos, órdenes
 * Análisis por período: hoy, semana actual, mes actual, semana pasada, mes pasado
 * 
 * @package Kalli\POS\Services
 */

namespace Kalli\POS\Services;

use Kalli\POS\Helpers\DateHelper;

class ReportService {
    
    protected $pdo;
    protected $taxRate = 0.16;
    
    public function __construct($pdo, $taxRate = 0.16) {
        $this->pdo = $pdo;
        $this->taxRate = $taxRate;
    }
    
    /**
     * Generar reporte de ventas por período
     * 
     * @param string $period 'today', 'this_week', 'this_month', 'last_week', 'last_month'
     * @return array Reporte con métricas
     */
    public function getSalesReport($period = 'today') {
        $dateRange = DateHelper::getPeriodRange($period);
        
        $sql = '
            SELECT 
                COUNT(*) as order_count,
                SUM(total) as total_sales,
                AVG(total) as average_sale,
                MIN(total) as min_sale,
                MAX(total) as max_sale,
                COUNT(DISTINCT tabla_id) as tables_served
            FROM ordenes
            WHERE estado = "pagada" 
            AND created_at >= ? 
            AND created_at <= ?
        ';
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$dateRange['start'], $dateRange['end']]);
        
        $data = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return [
            'period' => $period,
            'date_range' => $dateRange,
            'order_count' => (int)($data['order_count'] ?? 0),
            'total_sales' => round((float)($data['total_sales'] ?? 0), 2),
            'average_sale' => round((float)($data['average_sale'] ?? 0), 2),
            'min_sale' => round((float)($data['min_sale'] ?? 0), 2),
            'max_sale' => round((float)($data['max_sale'] ?? 0), 2),
            'tables_served' => (int)($data['tables_served'] ?? 0),
            'subtotal' => round((float)($data['total_sales'] ?? 0) / (1 + $this->taxRate), 2),
            'tax' => round((float)($data['total_sales'] ?? 0) - ((float)($data['total_sales'] ?? 0) / (1 + $this->taxRate)), 2)
        ];
    }
    
    /**
     * Generar reporte de productos más vendidos
     * 
     * @param string $period Período
     * @param int $limit Número de productos
     * @return array Lista de productos
     */
    public function getTopProducts($period = 'today', $limit = 10) {
        $dateRange = DateHelper::getPeriodRange($period);
        
        $sql = '
            SELECT 
                p.id,
                p.nombre,
                p.precio,
                COUNT(od.id) as quantity_sold,
                SUM(od.cantidad) as total_items,
                SUM(od.total) as total_revenue
            FROM productos p
            JOIN orden_detalles od ON p.id = od.producto_id
            JOIN ordenes o ON od.orden_id = o.id
            WHERE o.estado = "pagada"
            AND o.created_at >= ?
            AND o.created_at <= ?
            GROUP BY p.id, p.nombre, p.precio
            ORDER BY total_revenue DESC
            LIMIT ?
        ';
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$dateRange['start'], $dateRange['end'], $limit]);
        
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Generar reporte por método de pago
     * 
     * @param string $period Período
     * @return array Desglose por método
     */
    public function getPaymentMethodReport($period = 'today') {
        $dateRange = DateHelper::getPeriodRange($period);
        
        $sql = '
            SELECT 
                metodo_pago,
                COUNT(*) as order_count,
                SUM(total) as total,
                AVG(total) as average
            FROM ordenes
            WHERE estado = "pagada"
            AND created_at >= ?
            AND created_at <= ?
            GROUP BY metodo_pago
            ORDER BY total DESC
        ';
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$dateRange['start'], $dateRange['end']]);
        
        $results = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        
        return array_map(function($row) {
            return [
                'payment_method' => $row['metodo_pago'] ?? 'efectivo',
                'order_count' => (int)$row['order_count'],
                'total' => round((float)$row['total'], 2),
                'average' => round((float)$row['average'], 2)
            ];
        }, $results);
    }
    
    /**
     * Generar reporte por categoría
     * 
     * @param string $period Período
     * @return array Desglose por categoría
     */
    public function getCategoryReport($period = 'today') {
        $dateRange = DateHelper::getPeriodRange($period);
        
        $sql = '
            SELECT 
                p.categoria,
                COUNT(od.id) as order_count,
                SUM(od.cantidad) as total_items,
                SUM(od.total) as total_revenue,
                AVG(p.precio) as avg_price
            FROM productos p
            JOIN orden_detalles od ON p.id = od.producto_id
            JOIN ordenes o ON od.orden_id = o.id
            WHERE o.estado = "pagada"
            AND o.created_at >= ?
            AND o.created_at <= ?
            GROUP BY p.categoria
            ORDER BY total_revenue DESC
        ';
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$dateRange['start'], $dateRange['end']]);
        
        $results = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        
        return array_map(function($row) {
            return [
                'category' => $row['categoria'] ?? 'Sin categoría',
                'order_count' => (int)$row['order_count'],
                'total_items' => (int)$row['total_items'],
                'total_revenue' => round((float)$row['total_revenue'], 2),
                'avg_price' => round((float)$row['avg_price'], 2)
            ];
        }, $results);
    }
    
    /**
     * Generar reporte por mes
     * 
     * @param int $year Año (default actual)
     * @return array Datos mensuales
     */
    public function getMonthlyReport($year = null) {
        if (!$year) {
            $year = date('Y');
        }
        
        $sql = '
            SELECT 
                MONTH(created_at) as month,
                COUNT(*) as order_count,
                SUM(total) as total_sales
            FROM ordenes
            WHERE estado = "pagada"
            AND YEAR(created_at) = ?
            GROUP BY MONTH(created_at)
            ORDER BY MONTH(created_at)
        ';
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$year]);
        
        $results = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        
        $months = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
                   'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
        
        return array_map(function($row) use ($months) {
            $month = (int)$row['month'];
            return [
                'month' => $month,
                'month_name' => $months[$month] ?? '',
                'order_count' => (int)$row['order_count'],
                'total_sales' => round((float)$row['total_sales'], 2)
            ];
        }, $results);
    }
    
    /**
     * Generar reporte de desempeño por mesa
     * 
     * @param string $period Período
     * @return array Datos por mesa
     */
    public function getTablePerformanceReport($period = 'today') {
        $dateRange = DateHelper::getPeriodRange($period);
        
        $sql = '
            SELECT 
                t.id,
                t.numero,
                COUNT(o.id) as order_count,
                SUM(o.total) as total_revenue,
                AVG(o.total) as average_sale
            FROM mesas t
            LEFT JOIN ordenes o ON t.id = o.tabla_id 
                AND o.estado = "pagada"
                AND o.created_at >= ?
                AND o.created_at <= ?
            GROUP BY t.id, t.numero
            ORDER BY total_revenue DESC
        ';
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$dateRange['start'], $dateRange['end']]);
        
        $results = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        
        return array_map(function($row) {
            return [
                'table_id' => (int)$row['id'],
                'table_number' => $row['numero'],
                'order_count' => (int)$row['order_count'],
                'total_revenue' => round((float)($row['total_revenue'] ?? 0), 2),
                'average_sale' => round((float)($row['average_sale'] ?? 0), 2)
            ];
        }, $results);
    }
    
    /**
     * Generar comparativa período actual vs período anterior
     * 
     * @param string $period 'this_week' o 'this_month'
     * @return array Comparativa
     */
    public function getComparisonReport($period = 'this_week') {
        $currentRange = DateHelper::getPeriodRange($period);
        
        // Período anterior
        if ($period === 'this_week') {
            $previousRange = DateHelper::getPeriodRange('last_week');
        } else {
            $previousRange = DateHelper::getPeriodRange('last_month');
        }
        
        // Datos período actual
        $currentData = $this->getSalesReportByRange(
            $currentRange['start'],
            $currentRange['end']
        );
        
        // Datos período anterior
        $previousData = $this->getSalesReportByRange(
            $previousRange['start'],
            $previousRange['end']
        );
        
        // Calcular variación
        $salesVariation = $previousData['total_sales'] > 0 
            ? (($currentData['total_sales'] - $previousData['total_sales']) / $previousData['total_sales']) * 100
            : 0;
        
        $orderVariation = $previousData['order_count'] > 0
            ? (($currentData['order_count'] - $previousData['order_count']) / $previousData['order_count']) * 100
            : 0;
        
        return [
            'period' => $period,
            'current' => $currentData,
            'previous' => $previousData,
            'sales_variation_percent' => round($salesVariation, 2),
            'order_variation_percent' => round($orderVariation, 2),
            'sales_improved' => $salesVariation >= 0,
            'orders_improved' => $orderVariation >= 0
        ];
    }
    
    /**
     * Obtener datos de ventas por rango de fechas
     * 
     * @param string $startDate Fecha inicio
     * @param string $endDate Fecha fin
     * @return array Datos
     */
    private function getSalesReportByRange($startDate, $endDate) {
        $sql = '
            SELECT 
                COUNT(*) as order_count,
                SUM(total) as total_sales,
                AVG(total) as average_sale
            FROM ordenes
            WHERE estado = "pagada" 
            AND created_at >= ? 
            AND created_at <= ?
        ';
        
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$startDate, $endDate]);
        
        $data = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return [
            'order_count' => (int)($data['order_count'] ?? 0),
            'total_sales' => round((float)($data['total_sales'] ?? 0), 2),
            'average_sale' => round((float)($data['average_sale'] ?? 0), 2)
        ];
    }
}
?>
