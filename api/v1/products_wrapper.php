<?php
/**
 * ProductController Wrapper - Endpoints Legacy para Compatibilidad
 * 
 * Este archivo proporciona endpoints adicionales para compatibilidad con
 * llamadas legacy desde las vistas mientras se hace la migración.
 * 
 * GET /api/v1/products/varieties?producto_id=ID → get_variedades
 * GET /api/v1/products/bulk?limit=N → get_products (alternative)
 * 
 * @deprecated Use the main ProductController methods instead
 */

namespace Kalli\POS\API;

class ProductControllerWrapper {
    
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * GET /api/v1/products/varieties
     * Obtener variedades de un producto
     * Query params: producto_id
     */
    public function getVarieties($producto_id = null) {
        try {
            if (!$producto_id) {
                http_response_code(400);
                return json_encode(['success' => false, 'error' => 'producto_id required']);
            }
            
            // Query para obtener variedades (si existen en DB)
            // Adaptarse a la estructura real de la tabla
            $stmt = $this->db->prepare("
                SELECT DISTINCT 
                    nombre, 
                    presentacion,
                    id as variedad_id
                FROM productos 
                WHERE id = :id
                LIMIT 1
            ");
            $stmt->bindValue(':id', $producto_id, \PDO::PARAM_INT);
            $stmt->execute();
            $producto = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if (!$producto) {
                http_response_code(404);
                return json_encode(['success' => false, 'error' => 'Producto no encontrado']);
            }
            
            // Si existe una tabla separada de variedades, usar esto:
            $varieties_stmt = $this->db->prepare("
                SELECT id, nombre as nombre_variedad, 
                       precio_venta as precio,
                       descripcion
                FROM productos
                WHERE categoria_id = (SELECT categoria_id FROM productos WHERE id = :id)
                AND id != :id
                ORDER BY nombre ASC
            ");
            $varieties_stmt->bindValue(':id', $producto_id, \PDO::PARAM_INT);
            $varieties_stmt->execute();
            $varieties = $varieties_stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'data' => [
                    'producto_id' => $producto_id,
                    'producto' => $producto,
                    'variedades' => $varieties ?? []
                ]
            ]);
            
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }
    
    /**
     * GET /api/v1/products/list-all
     * Listar todos los productos sin paginación (para legacy)
     */
    public function listAll() {
        try {
            $limit = $_GET['limit'] ?? 1000;
            
            $stmt = $this->db->prepare("
                SELECT id, 
                       nombre, 
                       precio_venta as precio,
                       precio_compra,
                       categoria_id,
                       activo,
                       descripcion,
                       imagen_url
                FROM productos
                WHERE activo = 1
                ORDER BY nombre ASC
                LIMIT :limit
            ");
            $stmt->bindValue(':limit', (int)$limit, \PDO::PARAM_INT);
            $stmt->execute();
            $productos = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            http_response_code(200);
            echo json_encode([
                'success' => true,
                'data' => $productos,
                'total' => count($productos)
            ]);
            
        } catch (\Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
    }
}
