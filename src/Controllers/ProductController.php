<?php
/**
 * ProductController - Gestión de Productos
 * 
 * Consolida la lógica de:
 * - CRUD de productos
 * - Búsqueda de productos
 * - Importación/exportación (CSV, Excel)
 * - Gestión de categorías
 * - Activación/desactivación de productos
 * 
 * @package Kalli\POS\Controllers
 */

namespace Kalli\POS\Controllers;

class ProductController extends BaseController {
    
    /**
     * GET /api/v1/products
     * Listar todos los productos
     */
    public function list() {
        $this->checkAuth(['productos' => 'ver']);
        
        try {
            $page = max(1, (int)($this->get('page') ?? 1));
            $per_page = max(1, min(100, (int)($this->get('per_page') ?? 20)));
            $category_id = $this->get('category_id');
            $active = $this->get('active');
            
            $offset = ($page - 1) * $per_page;
            
            $where = [];
            $params = [];
            
            if ($category_id) {
                $where[] = "categoria_id = :category_id";
                $params['category_id'] = $category_id;
            }
            
            if ($active !== null) {
                $where[] = "activo = :active";
                $params['active'] = (int)$active;
            }
            
            $where_clause = $where ? "WHERE " . implode(" AND ", $where) : "";
            
            $stmt = $this->db->prepare("
                SELECT * FROM productos 
                $where_clause
                ORDER BY nombre ASC
                LIMIT :limit OFFSET :offset
            ");
            
            foreach ($params as $key => $value) {
                $stmt->bindValue(":$key", $value);
            }
            $stmt->bindValue(':limit', $per_page, \PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, \PDO::PARAM_INT);
            
            $stmt->execute();
            $products = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            // Contar total
            $count_stmt = $this->db->prepare("SELECT COUNT(*) as total FROM productos $where_clause");
            foreach ($params as $key => $value) {
                $count_stmt->bindValue(":$key", $value);
            }
            $count_stmt->execute();
            $total = $count_stmt->fetch(\PDO::FETCH_ASSOC)['total'];
            
            return $this->respond([
                'data' => $products,
                'pagination' => [
                    'page' => $page,
                    'per_page' => $per_page,
                    'total' => $total,
                    'pages' => ceil($total / $per_page)
                ]
            ]);
        } catch (\Exception $e) {
            return $this->respondError("Error al listar productos", 500, $e->getMessage());
        }
    }
    
    /**
     * GET /api/v1/products/:id
     * Obtener un producto específico
     */
    public function get($id = null) {
        $this->checkAuth(['productos' => 'ver']);
        
        try {
            $id = $id ?? $this->get('id');
            
            if (!$id) {
                return $this->respondError("ID requerido", 400);
            }
            
            $stmt = $this->db->prepare("SELECT * FROM productos WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $product = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if (!$product) {
                return $this->respondError("Producto no encontrado", 404);
            }
            
            return $this->respond(['data' => $product]);
        } catch (\Exception $e) {
            return $this->respondError("Error al obtener producto", 500, $e->getMessage());
        }
    }
    
    /**
     * POST /api/v1/products
     * Crear nuevo producto
     */
    public function create() {
        $this->checkAuth(['productos' => 'crear']);
        
        try {
            $data = $this->getJsonInput();
            
            // Validar datos requeridos
            $required = ['nombre', 'precio', 'categoria_id'];
            $this->validate($data, $required);
            
            $stmt = $this->db->prepare("
                INSERT INTO productos 
                (nombre, descripcion, precio, categoria_id, activo, created_at)
                VALUES (:nombre, :descripcion, :precio, :categoria_id, :activo, NOW())
            ");
            
            $stmt->execute([
                ':nombre' => $data['nombre'],
                ':descripcion' => $data['descripcion'] ?? '',
                ':precio' => (float)$data['precio'],
                ':categoria_id' => (int)$data['categoria_id'],
                ':activo' => $data['activo'] ?? 1
            ]);
            
            $id = $this->db->lastInsertId();
            
            $this->log("crear", "productos", $id, "Producto '{$data['nombre']}' creado");
            
            return $this->respond(['data' => ['id' => $id]], 201);
        } catch (\Exception $e) {
            return $this->respondError("Error al crear producto", 500, $e->getMessage());
        }
    }
    
    /**
     * PUT /api/v1/products/:id
     * Actualizar producto
     */
    public function update($id = null) {
        $this->checkAuth(['productos' => 'editar']);
        
        try {
            $id = $id ?? $this->get('id');
            if (!$id) return $this->respondError("ID requerido", 400);
            
            // Verificar que existe
            $stmt = $this->db->prepare("SELECT id FROM productos WHERE id = :id");
            $stmt->execute([':id' => $id]);
            if (!$stmt->fetch()) {
                return $this->respondError("Producto no encontrado", 404);
            }
            
            $data = $this->getJsonInput();
            
            $updates = [];
            $params = [':id' => $id];
            
            if (isset($data['nombre'])) {
                $updates[] = "nombre = :nombre";
                $params[':nombre'] = $data['nombre'];
            }
            if (isset($data['descripcion'])) {
                $updates[] = "descripcion = :descripcion";
                $params[':descripcion'] = $data['descripcion'];
            }
            if (isset($data['precio'])) {
                $updates[] = "precio = :precio";
                $params[':precio'] = (float)$data['precio'];
            }
            if (isset($data['categoria_id'])) {
                $updates[] = "categoria_id = :categoria_id";
                $params[':categoria_id'] = (int)$data['categoria_id'];
            }
            if (isset($data['activo'])) {
                $updates[] = "activo = :activo";
                $params[':activo'] = (int)$data['activo'];
            }
            
            if (!$updates) {
                return $this->respondError("No hay campos para actualizar", 400);
            }
            
            $updates[] = "updated_at = NOW()";
            
            $stmt = $this->db->prepare("UPDATE productos SET " . implode(", ", $updates) . " WHERE id = :id");
            $stmt->execute($params);
            
            $this->log("editar", "productos", $id, "Producto actualizado");
            
            return $this->respond(['data' => ['id' => $id]]);
        } catch (\Exception $e) {
            return $this->respondError("Error al actualizar producto", 500, $e->getMessage());
        }
    }
    
    /**
     * DELETE /api/v1/products/:id
     * Eliminar producto
     */
    public function delete($id = null) {
        $this->checkAuth(['productos' => 'eliminar']);
        
        try {
            $id = $id ?? $this->get('id');
            if (!$id) return $this->respondError("ID requerido", 400);
            
            $stmt = $this->db->prepare("DELETE FROM productos WHERE id = :id");
            $stmt->execute([':id' => $id]);
            
            $this->log("eliminar", "productos", $id, "Producto eliminado");
            
            return $this->respond(['data' => ['id' => $id]]);
        } catch (\Exception $e) {
            return $this->respondError("Error al eliminar producto", 500, $e->getMessage());
        }
    }
    
    /**
     * GET /api/v1/products/search?q=...
     * Buscar productos por nombre
     */
    public function search() {
        $this->checkAuth(['productos' => 'ver']);
        
        try {
            $q = $this->get('q');
            if (!$q || strlen($q) < 2) {
                return $this->respondError("Query debe tener mínimo 2 caracteres", 400);
            }
            
            $stmt = $this->db->prepare("
                SELECT id, nombre, precio, categoria_id FROM productos
                WHERE nombre LIKE :q AND activo = 1
                ORDER BY nombre ASC
                LIMIT 20
            ");
            
            $stmt->execute([':q' => "%$q%"]);
            $results = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            return $this->respond(['data' => $results]);
        } catch (\Exception $e) {
            return $this->respondError("Error en búsqueda", 500, $e->getMessage());
        }
    }
    
    /**
     * GET /api/v1/products/categories
     * Listar categorías
     */
    public function listCategories() {
        $this->checkAuth(['productos' => 'ver']);
        
        try {
            $stmt = $this->db->prepare("
                SELECT id, nombre FROM categorias
                ORDER BY nombre ASC
            ");
            $stmt->execute();
            $categories = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            return $this->respond(['data' => $categories]);
        } catch (\Exception $e) {
            return $this->respondError("Error al listar categorías", 500, $e->getMessage());
        }
    }
    
    /**
     * POST /api/v1/products/import
     * Importar productos desde Excel
     */
    public function importExcel() {
        $this->checkAuth(['productos' => 'crear']);
        
        try {
            if (!isset($_FILES['file'])) {
                return $this->respondError("Archivo requerido", 400);
            }
            
            // Validar archivo
            $file = $_FILES['file'];
            $allowed = ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
            
            if (!in_array($file['type'], $allowed)) {
                return $this->respondError("Solo se permiten archivos Excel", 400);
            }
            
            // TODO: Implementar lógica de importación con PhpSpreadsheet
            // Por ahora retorna 200
            
            return $this->respond(['data' => ['imported' => 0, 'message' => 'Importación pendiente de implementación']]);
        } catch (\Exception $e) {
            return $this->respondError("Error al importar", 500, $e->getMessage());
        }
    }
    
    /**
     * GET /api/v1/products/export/csv
     * Exportar productos como CSV
     */
    public function exportCsv() {
        $this->checkAuth(['productos' => 'ver']);
        
        try {
            $stmt = $this->db->prepare("
                SELECT id, nombre, descripcion, precio, categoria_id, activo
                FROM productos
                ORDER BY nombre ASC
            ");
            $stmt->execute();
            $products = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="productos_' . date('Y-m-d') . '.csv"');
            
            $output = fopen('php://output', 'w');
            fputcsv($output, ['ID', 'Nombre', 'Descripción', 'Precio', 'Categoría', 'Activo']);
            
            foreach ($products as $row) {
                fputcsv($output, $row);
            }
            
            fclose($output);
            exit;
        } catch (\Exception $e) {
            return $this->respondError("Error al exportar", 500, $e->getMessage());
        }
    }
}
?>
