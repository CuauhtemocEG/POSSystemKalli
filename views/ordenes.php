<?php
/**
 * ordenes.php - Vista consolidada y profesional de órdenes
 * Unifica: ordenes.php + ordenes_v2.php + ordenes_simple.php
 * Interfaz profesional, responsive y con mejor UX
 */

if (!isset($pdo)) {
    echo '<div class="ui-alert">PDO no está configurado</div>';
    exit;
}

// Obtener estado
$estado = $_GET['estado'] ?? 'abierta';
// En la base de datos una orden cobrada queda como 'cerrada' (no existe 'pagada')
$validStates = ['abierta', 'cerrada', 'cancelada'];
if (!in_array($estado, $validStates)) {
    $estado = 'abierta';
}

// Paginación
// Se usa "p" porque "page" es el parámetro del router (index.php?page=ordenes)
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$per_page = ORDENES_PER_PAGE;
$offset = ($pageNum - 1) * $per_page;

// Mapeo de colores y nombres
$stateColors = [
    'abierta' => ['badge' => 'warning', 'icon' => 'hourglass-split', 'name' => 'Abierta'],
    'cerrada' => ['badge' => 'success', 'icon' => 'check2-circle', 'name' => 'Cerrada (cobrada)'],
    'cancelada' => ['badge' => 'danger', 'icon' => 'x-circle', 'name' => 'Cancelada']
];

try {
    // Total de órdenes
    $countSql = "SELECT COUNT(*) as total FROM ordenes WHERE estado = ?";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute([$estado]);
    $totalOrders = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    $totalPages = (int) ceil($totalOrders / $per_page);

    // Órdenes paginadas
    $sql = "
        SELECT 
            o.id, o.codigo, o.mesa_id, m.nombre as mesa_nombre,
            o.estado, o.total, o.numero_personas,
            o.creada_en,
            u.nombre_completo as usuario_nombre,
            COALESCE(o.subtotal, o.total) AS subtotal,
            COALESCE(o.aplicar_descuento_porcentaje, 0) AS desc_manual,
            COALESCE(o.descuento_porcentaje_valor, 0) AS desc_manual_pct,
            COALESCE(o.es_personal, 0) AS es_personal,
            (SELECT GROUP_CONCAT(DISTINCT pr.nombre ORDER BY pr.nombre SEPARATOR ', ')
               FROM promociones_aplicadas pa JOIN promociones pr ON pr.id = pa.promocion_id
              WHERE pa.orden_id = o.id) AS promociones,
            -- Auditoría de canceladas: importe no cobrado, motivo y quién canceló
            CASE WHEN o.estado = 'cancelada' THEN COALESCE(NULLIF(o.subtotal, 0),
                (SELECT SUM(op.cancelado * p.precio) FROM orden_productos op JOIN productos p ON p.id = op.producto_id WHERE op.orden_id = o.id), 0) END AS no_cobrado,
            CASE WHEN o.estado = 'cancelada' THEN (SELECT h.detalle FROM historial_ordenes h
                WHERE h.orden_id = o.id AND h.accion = 'ORDEN_CANCELADA' ORDER BY h.id DESC LIMIT 1) END AS cancel_detalle,
            COALESCE(NULLIF(uc.nombre_completo, ''), uc.username) AS cancelo
        FROM ordenes o
        LEFT JOIN mesas m ON o.mesa_id = m.id
        LEFT JOIN usuarios u ON o.usuario_id = u.id
        LEFT JOIN usuarios uc ON o.cerrada_por_usuario_id = uc.id
        WHERE o.estado = ?
        ORDER BY o.creada_en DESC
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

    // Canceladas: importe que no se cobró y cuántas no tienen registro (versión anterior)
    $cxStats = null;
    if ($estado === 'cancelada') {
        $cxStats = $pdo->query("
            SELECT COALESCE(SUM(COALESCE(NULLIF(o.subtotal, 0),
                     (SELECT SUM(op.cancelado * p.precio) FROM orden_productos op JOIN productos p ON p.id = op.producto_id WHERE op.orden_id = o.id), 0)), 0) AS no_cobrado,
                   SUM(NOT EXISTS (SELECT 1 FROM historial_ordenes h WHERE h.orden_id = o.id AND h.accion = 'ORDEN_CANCELADA')) AS sin_registro
            FROM ordenes o WHERE o.estado = 'cancelada'")->fetch(PDO::FETCH_ASSOC);
    }

    // Órdenes por hora
    $hourlySQL = "
        SELECT 
            HOUR(creada_en) as hora,
            COUNT(*) as cantidad
        FROM ordenes
        WHERE DATE(creada_en) = CURDATE() AND estado = ?
        GROUP BY HOUR(creada_en)
        ORDER BY hora DESC
    ";
    $hourlyStmt = $pdo->prepare($hourlySQL);
    $hourlyStmt->execute([$estado]);
    $hourlyData = $hourlyStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    error_log('[ordenes] ' . $e->getMessage());
    echo '<div class="ui-alert">No se pudieron cargar las órdenes. ' . (APP_DEBUG ? htmlspecialchars($e->getMessage()) : 'Intenta de nuevo.') . '</div>';
    return;
}

$pageUrl = function (int $n) use ($estado): string {
    return '?page=ordenes&estado=' . urlencode($estado) . '&p=' . $n;
};
?>

<div class="ui-page">
    <div class="app-actionbar app-actionbar--start">
    <nav class="ui-segmented" aria-label="Filtrar por estado">
            <?php foreach ($stateColors as $key => $data): ?>
                <a href="?page=ordenes&estado=<?= $key ?>" class="<?= $estado === $key ? 'is-active' : '' ?>"
                   <?= $estado === $key ? 'aria-current="page"' : '' ?>>
                    <i class="bi bi-<?= $data['icon'] ?>"></i> <?= $data['name'] ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>

    <section class="ui-stats" aria-label="Resumen">
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Órdenes</p>
                <p class="ui-stat-value"><?= (int)($stats['total'] ?? 0) ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-accent"><i class="bi bi-receipt"></i></span>
        </div>
        <?php if ($cxStats): ?>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Importe no cobrado</p>
                <p class="ui-stat-value">$<?= number_format((float)$cxStats['no_cobrado'], 2) ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-danger"><i class="bi bi-x-octagon"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Sin registro (versión anterior)</p>
                <p class="ui-stat-value"><?= (int)$cxStats['sin_registro'] ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-warning"><i class="bi bi-question-octagon"></i></span>
        </div>
        <?php else: ?>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Total venta</p>
                <p class="ui-stat-value">$<?= number_format($stats['suma_total'] ?? 0, 2) ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-success"><i class="bi bi-cash-stack"></i></span>
        </div>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Ticket promedio</p>
                <p class="ui-stat-value">$<?= number_format($stats['promedio'] ?? 0, 2) ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-warning"><i class="bi bi-graph-up"></i></span>
        </div>
        <?php endif; ?>
        <div class="ui-stat">
            <div>
                <p class="ui-stat-label">Mesas</p>
                <p class="ui-stat-value"><?= (int)($stats['mesas_ocupadas'] ?? 0) ?></p>
            </div>
            <span class="ui-stat-icon ui-tone-danger"><i class="bi bi-grid-3x3"></i></span>
        </div>
    </section>

    <section class="ui-card">
        <div class="ui-card-header">
            <h2>Listado de órdenes · <?= htmlspecialchars($stateColors[$estado]['name']) ?></h2>
            <small><?= (int)$totalOrders ?> en total</small>
        </div>

        <?php if (count($ordenes) > 0): ?>
            <div class="ui-table-wrap">
                <table class="ui-table ui-table--stack">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Mesa</th>
                            <th class="is-num">Personas</th>
                            <th class="is-num">Total</th>
                            <th>Mesero</th>
                            <th>Hora</th>
                            <th>Estado</th>
                            <th><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ordenes as $orden):
                            $st = $stateColors[$orden['estado']] ?? ['badge' => 'neutral', 'icon' => 'circle', 'name' => ucfirst($orden['estado'])];
                        ?>
                            <tr>
                                <td data-label="Código" class="is-strong">
                                    #<?= htmlspecialchars($orden['codigo']) ?>
                                    <?php if ($orden['promociones'] || $orden['desc_manual'] || $orden['es_personal']): ?>
                                        <span class="ord-tags">
                                            <?php if ($orden['promociones']): ?>
                                                <span class="ord-tag ord-tag--promo" title="Promoción: <?= htmlspecialchars($orden['promociones']) ?>"><i class="bi bi-stars"></i> <?= htmlspecialchars(mb_strimwidth($orden['promociones'], 0, 22, '…')) ?></span>
                                            <?php endif; ?>
                                            <?php if ($orden['desc_manual'] && (float)$orden['desc_manual_pct'] > 0): ?>
                                                <span class="ord-tag ord-tag--manual" title="Descuento manual del <?= rtrim(rtrim(number_format((float)$orden['desc_manual_pct'], 1), '0'), '.') ?>%"><i class="bi bi-percent"></i> <?= rtrim(rtrim(number_format((float)$orden['desc_manual_pct'], 1), '0'), '.') ?>%</span>
                                            <?php endif; ?>
                                            <?php if ($orden['es_personal']): ?>
                                                <span class="ord-tag ord-tag--staff" title="Consumo de personal"><i class="bi bi-person-badge"></i> Personal</span>
                                            <?php endif; ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($orden['estado'] === 'cancelada'):
                                        $motivo = $orden['cancel_detalle'] !== null ? \POS\Orders\Cancellations::motivoDe((string)$orden['cancel_detalle']) : null; ?>
                                        <?php if ($orden['cancel_detalle'] === null): ?>
                                            <small class="ord-cancel is-legacy"><i class="bi bi-question-octagon"></i> Sin registro (versión anterior)</small>
                                        <?php else: ?>
                                            <small class="ord-cancel" title="<?= htmlspecialchars((string)$motivo) ?>"><i class="bi bi-chat-left-quote"></i> <?= htmlspecialchars(mb_strimwidth((string)($motivo ?? 'Sin motivo'), 0, 48, '…')) ?><?= $orden['cancelo'] ? ' · ' . htmlspecialchars($orden['cancelo']) : '' ?></small>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Mesa"><?= htmlspecialchars($orden['mesa_nombre'] ?? 'N/A') ?></td>
                                <td data-label="Personas" class="is-num"><?= (int)($orden['numero_personas'] ?? 0) ?></td>
                                <td data-label="<?= $orden['estado'] === 'cancelada' ? 'No cobrado' : 'Total' ?>" class="is-num is-strong">
                                    <?php if ($orden['estado'] === 'cancelada'): ?>
                                        <span class="ord-void">$<?= number_format((float)$orden['no_cobrado'], 2) ?></span>
                                        <small class="ord-void-hint">no cobrado</small>
                                    <?php else: ?>
                                    $<?= number_format($orden['total'] ?? 0, 2) ?>
                                    <?php $ahorro = (float)$orden['subtotal'] - (float)$orden['total']; if ($ahorro > 0.009): ?>
                                        <small class="ord-saving" title="Antes de descuentos: $<?= number_format((float)$orden['subtotal'], 2) ?>">−$<?= number_format($ahorro, 2) ?></small>
                                    <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Mesero"><?= htmlspecialchars($orden['usuario_nombre'] ?? 'Sistema') ?></td>
                                <td data-label="Hora" class="is-muted"><?= date('H:i', strtotime($orden['creada_en'])) ?></td>
                                <td data-label="Estado">
                                    <span class="ui-badge ui-badge--<?= $st['badge'] ?>">
                                        <i class="bi bi-<?= $st['icon'] ?>"></i> <?= $st['name'] ?>
                                    </span>
                                </td>
                                <td data-label="">
                                    <div class="ui-actions ordenes-acciones">
                                        <button type="button" class="ui-btn" onclick="TicketPreview.open(<?= (int)$orden['id'] ?>)" title="Vista previa del ticket térmico">
                                            <i class="bi bi-receipt-cutoff"></i> Ticket
                                        </button>
                                        <a href="?page=orden_detalle&id=<?= (int)$orden['id'] ?>" class="ui-btn" title="Ver detalle">
                                            <i class="bi bi-eye"></i> Ver
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="ui-pagination" aria-label="Paginación de órdenes">
                    <?php if ($pageNum > 1): ?>
                        <a href="<?= $pageUrl(1) ?>" aria-label="Primera página"><i class="bi bi-chevron-double-left"></i></a>
                        <a href="<?= $pageUrl($pageNum - 1) ?>" aria-label="Página anterior"><i class="bi bi-chevron-left"></i></a>
                    <?php endif; ?>
                    <?php for ($i = max(1, $pageNum - 2); $i <= min($totalPages, $pageNum + 2); $i++): ?>
                        <?php if ($i === $pageNum): ?>
                            <span class="is-active" aria-current="page"><?= $i ?></span>
                        <?php else: ?>
                            <a href="<?= $pageUrl($i) ?>"><?= $i ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    <?php if ($pageNum < $totalPages): ?>
                        <a href="<?= $pageUrl($pageNum + 1) ?>" aria-label="Página siguiente"><i class="bi bi-chevron-right"></i></a>
                        <a href="<?= $pageUrl($totalPages) ?>" aria-label="Última página"><i class="bi bi-chevron-double-right"></i></a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php else: ?>
            <div class="ui-empty">
                <i class="bi bi-inbox"></i>
                No hay órdenes en estado <strong><?= htmlspecialchars($stateColors[$estado]['name']) ?></strong>
            </div>
        <?php endif; ?>
    </section>
</div>

<script src="<?= versioned('js/ticket-preview.js') ?>"></script>
