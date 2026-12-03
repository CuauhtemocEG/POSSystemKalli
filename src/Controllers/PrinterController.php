<?php
/**
 * PrinterController - Gestión de Impresoras y Documentos
 * 
 * @package Kalli\POS\Controllers
 */

namespace Kalli\POS\Controllers;

class PrinterController extends BaseController {
    
    public function list() {
        $this->checkAuth(['impresoras' => 'ver']);
        try {
            $stmt = $this->db->prepare("SELECT * FROM impresoras ORDER BY nombre ASC");
            $stmt->execute();
            return $this->respond(['data' => $stmt->fetchAll(\PDO::FETCH_ASSOC)]);
        } catch (\Exception $e) {
            return $this->respondError("Error al listar impresoras", 500, $e->getMessage());
        }
    }
    
    public function get($id = null) {
        $this->checkAuth(['impresoras' => 'ver']);
        try {
            $id = $id ?? $this->get('id');
            $stmt = $this->db->prepare("SELECT * FROM impresoras WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $printer = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$printer) return $this->respondError("No encontrado", 404);
            return $this->respond(['data' => $printer]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function create() {
        $this->checkAuth(['impresoras' => 'crear']);
        try {
            $data = $this->getJsonInput();
            $this->validate($data, ['nombre', 'tipo']);
            
            $stmt = $this->db->prepare("
                INSERT INTO impresoras (nombre, tipo, ip, puerto, activo, created_at)
                VALUES (:nombre, :tipo, :ip, :puerto, :activo, NOW())
            ");
            $stmt->execute([
                ':nombre' => $data['nombre'],
                ':tipo' => $data['tipo'],
                ':ip' => $data['ip'] ?? '',
                ':puerto' => $data['puerto'] ?? 9100,
                ':activo' => $data['activo'] ?? 1
            ]);
            
            return $this->respond(['data' => ['id' => $this->db->lastInsertId()]], 201);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function update($id = null) {
        $this->checkAuth(['impresoras' => 'editar']);
        try {
            $id = $id ?? $this->get('id');
            $data = $this->getJsonInput();
            
            $updates = [];
            $params = [':id' => $id];
            
            foreach (['nombre', 'tipo', 'ip', 'puerto', 'activo'] as $field) {
                if (isset($data[$field])) {
                    $updates[] = "$field = :$field";
                    $params[":$field"] = $data[$field];
                }
            }
            
            if (!$updates) return $this->respondError("No fields", 400);
            
            $stmt = $this->db->prepare("UPDATE impresoras SET " . implode(", ", $updates) . " WHERE id = :id");
            $stmt->execute($params);
            return $this->respond(['data' => ['id' => $id]]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function delete($id = null) {
        $this->checkAuth(['impresoras' => 'eliminar']);
        try {
            $id = $id ?? $this->get('id');
            $stmt = $this->db->prepare("DELETE FROM impresoras WHERE id = :id");
            $stmt->execute([':id' => $id]);
            return $this->respond(['data' => ['id' => $id]]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function printDocument() {
        $this->checkAuth(['impresoras' => 'usar']);
        try {
            $data = $this->getJsonInput();
            $this->validate($data, ['printer_id', 'content']);
            
            // TODO: Implementar lógica de impresión
            $this->log("usar", "impresoras", $data['printer_id'], "Documento impreso");
            
            return $this->respond(['data' => ['status' => 'sent']]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
}
?>
