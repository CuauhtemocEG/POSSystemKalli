<?php
/**
 * PromotionController - Gestión de Promociones y Descuentos
 * 
 * @package Kalli\POS\Controllers
 */

namespace Kalli\POS\Controllers;

class PromotionController extends BaseController {
    
    public function list() {
        $this->checkAuth(['promociones' => 'ver']);
        try {
            $page = max(1, (int)($this->get('page') ?? 1));
            $per_page = max(1, min(100, (int)($this->get('per_page') ?? 20)));
            $offset = ($page - 1) * $per_page;
            
            $stmt = $this->db->prepare("
                SELECT * FROM promociones 
                ORDER BY fecha_inicio DESC
                LIMIT :limit OFFSET :offset
            ");
            $stmt->bindValue(':limit', $per_page, \PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, \PDO::PARAM_INT);
            $stmt->execute();
            $promotions = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            $count_stmt = $this->db->prepare("SELECT COUNT(*) as total FROM promociones");
            $count_stmt->execute();
            $total = $count_stmt->fetch(\PDO::FETCH_ASSOC)['total'];
            
            return $this->respond([
                'data' => $promotions,
                'pagination' => ['page' => $page, 'per_page' => $per_page, 'total' => $total]
            ]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function get($id = null) {
        $this->checkAuth(['promociones' => 'ver']);
        try {
            $id = $id ?? $this->get('id');
            $stmt = $this->db->prepare("SELECT * FROM promociones WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $promo = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$promo) return $this->respondError("No encontrado", 404);
            return $this->respond(['data' => $promo]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function create() {
        $this->checkAuth(['promociones' => 'crear']);
        try {
            $data = $this->getJsonInput();
            $this->validate($data, ['nombre', 'tipo', 'valor']);
            
            $stmt = $this->db->prepare("
                INSERT INTO promociones 
                (nombre, descripcion, tipo, valor, fecha_inicio, fecha_fin, activo, created_at)
                VALUES (:nombre, :descripcion, :tipo, :valor, :fecha_inicio, :fecha_fin, :activo, NOW())
            ");
            $stmt->execute([
                ':nombre' => $data['nombre'],
                ':descripcion' => $data['descripcion'] ?? '',
                ':tipo' => $data['tipo'],
                ':valor' => $data['valor'],
                ':fecha_inicio' => $data['fecha_inicio'] ?? date('Y-m-d'),
                ':fecha_fin' => $data['fecha_fin'] ?? '2099-12-31',
                ':activo' => $data['activo'] ?? 1
            ]);
            
            return $this->respond(['data' => ['id' => $this->db->lastInsertId()]], 201);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function update($id = null) {
        $this->checkAuth(['promociones' => 'editar']);
        try {
            $id = $id ?? $this->get('id');
            $data = $this->getJsonInput();
            
            $updates = [];
            $params = [':id' => $id];
            
            foreach (['nombre', 'descripcion', 'tipo', 'valor', 'fecha_inicio', 'fecha_fin', 'activo'] as $field) {
                if (isset($data[$field])) {
                    $updates[] = "$field = :$field";
                    $params[":$field"] = $data[$field];
                }
            }
            
            if (!$updates) return $this->respondError("No fields", 400);
            
            $stmt = $this->db->prepare("UPDATE promociones SET " . implode(", ", $updates) . " WHERE id = :id");
            $stmt->execute($params);
            return $this->respond(['data' => ['id' => $id]]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function delete($id = null) {
        $this->checkAuth(['promociones' => 'eliminar']);
        try {
            $id = $id ?? $this->get('id');
            $stmt = $this->db->prepare("DELETE FROM promociones WHERE id = :id");
            $stmt->execute([':id' => $id]);
            return $this->respond(['data' => ['id' => $id]]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
}
?>
