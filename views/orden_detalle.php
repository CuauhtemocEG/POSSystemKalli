<?php
/**
 * Detalle de una orden: encabezado con estado y total, productos con su avance,
 * resumen de cobro, promociones, pagos de cuenta dividida y bitácora (solo administrador).
 * Incluido desde index.php ($pdo y $userInfo ya existen). Los importes salen de
 * includes/OrdenDetalle.php para que coincidan con el PDF.
 */
require_once __DIR__ . '/../includes/OrdenDetalle.php';

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$money = static fn($v) => '$' . number_format((float)$v, 2);
$fecha = static fn($v) => $v ? date('d/m/Y H:i', strtotime($v)) : '—';
$plural = static fn(int $n, string $uno, string $varios) => $n . ' ' . ($n === 1 ? $uno : $varios);

$orden_id = (int)($_GET['id'] ?? 0);
$detalle = $orden_id > 0 ? obtenerDetalleOrden($pdo, $orden_id) : null;

if (!$detalle) { ?>
  <div class="ui-page">
    <div class="ui-card od-missing">
      <i class="bi bi-receipt"></i>
      <h2>Orden no encontrada</h2>
      <p>La orden que buscas no existe o fue eliminada.</p>
      <a href="index.php?page=ordenes" class="ui-btn"><i class="bi bi-arrow-left"></i> Volver a órdenes</a>
    </div>
  </div>
<?php return; }

$orden      = $detalle['orden'];
$productos  = $detalle['productos'];
$promos     = $detalle['promociones'];
$pagos      = $detalle['pagos'];
$total      = (float)$detalle['total'];
$abierta    = $orden['estado'] === 'abierta';
$esAdmin    = ($userInfo['rol'] ?? '') === 'administrador';
$historial  = $esAdmin ? obtenerHistorialOrden($pdo, (int)$orden['id']) : [];

$estados = [
    'abierta'   => ['Abierta', 'bi-hourglass-split', 'warning'],
    'cerrada'   => ['Cobrada', 'bi-check2-circle', 'success'],
    'pagada'    => ['Cobrada', 'bi-check2-circle', 'success'],
    'cancelada' => ['Cancelada', 'bi-x-octagon', 'danger'],
];
[$estadoTxt, $estadoIcon, $estadoTone] = $estados[$orden['estado']] ?? [ucfirst($orden['estado']), 'bi-circle', 'neutral'];

// Duración de la visita
$duracion = null;
if (!empty($orden['creada_en']) && ($abierta || !empty($orden['cerrada_en']))) {
    $fin = $abierta ? time() : strtotime($orden['cerrada_en']);
    $min = max(0, (int)floor(($fin - strtotime($orden['creada_en'])) / 60));
    $duracion = $min >= 60 ? intdiv($min, 60) . ' h ' . ($min % 60) . ' min' : $min . ' min';
}

// Totales de unidades para el encabezado de productos
$uActivas = (int)$detalle['productos_activos'];
$uCanceladas = (int)$detalle['productos_cancelados'];
$uPendientes = 0;
$uListas = 0;
foreach ($productos as $p) {
    $uPendientes += (int)$p['pendiente_cancelacion'];
    $uListas += min((int)$p['preparado'], (int)$p['cantidad_activa']);
}

$metodo = $pagos ? 'Pago dividido · ' . $plural(count($pagos), 'pago', 'pagos') : textoMetodoPago($orden['metodo_pago'] ?? null);
$cobradaPor = $orden['cajero_nombre'] ?? '';

// ── Auditoría de cancelación (sin columnas extra: ver POS\Orders\Cancellations) ──
$cancelada = $orden['estado'] === 'cancelada';
$cx = $cancelada ? (new \POS\Orders\Cancellations($pdo))->cancellationRecord((int)$orden['id']) : null;
$sinDatos = $cancelada && !$productos && empty($cx['importe']);   // versión anterior: no hay nada que sumar
$cxValor = 0.0;      // valor de todas las unidades pedidas
$cxAntes = 0.0;      // ya estaba cancelado antes de cancelar la orden
$cxConOrden = 0.0;   // se canceló al cancelar la orden
$cxUnidades = 0;
$cxMerma = 0.0;      // unidades ya preparadas que se perdieron
if ($cx) {
    foreach ($productos as $p) {
        $foto = $cx['lineas'][(int)$p['id']] ?? null;
        // Con foto se usa el precio guardado al cancelar: coincide con la bitácora y los reportes
        $unit = $foto ? (float)$foto['precio'] : (float)$p['precio_unitario'];
        $antes = $foto ? min((int)$foto['cancelado_antes'], (int)$p['cantidad']) : 0;
        $con = (int)$p['cantidad'] - $antes;
        $cxValor += $unit * (int)$p['cantidad'];
        $cxAntes += $unit * $antes;
        $cxConOrden += $unit * $con;
        $cxUnidades += $con;
        $cxMerma += $unit * min((int)$p['preparado'], $con);
    }
    if (!$productos && $cx['importe']) {
        $cxConOrden = (float)$cx['importe'];
    }
}

$pct = (float)$detalle['descuento_pct_valor'];
$pctTxt = rtrim(rtrim(number_format($pct, 2), '0'), '.');

// Bitácora: etiqueta, icono y tono por acción
$acciones = [
    'ORDEN_CERRADA'          => ['Orden cobrada', 'bi-check2-circle', 'success'],
    'DIVISION_INICIADA'      => ['Cuenta dividida', 'bi-people', 'info'],
    'PAGO_PARCIAL'           => ['Pago registrado', 'bi-cash-coin', 'success'],
    'PAGO_PARCIAL_ANULADO'   => ['Pago anulado', 'bi-arrow-counterclockwise', 'danger'],
    'DESCUENTO_MANUAL'       => ['Descuento manual', 'bi-percent', 'warning'],
    'MODIFICAR_ES_PERSONAL'  => ['Consumo de personal', 'bi-person-badge', 'info'],
    'SOLICITUD_CANCELACION'  => ['Solicitud de cancelación', 'bi-hourglass-split', 'warning'],
    'CANCELACION_AUTORIZADA' => ['Cancelación autorizada', 'bi-check2-circle', 'danger'],
    'CANCELACION_RECHAZADA'  => ['Cancelación rechazada', 'bi-arrow-counterclockwise', 'neutral'],
    'CANCELACION_EXPIRADA'   => ['Solicitud expirada', 'bi-clock-history', 'neutral'],
    'CANCELACION_DIRECTA'    => ['Cancelación directa', 'bi-slash-circle', 'danger'],
    'ORDEN_CANCELADA'        => ['Orden cancelada', 'bi-x-octagon', 'danger'],
    'PRODUCTO_ELIMINADO'     => ['Quitado por admin', 'bi-trash3', 'danger'],
];

$listaTxt = ['abierta' => 'Abiertas', 'cerrada' => 'Cobradas', 'cancelada' => 'Canceladas'][$orden['estado']] ?? '';
?>
<script src="<?= versioned('js/ticket-preview.js') ?>"></script>

<div class="ui-page od">

  <!-- Navegación y acciones -->
  <nav class="od-bar" aria-label="Acciones de la orden">
    <a class="od-back" href="index.php?page=ordenes&amp;estado=<?= urlencode($orden['estado']) ?>">
      <i class="bi bi-arrow-left"></i>
      <span>Órdenes</span>
      <?php if ($listaTxt): ?><small><?= $listaTxt ?></small><?php endif; ?>
    </a>
    <div class="od-actions">
      <?php if ($abierta): ?>
        <a class="ui-btn od-act" href="index.php?page=mesa&amp;id=<?= (int)$orden['mesa_id'] ?>"><i class="bi bi-grid-3x3-gap"></i><span>Ir a la mesa</span></a>
      <?php endif; ?>
      <button type="button" class="ui-btn od-act" onclick="TicketPreview.open(<?= (int)$orden['id'] ?>)"><i class="bi bi-receipt-cutoff"></i><span>Ver ticket</span></button>
      <a class="ui-btn od-act od-act--primary" href="controllers/exportar_order_pdf.php?id=<?= (int)$orden['id'] ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf"></i><span>Exportar PDF</span></a>
    </div>
  </nav>

  <!-- Encabezado -->
  <section class="ui-card od-hero od-hero--<?= $estadoTone ?>">
    <div class="od-hero-main">
      <div class="od-hero-title">
        <h1>#<?= $e($orden['codigo']) ?></h1>
        <span class="ui-badge ui-badge--<?= $estadoTone ?>"><i class="bi <?= $estadoIcon ?>"></i> <?= $estadoTxt ?></span>
        <?php if (!empty($orden['es_personal'])): ?>
          <span class="ord-tag ord-tag--staff"><i class="bi bi-person-badge"></i> Personal</span>
        <?php endif; ?>
        <?php if ($promos): ?>
          <span class="ord-tag ord-tag--promo"><i class="bi bi-stars"></i> <?= $plural(count($promos), 'promoción', 'promociones') ?></span>
        <?php endif; ?>
        <?php if ($detalle['descuento_pct'] > 0): ?>
          <span class="ord-tag ord-tag--manual"><i class="bi bi-percent"></i> <?= $pctTxt ?>%</span>
        <?php endif; ?>
      </div>
      <p class="od-hero-sub">
        <i class="bi bi-grid-3x3-gap"></i> <?= $e($orden['mesa_nombre']) ?>
        <span aria-hidden="true">·</span>
        <?= $fecha($orden['creada_en']) ?>
        <?php if ($duracion): ?><span aria-hidden="true">·</span> <?= $abierta ? 'abierta hace ' : 'duró ' ?><?= $duracion ?><?php endif; ?>
      </p>
    </div>

    <div class="od-hero-total">
      <?php if ($cancelada): ?>
        <span>Importe no cobrado</span>
        <?php if ($sinDatos): ?>
          <strong class="od-hero-unknown">Sin datos</strong>
        <?php else: ?>
          <strong class="od-hero-void"><?= $money($cxConOrden) ?></strong>
        <?php endif; ?>
        <small><i class="bi bi-x-octagon"></i> Cobrado $0.00</small>
      <?php else: ?>
        <span><?= $abierta ? 'Total actual' : 'Total cobrado' ?></span>
        <strong><?= $money($total) ?></strong>
        <?php if ($detalle['total_cancelado'] > 0): ?>
          <small><i class="bi bi-slash-circle"></i> <?= $money($detalle['total_cancelado']) ?> cancelado</small>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <dl class="od-facts">
      <div><dt><i class="bi bi-person"></i> Mesero</dt><dd><?= !empty($orden['mesero_nombre']) ? $e($orden['mesero_nombre']) : '<span class="is-muted">Sin asignar</span>' ?></dd></div>
      <div><dt><i class="bi bi-people"></i> Personas</dt><dd><?= !empty($orden['numero_personas']) ? (int)$orden['numero_personas'] : '<span class="is-muted">—</span>' ?></dd></div>
      <?php if (!$abierta): ?>
        <div><dt><i class="bi bi-clock-history"></i> <?= $orden['estado'] === 'cancelada' ? 'Cancelada' : 'Cerrada' ?></dt><dd><?= $fecha($orden['cerrada_en'] ?? null) ?></dd></div>
        <?php if ($cancelada): ?>
          <div><dt><i class="bi bi-person-x"></i> Canceló</dt><dd><?= !empty($cx['usuario']) ? $e($cx['usuario']) : '<span class="is-muted">Sin registro</span>' ?></dd></div>
        <?php else: ?>
          <div><dt><i class="bi bi-person-check"></i> Cobró</dt><dd><?= $cobradaPor !== '' ? $e($cobradaPor) : '<span class="is-muted">—</span>' ?></dd></div>
          <div><dt><i class="bi bi-wallet2"></i> Método</dt><dd><?= $e($metodo) ?></dd></div>
        <?php endif; ?>
      <?php else: ?>
        <div><dt><i class="bi bi-check2-all"></i> Listos</dt><dd><?= $uListas ?> de <?= $uActivas ?></dd></div>
      <?php endif; ?>
    </dl>
  </section>

  <?php if ($cx): ?>
    <!-- Auditoría de la cancelación -->
    <?php if ($cx['origen'] === 'sin_registro'): ?>
      <section class="od-cancel is-legacy" role="note">
        <span class="od-cancel-icon"><i class="bi bi-question-octagon"></i></span>
        <div class="od-cancel-body">
          <h2>Sin registro de auditoría</h2>
          <p>Esta orden se canceló con la versión anterior del sistema, que borraba los productos y no guardaba quién la canceló ni por qué. Las cancelaciones nuevas conservan toda la información.</p>
        </div>
      </section>
    <?php else: ?>
      <section class="od-cancel" aria-label="Datos de la cancelación">
        <span class="od-cancel-icon"><i class="bi bi-x-octagon"></i></span>
        <div class="od-cancel-body">
          <h2>Orden cancelada<?= !empty($cx['usuario']) ? ' por ' . $e($cx['usuario']) : '' ?></h2>
          <p class="od-cancel-when"><i class="bi bi-clock"></i> <?= $fecha($cx['fecha']) ?></p>
          <blockquote class="od-cancel-reason">
            <span>Motivo</span>
            <?= $cx['motivo'] !== null && $cx['motivo'] !== '' ? $e($cx['motivo']) : '<em>No se registró motivo</em>' ?>
          </blockquote>
          <dl class="od-cancel-stats">
            <div><dt>No cobrado</dt><dd><?= $money($cxConOrden) ?></dd></div>
            <?php if ($productos): ?>
              <div><dt>Unidades</dt><dd><?= $cxUnidades ?></dd></div>
              <div class="<?= $cxMerma > 0 ? 'is-warn' : '' ?>"><dt>Merma (ya preparado)</dt><dd><?= $money($cxMerma) ?></dd></div>
            <?php endif; ?>
            <?php if ($cxAntes > 0): ?>
              <div><dt>Cancelado antes</dt><dd><?= $money($cxAntes) ?></dd></div>
            <?php endif; ?>
            <?php if (!empty($cx['pin_cerrados'])): ?>
              <div><dt>PIN cerrados</dt><dd><?= (int)$cx['pin_cerrados'] ?></dd></div>
            <?php endif; ?>
          </dl>
          <?php if ($cx['origen'] === 'basico'): ?>
            <p class="od-cancel-foot"><i class="bi bi-info-circle"></i> Cancelada antes de que se guardara el detalle por producto: no se distingue lo que ya estaba cancelado.</p>
          <?php endif; ?>
        </div>
      </section>
    <?php endif; ?>
  <?php endif; ?>

  <div class="od-layout">
    <div class="od-col">

      <!-- Productos -->
      <section class="ui-card">
        <div class="ui-card-header">
          <h2><i class="bi bi-bag"></i> Productos</h2>
          <small>
            <?php if ($sinDatos): ?>
              Sin registro
            <?php elseif ($cancelada): ?>
              <?= $plural($cxUnidades, 'unidad cancelada', 'unidades canceladas') ?> con la orden
            <?php else: ?>
            <?= $plural($uActivas, 'unidad', 'unidades') ?>
            <?php if ($uCanceladas): ?> · <span class="od-t-danger"><?= $uCanceladas ?> cancelada<?= $uCanceladas === 1 ? '' : 's' ?></span><?php endif; ?>
            <?php if ($uPendientes): ?> · <span class="od-t-warning"><?= $uPendientes ?> con PIN pendiente</span><?php endif; ?>
            <?php endif; ?>
          </small>
        </div>

        <?php if (!$productos): ?>
          <div class="ui-empty"><i class="bi bi-bag-x"></i> <?= $cancelada ? 'No quedaron productos registrados: la versión anterior los borraba al cancelar.' : 'Esta orden no tiene productos.' ?></div>
        <?php else: ?>
          <ul class="od-items">
            <?php foreach ($productos as $p):
                $cant = (int)$p['cantidad'];
                $canc = (int)$p['cancelado'];
                $pend = (int)$p['pendiente_cancelacion'];
                $act  = (int)$p['cantidad_activa'];
                $listas = min((int)$p['preparado'], $act);
                $enPrep = $act - $listas;
                $unit = (float)$p['precio_unitario'];
                $void = $act === 0 && $pend === 0 && $canc > 0;
                $enviado = (int)$p['confirmado'] === 1;

                // Orden cancelada: separar lo cancelado antes de lo que cayó con la orden
                $foto = $cx['lineas'][(int)$p['id']] ?? null;
                $antes = $cancelada && $foto ? min((int)$foto['cancelado_antes'], $cant) : ($cancelada ? 0 : null);
                $conOrden = $cancelada ? $cant - $antes : 0;
                $prepPerdidas = $cancelada ? min((int)$p['preparado'], $conOrden) : 0;
                if ($foto) { $unit = (float)$foto['precio']; }

                if ($cancelada && $conOrden === 0) { $badge = ['Cancelado antes', 'neutral', 'bi-slash-circle']; }
                elseif ($cancelada) { $badge = [$foto ? 'Cancelado con la orden' : 'Cancelado', 'danger', 'bi-x-octagon']; }
                elseif ($void) { $badge = ['Cancelado', 'danger', 'bi-slash-circle']; }
                elseif ($pend > 0) { $badge = ['PIN pendiente', 'warning', 'bi-hourglass-split']; }
                elseif ($abierta && !$enviado) { $badge = ['Sin enviar', 'neutral', 'bi-pencil']; }
                elseif ($abierta && $act > 0 && $listas >= $act) { $badge = ['Listo', 'success', 'bi-check2']; }
                elseif ($abierta && $listas > 0) { $badge = [$listas . '/' . $act . ' listos', 'info', 'bi-fire']; }
                elseif ($abierta) { $badge = ['En preparación', 'neutral', 'bi-fire']; }
                else { $badge = null; }

                // En órdenes cobradas la barra solo aporta si hubo cancelaciones
                $mostrarBarra = $cancelada ? ($antes > 0 || $prepPerdidas > 0 || ($foto && (int)$foto['pendiente'] > 0)) : ($canc > 0 || $pend > 0 || ($abierta && $cant > 1));
            ?>
              <li class="od-item<?= ($void || $cancelada) ? ' is-void' : '' ?>">
                <span class="od-qty"><?= $cant ?>×</span>

                <div class="od-item-main">
                  <div class="od-item-top">
                    <strong><?= $e($p['nombre']) ?></strong>
                    <?php if ($badge): ?>
                      <span class="ui-badge ui-badge--<?= $badge[1] ?>"><i class="bi <?= $badge[2] ?>"></i> <?= $badge[0] ?></span>
                    <?php endif; ?>
                  </div>

                  <?php if (!empty($p['variedades'])): ?>
                    <div class="od-mods">
                      <?php foreach ($p['variedades'] as $v): ?>
                        <span class="od-mod">
                          <span><?= $e($v['grupo_nombre']) ?>:</span> <?= $e($v['opcion_nombre']) ?>
                          <?php if ((float)$v['precio_adicional'] > 0): ?><em>+<?= $money($v['precio_adicional']) ?></em><?php endif; ?>
                        </span>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>

                  <?php if ($p['nota_adicional'] !== ''): ?>
                    <p class="od-note"><i class="bi bi-chat-left-text"></i> <?= $e($p['nota_adicional']) ?></p>
                  <?php endif; ?>

                  <?php if ($mostrarBarra): ?>
                    <?php if ($cancelada): ?>
                    <div class="od-units" aria-label="Estado de las unidades al cancelar">
                      <div class="cx-bar">
                        <?php if ($prepPerdidas): ?><span class="cx-seg is-pending" style="flex:<?= $prepPerdidas ?>"></span><?php endif; ?>
                        <?php if ($conOrden - $prepPerdidas): ?><span class="cx-seg is-cancel" style="flex:<?= $conOrden - $prepPerdidas ?>"></span><?php endif; ?>
                        <?php if ($antes): ?><span class="cx-seg is-before" style="flex:<?= $antes ?>"></span><?php endif; ?>
                      </div>
                      <div class="od-legend">
                        <?php if ($prepPerdidas): ?><span class="cx-legend is-pending"><i></i><?= $prepPerdidas ?> ya preparada<?= $prepPerdidas === 1 ? '' : 's' ?> (merma)</span><?php endif; ?>
                        <?php if ($conOrden - $prepPerdidas): ?><span class="cx-legend is-cancel"><i></i><?= $conOrden - $prepPerdidas ?> sin preparar</span><?php endif; ?>
                        <?php if ($antes): ?><span class="cx-legend is-before"><i></i><?= $antes ?> cancelada<?= $antes === 1 ? '' : 's' ?> antes</span><?php endif; ?>
                        <?php if ($foto && (int)$foto['pendiente'] > 0): ?><span class="cx-legend is-pending"><i></i><?= (int)$foto['pendiente'] ?> esperaba<?= (int)$foto['pendiente'] === 1 ? '' : 'n' ?> PIN</span><?php endif; ?>
                      </div>
                    </div>
                    <?php else: ?>
                    <div class="od-units" aria-label="Estado de las unidades">
                      <div class="cx-bar">
                        <?php if ($abierta): ?>
                          <?php if ($listas): ?><span class="cx-seg is-ready" style="flex:<?= $listas ?>"></span><?php endif; ?>
                          <?php if ($enPrep): ?><span class="cx-seg is-free" style="flex:<?= $enPrep ?>"></span><?php endif; ?>
                        <?php elseif ($act): ?>
                          <span class="cx-seg is-ready" style="flex:<?= $act ?>"></span>
                        <?php endif; ?>
                        <?php if ($pend): ?><span class="cx-seg is-pending" style="flex:<?= $pend ?>"></span><?php endif; ?>
                        <?php if ($canc): ?><span class="cx-seg is-cancel" style="flex:<?= $canc ?>"></span><?php endif; ?>
                      </div>
                      <div class="od-legend">
                        <?php if ($abierta): ?>
                          <?php if ($listas): ?><span class="cx-legend is-ready"><i></i><?= $listas ?> lista<?= $listas === 1 ? '' : 's' ?></span><?php endif; ?>
                          <?php if ($enPrep): ?><span class="cx-legend is-free"><i></i><?= $enPrep ?> <?= $enviado ? 'en preparación' : 'sin enviar' ?></span><?php endif; ?>
                        <?php elseif ($act): ?>
                          <span class="cx-legend is-ready"><i></i><?= $act ?> cobrada<?= $act === 1 ? '' : 's' ?></span>
                        <?php endif; ?>
                        <?php if ($pend): ?><span class="cx-legend is-pending"><i></i><?= $pend ?> esperando PIN</span><?php endif; ?>
                        <?php if ($canc): ?><span class="cx-legend is-cancel"><i></i><?= $canc ?> cancelada<?= $canc === 1 ? '' : 's' ?></span><?php endif; ?>
                      </div>
                    </div>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>

                <div class="od-item-amt">
                  <?php if ($cancelada): ?>
                  <strong><s><?= $money($unit * $conOrden) ?></s></strong>
                  <small><?= $money($unit) ?> c/u</small>
                  <?php if ($antes): ?><small><?= $money($unit * $antes) ?> cancelado antes</small><?php endif; ?>
                  <?php else: ?>
                  <strong><?= $money($unit * $act) ?></strong>
                  <small><?= $money($unit) ?> c/u</small>
                  <?php if ($canc): ?><small class="od-t-danger"><s><?= $money($unit * $canc) ?></s> cancelado</small><?php endif; ?>
                  <?php if ($pend): ?><small class="od-t-warning"><?= $money($unit * $pend) ?> en revisión</small><?php endif; ?>
                  <?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>

      <!-- Pagos de cuenta dividida -->
      <?php if ($pagos):
          $pagado = array_sum(array_map(static fn($x) => (float)$x['monto'], $pagos));
      ?>
        <section class="ui-card">
          <div class="ui-card-header">
            <h2><i class="bi bi-people"></i> Pagos de la cuenta dividida</h2>
            <small><?= $money($pagado) ?> pagado de <?= $money($total) ?></small>
          </div>
          <div class="ui-table-wrap">
            <table class="ui-table ui-table--stack">
              <thead>
                <tr>
                  <th>Pago</th>
                  <th>Método</th>
                  <th class="is-num">Monto</th>
                  <th class="is-num">Recibido</th>
                  <th class="is-num">Cambio</th>
                  <th>Registró</th>
                  <th>Hora</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($pagos as $pg):
                    $efectivo = $pg['metodo_pago'] === 'efectivo' && $pg['dinero_recibido'] !== null;
                ?>
                  <tr>
                    <td data-label="Pago" class="is-strong">#<?= (int)$pg['numero_pago'] ?></td>
                    <td data-label="Método"><?= $e(textoMetodoPago($pg['metodo_pago'])) ?></td>
                    <td data-label="Monto" class="is-num is-strong"><?= $money($pg['monto']) ?></td>
                    <td data-label="Recibido" class="is-num is-muted"><?= $efectivo ? $money($pg['dinero_recibido']) : '—' ?></td>
                    <td data-label="Cambio" class="is-num is-muted"><?= $efectivo ? $money($pg['cambio']) : '—' ?></td>
                    <td data-label="Registró"><?= $e($pg['usuario_nombre'] ?? '—') ?></td>
                    <td data-label="Hora" class="is-muted"><?= date('H:i', strtotime($pg['pagado_en'])) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>
      <?php endif; ?>
    </div>

    <aside class="od-col od-side">

      <!-- Resumen -->
      <section class="ui-card">
        <div class="ui-card-header"><h2><i class="bi bi-calculator"></i> Resumen</h2></div>
        <div class="ui-card-body">
          <?php if ($sinDatos): ?>
          <dl class="ui-kv od-kv">
            <div class="is-total od-kv-zero"><dt>Cobrado</dt><dd><?= $money(0) ?></dd></div>
          </dl>
          <p class="od-aside-note"><i class="bi bi-question-octagon"></i> No se conserva el importe ni los productos de esta orden.</p>
          <?php elseif ($cancelada): ?>
          <dl class="ui-kv od-kv">
            <?php if ($productos): ?><div><dt>Valor de lo pedido</dt><dd><?= $money($cxValor) ?></dd></div><?php endif; ?>
            <?php if ($cxAntes > 0): ?><div><dt>Cancelado antes</dt><dd>−<?= $money($cxAntes) ?></dd></div><?php endif; ?>
            <div class="od-kv-void"><dt><i class="bi bi-x-octagon"></i> Cancelado con la orden</dt><dd>−<?= $money($cxConOrden) ?></dd></div>
            <div class="is-total od-kv-zero"><dt>Cobrado</dt><dd><?= $money(0) ?></dd></div>
          </dl>
          <?php else: ?>
          <dl class="ui-kv od-kv">
            <div><dt>Subtotal</dt><dd><?= $money($detalle['subtotal']) ?></dd></div>
            <?php if ($detalle['descuento_promos'] > 0): ?>
              <div class="od-kv-promo"><dt><i class="bi bi-stars"></i> Promociones</dt><dd>−<?= $money($detalle['descuento_promos']) ?></dd></div>
            <?php endif; ?>
            <?php if ($detalle['descuento_pct'] > 0): ?>
              <div class="od-kv-manual"><dt><i class="bi bi-percent"></i> Descuento manual (<?= $pctTxt ?>%)</dt><dd>−<?= $money($detalle['descuento_pct']) ?></dd></div>
            <?php endif; ?>
            <?php if ($detalle['ajuste'] > 0): ?>
              <div><dt>Otros ajustes</dt><dd>−<?= $money($detalle['ajuste']) ?></dd></div>
            <?php endif; ?>
            <div class="is-total"><dt>Total</dt><dd><?= $money($total) ?></dd></div>
          </dl>
          <?php endif; ?>
          <?php if (!$cancelada && $detalle['total_cancelado'] > 0): ?>
            <p class="od-aside-note"><i class="bi bi-info-circle"></i> Los <?= $money($detalle['total_cancelado']) ?> de productos cancelados no se cobran y ya están fuera del subtotal.</p>
          <?php endif; ?>
        </div>
      </section>

      <!-- Promociones -->
      <?php if ($promos): ?>
        <section class="ui-card">
          <div class="ui-card-header">
            <h2><i class="bi bi-stars"></i> Promociones</h2>
            <small>Ahorro −<?= $money($detalle['descuento_promos']) ?></small>
          </div>
          <ul class="od-promos">
            <?php foreach ($promos as $pr): ?>
              <li>
                <div>
                  <strong><?= $e($pr['nombre_promocion']) ?></strong>
                  <small><?= $e(textoTipoPromocion($pr)) ?> · <?= $fecha($pr['aplicada_en']) ?></small>
                </div>
                <span>−<?= $money($pr['descuento_aplicado']) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        </section>
      <?php endif; ?>

      <!-- Bitácora (solo administrador) -->
      <?php if ($esAdmin): ?>
        <section class="ui-card">
          <div class="ui-card-header">
            <h2><i class="bi bi-clock-history"></i> Actividad</h2>
            <small>Solo administrador</small>
          </div>
          <?php if (!$historial): ?>
            <div class="ui-empty"><i class="bi bi-journal"></i> Sin movimientos registrados.</div>
          <?php else: ?>
            <ol class="od-timeline">
              <?php foreach ($historial as $h):
                  [$lbl, $ico, $tone] = $acciones[$h['accion']] ?? [ucfirst(strtolower(str_replace('_', ' ', $h['accion']))), 'bi-dot', 'neutral'];
              ?>
                <li class="od-ev od-ev--<?= $tone ?>">
                  <span class="od-ev-dot"><i class="bi <?= $ico ?>"></i></span>
                  <div class="od-ev-body">
                    <div class="od-ev-top">
                      <strong><?= $e($lbl) ?></strong>
                      <time datetime="<?= $e($h['fecha_accion']) ?>"><?= date('d/m H:i', strtotime($h['fecha_accion'])) ?></time>
                    </div>
                    <?php if (!empty($h['detalle'])): ?><p><?= $e($h['detalle']) ?></p><?php endif; ?>
                    <?php if (!empty($h['usuario'])): ?><small><i class="bi bi-person"></i> <?= $e($h['usuario']) ?></small><?php endif; ?>
                  </div>
                </li>
              <?php endforeach; ?>
            </ol>
          <?php endif; ?>
        </section>
      <?php endif; ?>
    </aside>
  </div>
</div>
