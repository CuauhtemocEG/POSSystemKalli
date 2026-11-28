<?php
/**
 * OrderController - Gestión de Órdenes
 * 
 * Consolida la lógica de:
 * - Crear órdenes
 * - Agregar/remover productos a órdenes
 * - Cerrar órdenes
 * - Cancelar órdenes
 * - Cambiar estado de órdenes
 * - División de cuentas
 * 
 * @package Kalli\POS\Controllers
 */

namespace Kalli\POS\Controllers;

class OrderController extends BaseController {
    
    /**
     * GET /api/v1/orders
     * Listar todas las órdenes
     * 
     * Query Parameters:
     * - status: pending, in_progress, completed, cancelled
     * - table_id: filtrar por mesa
     * - page: número de página (default: 1)
     * - per_page: resultados por página (default: 20)
     */
    public function list() {
        $this->checkAuth();
        
        $page = max(1, (int)($this->get('page') ?? 1));
        $per_page = max(1, min(100, (int)($this->get('per_page') ?? 20)));
        $status = $this->get('status');
        $table_id = $this->get('table_id');
        
        $offset = ($page - 1) * $per_page;
        
        // Construir query con filtros
        $where = [];
        $params = [];
        
        if ($status) {
            $where[] = "o.estado = :status";
            $params['status'] = $status;
        }
        
        if ($table_id) {
            $where[] = "o.mesa_id = :table_id";
            $params['table_id'] = (int)$table_id;
        }
        
        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        
        // Obtener total
        $totalSql = "SELECT COUNT(*) as total FROM ordenes o $whereClause";
        $totalStmt = $this->prepare($totalSql, $params);
        $totalStmt->execute();
        $totalResult = $totalStmt->fetch(\PDO::FETCH_ASSOC);
        $total = $totalResult['total'] ?? 0;
        
        // Obtener órdenes
        $sql = "
            SELECT o.id, o.codigo, o.mesa_id, m.nombre as mesa_nombre, 
                   o.estado, o.total, o.numero_personas,
                   COUNT(op.id) as items_count,
                   o.created_at
            FROM ordenes o
            LEFT JOIN mesas m ON o.mesa_id = m.id
            LEFT JOIN orden_productos op ON o.id = op.orden_id
            $whereClause
            GROUP BY o.id
            ORDER BY o.created_at DESC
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
        $orders = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        
        $this->success([
            'orders' => $orders,
            'pagination' => [
                'total' => (int)$total,
                'page' => $page,
                'per_page' => $per_page,
                'total_pages' => ceil($total / $per_page)
            ]
        ]);
    }
    
    /**
     * POST /api/v1/orders
     * Crear nueva orden
     */
    public function create() {
        $this->checkAuth();
        $this->checkPermission('ordenes', 'crear');
        
        $data = $this->validate($_POST, [
            'table_id' => ['required', 'integer'],
            'numero_personas' => ['required', 'integer', 'min:1', 'max:99']
        ]);
        
        $table_id = (int)$data['table_id'];
        $numero_personas = (int)$data['numero_personas'];
        $notes = $this->post('notes', '');
        
        try {
            // Verificar que la mesa existe
            $mesa = $this->queryOne(
                "SELECT id, nombre FROM mesas WHERE id = :id",
                ['id' => $table_id]
            );
            
            if (!$mesa) {
                $this->error('Mesa no encontrada', 404);
            }
            
            // Verificar que no haya orden abierta para esta mesa
            $ordenExistente = $this->queryOne(
                "SELECT id FROM ordenes WHERE mesa_id = :mesa_id AND estado = 'abierta'",
                ['mesa_id' => $table_id]
            );
            
            if ($ordenExistente) {
                $this->error('Ya existe una orden abierta para esta mesa', 400);
            }
            
            // Generar código único: ORD-YYYYMMDD-KALL001
            $codigo = $this->generateOrderCode();
            
            // Crear orden
            $stmt = $this->prepare(
                "INSERT INTO ordenes (mesa_id, codigo, estado, total, usuario_id, numero_personas, notas, created_at) 
                 VALUES (:mesa_id, :codigo, 'abierta', 0.00, :usuario_id, :numero_personas, :notas, NOW())",
                [
                    'mesa_id' => $table_id,
                    'codigo' => $codigo,
                    'usuario_id' => $this->user['id'],
                    'numero_personas' => $numero_personas,
                    'notas' => $notes
                ]
            );
            $stmt->execute();
            $orden_id = $this->pdo->lastInsertId();
            
            // Actualizar estado de mesa a "occupied"
            $this->prepare(
                "UPDATE mesas SET estado = 'occupied' WHERE id = :id",
                ['id' => $table_id]
            )->execute();
            
            // Registrar acción
            $this->log('create', 'order', [
                'order_id' => $orden_id,
                'table_id' => $table_id,
                'codigo' => $codigo
            ]);
            
            $this->success([
                'order_id' => (int)$orden_id,
                'codigo' => $codigo,
                'mesa_id' => (int)$table_id,
                'mesa_nombre' => $mesa['nombre'],
                'estado' => 'abierta',
                'total' => 0.00,
                'numero_personas' => $numero_personas
            ], 'Orden creada', 201);
            
        } catch (\Exception $e) {
            if (env('APP_DEBUG')) {
                logError('Error creando orden', [
                    'error' => $e->getMessage(),
                    'table_id' => $table_id
                ]);
            }
            $this->error('Error al crear la orden: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * GET /api/v1/orders/:id
     * Obtener detalles de orden
     */
    public function get($orden_id) {
        $this->checkAuth();
        
        $orden = $this->queryOne(
            "SELECT o.id, o.codigo, o.mesa_id, m.nombre as mesa_nombre, o.estado, 
                    o.subtotal, o.descuento, o.impuesto, o.total, o.numero_personas,
                    o.notas, o.created_at, o.updated_at
             FROM ordenes o
             LEFT JOIN mesas m ON o.mesa_id = m.id
             WHERE o.id = :id",
            ['id' => (int)$orden_id]
        );
        
        if (!$orden) {
            $this->error('Orden no encontrada', 404);
        }
        
        // Obtener items de la orden
        $items = $this->query(
            "SELECT op.id, op.producto_id, p.nombre as producto_name, p.precio,
                    op.cantidad, op.cancelado, op.preparado, op.estado,
                    op.notas_especiales, op.created_at
             FROM orden_productos op
             JOIN productos p ON op.producto_id = p.id
             WHERE op.orden_id = :orden_id
             ORDER BY op.created_at ASC",
            ['orden_id' => (int)$orden_id]
        );
        
        $orden['items'] = $items;
        $this->success($orden);
    }
    
    /**
     * POST /api/v1/orders/:id/products
     * Agregar producto a orden
     */
    public function addProduct($orden_id) {
        $this->checkAuth();
        $this->checkPermission('ordenes', 'editar');
        
        $data = $this->validate($_POST, [
            'product_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1']
        ]);
        
        $producto_id = (int)$data['product_id'];
        $cantidad = (int)$data['quantity'];
        $notas = $this->post('special_instructions', '');
        
        try {
            // Verificar que orden existe y está abierta
            $orden = $this->queryOne(
                "SELECT id, estado FROM ordenes WHERE id = :id",
                ['id' => (int)$orden_id]
            );
            
            if (!$orden) {
                $this->error('Orden no encontrada', 404);
            }
            
            if ($orden['estado'] !== 'abierta') {
                $this->error('No se puede agregar productos a una orden cerrada', 400);
            }
            
            // Verificar que producto existe
            $producto = $this->queryOne(
                "SELECT id, nombre, precio FROM productos WHERE id = :id",
                ['id' => $producto_id]
            );
            
            if (!$producto) {
                $this->error('Producto no encontrado', 404);
            }
            
            // Verificar si producto ya existe en la orden
            $item_existente = $this->queryOne(
                "SELECT id, cantidad FROM orden_productos WHERE orden_id = :orden_id AND producto_id = :producto_id",
                ['orden_id' => (int)$orden_id, 'producto_id' => $producto_id]
            );
            
            if ($item_existente) {
                // Actualizar cantidad
                $nueva_cantidad = $item_existente['cantidad'] + $cantidad;
                $stmt = $this->prepare(
                    "UPDATE orden_productos SET cantidad = :cantidad, updated_at = NOW() 
                     WHERE id = :id",
                    ['cantidad' => $nueva_cantidad, 'id' => $item_existente['id']]
                );
                $stmt->execute();
                $item_id = $item_existente['id'];
            } else {
                // Crear nuevo item
                $stmt = $this->prepare(
                    "INSERT INTO orden_productos (orden_id, producto_id, cantidad, notas_especiales, 
                                                  estado, usuario_id, created_at) 
                     VALUES (:orden_id, :producto_id, :cantidad, :notas, 'pending', :usuario_id, NOW())",
                    [
                        'orden_id' => (int)$orden_id,
                        'producto_id' => $producto_id,
                        'cantidad' => $cantidad,
                        'notas' => $notas,
                        'usuario_id' => $this->user['id']
                    ]
                );
                $stmt->execute();
                $item_id = $this->pdo->lastInsertId();
            }
            
            // Registrar acción
            $this->log('add_product', 'order', [
                'order_id' => (int)$orden_id,
                'product_id' => $producto_id,
                'quantity' => $cantidad
            ]);
            
            $this->success([
                'item_id' => (int)$item_id,
                'product_id' => $producto_id,
                'quantity' => $cantidad,
                'product_name' => $producto['nombre'],
                'unit_price' => (float)$producto['precio']
            ], 'Producto agregado', 201);
            
        } catch (\Exception $e) {
            if (env('APP_DEBUG')) {
                logError('Error agregando producto', [
                    'error' => $e->getMessage(),
                    'order_id' => (int)$orden_id,
                    'product_id' => $producto_id
                ]);
            }
            $this->error('Error al agregar producto: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * DELETE /api/v1/orders/:id/products/:product_id
     * Remover producto de orden
     */
    public function removeProduct($orden_id, $item_id) {
        $this->checkAuth();
        $this->checkPermission('ordenes', 'editar');
        
        try {
            // Verificar que item existe y pertenece a la orden
            $item = $this->queryOne(
                "SELECT op.id, op.orden_id, op.producto_id FROM orden_productos op
                 WHERE op.id = :id AND op.orden_id = :orden_id",
                ['id' => (int)$item_id, 'orden_id' => (int)$orden_id]
            );
            
            if (!$item) {
                $this->error('Producto no encontrado en la orden', 404);
            }
            
            // Eliminar item
            $stmt = $this->prepare(
                "DELETE FROM orden_productos WHERE id = :id",
                ['id' => (int)$item_id]
            );
            $stmt->execute();
            
            // Registrar acción
            $this->log('remove_product', 'order', [
                'order_id' => (int)$orden_id,
                'item_id' => (int)$item_id
            ]);
            
            $this->success(null, 'Producto removido de la orden');
            
        } catch (\Exception $e) {
            if (env('APP_DEBUG')) {
                logError('Error removiendo producto', [
                    'error' => $e->getMessage(),
                    'order_id' => (int)$orden_id,
                    'item_id' => (int)$item_id
                ]);
            }
            $this->error('Error al remover producto: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * POST /api/v1/orders/:id/close
     * Cerrar orden (generar cuenta final)
     */
    public function close($orden_id) {
        $this->checkAuth();
        $this->checkPermission('ordenes', 'editar');
        
        $data = $this->validate($_POST, [
            'payment_method' => ['required', 'string']
        ]);
        
        $metodo_pago = $data['payment_method'];
        $notas = $this->post('notes', '');
        
        try {
            // Verificar que orden existe y está abierta
            $orden = $this->queryOne(
                "SELECT o.id, o.mesa_id, o.estado, o.total 
                 FROM ordenes o
                 WHERE o.id = :id",
                ['id' => (int)$orden_id]
            );
            
            if (!$orden) {
                $this->error('Orden no encontrada', 404);
            }
            
            if ($orden['estado'] !== 'abierta') {
                $this->error('La orden ya está cerrada', 400);
            }
            
            // Verificar que no hay productos sin preparar
            $pendientes = $this->queryOne(
                "SELECT COUNT(*) as count FROM orden_productos op
                 WHERE op.orden_id = :orden_id 
                 AND (COALESCE(op.cantidad, 0) - COALESCE(op.preparado, 0) - COALESCE(op.cancelado, 0)) > 0",
                ['orden_id' => (int)$orden_id]
            );
            
            if ($pendientes['count'] > 0) {
                $this->error('No se puede cerrar la orden. Hay ' . $pendientes['count'] . ' producto(s) sin preparar', 400);
            }
            
            // Generar número de recibo
            $receipt_number = 'REC-' . date('YmdHis') . '-' . str_pad($orden_id, 6, '0', STR_PAD_LEFT);
            
            // Actualizar orden como cerrada
            $stmt = $this->prepare(
                "UPDATE ordenes 
                 SET estado = 'completed', metodo_pago = :metodo_pago, 
                     numero_recibo = :receipt, notas = :notas, updated_at = NOW()
                 WHERE id = :id",
                [
                    'metodo_pago' => $metodo_pago,
                    'receipt' => $receipt_number,
                    'notas' => $notas,
                    'id' => (int)$orden_id
                ]
            );
            $stmt->execute();
            
            // Actualizar estado de mesa a "available"
            $this->prepare(
                "UPDATE mesas SET estado = 'available' WHERE id = :id",
                ['id' => $orden['mesa_id']]
            )->execute();
            
            // Registrar acción
            $this->log('close_order', 'order', [
                'order_id' => (int)$orden_id,
                'payment_method' => $metodo_pago,
                'receipt_number' => $receipt_number,
                'total' => $orden['total']
            ]);
            
            $this->success([
                'order_id' => (int)$orden_id,
                'status' => 'completed',
                'total' => (float)$orden['total'],
                'payment_method' => $metodo_pago,
                'receipt_number' => $receipt_number
            ], 'Orden cerrada');
            
        } catch (\Exception $e) {
            if (env('APP_DEBUG')) {
                logError('Error cerrando orden', [
                    'error' => $e->getMessage(),
                    'order_id' => (int)$orden_id
                ]);
            }
            $this->error('Error al cerrar la orden: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * POST /api/v1/orders/:id/cancel
     * Cancelar orden
     */
    public function cancel($orden_id) {
        $this->checkAuth();
        $this->checkPermission('ordenes', 'editar');
        
        $data = $this->validate($_POST, [
            'reason' => ['required', 'string']
        ]);
        
        $motivo = $data['reason'];
        
        try {
            // Verificar que orden existe
            $orden = $this->queryOne(
                "SELECT id, estado, mesa_id FROM ordenes WHERE id = :id",
                ['id' => (int)$orden_id]
            );
            
            if (!$orden) {
                $this->error('Orden no encontrada', 404);
            }
            
            if ($orden['estado'] === 'cancelled') {
                $this->error('La orden ya está cancelada', 400);
            }
            
            // Cancelar orden
            $stmt = $this->prepare(
                "UPDATE ordenes 
                 SET estado = 'cancelled', motivo_cancelacion = :motivo, updated_at = NOW()
                 WHERE id = :id",
                ['motivo' => $motivo, 'id' => (int)$orden_id]
            );
            $stmt->execute();
            
            // Actualizar estado de mesa a "available"
            $this->prepare(
                "UPDATE mesas SET estado = 'available' WHERE id = :id",
                ['id' => $orden['mesa_id']]
            )->execute();
            
            // Registrar acción
            $this->log('cancel_order', 'order', [
                'order_id' => (int)$orden_id,
                'reason' => $motivo
            ]);
            
            $this->success(null, 'Orden cancelada');
            
        } catch (\Exception $e) {
            if (env('APP_DEBUG')) {
                logError('Error cancelando orden', [
                    'error' => $e->getMessage(),
                    'order_id' => (int)$orden_id
                ]);
            }
            $this->error('Error al cancelar la orden: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * PUT /api/v1/orders/:id
     * Actualizar orden
     */
    public function update($orden_id) {
        $this->checkAuth();
        $this->checkPermission('ordenes', 'editar');
        
        try {
            $orden = $this->queryOne(
                "SELECT id, estado FROM ordenes WHERE id = :id",
                ['id' => (int)$orden_id]
            );
            
            if (!$orden) {
                $this->error('Orden no encontrada', 404);
            }
            
            if ($orden['estado'] !== 'abierta') {
                $this->error('No se puede actualizar una orden cerrada', 400);
            }
            
            $notas = $this->post('notes');
            $numero_personas = $this->post('numero_personas');
            
            $updates = [];
            $params = ['id' => (int)$orden_id];
            
            if ($notas !== null) {
                $updates[] = "notas = :notas";
                $params['notas'] = $notas;
            }
            
            if ($numero_personas !== null) {
                $updates[] = "numero_personas = :numero_personas";
                $params['numero_personas'] = (int)$numero_personas;
            }
            
            if (!empty($updates)) {
                $updates[] = "updated_at = NOW()";
                $sql = "UPDATE ordenes SET " . implode(', ', $updates) . " WHERE id = :id";
                $this->prepare($sql, $params)->execute();
            }
            
            $this->log('update_order', 'order', ['order_id' => (int)$orden_id]);
            $this->success(null, 'Orden actualizada');
            
        } catch (\Exception $e) {
            if (env('APP_DEBUG')) {
                logError('Error actualizando orden', [
                    'error' => $e->getMessage(),
                    'order_id' => (int)$orden_id
                ]);
            }
            $this->error('Error al actualizar la orden: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * Generar código único para orden
     * Formato: ORD-YYYYMMDD-KALL001
     */
    private function generateOrderCode() {
        $fecha = date('Ymd');
        $prefijo = 'ORD-' . $fecha . '-KALL';
        $numero = 1;
        
        for ($intento = 0; $intento < 10; $intento++) {
            $ultimo = $this->queryOne(
                "SELECT codigo FROM ordenes WHERE codigo LIKE :prefijo ORDER BY id DESC LIMIT 1",
                ['prefijo' => $prefijo . '%']
            );
            
            if ($ultimo && preg_match('/' . preg_quote($prefijo, '/') . '(\d+)$/', $ultimo['codigo'], $matches)) {
                $numero = (int)$matches[1] + 1;
            }
            
            $codigo = $prefijo . str_pad($numero, 3, '0', STR_PAD_LEFT);
            
            $existente = $this->queryOne(
                "SELECT id FROM ordenes WHERE codigo = :codigo",
                ['codigo' => $codigo]
            );
            
            if (!$existente) {
                return $codigo;
            }
            
            $numero++;
        }
        
        // Fallback: usar timestamp
        return $prefijo . str_pad(substr(time(), -3), 3, '0', STR_PAD_LEFT);
    }
}

?>
