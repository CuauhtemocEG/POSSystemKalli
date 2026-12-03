<?php
/**
 * SettingsController - Gestión de Configuración
 * 
 * @package Kalli\POS\Controllers
 */

namespace Kalli\POS\Controllers;

class SettingsController extends BaseController {
    
    public function list() {
        $this->checkAuth(['configuracion' => 'ver']);
        try {
            $stmt = $this->db->prepare("SELECT clave, valor FROM configuracion ORDER BY clave ASC");
            $stmt->execute();
            $settings = [];
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $settings[$row['clave']] = $row['valor'];
            }
            return $this->respond(['data' => $settings]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function get($key = null) {
        $this->checkAuth(['configuracion' => 'ver']);
        try {
            $key = $key ?? $this->get('key');
            if (!$key) return $this->respondError("Key requerida", 400);
            
            $stmt = $this->db->prepare("SELECT valor FROM configuracion WHERE clave = :clave");
            $stmt->execute([':clave' => $key]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if (!$result) return $this->respondError("No encontrado", 404);
            return $this->respond(['data' => ['key' => $key, 'value' => $result['valor']]]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function update() {
        $this->checkAuth(['configuracion' => 'editar']);
        try {
            $data = $this->getJsonInput();
            $this->validate($data, ['key', 'value']);
            
            $stmt = $this->db->prepare("
                INSERT INTO configuracion (clave, valor, updated_at) 
                VALUES (:clave, :valor, NOW())
                ON DUPLICATE KEY UPDATE valor = :valor, updated_at = NOW()
            ");
            $stmt->execute([
                ':clave' => $data['key'],
                ':valor' => $data['value']
            ]);
            
            $this->log("editar", "configuracion", $data['key'], "Configuración actualizada");
            
            return $this->respond(['data' => ['key' => $data['key']]]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function getRestaurantInfo() {
        try {
            $stmt = $this->db->prepare("
                SELECT valor FROM configuracion 
                WHERE clave IN ('RESTAURANT_NAME', 'RESTAURANT_ADDRESS', 'RESTAURANT_PHONE', 'RESTAURANT_EMAIL')
            ");
            $stmt->execute();
            $info = [];
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $info[] = $row;
            }
            return $this->respond(['data' => $info]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function getTableConfig() {
        try {
            $stmt = $this->db->prepare("
                SELECT valor FROM configuracion 
                WHERE clave IN ('TABLES_PER_ROW', 'TABLE_LAYOUT', 'AUTO_CLOSE_EMPTY_TABLES')
            ");
            $stmt->execute();
            $config = [];
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $config[] = $row;
            }
            return $this->respond(['data' => $config]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
}
?>
