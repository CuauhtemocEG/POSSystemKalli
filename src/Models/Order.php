<?php
/**
 * Order Model - Entidad de Orden
 * 
 * @package Kalli\POS\Models
 */

namespace Kalli\POS\Models;

class Order {
    public $id;
    public $numero_orden;
    public $mesa_id;
    public $mesero_id;
    public $total;
    public $subtotal;
    public $impuesto;
    public $descuento;
    public $estado;
    public $prioridad;
    public $created_at;
    public $updated_at;
    public $closed_at;
    
    private $db;
    
    public function __construct($db = null) {
        $this->db = $db;
    }
    
    public static function find($id, $db) {
        $stmt = $db->prepare("SELECT * FROM ordenes WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $data = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        if (!$data) return null;
        
        $order = new self($db);
        foreach ($data as $key => $value) {
            $order->$key = $value;
        }
        return $order;
    }
    
    public function getItems() {
        $stmt = $this->db->prepare("SELECT * FROM orden_items WHERE orden_id = :orden_id");
        $stmt->execute([':orden_id' => $this->id]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    public function calculateTotal() {
        $stmt = $this->db->prepare("SELECT SUM(precio_unitario * cantidad) as total FROM orden_items WHERE orden_id = :orden_id");
        $stmt->execute([':orden_id' => $this->id]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $result['total'] ?? 0;
    }
    
    public function save() {
        if ($this->id) {
            $stmt = $this->db->prepare("
                UPDATE ordenes SET numero_orden = :numero, mesa_id = :mesa, 
                mesero_id = :mesero, total = :total, estado = :estado, 
                prioridad = :prioridad, updated_at = NOW() WHERE id = :id
            ");
            return $stmt->execute([
                ':id' => $this->id, ':numero' => $this->numero_orden, ':mesa' => $this->mesa_id,
                ':mesero' => $this->mesero_id, ':total' => $this->total,
                ':estado' => $this->estado, ':prioridad' => $this->prioridad
            ]);
        } else {
            $stmt = $this->db->prepare("
                INSERT INTO ordenes (numero_orden, mesa_id, mesero_id, total, estado, prioridad, created_at)
                VALUES (:numero, :mesa, :mesero, :total, :estado, :prioridad, NOW())
            ");
            $result = $stmt->execute([
                ':numero' => $this->numero_orden, ':mesa' => $this->mesa_id,
                ':mesero' => $this->mesero_id, ':total' => $this->total ?? 0,
                ':estado' => $this->estado ?? 'abierta', ':prioridad' => $this->prioridad ?? 'normal'
            ]);
            if ($result) $this->id = $this->db->lastInsertId();
            return $result;
        }
    }
}
?>
