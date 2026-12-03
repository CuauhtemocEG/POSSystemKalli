<?php
/**
 * KitchenController - Gestión de Comandas de Cocina
 * 
 * Consolida la lógica de:
 * - Listar comandas pendientes
 * - Marcar productos como preparados
 * - Marcar órdenes como listas
 * - Impresión de comandas
 * - Gestión de prioridad
 * 
 * @package Kalli\POS\Controllers
 */

namespace Kalli\POS\Controllers;

class KitchenController extends BaseController {
    
    /**
     * GET /api/v1/kitchen
     * Listar comandas de cocina pendientes
     */
    public function list() {
        $this->checkAuth(['cocina' => 'ver']);
        
        try {
            $status = $this->get('status') ?? 'pendiente';
            $priority = $this->get('priority');
            
            $where = ["oi.estado = :status"];
            $params = [':status' => $status];
            
            if ($priority) {
                $where[] = "o.prioridad = :priority";
                $params[':priority'] = $priority;
            }
            
            $where_clause = implode(" AND ", $where);
            
            $stmt = $this->db->prepare("
                SELECT 
                    oi.id,
                    oi.orden_id,
                    o.numero_orden,
                    o.mesa_id,
                    m.nombre as mesa_nombre,
                    p.nombre as producto_nombre,
                    p.descripcion as producto_descripcion,
                    oi.cantidad,
                    oi.instrucciones,
                    oi.created_at,
                    o.prioridad,
                    TIMESTAMPDIFF(MINUTE, oi.created_at, NOW()) as minutos_espera
                FROM orden_items oi
                JOIN ordenes o ON oi.orden_id = o.id
                JOIN mesas m ON o.mesa_id = m.id
                JOIN productos p ON oi.producto_id = p.id
                WHERE $where_clause
                ORDER BY o.prioridad DESC, oi.created_at ASC
            ");
            
            $stmt->execute($params);
            $items = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            return $this->respond(['data' => $items]);
        } catch (\Exception $e) {
            return $this->respondError("Error al listar comandas", 500, $e->getMessage());
        }
    }
    
    /**
     * POST /api/v1/kitchen/:id/mark-prepared
     * Marcar producto como preparado
     */
    public function markPrepared($id = null) {
        $this->checkAuth(['cocina' => 'editar']);
        
        try {
            $id = $id ?? $this->get('id');
            if (!$id) return $this->respondError("ID requerido", 400);
            
            // Verificar que existe
            $stmt = $this->db->prepare("SELECT id FROM orden_items WHERE id = :id");
            $stmt->execute([':id' => $id]);
            if (!$stmt->fetch()) {
                return $this->respondError("Item no encontrado", 404);
            }
            
            // Actualizar estado
            $stmt = $this->db->prepare("
                UPDATE orden_items 
                SET estado = 'preparado', updated_at = NOW()
                WHERE id = :id
            ");
            $stmt->execute([':id' => $id]);
            
            $this->log("editar", "orden_items", $id, "Marcado como preparado");
            
            return $this->respond(['data' => ['id' => $id]]);
        } catch (\Exception $e) {
            return $this->respondError("Error al marcar como preparado", 500, $e->getMessage());
        }
    }
    
    /**
     * POST /api/v1/kitchen/:id/mark-ready
     * Marcar orden como lista (todos los items preparados)
     */
    public function markReady($id = null) {
        $this->checkAuth(['cocina' => 'editar']);
        
        try {
            $id = $id ?? $this->get('id');
            if (!$id) return $this->respondError("ID requerido", 400);
            
            // Verificar que todos los items estén preparados
            $stmt = $this->db->prepare("
                SELECT COUNT(*) as pendiente FROM orden_items
                WHERE orden_id = :orden_id AND estado != 'preparado'
            ");
            $stmt->execute([':orden_id' => $id]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if ($result['pendiente'] > 0) {
                return $this->respondError("No todos los items están preparados", 400);
            }
            
            // Marcar orden como lista
            $stmt = $this->db->prepare("
                UPDATE ordenes 
                SET estado = 'lista_para_servir', updated_at = NOW()
                WHERE id = :id
            ");
            $stmt->execute([':id' => $id]);
            
            // Imprimir comanda automáticamente si está configurado
            if (env('COCINA_AUTO_PRINT')) {
                // TODO: Llamar a PrintService
            }
            
            $this->log("editar", "ordenes", $id, "Orden marcada como lista");
            
            return $this->respond(['data' => ['id' => $id]]);
        } catch (\Exception $e) {
            return $this->respondError("Error al marcar como listo", 500, $e->getMessage());
        }
    }
    
    /**
     * GET /api/v1/kitchen/search
     * Buscar comanda por número de orden
     */
    public function search() {
        $this->checkAuth(['cocina' => 'ver']);
        
        try {
            $q = $this->get('q');
            if (!$q) {
                return $this->respondError("Query requerida", 400);
            }
            
            $stmt = $this->db->prepare("
                SELECT 
                    oi.id,
                    oi.orden_id,
                    o.numero_orden,
                    m.nombre as mesa_nombre,
                    p.nombre as producto_nombre,
                    oi.cantidad,
                    oi.estado
                FROM orden_items oi
                JOIN ordenes o ON oi.orden_id = o.id
                JOIN mesas m ON o.mesa_id = m.id
                JOIN productos p ON oi.producto_id = p.id
                WHERE o.numero_orden LIKE :q OR m.nombre LIKE :q
                ORDER BY oi.created_at ASC
                LIMIT 10
            ");
            
            $stmt->execute([':q' => "%$q%"]);
            $results = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            return $this->respond(['data' => $results]);
        } catch (\Exception $e) {
            return $this->respondError("Error en búsqueda", 500, $e->getMessage());
        }
    }
    
    /**
     * GET /api/v1/kitchen/stats
     * Estadísticas de cocina
     */
    public function getStats() {
        $this->checkAuth(['cocina' => 'ver']);
        
        try {
            $stmt = $this->db->prepare("
                SELECT 
                    COUNT(DISTINCT CASE WHEN oi.estado = 'pendiente' THEN oi.id END) as pendientes,
                    COUNT(DISTINCT CASE WHEN oi.estado = 'preparado' THEN oi.id END) as preparados,
                    COUNT(DISTINCT CASE WHEN o.estado = 'lista_para_servir' THEN o.id END) as ordenes_listas,
                    AVG(TIMESTAMPDIFF(MINUTE, oi.created_at, NOW())) as tiempo_promedio
                FROM orden_items oi
                JOIN ordenes o ON oi.orden_id = o.id
                WHERE oi.estado IN ('pendiente', 'preparado')
            ");
            
            $stmt->execute();
            $stats = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            return $this->respond(['data' => $stats]);
        } catch (\Exception $e) {
            return $this->respondError("Error al obtener estadísticas", 500, $e->getMessage());
        }
    }
}
?>
