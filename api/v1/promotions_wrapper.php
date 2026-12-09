<?php
/**
 * PromotionController Wrapper - Endpoints Legacy para Compatibilidad
 * 
 * Este archivo proporciona endpoints adicionales para compatibilidad con
 * llamadas legacy desde las vistas mientras se hace la migración.
 * 
 * GET /api/v1/promotions/categories → listar categorías
 * 
 * @deprecated Use the main PromotionController methods instead
 */

namespace Kalli\POS\API;

class PromotionControllerWrapper {
    
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * GET /api/v1/promotions/categories
     * Obtener categorías para promociones
     */
    public function listCategories() {
        try {
            // Query para obtener categorías únicas de productos
            $stmt = $this->db->prepare("
                SELECT DISTINCT 
                    id,
                    categoria as nombre,
                    categoria as categoria
                FROM productos 
                WHERE categoria IS NOT NULL
                AND categoria != ''
                ORDER BY categoria ASC
            ");
            $stmt->execute();
            $categories = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'data' => $categories,
                'total' => count($categories)
            ]);
            
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }
}
