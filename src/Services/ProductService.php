<?php
/**
 * ProductService - Lógica de negocio para Productos
 * 
 * @package Kalli\POS\Services
 */

namespace Kalli\POS\Services;

class ProductService {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Obtener productos por categoría
     */
    public function getProductsByCategory($categoria_id) {
        $stmt = $this->db->prepare("
            SELECT * FROM productos WHERE categoria_id = :categoria_id AND activo = 1
            ORDER BY nombre ASC
        ");
        $stmt->execute([':categoria_id' => $categoria_id]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Buscar productos
     */
    public function search($query, $limit = 20) {
        $stmt = $this->db->prepare("
            SELECT * FROM productos WHERE 
            (nombre LIKE :q OR descripcion LIKE :q) AND activo = 1
            ORDER BY nombre ASC LIMIT :limit
        ");
        $stmt->bindValue(':q', "%$query%");
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Obtener categorías
     */
    public function getCategories() {
        $stmt = $this->db->prepare("SELECT * FROM categorias ORDER BY nombre ASC");
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Obtener productos más vendidos
     */
    public function getTopSellingProducts($days = 30) {
        $stmt = $this->db->prepare("
            SELECT p.id, p.nombre, COUNT(oi.id) as cantidad_vendida, SUM(oi.cantidad) as total_items
            FROM orden_items oi
            JOIN productos p ON oi.producto_id = p.id
            WHERE DATE(oi.created_at) >= DATE_SUB(NOW(), INTERVAL :days DAY)
            GROUP BY p.id
            ORDER BY cantidad_vendida DESC
            LIMIT 10
        ");
        $stmt->bindValue(':days', $days, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    
    /**
     * Obtener precio promedio de un producto
     */
    public function getAveragePrice($producto_id) {
        $stmt = $this->db->prepare("
            SELECT AVG(precio_unitario) as promedio FROM orden_items
            WHERE producto_id = :producto_id
        ");
        $stmt->execute([':producto_id' => $producto_id]);
        return $stmt->fetch(\PDO::FETCH_ASSOC)['promedio'] ?? 0;
    }
}
?>
