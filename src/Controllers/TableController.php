<?php
/**
 * TableController - Gestión de Mesas
 * 
 * Consolida la lógica de:
 * - Crear mesas
 * - Verificar disponibilidad de mesas
 * - Asignar/desasignar órdenes a mesas
 * - Cambiar estado de mesas
 * - Eliminar mesas
 * 
 * @package Kalli\POS\Controllers
 */

namespace Kalli\POS\Controllers;

class TableController extends BaseController {
    
    /**
     * GET /api/v1/tables
     * Listar todas las mesas
     * 
     * Query Parameters:
     * - status: available, occupied, reserved, dirty
     * - section: filtrar por sección
     * - page: número de página (default: 1)
     * - per_page: resultados por página (default: 50)
     */
    public function list() {
        $this->checkAuth();
        
        $page = max(1, (int)($this->get('page') ?? 1));
        $per_page = max(1, min(100, (int)($this->get('per_page') ?? 50)));
        $status = $this->get('status');
        $section = $this->get('section');
        
        $offset = ($page - 1) * $per_page;
        
        // Construir query
        $where = [];
        $params = [];
        
        if ($status) {
            $where[] = "m.estado = :status";
            $params['status'] = $status;
        }
        
        if ($section) {
            $where[] = "m.seccion = :section";
            $params['section'] = $section;
        }
        
        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        
        // Obtener total
        $totalSql = "SELECT COUNT(*) as total FROM mesas m $whereClause";
        $totalStmt = $this->prepare($totalSql, $params);
        $totalStmt->execute();
        $totalResult = $totalStmt->fetch(\PDO::FETCH_ASSOC);
        $total = $totalResult['total'] ?? 0;
        
        // Obtener mesas con información de orden actual
        $sql = "
            SELECT m.id, m.nombre as number, m.seccion as section, m.capacidad as capacity,
                   m.estado as status, 
                   CASE WHEN m.estado = 'occupied' THEN o.id ELSE NULL END as current_order_id,
                   CASE WHEN m.estado = 'occupied' THEN o.codigo ELSE NULL END as order_code,
                   CASE WHEN m.estado = 'occupied' THEN COUNT(op.id) ELSE 0 END as items_count,
                   CASE WHEN m.estado = 'occupied' THEN o.total ELSE NULL END as order_total,
                   m.created_at
            FROM mesas m
            LEFT JOIN ordenes o ON m.id = o.mesa_id AND o.estado = 'abierta'
            LEFT JOIN orden_productos op ON o.id = op.orden_id
            $whereClause
            GROUP BY m.id
            ORDER BY m.nombre ASC
            LIMIT :offset, :per_page
        ";
        
        $params['offset'] = $offset;
        $params['per_page'] = $per_page;
        
        $stmt = $this->prepare($sql);
        foreach ($params as $key => $value) {
            if ($key === 'offset' || $key === 'per_page') {
                $stmt->bindValue(':' . $key, $value, \PDO::PARAM_INT);
            } else {
                $stmt->bindValue(':' . $key, $value);
            }
        }
        $stmt->execute();
        $tables = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        
        $this->success([
            'tables' => $tables,
            'pagination' => [
                'total' => (int)$total,
                'page' => $page,
                'per_page' => $per_page,
                'total_pages' => ceil($total / $per_page)
            ]
        ]);
    }
    
    /**
     * POST /api/v1/tables
     * Crear nueva mesa
     */
    public function create() {
        $this->checkAuth();
        $this->checkPermission('mesas', 'crear');
        
        $data = $this->validate($_POST, [
            'number' => ['required', 'string'],
            'capacity' => ['required', 'integer', 'min:1'],
            'section' => ['string']
        ]);
        
        $numero = $data['number'];
        $capacidad = (int)$data['capacity'];
        $seccion = $data['section'] ?? 'Main';
        
        try {
            // Verificar que no exista una mesa con el mismo número
            $existente = $this->queryOne(
                "SELECT id FROM mesas WHERE nombre = :nombre",
                ['nombre' => $numero]
            );
            
            if ($existente) {
                $this->error('Ya existe una mesa con este número', 400);
            }
            
            // Crear mesa
            $stmt = $this->prepare(
                "INSERT INTO mesas (nombre, capacidad, seccion, estado, created_at) 
                 VALUES (:nombre, :capacidad, :seccion, 'available', NOW())",
                [
                    'nombre' => $numero,
                    'capacidad' => $capacidad,
                    'seccion' => $seccion
                ]
            );
            $stmt->execute();
            $mesa_id = $this->pdo->lastInsertId();
            
            // Registrar acción
            $this->log('create', 'table', [
                'table_id' => $mesa_id,
                'number' => $numero,
                'capacity' => $capacidad
            ]);
            
            $this->success([
                'id' => (int)$mesa_id,
                'number' => $numero,
                'capacity' => $capacidad,
                'section' => $seccion,
                'status' => 'available'
            ], 'Mesa creada', 201);
            
        } catch (\Exception $e) {
            if (env('APP_DEBUG')) {
                logError('Error creando mesa', [
                    'error' => $e->getMessage(),
                    'number' => $numero
                ]);
            }
            $this->error('Error al crear la mesa: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * GET /api/v1/tables/:id
     * Obtener datos de una mesa
     */
    public function get($mesa_id) {
        $this->checkAuth();
        
        $mesa = $this->queryOne(
            "SELECT m.id, m.nombre as number, m.seccion as section, m.capacidad as capacity,
                    m.estado as status, m.created_at
             FROM mesas m
             WHERE m.id = :id",
            ['id' => (int)$mesa_id]
        );
        
        if (!$mesa) {
            $this->error('Mesa no encontrada', 404);
        }
        
        // Obtener orden actual si existe
        $orden_actual = $this->queryOne(
            "SELECT o.id, o.codigo, o.estado, o.total, o.numero_personas,
                    COUNT(op.id) as items_count,
                    o.created_at
             FROM ordenes o
             LEFT JOIN orden_productos op ON o.id = op.orden_id
             WHERE o.mesa_id = :mesa_id AND o.estado = 'abierta'
             GROUP BY o.id",
            ['mesa_id' => (int)$mesa_id]
        );
        
        $mesa['current_order'] = $orden_actual;
        $this->success($mesa);
    }
    
    /**
     * PUT /api/v1/tables/:id
     * Actualizar mesa
     */
    public function update($mesa_id) {
        $this->checkAuth();
        $this->checkPermission('mesas', 'editar');
        
        try {
            $mesa = $this->queryOne(
                "SELECT id FROM mesas WHERE id = :id",
                ['id' => (int)$mesa_id]
            );
            
            if (!$mesa) {
                $this->error('Mesa no encontrada', 404);
            }
            
            $numero = $this->post('number');
            $capacidad = $this->post('capacity');
            $seccion = $this->post('section');
            
            $updates = [];
            $params = ['id' => (int)$mesa_id];
            
            if ($numero !== null) {
                // Verificar que no exista otra mesa con este número
                $existente = $this->queryOne(
                    "SELECT id FROM mesas WHERE nombre = :nombre AND id != :id",
                    ['nombre' => $numero, 'id' => (int)$mesa_id]
                );
                
                if ($existente) {
                    $this->error('Ya existe otra mesa con este número', 400);
                }
                
                $updates[] = "nombre = :nombre";
                $params['nombre'] = $numero;
            }
            
            if ($capacidad !== null) {
                $updates[] = "capacidad = :capacidad";
                $params['capacidad'] = (int)$capacidad;
            }
            
            if ($seccion !== null) {
                $updates[] = "seccion = :seccion";
                $params['seccion'] = $seccion;
            }
            
            if (!empty($updates)) {
                $updates[] = "updated_at = NOW()";
                $sql = "UPDATE mesas SET " . implode(', ', $updates) . " WHERE id = :id";
                $this->prepare($sql, $params)->execute();
            }
            
            $this->log('update', 'table', ['table_id' => (int)$mesa_id]);
            $this->success(null, 'Mesa actualizada');
            
        } catch (\Exception $e) {
            if (env('APP_DEBUG')) {
                logError('Error actualizando mesa', [
                    'error' => $e->getMessage(),
                    'table_id' => (int)$mesa_id
                ]);
            }
            $this->error('Error al actualizar la mesa: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * DELETE /api/v1/tables/:id
     * Eliminar mesa
     */
    public function delete($mesa_id) {
        $this->checkAuth();
        $this->checkAdmin();
        
        try {
            $mesa = $this->queryOne(
                "SELECT id, estado FROM mesas WHERE id = :id",
                ['id' => (int)$mesa_id]
            );
            
            if (!$mesa) {
                $this->error('Mesa no encontrada', 404);
            }
            
            if ($mesa['estado'] !== 'available') {
                $this->error('No se puede eliminar una mesa que está en uso', 400);
            }
            
            // Eliminar mesa
            $stmt = $this->prepare(
                "DELETE FROM mesas WHERE id = :id",
                ['id' => (int)$mesa_id]
            );
            $stmt->execute();
            
            $this->log('delete', 'table', ['table_id' => (int)$mesa_id]);
            $this->success(null, 'Mesa eliminada');
            
        } catch (\Exception $e) {
            if (env('APP_DEBUG')) {
                logError('Error eliminando mesa', [
                    'error' => $e->getMessage(),
                    'table_id' => (int)$mesa_id
                ]);
            }
            $this->error('Error al eliminar la mesa: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * GET /api/v1/tables/:id/status
     * Obtener estado actual de mesa
     */
    public function checkStatus($mesa_id) {
        $this->checkAuth();
        
        $mesa = $this->queryOne(
            "SELECT m.id, m.nombre, m.estado as status FROM mesas m WHERE m.id = :id",
            ['id' => (int)$mesa_id]
        );
        
        if (!$mesa) {
            $this->error('Mesa no encontrada', 404);
        }
        
        // Obtener información de orden si existe
        $orden = $this->queryOne(
            "SELECT o.id, o.codigo, o.created_at, COUNT(op.id) as items_count
             FROM ordenes o
             LEFT JOIN orden_productos op ON o.id = op.orden_id
             WHERE o.mesa_id = :mesa_id AND o.estado = 'abierta'
             GROUP BY o.id",
            ['mesa_id' => (int)$mesa_id]
        );
        
        $response = [
            'table_id' => (int)$mesa['id'],
            'table_name' => $mesa['nombre'],
            'status' => $mesa['status']
        ];
        
        if ($orden) {
            $response['current_order_id'] = (int)$orden['id'];
            $response['order_code'] = $orden['codigo'];
            $response['order_items_count'] = (int)$orden['items_count'];
            $response['order_created_at'] = $orden['created_at'];
            
            // Calcular tiempo transcurrido
            $time_created = strtotime($orden['created_at']);
            $time_elapsed = time() - $time_created;
            $response['time_elapsed_minutes'] = round($time_elapsed / 60);
        }
        
        $this->success($response);
    }
    
    /**
     * POST /api/v1/tables/:id/assign-order
     * Asignar orden a mesa
     */
    public function assign($mesa_id) {
        $this->checkAuth();
        $this->checkPermission('ordenes', 'crear');
        
        $data = $this->validate($_POST, [
            'order_id' => ['required', 'integer']
        ]);
        
        $orden_id = (int)$data['order_id'];
        $mesa_id = (int)$mesa_id;
        
        try {
            // Verificar que mesa existe
            $mesa = $this->queryOne(
                "SELECT id, estado FROM mesas WHERE id = :id",
                ['id' => $mesa_id]
            );
            
            if (!$mesa) {
                $this->error('Mesa no encontrada', 404);
            }
            
            // Verificar que orden existe y está abierta
            $orden = $this->queryOne(
                "SELECT id, mesa_id, estado FROM ordenes WHERE id = :id",
                ['id' => $orden_id]
            );
            
            if (!$orden) {
                $this->error('Orden no encontrada', 404);
            }
            
            if ($orden['estado'] !== 'abierta') {
                $this->error('La orden debe estar abierta', 400);
            }
            
            // Si la orden ya está asignada a otra mesa, desasignarla
            if ($orden['mesa_id'] !== null && $orden['mesa_id'] !== $mesa_id) {
                $this->prepare(
                    "UPDATE mesas SET estado = 'available' WHERE id = :id",
                    ['id' => $orden['mesa_id']]
                )->execute();
            }
            
            // Asignar orden a mesa
            $this->prepare(
                "UPDATE ordenes SET mesa_id = :mesa_id WHERE id = :id",
                ['mesa_id' => $mesa_id, 'id' => $orden_id]
            )->execute();
            
            // Actualizar estado de mesa a "occupied"
            $this->prepare(
                "UPDATE mesas SET estado = 'occupied' WHERE id = :id",
                ['id' => $mesa_id]
            )->execute();
            
            $this->log('assign_order', 'table', [
                'table_id' => $mesa_id,
                'order_id' => $orden_id
            ]);
            
            $this->success(null, 'Orden asignada a mesa');
            
        } catch (\Exception $e) {
            if (env('APP_DEBUG')) {
                logError('Error asignando orden a mesa', [
                    'error' => $e->getMessage(),
                    'table_id' => $mesa_id,
                    'order_id' => $orden_id
                ]);
            }
            $this->error('Error al asignar la orden: ' . $e->getMessage(), 500);
        }
    }
}

?>
