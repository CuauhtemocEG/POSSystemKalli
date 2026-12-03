<?php
/**
 * TableService - Lógica de negocio para Mesas
 * 
 * @package Kalli\POS\Services
 */

namespace Kalli\POS\Services;

class TableService {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Obtener todas las mesas
     */
    public function getAllTables() {
        $stmt = $this->db->prepare("SELECT * FROM mesas ORDER BY nombre ASC");
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Obtener mesas disponibles
     */
    public function getAvailableTables() {
        $stmt = $this->db->prepare("SELECT * FROM mesas WHERE estado = 'disponible' ORDER BY nombre ASC");
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Obtener mesas ocupadas
     */
    public function getOccupiedTables() {
        $stmt = $this->db->prepare("SELECT * FROM mesas WHERE estado = 'cerrada' ORDER BY nombre ASC");
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Cambiar mesa de orden
     */
    public function switchTableForOrder($orden_id, $nueva_mesa_id) {
        // Obtener mesa actual
        $stmt = $this->db->prepare("SELECT mesa_id FROM ordenes WHERE id = :id");
        $stmt->execute([':id' => $orden_id]);
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        $mesa_actual = $result['mesa_id'];
        
        // Verificar que nueva mesa está disponible
        $stmt = $this->db->prepare("SELECT estado FROM mesas WHERE id = :id");
        $stmt->execute([':id' => $nueva_mesa_id]);
        $mesa = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        if ($mesa['estado'] !== 'disponible') {
            throw new \Exception("Mesa no disponible");
        }
        
        // Actualizar orden con nueva mesa
        $stmt = $this->db->prepare("UPDATE ordenes SET mesa_id = :mesa_id WHERE id = :id");
        $stmt->execute([':mesa_id' => $nueva_mesa_id, ':id' => $orden_id]);
        
        // Liberar mesa anterior si no tiene otras órdenes abiertas
        $stmt = $this->db->prepare("SELECT COUNT(*) as cnt FROM ordenes WHERE mesa_id = :mesa_id AND estado = 'abierta'");
        $stmt->execute([':mesa_id' => $mesa_actual]);
        $count = $stmt->fetch(\PDO::FETCH_ASSOC)['cnt'];
        
        if ($count == 0) {
            $stmt = $this->db->prepare("UPDATE mesas SET estado = 'disponible' WHERE id = :id");
            $stmt->execute([':id' => $mesa_actual]);
        }
        
        // Ocupar nueva mesa
        $stmt = $this->db->prepare("UPDATE mesas SET estado = 'cerrada' WHERE id = :id");
        $stmt->execute([':id' => $nueva_mesa_id]);
        
        return true;
    }
    
    /**
     * Liberar mesa
     */
    public function freeTable($mesa_id) {
        $stmt = $this->db->prepare("UPDATE mesas SET estado = 'disponible' WHERE id = :id");
        return $stmt->execute([':id' => $mesa_id]);
    }
    
    /**
     * Ocupar mesa
     */
    public function occupyTable($mesa_id) {
        $stmt = $this->db->prepare("UPDATE mesas SET estado = 'cerrada' WHERE id = :id");
        return $stmt->execute([':id' => $mesa_id]);
    }
}
?>
