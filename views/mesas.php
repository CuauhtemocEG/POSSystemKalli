<?php
/**
 * mesas.php — Vista del salón.
 *
 * Datos iniciales: POS\Floor\FloorStatus (se actualizan con api/mesas_resumen.php).
 * Lógica: js/mesas.js  ·  Estilos: assets/css/mesas.css
 */
use POS\Floor\FloorStatus;

require_once __DIR__ . '/../includes/ConfiguracionSistema.php';

$floor = new FloorStatus($pdo);
$initial = [
    'success'     => true,
    'mesas'       => $floor->tables(),
    'promociones' => $floor->activePromotions(),
];

$config = new ConfiguracionSistema($pdo);
$impresora = (string)($config->obtener('nombre_impresora', '') ?? '');

// Mensajes que llegan por URL desde el POS u otras acciones
$flash = '';
if (isset($_GET['success'])) {
    $flash = match ($_GET['success']) {
        'orden_cerrada' => 'success|Orden cerrada · total $' . number_format((float)($_GET['total'] ?? 0), 2),
        'mesa_creada'   => 'success|Mesa creada',
        'mesa_eliminada'=> 'success|Mesa eliminada',
        // cerrar_orden.php envía el resumen del cobro como texto (total, método, cambio)
        default         => 'success|' . mb_substr(strip_tags((string)$_GET['success']), 0, 160),
    };
} elseif (isset($_GET['error'])) {
    $flash = 'error|' . match ($_GET['error']) {
        'orden_no_especificada' => 'No se especificó la orden',
        'mesa_invalida'         => 'Mesa inválida',
        'mesa_no_encontrada'    => 'La mesa no existe',
        default                 => 'Ocurrió un error',
    };
}

// Orden recién cobrada: se ofrece enviar el ticket por correo (controllers/enviar_ticket.php)
$ticketOffer = null;
$closedId = filter_var($_GET['orden_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($closedId && isset($_GET['success'])) {
    $st = $pdo->prepare("SELECT id, codigo, total FROM ordenes WHERE id = ? AND estado = 'cerrada' AND cerrada_en > NOW() - INTERVAL 15 MINUTE");
    $st->execute([$closedId]);
    if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
        $ticketOffer = ['id' => (int)$row['id'], 'codigo' => $row['codigo'], 'total' => (float)$row['total']];
    }
}
?>
<link rel="stylesheet" href="<?= asset('css/mesas.css') ?>">
<link rel="stylesheet" href="<?= asset('css/abrir-mesa.css') ?>">

<section class="floor" id="floor" data-can-move="<?= hasPermission('mesas', 'cambiar') ? '1' : '0' ?>" data-flash="<?= htmlspecialchars($flash) ?>" data-ticket-offer="<?= htmlspecialchars($ticketOffer ? json_encode($ticketOffer, JSON_UNESCAPED_UNICODE) : '') ?>">

    <!-- Indicadores del salón -->
    <div class="floor-kpis">
        <div class="floor-kpi" style="--tone: var(--c-sky)">
            <span class="floor-kpi-icon"><i class="bi bi-grid-3x3-gap"></i></span>
            <div style="flex:1;min-width:0">
                <div class="floor-kpi-value" id="kpi-ocupacion">0/0</div>
                <div class="floor-kpi-label">Mesas ocupadas</div>
                <div class="floor-meter"><span id="kpi-ocupacion-bar" style="width:0"></span></div>
            </div>
        </div>
        <div class="floor-kpi" style="--tone: var(--c-emerald)">
            <span class="floor-kpi-icon"><i class="bi bi-cash-stack"></i></span>
            <div><div class="floor-kpi-value" id="kpi-venta">$0.00</div><div class="floor-kpi-label">En cuentas abiertas</div></div>
        </div>
        <div class="floor-kpi" style="--tone: var(--c-violet)">
            <span class="floor-kpi-icon"><i class="bi bi-people"></i></span>
            <div><div class="floor-kpi-value" id="kpi-personas">0</div><div class="floor-kpi-label">Comensales</div></div>
        </div>
        <div class="floor-kpi" style="--tone: var(--c-orange)">
            <span class="floor-kpi-icon"><i class="bi bi-hourglass-split"></i></span>
            <div style="min-width:0"><div class="floor-kpi-value" id="kpi-pendientes">0</div><div class="floor-areas" id="kpi-areas"></div></div>
        </div>
        <div class="floor-kpi" style="--tone: var(--c-rose)">
            <span class="floor-kpi-icon"><i class="bi bi-bell"></i></span>
            <div><div class="floor-kpi-value" id="kpi-alertas">0</div><div class="floor-kpi-label">Alertas</div></div>
        </div>
    </div>

    <!-- Promociones vigentes -->
    <div class="floor-promos" id="floor-promos" role="list" aria-label="Promociones vigentes"></div>

    <!-- Búsqueda, filtros y alta -->
    <div class="floor-tools">
        <label class="floor-search">
            <i class="bi bi-search"></i>
            <input id="floor-search" type="search" placeholder="Buscar mesa, mesero o código…" autocomplete="off" aria-label="Buscar">
        </label>
        <div class="floor-filter" role="group" aria-label="Filtrar mesas">
            <button type="button" data-filter="all" aria-pressed="true">Todas <span class="count" id="count-all">0</span></button>
            <button type="button" data-filter="busy" aria-pressed="false">Ocupadas <span class="count" id="count-busy">0</span></button>
            <button type="button" data-filter="free" aria-pressed="false">Libres <span class="count" id="count-free">0</span></button>
            <button type="button" data-filter="pending" aria-pressed="false">Por servir <span class="count" id="count-pending">0</span></button>
        </div>
        <button type="button" class="floor-new" id="btn-new-table"><i class="bi bi-plus-lg"></i> Nueva mesa</button>
    </div>

    <div class="floor-grid" id="floor-grid" aria-live="polite"></div>

    <!-- Modal: nueva mesa -->
    <div class="floor-modal" id="modal-new" hidden role="dialog" aria-modal="true" aria-labelledby="modal-new-title">
        <form class="floor-modal-box" id="form-new">
            <div class="floor-modal-head">
                <h2 id="modal-new-title"><i class="bi bi-plus-circle"></i> Nueva mesa</h2>
                <button type="button" class="btn btn--ghost btn--icon" data-close="modal-new" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="floor-modal-body">
                <label for="new-name">Nombre</label>
                <input class="floor-input" id="new-name" maxlength="60" placeholder="Ej. Mesa 6, Terraza A" required>
                <button type="submit" class="btn btn--open"><i class="bi bi-check-lg"></i> Crear mesa</button>
            </div>
        </form>
    </div>

    <!-- Modal: cambiar de mesa -->
    <div class="floor-modal" id="modal-move" hidden role="dialog" aria-modal="true" aria-labelledby="modal-move-title">
        <div class="floor-modal-box">
            <div class="floor-modal-head">
                <h2 id="modal-move-title"><i class="bi bi-arrow-left-right"></i> Cambiar <span id="move-origin"></span> a…</h2>
                <button type="button" class="btn btn--ghost btn--icon" data-close="modal-move" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="floor-modal-body">
                <input class="floor-input" id="move-search" type="search" placeholder="Buscar mesa libre…" aria-label="Buscar mesa libre">
                <div class="floor-options" id="move-list"></div>
            </div>
        </div>
    </div>
</section>

<script type="application/json" id="floor-data"><?= json_encode($initial, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script>window.configImpresoraNombre = <?= json_encode($impresora) ?>;</script>
<script src="<?= versioned('js/impresion-termica.js') ?>"></script>
<script src="<?= versioned('js/abrir-mesa.js') ?>"></script>
<script src="<?= versioned('js/mesas.js') ?>"></script>
