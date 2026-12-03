<?php
/**
 * ordenes_v2.php - Vista mejorada de órdenes
 * 
 * Integración con:
 * - OrderService para lógica
 * - ResponseHelper para formato consistente
 * - ValidationHelper para validaciones
 * - CalculationService para formato de dinero
 */

// Verificar que PDO está disponible
if (!isset($pdo)) {
    die('❌ PDO no está configurado. Verifica config/conexion.php');
}

// Incluir servicios
require_once __DIR__ . '/../src/Services/OrderService.php';
require_once __DIR__ . '/../src/Services/CalculationService.php';
require_once __DIR__ . '/../src/Helpers/DateHelper.php';
require_once __DIR__ . '/../src/Helpers/ResponseHelper.php';

use Kalli\POS\Services\OrderService;
use Kalli\POS\Services\CalculationService;
use Kalli\POS\Helpers\DateHelper;
use Kalli\POS\Helpers\ResponseHelper;

// Obtener estado del query string
$estado = $_GET['estado'] ?? 'abierta';
$validStates = ['abierta', 'cerrada', 'pagada', 'cancelada'];

if (!in_array($estado, $validStates)) {
    $estado = 'abierta';
}

// Paginación
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 20;
$offset = ($page - 1) * $per_page;

// Instanciar servicios
try {
    $orderService = new OrderService($pdo);
    $calculationService = new CalculationService(0.16);
} catch (Exception $e) {
    echo '<div class="alert alert-danger mt-4" role="alert">';
    echo '<h4 class="alert-heading">❌ Error al cargar OrderService</h4>';
    echo '<p>' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '</div>';
    exit;
}

// Mapeo de estados a colores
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

// Obtener órdenes
try {
    $sql = "
        SELECT 
            o.id, o.codigo, o.mesa_id, m.nombre as mesa_nombre,
            o.estado, o.total, o.numero_personas,
            COUNT(od.id) as items_count,
            o.created_at,
            u.nombre as usuario_nombre
        FROM ordenes o
        LEFT JOIN mesas m ON o.mesa_id = m.id
        LEFT JOIN orden_detalles od ON o.id = od.orden_id
        LEFT JOIN usuarios u ON o.usuario_id = u.id
        WHERE o.estado = ?
        GROUP BY o.id
        ORDER BY o.created_at DESC
        LIMIT ? OFFSET ?
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$estado, $per_page, $offset]);
    $ordenes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo '<div class="alert alert-danger mt-4" role="alert">';
    echo '<h4 class="alert-heading">❌ Error al cargar órdenes</h4>';
    echo '<p>' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '</div>';
    exit;
}

// Total de órdenes para paginación
$countSql = "SELECT COUNT(*) FROM ordenes WHERE estado = ?";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute([$estado]);
$totalOrdenes = $countStmt->fetchColumn();
$totalPages = ceil($totalOrdenes / $per_page);

// Estadísticas del período actual
$statsSQL = "
    SELECT 
        COUNT(*) as total_ordenes,
        SUM(CASE WHEN estado = 'abierta' THEN 1 ELSE 0 END) as abiertas,
        SUM(CASE WHEN estado = 'cerrada' THEN 1 ELSE 0 END) as cerradas,
        SUM(CASE WHEN estado = 'pagada' THEN 1 ELSE 0 END) as pagadas,
        SUM(CASE WHEN estado = 'cancelada' THEN 1 ELSE 0 END) as canceladas,
        SUM(CASE WHEN DATE(created_at) = CURDATE() AND estado IN ('cerrada', 'pagada') THEN total ELSE 0 END) as ventas_hoy
    FROM ordenes
    WHERE DATE(created_at) = CURDATE()
";

$statsStmt = $pdo->query($statsSQL);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

?>

<div class="container-fluid mt-4">
    <!-- Encabezado -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h1>Órdenes</h1>
            <p class="text-muted">
                Hoy: <?php echo date('d/m/Y'); ?> | 
                Ventas: <?php echo CalculationService::formatMoney($stats['ventas_hoy'] ?? 0); ?>
            </p>
        </div>
        <div class="col-md-4 text-end">
            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#nuevaOrden">
                <i class="fas fa-plus"></i> Nueva Orden
            </button>
        </div>
    </div>

    <!-- Estadísticas rápidas -->
    <div class="row mb-4">
        <div class="col-md-2">
            <div class="card text-center">
                <div class="card-body">
                    <h3 class="text-primary"><?php echo $stats['total_ordenes'] ?? 0; ?></h3>
                    <small class="text-muted">Total</small>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card text-center">
                <div class="card-body">
                    <h3 class="text-info"><?php echo $stats['abiertas'] ?? 0; ?></h3>
                    <small class="text-muted">Abiertas</small>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card text-center">
                <div class="card-body">
                    <h3 class="text-warning"><?php echo $stats['cerradas'] ?? 0; ?></h3>
                    <small class="text-muted">Cerradas</small>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card text-center">
                <div class="card-body">
                    <h3 class="text-success"><?php echo $stats['pagadas'] ?? 0; ?></h3>
                    <small class="text-muted">Pagadas</small>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card text-center">
                <div class="card-body">
                    <h3 class="text-danger"><?php echo $stats['canceladas'] ?? 0; ?></h3>
                    <small class="text-muted">Canceladas</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Filtros de estado -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="btn-group" role="group">
                <a href="?page=ordenes_v2&estado=abierta" class="btn <?php echo $estado === 'abierta' ? 'btn-primary' : 'btn-outline-primary'; ?>">
                    Abiertas
                </a>
                <a href="?page=ordenes_v2&estado=cerrada" class="btn <?php echo $estado === 'cerrada' ? 'btn-info' : 'btn-outline-info'; ?>">
                    Cerradas
                </a>
                <a href="?page=ordenes_v2&estado=pagada" class="btn <?php echo $estado === 'pagada' ? 'btn-success' : 'btn-outline-success'; ?>">
                    Pagadas
                </a>
                <a href="?page=ordenes_v2&estado=cancelada" class="btn <?php echo $estado === 'cancelada' ? 'btn-danger' : 'btn-outline-danger'; ?>">
                    Canceladas
                </a>
            </div>
        </div>
    </div>

    <!-- Tabla de órdenes -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">
                        <?php echo $stateNames[$estado]; ?> (<?php echo $totalOrdenes; ?> total)
                    </h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Código</th>
                                <th>Mesa</th>
                                <th>Personas</th>
                                <th>Items</th>
                                <th>Total</th>
                                <th>Usuario</th>
                                <th>Hora</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($ordenes)): ?>
                            <tr>
                                <td colspan="9" class="text-center text-muted py-5">
                                    <i class="fas fa-inbox fa-3x mb-3"></i>
                                    <p>No hay órdenes <?php echo $stateNames[$estado]; ?></p>
                                </td>
                            </tr>
                            <?php else: ?>
                                <?php foreach ($ordenes as $orden): ?>
                                <tr>
                                    <td><strong><?php echo $orden['codigo'] ?? 'ORD-' . str_pad($orden['id'], 5, '0', STR_PAD_LEFT); ?></strong></td>
                                    <td><?php echo $orden['mesa_nombre'] ?? 'N/A'; ?></td>
                                    <td><span class="badge bg-secondary"><?php echo $orden['numero_personas'] ?? '-'; ?></span></td>
                                    <td><?php echo $orden['items_count']; ?></td>
                                    <td class="fw-bold"><?php echo CalculationService::formatMoney($orden['total']); ?></td>
                                    <td><small><?php echo $orden['usuario_nombre'] ?? 'N/A'; ?></small></td>
                                    <td><small><?php echo date('H:i', strtotime($orden['created_at'])); ?></small></td>
                                    <td>
                                        <span class="badge bg-<?php echo $stateColors[$orden['estado']] ?? 'secondary'; ?>">
                                            <?php echo $stateNames[$orden['estado']] ?? $orden['estado']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="?page=orden_detalle_v2&id=<?php echo $orden['id']; ?>" class="btn btn-sm btn-primary" title="Ver detalles">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <?php if ($orden['estado'] === 'abierta'): ?>
                                        <button class="btn btn-sm btn-warning" onclick="editarOrden(<?php echo $orden['id']; ?>)" title="Editar">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn btn-sm btn-danger" onclick="cancelarOrden(<?php echo $orden['id']; ?>)" title="Cancelar">
                                            <i class="fas fa-times"></i>
                                        </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Paginación -->
    <?php if ($totalPages > 1): ?>
    <div class="row">
        <div class="col-12">
            <nav aria-label="Paginación">
                <ul class="pagination justify-content-center">
                    <?php if ($page > 1): ?>
                    <li class="page-item">
                        <a class="page-link" href="?page=ordenes_v2&estado=<?php echo $estado; ?>&page=1">Primera</a>
                    </li>
                    <li class="page-item">
                        <a class="page-link" href="?page=ordenes_v2&estado=<?php echo $estado; ?>&page=<?php echo $page - 1; ?>">Anterior</a>
                    </li>
                    <?php endif; ?>
                    
                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                    <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                        <a class="page-link" href="?page=ordenes_v2&estado=<?php echo $estado; ?>&page=<?php echo $i; ?>">
                            <?php echo $i; ?>
                        </a>
                    </li>
                    <?php endfor; ?>
                    
                    <?php if ($page < $totalPages): ?>
                    <li class="page-item">
                        <a class="page-link" href="?page=ordenes_v2&estado=<?php echo $estado; ?>&page=<?php echo $page + 1; ?>">Siguiente</a>
                    </li>
                    <li class="page-item">
                        <a class="page-link" href="?page=ordenes_v2&estado=<?php echo $estado; ?>&page=<?php echo $totalPages; ?>">Última</a>
                    </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Modal Nueva Orden -->
<div class="modal fade" id="nuevaOrden" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Nueva Orden</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="formNuevaOrden">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="mesa" class="form-label">Mesa</label>
                        <select class="form-select" id="mesa" name="mesa_id" required>
                            <option value="">Seleccionar mesa...</option>
                            <?php
                            $mesas = $pdo->query("SELECT id, nombre FROM mesas WHERE estado = 'disponible' ORDER BY nombre");
                            foreach ($mesas as $mesa) {
                                echo "<option value='{$mesa['id']}'>{$mesa['nombre']}</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="personas" class="form-label">Número de Personas</label>
                        <input type="number" class="form-control" id="personas" name="numero_personas" min="1" max="20" required>
                    </div>
                    <div class="mb-3">
                        <label for="notas" class="form-label">Notas (opcional)</label>
                        <textarea class="form-control" id="notas" name="notas" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Crear Orden</button>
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
    
    .badge {
        font-size: 0.85rem;
        padding: 0.5rem 0.75rem;
    }
    
    .btn-sm {
        padding: 0.375rem 0.6rem;
        font-size: 0.875rem;
    }
</style>

<script>
function editarOrden(ordenId) {
    window.location.href = `?page=orden_detalle_v2&id=${ordenId}&edit=true`;
}

function cancelarOrden(ordenId) {
    if (confirm('¿Está seguro de que desea cancelar esta orden?')) {
        // Implementar lógica de cancelación
        fetch(`/api/v1/orders/${ordenId}`, {
            method: 'DELETE',
            headers: {
                'Content-Type': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Orden cancelada');
                location.reload();
            } else {
                alert('Error: ' + data.error);
            }
        })
        .catch(error => console.error('Error:', error));
    }
}

// Manejar formulario de nueva orden
document.getElementById('formNuevaOrden')?.addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const data = Object.fromEntries(formData);
    
    fetch('/api/v1/orders', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(data)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Orden creada exitosamente');
            // Redirigir a detalle de orden
            window.location.href = `?page=orden_detalle_v2&id=${data.data.id}`;
        } else {
            alert('Error: ' + (data.error || 'Error desconocido'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Error al crear la orden');
    });
});
</script>
