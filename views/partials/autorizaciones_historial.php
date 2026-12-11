<?php
/**
 * Autorizaciones → Historial (solo administrador).
 * Todas las cancelaciones del periodo: quién pidió, motivo, quién autorizó o rechazó,
 * en cuánto tiempo, y las acciones directas del administrador. Nunca muestra PINs.
 *
 * Requiere: $pdo, $cx (Cancellations). Filtros por GET: desde, hasta, estado, solicito, resolvio, q.
 */
use POS\Orders\Cancellations;

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$money = static fn($v) => '$' . number_format((float)$v, 2);
$dur = static function (?int $seg): string {
    if ($seg === null) return '—';
    if ($seg < 60) return $seg . ' s';
    if ($seg < 3600) return floor($seg / 60) . ' min' . ($seg % 60 ? ' ' . ($seg % 60) . ' s' : '');
    return floor($seg / 3600) . ' h ' . floor(($seg % 3600) / 60) . ' min';
};

// ── Filtros ──
$hoy = date('Y-m-d');
$fecha = static fn($v, $def) => (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v)) ? $v : $def;
$desde = $fecha($_GET['desde'] ?? null, date('Y-m-d', strtotime('-6 days')));
$hasta = $fecha($_GET['hasta'] ?? null, $hoy);
if ($desde > $hasta) [$desde, $hasta] = [$hasta, $desde];
if (strtotime($hasta) - strtotime($desde) > 366 * 86400) $desde = date('Y-m-d', strtotime($hasta . ' -366 days'));
$estado = array_key_exists($_GET['estado'] ?? '', Cancellations::ESTADOS) ? $_GET['estado'] : '';
$solicito = max(0, (int)($_GET['solicito'] ?? 0));
$resolvio = max(0, (int)($_GET['resolvio'] ?? 0));
$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$filtros = ['desde' => $desde, 'hasta' => $hasta, 'estado' => $estado, 'solicito' => $solicito, 'resolvio' => $resolvio, 'q' => $q];

$histError = false;
try {
    $filas = $cx->history($filtros);
    $usuarios = $pdo->query("SELECT id, COALESCE(NULLIF(nombre_completo,''), username) AS nombre FROM usuarios ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $ex) {
    error_log('autorizaciones historial: ' . $ex->getMessage());
    $histError = true;
    $filas = [];
    $usuarios = [];
}
$res = Cancellations::historySummary($filas);

$presets = [
    'Hoy'      => [$hoy, $hoy],
    '7 días'   => [date('Y-m-d', strtotime('-6 days')), $hoy],
    '30 días'  => [date('Y-m-d', strtotime('-29 days')), $hoy],
    'Este mes' => [date('Y-m-01'), $hoy],
];
$url = static fn(array $p) => 'index.php?' . http_build_query(['page' => 'autorizaciones', 'vista' => 'historial'] + array_filter($p, static fn($v) => $v !== '' && $v !== 0));
$csv = 'controllers/cancelaciones_csv.php?' . http_build_query(array_filter($filtros, static fn($v) => $v !== '' && $v !== 0));
$hayFiltros = $estado !== '' || $solicito || $resolvio || $q !== '';

$tono = [
    'pendiente' => 'warning', 'autorizada' => 'success', 'rechazada' => 'neutral', 'expirada' => 'neutral',
    'cerrada' => 'info', 'quitado' => 'danger', 'orden' => 'danger', 'directa' => 'danger',
];
$icono = [
    'pendiente' => 'bi-hourglass-split', 'autorizada' => 'bi-check2-circle', 'rechazada' => 'bi-arrow-counterclockwise',
    'expirada' => 'bi-clock-history', 'cerrada' => 'bi-lock', 'quitado' => 'bi-trash3', 'orden' => 'bi-x-octagon', 'directa' => 'bi-slash-circle',
];
$fmtFecha = static fn(?string $f) => $f ? date('d/m/Y H:i', strtotime($f)) : '—';
?>
<form class="ui-card cxh-filters" method="get" action="index.php">
  <input type="hidden" name="page" value="autorizaciones">
  <input type="hidden" name="vista" value="historial">

  <div class="cxh-presets" role="group" aria-label="Periodo">
    <?php foreach ($presets as $label => [$d, $h]): $on = $d === $desde && $h === $hasta; ?>
      <a class="cxh-preset<?= $on ? ' is-active' : '' ?>" href="<?= $e($url(['desde' => $d, 'hasta' => $h] + array_diff_key($filtros, ['desde' => 1, 'hasta' => 1]))) ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= $e($label) ?></a>
    <?php endforeach; ?>
  </div>

  <div class="cxh-fields">
    <div class="ui-field">
      <label for="cxh-desde">Desde</label>
      <input id="cxh-desde" class="ui-input" type="date" name="desde" value="<?= $e($desde) ?>" max="<?= $e($hoy) ?>">
    </div>
    <div class="ui-field">
      <label for="cxh-hasta">Hasta</label>
      <input id="cxh-hasta" class="ui-input" type="date" name="hasta" value="<?= $e($hasta) ?>" max="<?= $e($hoy) ?>">
    </div>
    <div class="ui-field">
      <label for="cxh-estado">Resultado</label>
      <select id="cxh-estado" class="ui-input" name="estado">
        <option value="">Todos</option>
        <?php foreach (Cancellations::ESTADOS as $k => $label): ?>
          <option value="<?= $e($k) ?>"<?= $estado === $k ? ' selected' : '' ?>><?= $e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="ui-field">
      <label for="cxh-solicito">Solicitó</label>
      <select id="cxh-solicito" class="ui-input" name="solicito">
        <option value="">Cualquiera</option>
        <?php foreach ($usuarios as $id => $nombre): ?>
          <option value="<?= (int)$id ?>"<?= $solicito === (int)$id ? ' selected' : '' ?>><?= $e($nombre) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="ui-field">
      <label for="cxh-resolvio">Autorizó / resolvió</label>
      <select id="cxh-resolvio" class="ui-input" name="resolvio">
        <option value="">Cualquiera</option>
        <?php foreach ($usuarios as $id => $nombre): ?>
          <option value="<?= (int)$id ?>"<?= $resolvio === (int)$id ? ' selected' : '' ?>><?= $e($nombre) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="ui-field cxh-search">
      <label for="cxh-q">Buscar</label>
      <input id="cxh-q" class="ui-input" type="search" name="q" value="<?= $e($q) ?>" placeholder="Producto, mesa, orden o motivo">
    </div>
  </div>

  <div class="cxh-actions">
    <?php if ($hayFiltros): ?>
      <a class="ui-btn" href="<?= $e($url(['desde' => $desde, 'hasta' => $hasta])) ?>"><i class="bi bi-x-lg"></i>Quitar filtros</a>
    <?php endif; ?>
    <a class="ui-btn" href="<?= $e($csv) ?>"><i class="bi bi-filetype-csv"></i>Exportar CSV</a>
    <button type="submit" class="ui-btn ui-btn--primary"><i class="bi bi-funnel"></i>Filtrar</button>
  </div>
</form>

<?php if ($histError): ?>
  <div class="ui-alert"><i class="bi bi-database-exclamation"></i> No se pudo leer el historial.</div>
<?php endif; ?>

<section class="ui-stats cxh-stats" aria-label="Resumen del periodo">
  <div class="ui-stat">
    <div>
      <p class="ui-stat-label">Solicitudes con PIN</p>
      <p class="ui-stat-value"><?= $res['solicitudes'] ?></p>
      <p class="ui-stat-hint"><?= $res['autorizadas'] ?> autorizadas · <?= $res['rechazadas'] ?> rechazadas · <?= $res['expiradas'] ?> expiraron</p>
    </div>
    <span class="ui-stat-icon ui-tone-warning"><i class="bi bi-key"></i></span>
  </div>
  <div class="ui-stat">
    <div>
      <p class="ui-stat-label">Importe cancelado</p>
      <p class="ui-stat-value"><?= $money($res['importe_cancelado']) ?></p>
      <p class="ui-stat-hint">Autorizado con PIN + quitado por admin</p>
    </div>
    <span class="ui-stat-icon ui-tone-danger"><i class="bi bi-cash-coin"></i></span>
  </div>
  <div class="ui-stat">
    <div>
      <p class="ui-stat-label">Tiempo de respuesta</p>
      <p class="ui-stat-value"><?= $e($dur($res['responde_prom'])) ?></p>
      <p class="ui-stat-hint">Promedio para autorizar o rechazar</p>
    </div>
    <span class="ui-stat-icon ui-tone-accent"><i class="bi bi-stopwatch"></i></span>
  </div>
  <div class="ui-stat">
    <div>
      <p class="ui-stat-label">Acciones directas</p>
      <p class="ui-stat-value"><?= $res['directas'] ?></p>
      <p class="ui-stat-hint">Sin PIN: productos quitados y órdenes canceladas</p>
    </div>
    <span class="ui-stat-icon ui-tone-danger"><i class="bi bi-shield-exclamation"></i></span>
  </div>
</section>

<?php if ($res['por_mesero'] || $res['por_autorizador']): ?>
<div class="cxh-people">
  <section class="ui-card">
    <div class="ui-card-header">
      <h2><i class="bi bi-person"></i> Quién solicita</h2>
      <small>Solicitudes de PIN por mesero</small>
    </div>
    <?php if ($res['por_mesero']): ?>
    <div class="cxh-table-wrap">
      <table class="ui-table cxh-mini">
        <thead><tr><th>Mesero</th><th class="is-num">Pidió</th><th class="is-num">Autor.</th><th class="is-num">Rech.</th><th class="is-num">Exp.</th><th class="is-num">Importe</th></tr></thead>
        <tbody>
          <?php foreach ($res['por_mesero'] as $nombre => $m): ?>
            <tr>
              <td class="is-strong"><?= $e($nombre) ?></td>
              <td class="is-num"><?= $m['solicitudes'] ?></td>
              <td class="is-num"><?= $m['autorizadas'] ?></td>
              <td class="is-num"><?= $m['rechazadas'] ?></td>
              <td class="is-num"><?= $m['expiradas'] ?></td>
              <td class="is-num"><?= $money($m['importe']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
      <p class="cxh-none">Sin solicitudes en el periodo.</p>
    <?php endif; ?>
  </section>

  <section class="ui-card">
    <div class="ui-card-header">
      <h2><i class="bi bi-shield-check"></i> Quién autoriza</h2>
      <small>Autorizaciones, rechazos y acciones directas</small>
    </div>
    <?php if ($res['por_autorizador']): ?>
    <div class="cxh-table-wrap">
      <table class="ui-table cxh-mini">
        <thead><tr><th>Usuario</th><th class="is-num">Autor.</th><th class="is-num">Rech.</th><th class="is-num" title="Productos quitados y órdenes canceladas sin PIN">Directas</th><th class="is-num" title="Tiempo promedio de respuesta">Responde</th><th class="is-num">Importe</th></tr></thead>
        <tbody>
          <?php foreach ($res['por_autorizador'] as $nombre => $a): ?>
            <tr>
              <td class="is-strong"><?= $e($nombre) ?></td>
              <td class="is-num"><?= $a['autorizo'] ?></td>
              <td class="is-num"><?= $a['rechazo'] ?></td>
              <td class="is-num"><?= $a['directas'] ?></td>
              <td class="is-num"><?= $e($dur($a['responde_prom'])) ?></td>
              <td class="is-num"><?= $money($a['importe']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
      <p class="cxh-none">Nadie ha resuelto solicitudes en el periodo.</p>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>

<section class="ui-card cxh-list">
  <div class="ui-card-header">
    <h2><i class="bi bi-list-ul"></i> Detalle</h2>
    <small><?= count($filas) ?> movimiento<?= count($filas) === 1 ? '' : 's' ?> · <?= $e(date('d/m/Y', strtotime($desde))) ?><?= $desde !== $hasta ? ' – ' . $e(date('d/m/Y', strtotime($hasta))) : '' ?></small>
  </div>

  <?php if (!$filas): ?>
    <div class="cx-empty cxh-empty">
      <i class="bi bi-inbox"></i>
      <h2>Sin cancelaciones</h2>
      <p><?= $hayFiltros ? 'Ningún movimiento coincide con los filtros.' : 'No hubo cancelaciones en este periodo.' ?></p>
    </div>
  <?php else: ?>
  <div class="cxh-table-wrap">
    <table class="ui-table ui-table--stack cxh-table">
      <thead>
        <tr>
          <th>Fecha</th>
          <th>Mesa · Orden</th>
          <th>Producto</th>
          <th>Solicitó</th>
          <th>Motivo</th>
          <th>Resultado</th>
          <th>Autorizó / resolvió</th>
          <th class="is-num">Importe</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($filas as $r): $st = $r['estado']; ?>
          <tr class="cxh-row is-<?= $e($st) ?>">
            <td data-label="Fecha" class="cxh-when"><?= $e($fmtFecha($r['fecha'])) ?></td>
            <td data-label="Mesa · Orden">
              <div class="cxh-cell">
              <span class="cxh-mesa"><?= $e($r['mesa'] ?: 'Sin mesa') ?></span>
              <?php if ($r['orden_id']): ?>
                <a class="cxh-orden" href="index.php?page=orden_detalle&amp;id=<?= (int)$r['orden_id'] ?>">#<?= $e($r['orden_codigo'] ?: $r['orden_id']) ?></a>
              <?php endif; ?>
              </div>
            </td>
            <td data-label="Producto" class="is-strong">
              <div class="cxh-cell">
              <?php if ($st === 'orden'): ?>
                Orden completa<?php if ($r['cantidad']): ?><span class="cxh-units"><?= (int)$r['cantidad'] ?> unidad<?= (int)$r['cantidad'] === 1 ? '' : 'es' ?></span><?php endif; ?>
              <?php else: ?>
                <?php if ($r['cantidad']): ?><span class="cxh-qty"><?= (int)$r['cantidad'] ?>×</span><?php endif; ?>
                <?= $e($r['producto']) ?>
              <?php endif; ?>
              </div>
            </td>
            <td data-label="Solicitó">
              <?php if ($r['tipo'] === 'pin'): ?>
                <?= $e($r['solicito'] ?: '—') ?>
              <?php else: ?>
                <span class="cxh-muted">Sin solicitud</span>
              <?php endif; ?>
            </td>
            <td data-label="Motivo" class="cxh-motivo">
              <div class="cxh-cell">
              <?= $r['motivo'] ? $e($r['motivo']) : '<span class="cxh-muted">—</span>' ?>
              <?php if ($r['nota']): ?><small class="cxh-nota"><?= $st === 'rechazada' ? 'Rechazo: ' : '' ?><?= $e($r['nota']) ?></small><?php endif; ?>
              </div>
            </td>
            <td data-label="Resultado">
              <span class="ui-badge ui-badge--<?= $tono[$st] ?? 'neutral' ?>"><i class="bi <?= $icono[$st] ?? 'bi-dot' ?>"></i> <?= $e(Cancellations::ESTADOS[$st] ?? $st) ?></span>
            </td>
            <td data-label="Autorizó / resolvió">
              <div class="cxh-cell">
              <?php if ($st === 'pendiente'): ?>
                <span class="cxh-muted">Vence <?= $e(date('H:i', strtotime($r['expira']))) ?></span>
              <?php elseif ($st === 'expirada'): ?>
                <span class="cxh-muted">Nadie · venció <?= $e(date('H:i', strtotime($r['resuelto_en'] ?? $r['expira']))) ?></span>
              <?php else: ?>
                <span class="cxh-who"><?= $e($r['resolvio'] ?: '—') ?></span>
                <small class="cxh-sub"><?= $e($r['resuelto_en'] ? date('H:i', strtotime($r['resuelto_en'])) : '') ?><?= $r['responde_seg'] !== null ? ' · en ' . $e($dur($r['responde_seg'])) : '' ?></small>
              <?php endif; ?>
              </div>
            </td>
            <td data-label="Importe" class="is-num cxh-amount<?= in_array($st, ['autorizada', 'quitado', 'orden', 'directa'], true) ? ' is-cancelled' : '' ?>">
              <?= $r['importe'] !== null ? $money($r['importe']) : '—' ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if (count($filas) >= 1000): ?>
    <p class="cxh-none">Se muestran los 1000 movimientos más recientes. Reduce el periodo para ver el resto.</p>
  <?php endif; ?>
  <?php endif; ?>
</section>
