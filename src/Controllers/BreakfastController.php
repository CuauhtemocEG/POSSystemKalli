<?php
/**
 * BreakfastController - Gestión de Comandas de Desayunos
 * 
 * @package Kalli\POS\Controllers
 */

namespace Kalli\POS\Controllers;

class BreakfastController extends BaseController {
    
    public function list() {
        $this->checkAuth(['desayunos' => 'ver']);
        try {
            $stmt = $this->db->prepare("
                SELECT oi.*, o.numero_orden, m.nombre as mesa_nombre, p.nombre as producto_nombre
                FROM orden_items oi
                JOIN ordenes o ON oi.orden_id = o.id
                JOIN mesas m ON o.mesa_id = m.id
                JOIN productos p ON oi.producto_id = p.id
                WHERE oi.estado = 'pendiente'
                ORDER BY oi.created_at ASC
            ");
            $stmt->execute();
            return $this->respond(['data' => $stmt->fetchAll(\PDO::FETCH_ASSOC)]);
        } catch (\Exception $e) {
            return $this->respondError("Error al listar comandas", 500, $e->getMessage());
        }
    }
    
    public function markPrepared($id = null) {
        $this->checkAuth(['desayunos' => 'editar']);
        try {
            $id = $id ?? $this->get('id');
            $stmt = $this->db->prepare("UPDATE orden_items SET estado = 'preparado' WHERE id = :id");
            $stmt->execute([':id' => $id]);
            return $this->respond(['data' => ['id' => $id]]);
        } catch (\Exception $e) {
            return $this->respondError("Error al marcar", 500, $e->getMessage());
        }
    }
    
    public function markReady($id = null) {
        $this->checkAuth(['desayunos' => 'editar']);
        try {
            $id = $id ?? $this->get('id');
            $stmt = $this->db->prepare("UPDATE ordenes SET estado = 'lista_para_servir' WHERE id = :id");
            $stmt->execute([':id' => $id]);
            return $this->respond(['data' => ['id' => $id]]);
        } catch (\Exception $e) {
            return $this->respondError("Error al marcar", 500, $e->getMessage());
        }
    }
}
?>
