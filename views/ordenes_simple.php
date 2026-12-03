<?php
/**
 * ordenes_simple.php - Vista simplificada de órdenes
 * Versión sin dependencia de OrderService
 * Funciona directamente con la base de datos
 */

if (!isset($pdo)) {
    echo '<div class="alert alert-danger mt-4">❌ PDO no está configurado</div>';
    exit;
}

// Obtener estado
$estado = $_GET['estado'] ?? 'abierta';
$validStates = ['abierta', 'cerrada', 'pagada', 'cancelada'];
if (!in_array($estado, $validStates)) {
    $estado = 'abierta';
}

// Paginación
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 20;
$offset = ($page - 1) * $per_page;

// Mapeo de colores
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

try {
    // Obtener órdenes
    $sql = "
        SELECT 
            o.id, o.codigo, o.mesa_id, m.nombre as mesa_nombre,
            o.estado, o.total, o.numero_personas,
            o.created_at,
            u.nombre as usuario_nombre
        FROM ordenes o
        LEFT JOIN mesas m ON o.mesa_id = m.id
        LEFT JOIN usuarios u ON o.usuario_id = u.id
        WHERE o.estado = ?
        ORDER BY o.created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$estado, $per_page, $offset]);
    $ordenes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Contar total para paginación
    $countSql = "SELECT COUNT(*) as total FROM ordenes WHERE estado = ?";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute([$estado]);
    $totalOrdenes = (int)$countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    $totalPages = ceil($totalOrdenes / $per_page);
    
    // Estadísticas rápidas
    $statsSql = "
        SELECT 
            SUM(CASE WHEN estado = 'abierta' THEN 1 ELSE 0 END) as abierta,
            SUM(CASE WHEN estado = 'cerrada' THEN 1 ELSE 0 END) as cerrada,
            SUM(CASE WHEN estado = 'pagada' THEN 1 ELSE 0 END) as pagada,
            SUM(CASE WHEN estado = 'cancelada' THEN 1 ELSE 0 END) as cancelada,
            SUM(CASE WHEN estado = 'pagada' THEN total ELSE 0 END) as ventas_hoy
        FROM ordenes
        WHERE DATE(created_at) = CURDATE()
    ";
    $statsStmt = $pdo->prepare($statsSql);
    $statsStmt->execute();
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    echo '<div class="alert alert-danger mt-4">';
    echo '<h4>❌ Error al cargar órdenes</h4>';
    echo '<p>'. htmlspecialchars($e->getMessage()) . '</p>';
    echo '</div>';
    exit;
}

?>

<div class="container-fluid mt-4">
    <!-- Encabezado -->
    <div class="row mb-4">
        <div class="col-md-8">
            <h1 class="mb-0">📋 Órdenes</h1>
            <small class="text-muted">Hoy: <?php echo date('d/m/Y'); ?> | Ventas: $<?php echo number_format($stats['ventas_hoy'] ?? 0, 2); ?></small>
        </div>
    </div>

    <!-- Estadísticas rápidas -->
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="d-flex gap-2 flex-wrap">
                <a href="?page=ordenes_v2&estado=abierta" class="btn btn-sm btn-outline-primary">
                    🔵 Abiertas: <strong><?php echo $stats['abierta'] ?? 0; ?></strong>
                </a>
                <a href="?page=ordenes_v2&estado=cerrada" class="btn btn-sm btn-outline-info">
                    🔷 Cerradas: <strong><?php echo $stats['cerrada'] ?? 0; ?></strong>
                </a>
                <a href="?page=ordenes_v2&estado=pagada" class="btn btn-sm btn-outline-success">
                    🟢 Pagadas: <strong><?php echo $stats['pagada'] ?? 0; ?></strong>
                </a>
                <a href="?page=ordenes_v2&estado=cancelada" class="btn btn-sm btn-outline-danger">
                    🔴 Canceladas: <strong><?php echo $stats['cancelada'] ?? 0; ?></strong>
                </a>
            </div>
        </div>
    </div>

    <!-- Tabla de órdenes -->
    <div class="card">
        <div class="card-header bg-light">
            <h5 class="mb-0">Órdenes <?php echo $stateNames[$estado] ?? $estado; ?></h5>
        </div>
        <div class="card-body p-0">
            <?php if (empty($ordenes)): ?>
                <div class="alert alert-info m-3">
                    No hay órdenes <?php echo $stateNames[$estado] ?? $estado; ?> para mostrar.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Código</th>
                                <th>Mesa</th>
                                <th>Personas</th>
                                <th>Total</th>
                                <th>Usuario</th>
                                <th>Hora</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ordenes as $orden): ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-<?php echo $stateColors[$orden['estado']] ?? 'secondary'; ?>">
                                            <?php echo htmlspecialchars($orden['codigo']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($orden['mesa_nombre'] ?? 'N/A'); ?></td>
                                    <td><?php echo $orden['numero_personas'] ?? 1; ?></td>
                                    <td><strong>$<?php echo number_format($orden['total'] ?? 0, 2); ?></strong></td>
                                    <td><small><?php echo htmlspecialchars($orden['usuario_nombre'] ?? 'N/A'); ?></small></td>
                                    <td><small><?php echo date('H:i', strtotime($orden['created_at'])); ?></small></td>
                                    <td>
                                        <a href="?page=orden_detalle_v2&id=<?php echo $orden['id']; ?>" class="btn btn-sm btn-outline-primary" title="Ver detalle">
                                            👁️
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Paginación -->
    <?php if ($totalPages > 1): ?>
        <div class="mt-4 d-flex justify-content-center">
            <nav aria-label="Page navigation">
                <ul class="pagination">
                    <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=ordenes_v2&estado=<?php echo $estado; ?>&page=<?php echo $page - 1; ?>">Anterior</a>
                        </li>
                    <?php endif; ?>
                    
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?php echo ($i === $page) ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=ordenes_v2&estado=<?php echo $estado; ?>&page=<?php echo $i; ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                    <?php endfor; ?>
                    
                    <?php if ($page < $totalPages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=ordenes_v2&estado=<?php echo $estado; ?>&page=<?php echo $page + 1; ?>">Siguiente</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
    <?php endif; ?>

    <div class="mt-5 text-center text-muted">
        <small>Mostrando <?php echo count($ordenes); ?> de <?php echo $totalOrdenes; ?> órdenes</small>
    </div>
</div>

<style>
.table-hover tbody tr:hover {
    background-color: #f5f5f5;
}

.btn-sm {
    padding: 0.25rem 0.5rem;
    font-size: 0.875rem;
}

.d-flex.gap-2 {
    gap: 0.5rem;
}
</style>
