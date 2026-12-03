<?php
/**
 * ImportService - Servicio de Importación
 * 
 * Maneja la importación de datos desde archivos CSV
 * Principalmente para productos
 * 
 * @package Kalli\POS\Services
 */

namespace Kalli\POS\Services;

use Kalli\POS\Helpers\ValidationHelper;

class ImportService {
    
    protected $pdo;
    protected $errors = [];
    protected $warnings = [];
    protected $imported = 0;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Importar productos desde CSV
     * 
     * @param string $filePath Ruta del archivo CSV
     * @param array $mapping Mapeo de columnas
     *                        ['nombre' => 0, 'precio' => 1, 'descripcion' => 2, etc]
     * @return array Resultado de importación
     */
    public function importProducts($filePath, $mapping = []) {
        if (!file_exists($filePath)) {
            $this->errors[] = 'Archivo no encontrado';
            return $this->getReport();
        }
        
        // Mapeo por defecto
        if (empty($mapping)) {
            $mapping = [
                'nombre' => 0,
                'precio' => 1,
                'descripcion' => 2,
                'categoria' => 3,
                'stock' => 4
            ];
        }
        
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            $this->errors[] = 'No se pudo abrir el archivo';
            return $this->getReport();
        }
        
        $row = 0;
        
        while (($data = fgetcsv($handle, 1000, ',')) !== false) {
            $row++;
            
            // Saltar encabezado
            if ($row === 1) {
                continue;
            }
            
            // Validar datos
            $product = $this->parseProductRow($data, $mapping);
            
            if (!$product) {
                $this->warnings[] = "Fila $row: Falta datos requeridos";
                continue;
            }
            
            // Insertar o actualizar
            if ($this->saveProduct($product)) {
                $this->imported++;
            } else {
                $this->warnings[] = "Fila $row: Error al guardar producto";
            }
        }
        
        fclose($handle);
        
        return $this->getReport();
    }
    
    /**
     * Parsear fila de producto
     * 
     * @param array $data Datos de la fila
     * @param array $mapping Mapeo de columnas
     * @return array|false
     */
    private function parseProductRow($data, $mapping) {
        $product = [];
        
        // Nombre (requerido)
        if (isset($mapping['nombre']) && isset($data[$mapping['nombre']])) {
            $nombre = trim($data[$mapping['nombre']]);
            if (!empty($nombre)) {
                $product['nombre'] = $nombre;
            } else {
                return false;
            }
        } else {
            return false;
        }
        
        // Precio (requerido)
        if (isset($mapping['precio']) && isset($data[$mapping['precio']])) {
            $precio = trim($data[$mapping['precio']]);
            if (ValidationHelper::float($precio) && $precio > 0) {
                $product['precio'] = (float)$precio;
            } else {
                return false;
            }
        } else {
            return false;
        }
        
        // Descripción (opcional)
        if (isset($mapping['descripcion']) && isset($data[$mapping['descripcion']])) {
            $product['descripcion'] = trim($data[$mapping['descripcion']]);
        }
        
        // Categoría (opcional)
        if (isset($mapping['categoria']) && isset($data[$mapping['categoria']])) {
            $product['categoria'] = trim($data[$mapping['categoria']]);
        }
        
        // Stock (opcional)
        if (isset($mapping['stock']) && isset($data[$mapping['stock']])) {
            $stock = trim($data[$mapping['stock']]);
            if (ValidationHelper::integer($stock)) {
                $product['stock'] = (int)$stock;
            }
        }
        
        return $product;
    }
    
    /**
     * Guardar producto en BD
     * 
     * @param array $product Datos del producto
     * @return bool
     */
    private function saveProduct($product) {
        try {
            // Verificar si existe
            $stmt = $this->pdo->prepare('SELECT id FROM productos WHERE nombre = ? LIMIT 1');
            $stmt->execute([$product['nombre']]);
            
            $exists = $stmt->fetch();
            
            if ($exists) {
                // Actualizar
                $sql = 'UPDATE productos SET precio = ?, descripcion = ?, updated_at = NOW() WHERE nombre = ?';
                $params = [
                    $product['precio'],
                    $product['descripcion'] ?? null,
                    $product['nombre']
                ];
            } else {
                // Insertar
                $sql = 'INSERT INTO productos (nombre, precio, descripcion, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())';
                $params = [
                    $product['nombre'],
                    $product['precio'],
                    $product['descripcion'] ?? null
                ];
            }
            
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (\Exception $e) {
            return false;
        }
    }
    
    /**
     * Obtener reporte de importación
     * 
     * @return array
     */
    public function getReport() {
        return [
            'success' => count($this->errors) === 0,
            'imported' => $this->imported,
            'errors' => $this->errors,
            'warnings' => $this->warnings,
            'total_errors' => count($this->errors),
            'total_warnings' => count($this->warnings)
        ];
    }
}
?>
