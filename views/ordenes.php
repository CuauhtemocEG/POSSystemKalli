<?php
/**
 * ordenes.php - Vista consolidada y profesional de órdenes
 * Unifica: ordenes.php + ordenes_v2.php + ordenes_simple.php
 * Interfaz profesional, responsive y con mejor UX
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

// Mapeo de colores y nombres
$stateColors = [
    'abierta' => ['badge' => 'warning', 'icon' => 'hourglass-split', 'name' => 'Abierta'],
    'cerrada' => ['badge' => 'info', 'icon' => 'check-circle', 'name' => 'Cerrada'],
    'pagada' => ['badge' => 'success', 'icon' => 'check2-circle', 'name' => 'Pagada'],
    'cancelada' => ['badge' => 'danger', 'icon' => 'x-circle', 'name' => 'Cancelada']
];

try {
    // Total de órdenes
    $countSql = "SELECT COUNT(*) as total FROM ordenes WHERE estado = ?";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute([$estado]);
    $totalOrders = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    $totalPages = ceil($totalOrders / $per_page);

    // Órdenes paginadas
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

    // Estadísticas rápidas
    $statsSql = "
        SELECT 
            COUNT(*) as total,
            SUM(total) as suma_total,
            AVG(total) as promedio,
            COUNT(DISTINCT mesa_id) as mesas_ocupadas
        FROM ordenes 
        WHERE estado = ?
    ";
    $statsStmt = $pdo->prepare($statsSql);
    $statsStmt->execute([$estado]);
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    // Órdenes por hora
    $hourlySQL = "
        SELECT 
            HOUR(created_at) as hora,
            COUNT(*) as cantidad
        FROM ordenes
        WHERE DATE(created_at) = CURDATE() AND estado = ?
        GROUP BY HOUR(created_at)
        ORDER BY hora DESC
    ";
    $hourlyStmt = $pdo->prepare($hourlySQL);
    $hourlyStmt->execute([$estado]);
    $hourlyData = $hourlyStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    echo '<div class="alert alert-danger mt-4">❌ Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    exit;
}
?>

<div class="container-fluid py-4">
    <!-- Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h3 mb-0">📋 Órdenes</h1>
                    <p class="text-muted small mb-0">Gestión de órdenes del sistema</p>
                </div>
                <div class="btn-group" role="group">
                    <?php foreach ($stateColors as $key => $data): ?>
                        <a href="?page=ordenes&estado=<?= $key ?>" 
                           class="btn btn-<?= $estado === $key ? $data['badge'] : 'outline-secondary' ?> btn-sm">
                            <i class="bi bi-<?= $data['icon'] ?>"></i> <?= $data['name'] ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Estadísticas rápidas -->
    <div class="row mb-4">
        <div class="col-md-3 col-sm-6 mb-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted small mb-1">Total</p>
                            <h4 class="mb-0"><?= $stats['total'] ?></h4>
                        </div>
                        <span class="badge bg-primary">📊</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6 mb-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted small mb-1">Total Venta</p>
                            <h4 class="mb-0">$<?= number_format($stats['suma_total'] ?? 0, 2) ?></h4>
                        </div>
                        <span class="badge bg-success">💰</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6 mb-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted small mb-1">Promedio</p>
                            <h4 class="mb-0">$<?= number_format($stats['promedio'] ?? 0, 2) ?></h4>
                        </div>
                        <span class="badge bg-info">📈</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6 mb-3">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted small mb-1">Mesas</p>
                            <h4 class="mb-0"><?= $stats['mesas_ocupadas'] ?? 0 ?></h4>
                        </div>
                        <span class="badge bg-warning">🏪</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabla de órdenes -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-transparent border-bottom">
            <h5 class="mb-0">Listado de órdenes</h5>
        </div>
        <div class="card-body p-0">
            <?php if (count($ordenes) > 0): ?>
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
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ordenes as $orden): ?>
                                <tr>
                                    <td class="fw-bold">#<?= htmlspecialchars($orden['codigo']) ?></td>
                                    <td><?= htmlspecialchars($orden['mesa_nombre'] ?? 'N/A') ?></td>
                                    <td><span class="badge bg-light text-dark"><?= $orden['numero_personas'] ?? 0 ?></span></td>
                                    <td class="fw-bold">$<?= number_format($orden['total'] ?? 0, 2) ?></td>
                                    <td><?= htmlspecialchars($orden['usuario_nombre'] ?? 'Sistema') ?></td>
                                    <td><small><?= date('H:i', strtotime($orden['created_at'])) ?></small></td>
                                    <td>
                                        <span class="badge bg-<?= $stateColors[$orden['estado']]['badge'] ?>">
                                            <i class="bi bi-<?= $stateColors[$orden['estado']]['icon'] ?>"></i>
                                            <?= $stateColors[$orden['estado']]['name'] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="?page=orden_detalle&id=<?= $orden['id'] ?>" 
                                           class="btn btn-sm btn-outline-primary"
                                           title="Ver detalle">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Paginación -->
                <?php if ($totalPages > 1): ?>
                    <nav aria-label="Paginación de órdenes" class="p-3 border-top">
                        <ul class="pagination mb-0 justify-content-center">
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=ordenes&estado=<?= $estado ?>&page=1">Primera</a>
                                </li>
                                <li class="page-item">
                                    <a class="page-link" href="?page=ordenes&estado=<?= $estado ?>&page=<?= $page - 1 ?>">Anterior</a>
                                </li>
                            <?php endif; ?>

                            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="?page=ordenes&estado=<?= $estado ?>&page=<?= $i ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>

                            <?php if ($page < $totalPages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=ordenes&estado=<?= $estado ?>&page=<?= $page + 1 ?>">Siguiente</a>
                                </li>
                                <li class="page-item">
                                    <a class="page-link" href="?page=ordenes&estado=<?= $estado ?>&page=<?= $totalPages ?>">Última</a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
            <?php else: ?>
                <div class="p-5 text-center text-muted">
                    <i class="bi bi-inbox" style="font-size: 3rem;"></i>
                    <p class="mt-3">No hay órdenes en estado <strong><?= htmlspecialchars($stateColors[$estado]['name']) ?></strong></p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.table-hover tbody tr:hover {
    background-color: rgba(0, 0, 0, 0.02) !important;
}
</style>
