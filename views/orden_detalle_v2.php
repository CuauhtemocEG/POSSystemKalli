<?php
/**
 * orden_detalle_v2.php - Vista detallada de una orden
 * 
 * Integración con:
 * - OrderService para lógica
 * - CalculationService para cálculos
 * - PrinterService para impresión
 * - ValidationHelper para validaciones
 */

// Verificar que PDO está disponible
if (!isset($pdo)) {
    die('PDO no está configurado');
}

// Incluir servicios
require_once __DIR__ . '/../src/Services/OrderService.php';
require_once __DIR__ . '/../src/Services/CalculationService.php';
require_once __DIR__ . '/../src/Services/PrinterService.php';
require_once __DIR__ . '/../src/Helpers/DateHelper.php';
require_once __DIR__ . '/../src/Helpers/ResponseHelper.php';

use Kalli\POS\Services\OrderService;
use Kalli\POS\Services\CalculationService;
use Kalli\POS\Services\PrinterService;
use Kalli\POS\Helpers\DateHelper;

// Obtener ID de orden
$orderId = (int)($_GET['id'] ?? 0);
if ($orderId === 0) {
    die('ID de orden inválido');
}

// Instanciar servicios
$orderService = new OrderService($pdo);
$calculationService = new CalculationService(0.16);

// Obtener orden
$sql = "
    SELECT 
        o.*,
        m.nombre as mesa_nombre,
        u.nombre as usuario_nombre
    FROM ordenes o
    LEFT JOIN mesas m ON o.mesa_id = m.id
    LEFT JOIN usuarios u ON o.usuario_id = u.id
    WHERE o.id = ?
    LIMIT 1
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$orderId]);
$orden = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$orden) {
    die('Orden no encontrada');
}

// Obtener detalles de orden
$detallesSql = "
    SELECT 
        od.*,
        p.nombre as producto_nombre,
        p.precio as precio_actual
    FROM orden_detalles od
    LEFT JOIN productos p ON od.producto_id = p.id
    WHERE od.orden_id = ?
    ORDER BY od.created_at ASC
";

$detallesStmt = $pdo->prepare($detallesSql);
$detallesStmt->execute([$orderId]);
$detalles = $detallesStmt->fetchAll(PDO::FETCH_ASSOC);

// Mapeo de estados
$stateColors = [
    'abierta' => 'primary',
    'cerrada' => 'info',
    'pagada' => 'success',
    'cancelada' => 'danger'
];

$stateNames = [
    'abierta' => 'Abierta',
    'cerrada' => 'Cerrada',
    'pagada' => 'Pagada',
    'cancelada' => 'Cancelada'
];

// Calcular totales
$subtotal = array_sum(array_map(function($d) {
    return $d['cantidad'] * $d['precio'];
}, $detalles));

$descuento = $orden['descuento'] ?? 0;
$iva = ($subtotal - $descuento) * 0.16;
$total = $subtotal - $descuento + $iva;

$edit = $_GET['edit'] ?? false;

?>

<div class="container-fluid mt-4">
    <!-- Encabezado -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h1>
                Orden #<?php echo str_pad($orden['id'], 5, '0', STR_PAD_LEFT); ?>
                <span class="badge bg-<?php echo $stateColors[$orden['estado']]; ?> ms-2">
                    <?php echo $stateNames[$orden['estado']]; ?>
                </span>
            </h1>
            <p class="text-muted">
                Mesa: <strong><?php echo $orden['mesa_nombre']; ?></strong> | 
                Personas: <strong><?php echo $orden['numero_personas']; ?></strong> | 
                Creada: <strong><?php echo date('d/m/Y H:i:s', strtotime($orden['created_at'])); ?></strong>
            </p>
        </div>
        <div class="col-md-4 text-end">
            <?php if ($orden['estado'] === 'abierta'): ?>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarProducto">
                <i class="fas fa-plus"></i> Agregar Producto
            </button>
            <button class="btn btn-success" onclick="cerrarOrden(<?php echo $orderId; ?>)">
                <i class="fas fa-check"></i> Cerrar Orden
            </button>
            <?php elseif ($orden['estado'] === 'cerrada'): ?>
            <button class="btn btn-primary" onclick="procesarPago(<?php echo $orderId; ?>)">
                <i class="fas fa-money-bill"></i> Procesar Pago
            </button>
            <button class="btn btn-secondary" onclick="reabrirOrden(<?php echo $orderId; ?>)">
                <i class="fas fa-redo"></i> Reabrir
            </button>
            <?php elseif ($orden['estado'] === 'pagada'): ?>
            <button class="btn btn-info" onclick="imprimirRecibo(<?php echo $orderId; ?>)">
                <i class="fas fa-print"></i> Imprimir Recibo
            </button>
            <?php endif; ?>
            <a href="?page=ordenes_v2" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Volver
            </a>
        </div>
    </div>

    <!-- Contenido principal -->
    <div class="row">
        <!-- Tabla de productos -->
        <div class="col-md-8">
            <div class="card mb-4">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">Productos</h5>
                </div>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Producto</th>
                                <th class="text-end">Cantidad</th>
                                <th class="text-end">Precio Unit.</th>
                                <th class="text-end">Subtotal</th>
                                <th class="text-end">Estado</th>
                                <th class="text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($detalles as $detalle): ?>
                            <tr>
                                <td><?php echo $detalle['producto_nombre'] ?? 'Producto eliminado'; ?></td>
                                <td class="text-end"><?php echo $detalle['cantidad']; ?></td>
                                <td class="text-end"><?php echo CalculationService::formatMoney($detalle['precio']); ?></td>
                                <td class="text-end fw-bold">
                                    <?php echo CalculationService::formatMoney($detalle['cantidad'] * $detalle['precio']); ?>
                                </td>
                                <td class="text-end">
                                    <span class="badge bg-<?php echo 
                                        $detalle['preparado'] ? 'success' : 'warning';
                                    ?>">
                                        <?php echo $detalle['preparado'] ? 'Listo' : 'Pendiente'; ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <?php if ($orden['estado'] === 'abierta'): ?>
                                    <button class="btn btn-sm btn-danger" onclick="removerProducto(<?php echo $detalle['id']; ?>)">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (empty($detalles)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="fas fa-shopping-cart fa-3x mb-3"></i>
                    <p>No hay productos en esta orden</p>
                </div>
                <?php endif; ?>
            </div>

            <!-- Notas -->
            <?php if (!empty($orden['notas'])): ?>
            <div class="card mb-4">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0">Notas de Orden</h5>
                </div>
                <div class="card-body">
                    <p><?php echo htmlspecialchars($orden['notas']); ?></p>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Resumen de pago (sidebar) -->
        <div class="col-md-4">
            <div class="card mb-4 sticky-top" style="top: 20px;">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Resumen de Pago</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <div class="d-flex justify-content-between mb-2">
                            <span>Subtotal:</span>
                            <strong><?php echo CalculationService::formatMoney($subtotal); ?></strong>
                        </div>
                        <?php if ($descuento > 0): ?>
                        <div class="d-flex justify-content-between mb-2 text-danger">
                            <span>Descuento:</span>
                            <strong>-<?php echo CalculationService::formatMoney($descuento); ?></strong>
                        </div>
                        <?php endif; ?>
                        <div class="d-flex justify-content-between mb-2">
                            <span>IVA (16%):</span>
                            <strong><?php echo CalculationService::formatMoney($iva); ?></strong>
                        </div>
                        <hr>
                        <div class="d-flex justify-content-between fs-5">
                            <span>TOTAL:</span>
                            <strong class="text-success"><?php echo CalculationService::formatMoney($total); ?></strong>
                        </div>
                    </div>

                    <!-- Detalles del pago -->
                    <?php if ($orden['estado'] === 'pagada' && !empty($orden['metodo_pago'])): ?>
                    <div class="alert alert-success" role="alert">
                        <strong>Pagado el:</strong> <?php echo date('d/m/Y H:i', strtotime($orden['pagado_en'] ?? $orden['created_at'])); ?><br>
                        <strong>Método:</strong> <?php echo ucfirst($orden['metodo_pago']); ?><br>
                        <?php if (!empty($orden['referencia_pago'])): ?>
                        <strong>Referencia:</strong> <?php echo $orden['referencia_pago']; ?><br>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <!-- Información de usuario -->
                    <div class="border-top pt-3 mt-3">
                        <small class="text-muted">
                            <strong>Atendida por:</strong> <?php echo $orden['usuario_nombre'] ?? 'Sistema'; ?>
                        </small>
                    </div>
                </div>
            </div>

            <!-- Acciones rápidas -->
            <div class="card">
                <div class="card-header bg-secondary text-white">
                    <h5 class="mb-0">Acciones Rápidas</h5>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <?php if ($orden['estado'] === 'abierta'): ?>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarProducto">
                            <i class="fas fa-plus"></i> Agregar Producto
                        </button>
                        <button class="btn btn-success" onclick="cerrarOrden(<?php echo $orderId; ?>)">
                            <i class="fas fa-check"></i> Cerrar Orden
                        </button>
                        <button class="btn btn-danger" onclick="cancelarOrden(<?php echo $orderId; ?>)">
                            <i class="fas fa-times"></i> Cancelar Orden
                        </button>
                        <?php elseif ($orden['estado'] === 'cerrada'): ?>
                        <button class="btn btn-primary" onclick="procesarPago(<?php echo $orderId; ?>)">
                            <i class="fas fa-money-bill"></i> Procesar Pago
                        </button>
                        <button class="btn btn-warning" onclick="reabrirOrden(<?php echo $orderId; ?>)">
                            <i class="fas fa-redo"></i> Reabrir
                        </button>
                        <button class="btn btn-secondary" onclick="imprimirComanda(<?php echo $orderId; ?>)">
                            <i class="fas fa-print"></i> Imprimir Comanda
                        </button>
                        <?php elseif ($orden['estado'] === 'pagada'): ?>
                        <button class="btn btn-info" onclick="imprimirRecibo(<?php echo $orderId; ?>)">
                            <i class="fas fa-print"></i> Imprimir Recibo
                        </button>
                        <?php endif; ?>
                        <a href="?page=ordenes_v2" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Volver
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Agregar Producto -->
<div class="modal fade" id="agregarProducto" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Agregar Producto</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="formAgregarProducto">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="producto" class="form-label">Producto</label>
                        <select class="form-select" id="producto" name="producto_id" required>
                            <option value="">Seleccionar producto...</option>
                            <?php
                            $productos = $pdo->query("SELECT id, nombre, precio FROM productos WHERE activo = 1 ORDER BY nombre");
                            foreach ($productos as $producto) {
                                echo "<option value='{$producto['id']}' data-price='{$producto['precio']}'>";
                                echo "{$producto['nombre']} - " . CalculationService::formatMoney($producto['precio']);
                                echo "</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="cantidad" class="form-label">Cantidad</label>
                        <input type="number" class="form-control" id="cantidad" name="cantidad" min="1" value="1" required>
                    </div>
                    <div class="mb-3">
                        <label for="notas_item" class="form-label">Notas (opcional)</label>
                        <textarea class="form-control" id="notas_item" name="notas" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Agregar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    .card {
        border-radius: 8px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    }
    
    .table-hover tbody tr:hover {
        background-color: #f8f9fa;
    }
</style>

<script>
function cerrarOrden(ordenId) {
    fetch(`/api/v1/orders/${ordenId}/close`, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({})
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            alert('Orden cerrada');
            location.reload();
        } else {
            alert('Error: ' + d.error);
        }
    })
    .catch(e => console.error(e));
}

function procesarPago(ordenId) {
    const amount = prompt('Monto a pagar:', document.querySelector('.text-success')?.textContent);
    if (!amount) return;
    
    fetch(`/api/v1/orders/${ordenId}/pay`, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({payment_amount: parseFloat(amount), payment_method: 'efectivo'})
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            alert('Pago registrado');
            location.reload();
        } else {
            alert('Error: ' + d.error);
        }
    })
    .catch(e => console.error(e));
}

function reabrirOrden(ordenId) {
    if (confirm('¿Reabrir esta orden?')) {
        fetch(`/api/v1/orders/${ordenId}`, {
            method: 'PUT',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({estado: 'abierta'})
        })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                alert('Orden reabierta');
                location.reload();
            } else {
                alert('Error: ' + d.error);
            }
        })
        .catch(e => console.error(e));
    }
}

function cancelarOrden(ordenId) {
    if (confirm('¿Cancelar esta orden? No se podrá recuperar.')) {
        fetch(`/api/v1/orders/${ordenId}`, {
            method: 'DELETE',
            headers: {'Content-Type': 'application/json'}
        })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                alert('Orden cancelada');
                window.location.href = '?page=ordenes_v2';
            } else {
                alert('Error: ' + d.error);
            }
        })
        .catch(e => console.error(e));
    }
}

function removerProducto(detalleId) {
    if (confirm('¿Remover este producto?')) {
        fetch(`/api/v1/orders/<?php echo $orderId; ?>/items/${detalleId}`, {
            method: 'DELETE'
        })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                alert('Producto removido');
                location.reload();
            } else {
                alert('Error: ' + d.error);
            }
        })
        .catch(e => console.error(e));
    }
}

function imprimirComanda(ordenId) {
    alert('Impresión de comanda simulada');
}

function imprimirRecibo(ordenId) {
    alert('Impresión de recibo simulada');
}

// Manejar formulario
document.getElementById('formAgregarProducto')?.addEventListener('submit', e => {
    e.preventDefault();
    const formData = new FormData(e.target);
    const data = Object.fromEntries(formData);
    
    fetch(`/api/v1/orders/<?php echo $orderId; ?>/items`, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(data)
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            alert('Producto agregado');
            location.reload();
        } else {
            alert('Error: ' + d.error);
        }
    })
    .catch(e => console.error(e));
});
</script>
