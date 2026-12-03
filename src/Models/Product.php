<?php
/**
 * Product Model - Entidad de Producto
 * 
 * @package Kalli\POS\Models
 */

namespace Kalli\POS\Models;

class Product {
    public $id;
    public $nombre;
    public $descripcion;
    public $precio;
    public $categoria_id;
    public $activo;
    public $created_at;
    public $updated_at;
    
    private $db;
    
    public function __construct($db = null) {
        $this->db = $db;
    }
    
    public static function find($id, $db) {
        $stmt = $db->prepare("SELECT * FROM productos WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $data = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$data) return null;
        
        $product = new self($db);
        foreach ($data as $key => $value) {
            $product->$key = $value;
        }
        return $product;
    }
    
    public function getCategory() {
        $stmt = $this->db->prepare("SELECT * FROM categorias WHERE id = :id");
        $stmt->execute([':id' => $this->categoria_id]);
        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }
    
    public function isActive() {
        return $this->activo === 1 || $this->activo === '1';
    }
    
    public function save() {
        if ($this->id) {
            $stmt = $this->db->prepare("
                UPDATE productos SET nombre = :nombre, descripcion = :descripcion,
                precio = :precio, categoria_id = :categoria_id, activo = :activo,
                updated_at = NOW() WHERE id = :id
            ");
            return $stmt->execute([
                ':id' => $this->id, ':nombre' => $this->nombre,
                ':descripcion' => $this->descripcion, ':precio' => $this->precio,
                ':categoria_id' => $this->categoria_id, ':activo' => $this->activo
            ]);
        }
        return false;
    }
}
?>
