<?php
/**
 * ordenes_improved.php - Vista mejorada de órdenes con análisis
 * 
 * Características:
 * - Filtros avanzados
 * - Estadísticas en tiempo real
 * - Búsqueda y paginación
 * - Estados visuales
 * - Análisis de rendimiento
 */

require_once 'conexion.php';
require_once 'analytics_helpers.php';

$pdo = conexion();

$date_filter = $_GET['date_filter'] ?? '7days';
$search = trim($_GET['search'] ?? '');
$estado_filter = $_GET['estado'] ?? '';
$pagina = (int)($_GET['pagina'] ?? 1);
$por_pagina = 20;

// Construir condiciones
$where = [];
$params = [];

// Filtro de fecha
switch ($date_filter) {
    case '1day':
        $where[] = "o.creada_en >= DATE_SUB(NOW(), INTERVAL 1 DAY)";
        break;
    case '7days':
        $where[] = "o.creada_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
        break;
    case '30days':
        $where[] = "o.creada_en >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
        break;
    case 'month':
        $where[] = "YEAR(o.creada_en) = YEAR(NOW()) AND MONTH(o.creada_en) = MONTH(NOW())";
        break;
    case 'year':
        $where[] = "YEAR(o.creada_en) = YEAR(NOW())";
        break;
}

// Filtro de búsqueda
if ($search !== '') {
    $where[] = "(o.codigo LIKE :search OR m.nombre LIKE :search OR o.id LIKE :search)";
    $params[':search'] = "%$search%";
}

// Filtro de estado
if ($estado_filter !== '') {
    $where[] = "o.estado = :estado";
    $params[':estado'] = $estado_filter;
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Contar total de órdenes
$countSql = "SELECT COUNT(*) as total FROM ordenes o JOIN mesas m ON m.id = o.mesa_id $where_sql";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$total = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
$totalPaginas = ceil($total / $por_pagina);

// Obtener órdenes con paginación
$offset = ($pagina - 1) * $por_pagina;
$sql = "
    SELECT 
        o.*,
        m.nombre AS mesa_nombre,
        COUNT(DISTINCT oi.id) as items_count,
        COALESCE(SUM(oi.cantidad), 0) as total_items
    FROM ordenes o
    JOIN mesas m ON m.id = o.mesa_id
    LEFT JOIN orden_productos oi ON o.id = oi.orden_id
    $where_sql
    GROUP BY o.id
    ORDER BY o.creada_en DESC
    LIMIT $por_pagina OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$ordenes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Estadísticas rápidas
$estadisticas = $pdo->query("
    SELECT
        COUNT(CASE WHEN estado = 'abierta' THEN 1 END) as abiertas,
        COUNT(CASE WHEN estado = 'cerrada' THEN 1 END) as cerradas,
        COUNT(CASE WHEN estado = 'cancelada' THEN 1 END) as canceladas,
        COALESCE(SUM(CASE WHEN estado = 'cerrada' THEN total ELSE 0 END), 0) as total_vendido,
        COALESCE(AVG(CASE WHEN estado = 'cerrada' THEN total END), 0) as ticket_promedio
    FROM ordenes o
    WHERE " . implode(' AND ', $where) . "
")->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Órdenes - POS Kalli</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root {
            --color-primary: #3b82f6;
            --color-success: #10b981;
            --color-warning: #f59e0b;
            --color-danger: #ef4444;
            --color-dark: #1f2937;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            padding: 20px;
        }

        .container-main {
            max-width: 1400px;
            margin: 0 auto;
        }

        .header {
            background: rgba(255, 255, 255, 0.95);
            padding: 25px;
            border-radius: 15px;
            margin-bottom: 25px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            color: var(--color-dark);
            font-weight: 700;
            margin-bottom: 5px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 15px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            border-left: 4px solid;
        }

        .stat-card.abierta {
            border-left-color: var(--color-warning);
        }

        .stat-card.cerrada {
            border-left-color: var(--color-success);
        }

        .stat-card.cancelada {
            border-left-color: var(--color-danger);
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .stat-label {
            color: #6b7280;
            font-size: 0.9rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .filter-section {
            background: rgba(255, 255, 255, 0.95);
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }

        .table-custom {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }

        .table-custom th {
            background-color: #f3f4f6;
            font-weight: 700;
            color: var(--color-dark);
            border: none;
            padding: 15px;
        }

        .table-custom td {
            padding: 15px;
            border-color: #e5e7eb;
        }

        .table-custom tbody tr {
            border-bottom: 1px solid #e5e7eb;
            transition: background-color 0.2s ease;
        }

        .table-custom tbody tr:hover {
            background-color: #f9fafb;
        }

        .badge-status {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .badge-status.abierta {
            background-color: rgba(245, 158, 11, 0.15);
            color: var(--color-warning);
        }

        .badge-status.cerrada {
            background-color: rgba(16, 185, 129, 0.15);
            color: var(--color-success);
        }

        .badge-status.cancelada {
            background-color: rgba(239, 68, 68, 0.15);
            color: var(--color-danger);
        }

        .btn-primary-custom {
            background: var(--color-primary);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s ease;
            font-size: 0.9rem;
        }

        .btn-primary-custom:hover {
            background: #2563eb;
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 0.8rem;
        }

        .pagination {
            margin-top: 20px;
            display: flex;
            justify-content: center;
            gap: 5px;
        }

        .pagination a, .pagination span {
            padding: 8px 12px;
            background: rgba(255, 255, 255, 0.9);
            border-radius: 8px;
            color: var(--color-dark);
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .pagination a:hover {
            background: var(--color-primary);
            color: white;
        }

        .pagination .active {
            background: var(--color-primary);
            color: white;
        }

        .order-row {
            cursor: pointer;
        }

        .order-row:hover {
            box-shadow: inset 0 0 0 2px var(--color-primary);
        }

        @media (max-width: 768px) {
            .table-custom {
                font-size: 0.9rem;
            }

            .table-custom th, .table-custom td {
                padding: 10px;
            }

            .stat-value {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="container-main">
        <!-- Header -->
        <div class="header">
            <h1><i class="bi bi-receipt"></i> Gestión de Órdenes</h1>
            <p style="color: #6b7280; margin: 0;">Visualiza y administra todas tus órdenes</p>
        </div>

        <!-- Estadísticas Rápidas -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stat-card abierta">
                    <div class="stat-value" style="color: var(--color-warning);">
                        <?= $estadisticas['abiertas'] ?>
                    </div>
                    <div class="stat-label">Órdenes Abiertas</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card cerrada">
                    <div class="stat-value" style="color: var(--color-success);">
                        <?= $estadisticas['cerradas'] ?>
                    </div>
                    <div class="stat-label">Órdenes Cerradas</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-value" style="color: var(--color-primary);">
                        $<?= number_format($estadisticas['total_vendido'], 2) ?>
                    </div>
                    <div class="stat-label">Total Vendido</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="stat-value" style="color: #8b5cf6;">
                        $<?= number_format($estadisticas['ticket_promedio'], 2) ?>
                    </div>
                    <div class="stat-label">Ticket Promedio</div>
                </div>
            </div>
        </div>

        <!-- Filtros -->
        <div class="filter-section">
            <form class="row g-3" method="GET">
                <div class="col-md-4">
                    <label class="form-label fw-600">Período</label>
                    <select name="date_filter" class="form-select">
                        <option value="1day" <?= $date_filter === '1day' ? 'selected' : '' ?>>Último día</option>
                        <option value="7days" <?= $date_filter === '7days' ? 'selected' : '' ?>>Últimos 7 días</option>
                        <option value="30days" <?= $date_filter === '30days' ? 'selected' : '' ?>>Últimos 30 días</option>
                        <option value="month" <?= $date_filter === 'month' ? 'selected' : '' ?>>Este mes</option>
                        <option value="year" <?= $date_filter === 'year' ? 'selected' : '' ?>>Este año</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-600">Estado</label>
                    <select name="estado" class="form-select">
                        <option value="">Todos</option>
                        <option value="abierta" <?= $estado_filter === 'abierta' ? 'selected' : '' ?>>Abierta</option>
                        <option value="cerrada" <?= $estado_filter === 'cerrada' ? 'selected' : '' ?>>Cerrada</option>
                        <option value="cancelada" <?= $estado_filter === 'cancelada' ? 'selected' : '' ?>>Cancelada</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-600">Buscar</label>
                    <input type="text" name="search" class="form-control" value="<?= htmlspecialchars($search) ?>" 
                           placeholder="Código, mesa, ID...">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn-primary-custom">
                        <i class="bi bi-search"></i> Buscar
                    </button>
                </div>
            </form>
        </div>

        <!-- Tabla de Órdenes -->
        <div class="table-custom">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Código</th>
                        <th>Mesa</th>
                        <th>Items</th>
                        <th>Total</th>
                        <th>Estado</th>
                        <th>Creada</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($ordenes)): ?>
                        <?php foreach ($ordenes as $orden): ?>
                        <tr class="order-row">
                            <td><strong>#<?= htmlspecialchars($orden['id']) ?></strong></td>
                            <td><?= htmlspecialchars($orden['codigo']) ?></td>
                            <td><?= htmlspecialchars($orden['mesa_nombre']) ?></td>
                            <td style="text-align: center;"><?= $orden['items_count'] ?></td>
                            <td><strong>$<?= number_format($orden['total'], 2) ?></strong></td>
                            <td>
                                <span class="badge-status <?= strtolower($orden['estado']) ?>">
                                    <?= ucfirst($orden['estado']) ?>
                                </span>
                            </td>
                            <td style="font-size: 0.85rem;">
                                <?= date('d/m/Y H:i', strtotime($orden['creada_en'])) ?>
                            </td>
                            <td>
                                <button class="btn-primary-custom btn-sm">
                                    <i class="bi bi-eye"></i> Ver
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 40px; color: #9ca3af;">
                                <i class="bi bi-inbox" style="font-size: 2rem; display: block; margin-bottom: 10px;"></i>
                                No se encontraron órdenes
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Paginación -->
        <?php if ($totalPaginas > 1): ?>
        <div class="pagination">
            <?php if ($pagina > 1): ?>
                <a href="?pagina=1&date_filter=<?= urlencode($date_filter) ?>&estado=<?= urlencode($estado_filter) ?>&search=<?= urlencode($search) ?>">
                    <i class="bi bi-chevron-double-left"></i>
                </a>
                <a href="?pagina=<?= $pagina - 1 ?>&date_filter=<?= urlencode($date_filter) ?>&estado=<?= urlencode($estado_filter) ?>&search=<?= urlencode($search) ?>">
                    <i class="bi bi-chevron-left"></i>
                </a>
            <?php endif; ?>

            <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>
                <?php if ($i == $pagina): ?>
                    <span class="active"><?= $i ?></span>
                <?php elseif ($i == 1 || $i == $totalPaginas || abs($i - $pagina) <= 2): ?>
                    <a href="?pagina=<?= $i ?>&date_filter=<?= urlencode($date_filter) ?>&estado=<?= urlencode($estado_filter) ?>&search=<?= urlencode($search) ?>">
                        <?= $i ?>
                    </a>
                <?php elseif ($i == 2 || $i == $totalPaginas - 1): ?>
                    <span>...</span>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($pagina < $totalPaginas): ?>
                <a href="?pagina=<?= $pagina + 1 ?>&date_filter=<?= urlencode($date_filter) ?>&estado=<?= urlencode($estado_filter) ?>&search=<?= urlencode($search) ?>">
                    <i class="bi bi-chevron-right"></i>
                </a>
                <a href="?pagina=<?= $totalPaginas ?>&date_filter=<?= urlencode($date_filter) ?>&estado=<?= urlencode($estado_filter) ?>&search=<?= urlencode($search) ?>">
                    <i class="bi bi-chevron-double-right"></i>
                </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Info de Paginación -->
        <div style="text-align: center; color: white; margin-top: 20px; font-size: 0.9rem;">
            Mostrando <?= count($ordenes) ?> de <?= $total ?> órdenes
            (Página <?= $pagina ?> de <?= $totalPaginas ?>)
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
