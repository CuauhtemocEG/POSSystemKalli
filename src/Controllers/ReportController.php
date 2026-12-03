<?php
/**
 * ReportController - Gestión de Reportes
 * 
 * @package Kalli\POS\Controllers
 */

namespace Kalli\POS\Controllers;

class ReportController extends BaseController {
    
    public function list() {
        $this->checkAuth(['reportes' => 'ver']);
        try {
            $stmt = $this->db->prepare("SELECT * FROM reportes ORDER BY created_at DESC LIMIT 20");
            $stmt->execute();
            return $this->respond(['data' => $stmt->fetchAll(\PDO::FETCH_ASSOC)]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function getSalesByDate() {
        $this->checkAuth(['reportes' => 'ver']);
        try {
            $start_date = $this->get('start_date') ?? date('Y-m-01');
            $end_date = $this->get('end_date') ?? date('Y-m-d');
            
            $stmt = $this->db->prepare("
                SELECT DATE(o.created_at) as fecha, COUNT(*) as ordenes, SUM(o.total) as total
                FROM ordenes o
                WHERE DATE(o.created_at) BETWEEN :start AND :end
                GROUP BY DATE(o.created_at)
                ORDER BY fecha DESC
            ");
            $stmt->execute([':start' => $start_date, ':end' => $end_date]);
            
            return $this->respond(['data' => $stmt->fetchAll(\PDO::FETCH_ASSOC)]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function getSalesByProduct() {
        $this->checkAuth(['reportes' => 'ver']);
        try {
            $start_date = $this->get('start_date') ?? date('Y-m-01');
            $end_date = $this->get('end_date') ?? date('Y-m-d');
            
            $stmt = $this->db->prepare("
                SELECT p.nombre, COUNT(oi.id) as cantidad, SUM(oi.precio_unitario * oi.cantidad) as total
                FROM orden_items oi
                JOIN productos p ON oi.producto_id = p.id
                JOIN ordenes o ON oi.orden_id = o.id
                WHERE DATE(o.created_at) BETWEEN :start AND :end
                GROUP BY p.id
                ORDER BY total DESC
            ");
            $stmt->execute([':start' => $start_date, ':end' => $end_date]);
            
            return $this->respond(['data' => $stmt->fetchAll(\PDO::FETCH_ASSOC)]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function getSalesByWaiter() {
        $this->checkAuth(['reportes' => 'ver']);
        try {
            $start_date = $this->get('start_date') ?? date('Y-m-01');
            $end_date = $this->get('end_date') ?? date('Y-m-d');
            
            $stmt = $this->db->prepare("
                SELECT u.nombre, COUNT(o.id) as ordenes, SUM(o.total) as total
                FROM ordenes o
                JOIN usuarios u ON o.mesero_id = u.id
                WHERE DATE(o.created_at) BETWEEN :start AND :end
                GROUP BY u.id
                ORDER BY total DESC
            ");
            $stmt->execute([':start' => $start_date, ':end' => $end_date]);
            
            return $this->respond(['data' => $stmt->fetchAll(\PDO::FETCH_ASSOC)]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function getDailyStats() {
        $this->checkAuth(['reportes' => 'ver']);
        try {
            $date = $this->get('date') ?? date('Y-m-d');
            
            $stmt = $this->db->prepare("
                SELECT 
                    COUNT(DISTINCT o.id) as ordenes_totales,
                    SUM(o.total) as ingresos_totales,
                    COUNT(DISTINCT o.mesa_id) as mesas_utilizadas,
                    AVG(o.total) as ticket_promedio
                FROM ordenes o
                WHERE DATE(o.created_at) = :date AND o.estado IN ('cerrada', 'cancelada')
            ");
            $stmt->execute([':date' => $date]);
            $stats = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            return $this->respond(['data' => $stats]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function exportReport() {
        $this->checkAuth(['reportes' => 'exportar']);
        try {
            $type = $this->get('type') ?? 'sales';
            $format = $this->get('format') ?? 'csv';
            
            // TODO: Implementar exportación
            return $this->respond(['data' => ['status' => 'processing']]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
}
?>
