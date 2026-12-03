<?php
/**
 * CalculationService - Servicio de Cálculos
 * 
 * Maneja cálculos de órdenes: totales, promociones, impuestos, cambio
 * 
 * @package Kalli\POS\Services
 */

namespace Kalli\POS\Services;

class CalculationService {
    
    protected $taxRate = 0.16; // IVA 16%
    protected $currency = 'MXN';
    
    public function __construct($taxRate = 0.16) {
        $this->taxRate = $taxRate;
    }
    
    /**
     * Calcular total de orden con artículos
     * 
     * @param array $items Artículos de la orden
     *                      [['id' => 1, 'precio' => 100, 'cantidad' => 2, 'descuento' => 0], ...]
     * @return array Total con desglose
     */
    public function calculateOrderTotal($items) {
        $subtotal = 0;
        $totalDiscount = 0;
        
        foreach ($items as $item) {
            $itemSubtotal = ($item['precio'] ?? 0) * ($item['cantidad'] ?? 1);
            $itemDiscount = $itemSubtotal * (($item['descuento'] ?? 0) / 100);
            
            $subtotal += $itemSubtotal;
            $totalDiscount += $itemDiscount;
        }
        
        $subtotalAfterDiscount = $subtotal - $totalDiscount;
        $tax = $subtotalAfterDiscount * $this->taxRate;
        $total = $subtotalAfterDiscount + $tax;
        
        return [
            'subtotal' => round($subtotal, 2),
            'discount' => round($totalDiscount, 2),
            'subtotal_after_discount' => round($subtotalAfterDiscount, 2),
            'tax' => round($tax, 2),
            'total' => round($total, 2),
            'item_count' => count($items),
            'currency' => $this->currency
        ];
    }
    
    /**
     * Calcular cambio
     * 
     * @param float $total Total de la orden
     * @param float $payment Monto pagado
     * @return array Cambio y validación
     */
    public function calculateChange($total, $payment) {
        $payment = (float)$payment;
        $total = (float)$total;
        
        $change = $payment - $total;
        $isPaid = $change >= 0;
        
        return [
            'total' => round($total, 2),
            'payment' => round($payment, 2),
            'change' => round($change, 2),
            'is_paid' => $isPaid,
            'is_sufficient' => $isPaid,
            'pending' => $isPaid ? 0 : round(abs($change), 2),
            'currency' => $this->currency
        ];
    }
    
    /**
     * Aplicar promoción a orden
     * 
     * @param float $total Total sin promoción
     * @param array $promotion Datos de promoción
     *                         ['tipo' => 'fijo|porcentaje', 'valor' => 100 o 10, 'max_discount' => 500]
     * @return array Total con promoción
     */
    public function applyPromotion($total, $promotion) {
        if (!isset($promotion['tipo']) || !isset($promotion['valor'])) {
            return [
                'original_total' => round($total, 2),
                'discount' => 0,
                'final_total' => round($total, 2),
                'applied' => false
            ];
        }
        
        $discount = 0;
        
        if ($promotion['tipo'] === 'fijo') {
            // Descuento fijo
            $discount = $promotion['valor'];
        } elseif ($promotion['tipo'] === 'porcentaje') {
            // Descuento porcentual
            $discount = $total * ($promotion['valor'] / 100);
        }
        
        // Aplicar máximo descuento si existe
        if (isset($promotion['max_discount']) && $discount > $promotion['max_discount']) {
            $discount = $promotion['max_discount'];
        }
        
        // Validar que descuento no sea mayor al total
        if ($discount > $total) {
            $discount = $total;
        }
        
        $finalTotal = $total - $discount;
        
        return [
            'original_total' => round($total, 2),
            'discount' => round($discount, 2),
            'discount_type' => $promotion['tipo'],
            'final_total' => round($finalTotal, 2),
            'applied' => true,
            'currency' => $this->currency
        ];
    }
    
    /**
     * Calcular cierre de caja
     * 
     * @param array $orders Órdenes completadas [['total' => 100, 'payment_method' => 'cash'], ...]
     * @return array Resumen de cierre
     */
    public function calculateClosing($orders) {
        $totalSales = 0;
        $paymentMethods = [];
        $orderCount = count($orders);
        
        foreach ($orders as $order) {
            $totalSales += (float)($order['total'] ?? 0);
            
            $method = $order['payment_method'] ?? 'efectivo';
            if (!isset($paymentMethods[$method])) {
                $paymentMethods[$method] = 0;
            }
            $paymentMethods[$method] += (float)($order['total'] ?? 0);
        }
        
        $tax = $totalSales * $this->taxRate;
        $subtotal = $totalSales / (1 + $this->taxRate);
        
        return [
            'total_sales' => round($totalSales, 2),
            'subtotal' => round($subtotal, 2),
            'tax' => round($tax, 2),
            'order_count' => $orderCount,
            'payment_methods' => array_map(fn($v) => round($v, 2), $paymentMethods),
            'average_sale' => $orderCount > 0 ? round($totalSales / $orderCount, 2) : 0,
            'currency' => $this->currency
        ];
    }
    
    /**
     * Validar precio
     * 
     * @param float $price Precio a validar
     * @return bool
     */
    public function isValidPrice($price) {
        $price = (float)$price;
        return $price >= 0 && is_numeric($price);
    }
    
    /**
     * Redondear cantidad de dinero
     * 
     * @param float $amount Cantidad
     * @param int $decimals Decimales (default 2)
     * @return float
     */
    public static function roundMoney($amount, $decimals = 2) {
        return round((float)$amount, $decimals);
    }
    
    /**
     * Formatear cantidad de dinero
     * 
     * @param float $amount Cantidad
     * @param string $currency Moneda
     * @return string
     */
    public static function formatMoney($amount, $currency = 'MXN') {
        $symbols = [
            'MXN' => '$',
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£'
        ];
        
        $symbol = $symbols[$currency] ?? '$';
        return $symbol . number_format((float)$amount, 2, '.', ',');
    }
}
?>
