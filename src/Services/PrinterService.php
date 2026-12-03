<?php
/**
 * PrinterService - Servicio de Gestión de Impresoras
 * 
 * Maneja impresión térmica para órdenes, recibos y comandas
 * Soporta múltiples impresoras por estación (cocina, bar, desayunos)
 * 
 * @package Kalli\POS\Services
 */

namespace Kalli\POS\Services;

class PrinterService {
    
    protected $printers = [];
    protected $encoding = 'UTF-8';
    protected $paperWidth = 80; // milímetros
    protected $linesPerPage = 32; // líneas por página
    
    public function __construct($printers = []) {
        $this->printers = $printers;
    }
    
    /**
     * Registrar impresora
     * 
     * @param string $name Nombre de impresora
     * @param array $config Configuración (device, ip, puerto, tipo)
     * @return bool
     */
    public function registerPrinter($name, $config) {
        if (empty($name) || empty($config)) {
            return false;
        }
        
        $this->printers[$name] = array_merge(
            [
                'type' => 'thermal',
                'encoding' => $this->encoding,
                'paper_width' => $this->paperWidth,
                'enabled' => true
            ],
            $config
        );
        
        return true;
    }
    
    /**
     * Obtener impresora
     * 
     * @param string $name Nombre de impresora
     * @return array|false
     */
    public function getPrinter($name) {
        return $this->printers[$name] ?? false;
    }
    
    /**
     * Listar impresoras
     * 
     * @return array
     */
    public function listPrinters() {
        return $this->printers;
    }
    
    /**
     * Generar comanda de orden
     * 
     * @param array $order Datos de orden
     * @param string $station Estación ('cocina', 'bar', 'desayunos')
     * @return string Contenido a imprimir
     */
    public function generateOrderTicket($order, $station = 'cocina') {
        $lines = [];
        
        // Encabezado
        $lines[] = $this->centerText('COMANDA');
        $lines[] = $this->centerText($this->uppercase($station));
        $lines[] = $this->divider();
        
        // Info orden
        $lines[] = 'ORDEN: #' . str_pad($order['id'] ?? '', 5, '0', STR_PAD_LEFT);
        $lines[] = 'MESA: ' . ($order['table_number'] ?? 'N/A');
        $lines[] = 'HORA: ' . date('H:i:s');
        $lines[] = 'FECHA: ' . date('Y-m-d');
        $lines[] = $this->divider();
        
        // Items
        $lines[] = '';
        $lines[] = 'CANTIDAD | PRODUCTO';
        $lines[] = $this->divider();
        
        if (isset($order['items']) && is_array($order['items'])) {
            foreach ($order['items'] as $item) {
                $quantity = $item['cantidad'] ?? 1;
                $name = $item['nombre'] ?? 'Producto';
                $notes = $item['notas'] ?? '';
                
                $lines[] = str_pad($quantity, 8) . '| ' . $this->wrapText($name, 15);
                
                if (!empty($notes)) {
                    $lines[] = '    >> ' . $this->wrapText($notes, 20);
                }
            }
        }
        
        $lines[] = $this->divider();
        $lines[] = '';
        
        return implode("\n", $lines);
    }
    
    /**
     * Generar recibo de pago
     * 
     * @param array $order Datos de orden
     * @param array $business Datos del negocio
     * @return string Contenido a imprimir
     */
    public function generateReceipt($order, $business = []) {
        $lines = [];
        
        // Encabezado de negocio
        if (!empty($business)) {
            $lines[] = $this->centerText($this->uppercase($business['name'] ?? 'NEGOCIO'));
            if (!empty($business['address'])) {
                $lines[] = $this->centerText($business['address']);
            }
            if (!empty($business['phone'])) {
                $lines[] = $this->centerText('Tel: ' . $business['phone']);
            }
            $lines[] = $this->divider();
            $lines[] = '';
        }
        
        // Info recibo
        $lines[] = 'RECIBO DE VENTA';
        $lines[] = 'Fecha: ' . date('Y-m-d H:i:s');
        $lines[] = 'Recibo #: ' . str_pad($order['id'] ?? '', 8, '0', STR_PAD_LEFT);
        
        if (isset($order['table_number'])) {
            $lines[] = 'Mesa: ' . $order['table_number'];
        }
        
        $lines[] = $this->divider();
        
        // Detalles
        $lines[] = '';
        $lines[] = $this->formatReceiptLine('DESC', 'CANT', 'P.U', 'TOTAL', true);
        $lines[] = $this->divider();
        
        if (isset($order['items']) && is_array($order['items'])) {
            foreach ($order['items'] as $item) {
                $desc = substr($item['nombre'] ?? '', 0, 20);
                $qty = $item['cantidad'] ?? 1;
                $price = $item['precio'] ?? 0;
                $total = $qty * $price;
                
                $lines[] = $this->formatReceiptLine($desc, $qty, $price, $total);
            }
        }
        
        $lines[] = $this->divider();
        $lines[] = '';
        
        // Totales
        $subtotal = $order['subtotal'] ?? 0;
        $tax = $order['tax'] ?? 0;
        $total = $order['total'] ?? $subtotal + $tax;
        
        $lines[] = $this->rightAlignedText('SUBTOTAL: $ ' . number_format($subtotal, 2));
        $lines[] = $this->rightAlignedText('IVA 16%: $ ' . number_format($tax, 2));
        $lines[] = $this->rightAlignedText('TOTAL: $ ' . number_format($total, 2), true);
        $lines[] = '';
        
        // Método de pago
        if (!empty($order['payment_method'])) {
            $lines[] = 'Pago: ' . $this->uppercase($order['payment_method']);
        }
        
        // Pie
        $lines[] = '';
        $lines[] = $this->centerText('¡GRACIAS POR SU COMPRA!');
        $lines[] = '';
        
        return implode("\n", $lines);
    }
    
    /**
     * Generar reporte de cierre
     * 
     * @param array $closing Datos de cierre
     * @param array $business Datos del negocio
     * @return string Contenido a imprimir
     */
    public function generateClosingReport($closing, $business = []) {
        $lines = [];
        
        // Encabezado
        $lines[] = $this->centerText($this->uppercase($business['name'] ?? 'REPORTE'));
        $lines[] = $this->centerText('CIERRE DE CAJA');
        $lines[] = $this->centerText(date('Y-m-d H:i:s'));
        $lines[] = $this->divider();
        $lines[] = '';
        
        // Resumen
        $lines[] = $this->rightAlignedText('Total de Órdenes: ' . ($closing['order_count'] ?? 0));
        $lines[] = $this->rightAlignedText('Total Ventas: $ ' . number_format($closing['total_sales'] ?? 0, 2), true);
        $lines[] = $this->rightAlignedText('Venta Promedio: $ ' . number_format($closing['average_sale'] ?? 0, 2));
        $lines[] = '';
        
        // Por método de pago
        if (isset($closing['payment_methods'])) {
            $lines[] = 'DESGLOSE POR MÉTODO DE PAGO';
            $lines[] = $this->divider();
            
            foreach ($closing['payment_methods'] as $method => $amount) {
                $lines[] = $this->rightAlignedText($this->uppercase($method) . ': $ ' . number_format($amount, 2));
            }
        }
        
        $lines[] = '';
        $lines[] = $this->divider();
        $lines[] = $this->centerText('FIN DE REPORTE');
        $lines[] = '';
        
        return implode("\n", $lines);
    }
    
    /**
     * Imprimir en impresora
     * 
     * @param string $printerName Nombre de impresora
     * @param string $content Contenido a imprimir
     * @return bool
     */
    public function print($printerName, $content) {
        $printer = $this->getPrinter($printerName);
        
        if (!$printer || !$printer['enabled']) {
            return false;
        }
        
        // Si es tipo network/IP
        if (isset($printer['ip']) && isset($printer['port'])) {
            return $this->printToNetwork($printer['ip'], $printer['port'], $content);
        }
        
        // Si es tipo device
        if (isset($printer['device'])) {
            return $this->printToDevice($printer['device'], $content);
        }
        
        // Log/simulación
        return $this->logPrint($printerName, $content);
    }
    
    /**
     * Imprimir a dispositivo
     * 
     * @param string $device Ruta del dispositivo
     * @param string $content Contenido
     * @return bool
     */
    private function printToDevice($device, $content) {
        try {
            $handle = fopen($device, 'w');
            if ($handle === false) {
                return false;
            }
            
            fwrite($handle, $content);
            fwrite($handle, "\n\n\n"); // Avances de línea
            fclose($handle);
            
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
    
    /**
     * Imprimir a impresora en red
     * 
     * @param string $ip IP de impresora
     * @param int $port Puerto
     * @param string $content Contenido
     * @return bool
     */
    private function printToNetwork($ip, $port, $content) {
        try {
            $socket = fsockopen($ip, $port, $errno, $errstr, 5);
            if (!$socket) {
                return false;
            }
            
            fwrite($socket, $content);
            fwrite($socket, "\n\n\n");
            fclose($socket);
            
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
    
    /**
     * Registrar impresión en log
     * 
     * @param string $printer Nombre de impresora
     * @param string $content Contenido
     * @return bool
     */
    private function logPrint($printer, $content) {
        // Log para desarrollo/testing
        $logFile = __DIR__ . '/../../storage/logs/printer.log';
        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[$timestamp] Printer: $printer\n$content\n---\n";
        
        return error_log($logEntry, 3, $logFile);
    }
    
    /**
     * Funciones de formato
     */
    
    private function centerText($text, $bold = false) {
        $padding = max(0, intval(($this->paperWidth - strlen($text)) / 2));
        $result = str_repeat(' ', $padding) . $text;
        return $bold ? chr(27) . 'E' . $result . chr(27) . 'F' : $result;
    }
    
    private function rightAlignedText($text, $bold = false) {
        $padding = max(0, $this->paperWidth - strlen($text));
        $result = str_repeat(' ', $padding) . $text;
        return $bold ? chr(27) . 'E' . $result . chr(27) . 'F' : $result;
    }
    
    private function divider() {
        return str_repeat('-', $this->paperWidth);
    }
    
    private function uppercase($text) {
        return strtoupper($text);
    }
    
    private function wrapText($text, $width) {
        if (strlen($text) <= $width) {
            return $text;
        }
        return substr($text, 0, $width - 2) . '..';
    }
    
    private function formatReceiptLine($desc, $qty, $price, $total, $header = false) {
        $desc = substr(str_pad($desc, 20), 0, 20);
        $qty = str_pad($qty, 4, ' ', STR_PAD_LEFT);
        $price = str_pad(number_format($price, 2), 7, ' ', STR_PAD_LEFT);
        $total = str_pad(number_format($total, 2), 8, ' ', STR_PAD_LEFT);
        
        return "$desc $qty $price $total";
    }
}
?>
