<?php
/**
 * Table Model - Entidad de Mesa
 * 
 * @package Kalli\POS\Models
 */

namespace Kalli\POS\Models;

class Table {
    public $id;
    public $nombre;
    public $numero;
    public $capacidad;
    public $estado;
    public $ubicacion;
    public $created_at;
    public $updated_at;
    
    private $db;
    
    public function __construct($db = null) {
        $this->db = $db;
    }
    
    public static function find($id, $db) {
        $stmt = $db->prepare("SELECT * FROM mesas WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $data = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$data) return null;
        
        $table = new self($db);
        foreach ($data as $key => $value) {
            $table->$key = $value;
        }
        return $table;
    }
    
    public function getCurrentOrder() {
        $stmt = $this->db->prepare("
            SELECT * FROM ordenes WHERE mesa_id = :mesa_id AND estado = 'abierta'
            ORDER BY created_at DESC LIMIT 1
        ");
        $stmt->execute([':mesa_id' => $this->id]);
        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }
    
    public function isAvailable() {
        return $this->estado === 'disponible';
    }
    
    public function save() {
        if ($this->id) {
            $stmt = $this->db->prepare("
                UPDATE mesas SET nombre = :nombre, numero = :numero,
                capacidad = :capacidad, estado = :estado, ubicacion = :ubicacion,
                updated_at = NOW() WHERE id = :id
            ");
            return $stmt->execute([
                ':id' => $this->id, ':nombre' => $this->nombre, ':numero' => $this->numero,
                ':capacidad' => $this->capacidad, ':estado' => $this->estado,
                ':ubicacion' => $this->ubicacion
            ]);
        }
        return false;
    }
}
?>
