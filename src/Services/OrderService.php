<?php
/**
 * OrderService - Lógica de negocio para Órdenes
 * 
 * @package Kalli\POS\Services
 */

namespace Kalli\POS\Services;

class OrderService {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Crear una nueva orden
     */
    public function createOrder($mesa_id, $mesero_id) {
        $numero_orden = $this->generateOrderNumber();
        
        $stmt = $this->db->prepare("
            INSERT INTO ordenes (numero_orden, mesa_id, mesero_id, estado, created_at)
            VALUES (:numero, :mesa, :mesero, 'abierta', NOW())
        ");
        
        $stmt->execute([
            ':numero' => $numero_orden,
            ':mesa' => $mesa_id,
            ':mesero' => $mesero_id
        ]);
        
        return $this->db->lastInsertId();
    }
    
    /**
     * Generar número de orden único
     */
    private function generateOrderNumber() {
        $date_prefix = date('YmdHi');
        $random = str_pad(mt_rand(0, 99), 2, '0', STR_PAD_LEFT);
        return $date_prefix . $random;
    }
    
    /**
     * Agregar producto a orden
     */
    public function addProductToOrder($orden_id, $producto_id, $cantidad, $instrucciones = '') {
        // Obtener precio del producto
        $stmt = $this->db->prepare("SELECT precio FROM productos WHERE id = :id");
        $stmt->execute([':id' => $producto_id]);
        $product = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        if (!$product) {
            throw new \Exception("Producto no encontrado");
        }
        
        $stmt = $this->db->prepare("
            INSERT INTO orden_items 
            (orden_id, producto_id, cantidad, precio_unitario, instrucciones, estado, created_at)
            VALUES (:orden_id, :producto_id, :cantidad, :precio, :instrucciones, 'pendiente', NOW())
        ");
        
        $stmt->execute([
            ':orden_id' => $orden_id,
            ':producto_id' => $producto_id,
            ':cantidad' => $cantidad,
            ':precio' => $product['precio'],
            ':instrucciones' => $instrucciones
        ]);
        
        // Actualizar mesa a ocupada
        $this->updateTableStatus($this->getTableByOrderId($orden_id), 'cerrada');
        
        return $this->db->lastInsertId();
    }
    
    /**
     * Remover producto de orden
     */
    public function removeProductFromOrder($item_id) {
        $stmt = $this->db->prepare("DELETE FROM orden_items WHERE id = :id");
        return $stmt->execute([':id' => $item_id]);
    }
    
    /**
     * Cerrar orden
     */
    public function closeOrder($orden_id) {
        $stmt = $this->db->prepare("
            UPDATE ordenes SET estado = 'cerrada', closed_at = NOW() WHERE id = :id
        ");
        return $stmt->execute([':id' => $orden_id]);
    }
    
    /**
     * Cancelar orden
     */
    public function cancelOrder($orden_id) {
        $stmt = $this->db->prepare("
            UPDATE ordenes SET estado = 'cancelada' WHERE id = :id
        ");
        return $stmt->execute([':id' => $orden_id]);
    }
    
    /**
     * Obtener mesa de una orden
     */
    private function getTableByOrderId($orden_id) {
        $stmt = $this->db->prepare("SELECT mesa_id FROM ordenes WHERE id = :id");
        $stmt->execute([':id' => $orden_id]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $result['mesa_id'] ?? null;
    }
    
    /**
     * Actualizar estado de mesa
     */
    private function updateTableStatus($mesa_id, $estado) {
        if (!$mesa_id) return false;
        $stmt = $this->db->prepare("UPDATE mesas SET estado = :estado WHERE id = :id");
        return $stmt->execute([':estado' => $estado, ':id' => $mesa_id]);
    }
    
    /**
     * Calcular total de orden
     */
    public function calculateOrderTotal($orden_id) {
        $stmt = $this->db->prepare("
            SELECT SUM(precio_unitario * cantidad) as total FROM orden_items WHERE orden_id = :orden_id
        ");
        $stmt->execute([':orden_id' => $orden_id]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        $total = $result['total'] ?? 0;
        
        // Guardar total
        $stmt = $this->db->prepare("UPDATE ordenes SET total = :total WHERE id = :id");
        $stmt->execute([':total' => $total, ':id' => $orden_id]);
        
        return $total;
    }
}
?>
