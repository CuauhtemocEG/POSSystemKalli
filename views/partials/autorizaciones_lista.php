<?php
/**
 * Lista de solicitudes de cancelación + bitácora reciente.
 * La usan views/autorizaciones.php (carga inicial) y
 * controllers/newPos/actualizar_autorizaciones.php (refresco AJAX).
 *
 * Requiere: $solicitudes (Cancellations::pending), $historial (Cancellations::recent),
 *           $esAutorizador (bool: puede rechazar), $verPin (bool: solo administrador ve el PIN),
 *           $verHistorial (bool: solo administrador)
 */
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$hace = static function (int $seg): string {
    if ($seg < 60) return 'hace un momento';
    if ($seg < 3600) return 'hace ' . floor($seg / 60) . ' min';
    if ($seg < 86400) return 'hace ' . floor($seg / 3600) . ' h';
    return 'hace ' . floor($seg / 86400) . ' d';
};
$acciones = [
    'SOLICITUD_CANCELACION'  => ['Solicitud', 'bi-hourglass-split', 'warning'],
    'CANCELACION_AUTORIZADA' => ['Autorizada', 'bi-check2-circle', 'success'],
    'CANCELACION_RECHAZADA'  => ['Rechazada', 'bi-arrow-counterclockwise', 'neutral'],
    'CANCELACION_EXPIRADA'   => ['Expiró', 'bi-clock-history', 'neutral'],
    'CANCELACION_DIRECTA'    => ['Cancelación directa', 'bi-slash-circle', 'danger'],
    'ORDEN_CANCELADA'        => ['Orden cancelada', 'bi-x-octagon', 'danger'],
    'PRODUCTO_ELIMINADO'     => ['Quitado por admin', 'bi-trash3', 'danger'],
];
?>
<section class="cx-list" aria-live="polite">
  <?php if (!$solicitudes): ?>
    <div class="ui-card cx-empty">
      <i class="bi bi-shield-check"></i>
      <h2>Sin solicitudes pendientes</h2>
      <p>Cuando un mesero pida cancelar un producto aparecerá aquí con su PIN y cuenta regresiva.</p>
    </div>
  <?php else: foreach ($solicitudes as $s):
      $rest = (int)$s['restantes'];
      $ttl = max(60, (int)$s['ttl']);
      $nivel = $rest <= 120 ? 'is-urgent' : ($rest <= 300 ? 'is-warn' : '');
      $qty = (int)$s['cantidad_solicitada'];
  ?>
    <article class="cx-req <?= $nivel ?>" data-id="<?= (int)$s['id'] ?>" data-restantes="<?= $rest ?>" data-ttl="<?= $ttl ?>">
      <header class="cx-req-head">
        <div class="cx-req-where">
          <span class="cx-req-mesa"><?= $e($s['mesa'] ?: 'Sin mesa') ?></span>
          <a class="cx-req-orden" href="index.php?page=orden_detalle&id=<?= (int)$s['orden_id'] ?>" title="Ver orden">#<?= $e($s['orden_codigo']) ?></a>
        </div>
        <span class="cx-timer" title="Tiempo para autorizar"><i class="bi bi-hourglass-split"></i><b class="cx-countdown"><?= sprintf('%02d:%02d', intdiv($rest, 60), $rest % 60) ?></b></span>
      </header>

      <div class="cx-req-body">
        <div class="cx-req-product">
          <span class="cx-qty"><?= $qty ?>×</span>
          <strong><?= $e($s['producto']) ?></strong>
          <span class="cx-amount">−$<?= number_format($qty * (float)$s['precio'], 2) ?></span>
        </div>
        <div class="cx-req-meta">
          <span><i class="bi bi-person"></i><?= $e($s['solicitante']) ?></span>
          <span><i class="bi bi-clock"></i><?= $hace((int)$s['transcurridos']) ?></span>
          <span><i class="bi bi-stack"></i><?= $qty ?> de <?= (int)$s['cantidad_total'] ?> en la orden</span>
        </div>
        <?php if (!empty($s['razon'])): ?>
          <p class="cx-req-reason"><i class="bi bi-chat-left-quote"></i><?= $e($s['razon']) ?></p>
        <?php endif; ?>
      </div>

      <div class="cx-progress" aria-hidden="true"><span style="width: <?= round($rest / $ttl * 100, 1) ?>%"></span></div>

      <footer class="cx-req-foot">
        <?php if (!empty($verPin)): ?>
          <button type="button" class="cx-pin" data-pin="<?= $e($s['codigo']) ?>" title="Copiar PIN" aria-label="Copiar PIN <?= $e($s['codigo']) ?>">
            <span class="cx-pin-label"><i class="bi bi-key"></i>PIN</span>
            <b><?= $e(substr($s['codigo'], 0, 3) . ' ' . substr($s['codigo'], 3)) ?></b>
            <i class="bi bi-copy cx-pin-copy"></i>
          </button>
          <div class="cx-req-actions">
            <button type="button" class="ui-btn cx-btn-no" data-reject="<?= (int)$s['id'] ?>"><i class="bi bi-x-lg"></i>Rechazar</button>
            <button type="button" class="ui-btn cx-btn-ok" data-approve="<?= $e($s['codigo']) ?>"><i class="bi bi-check-lg"></i>Autorizar</button>
          </div>
        <?php elseif ($esAutorizador): ?>
          <span class="cx-locked"><i class="bi bi-lock"></i>El PIN lo tiene el administrador. Escríbelo arriba para autorizar.</span>
          <div class="cx-req-actions cx-req-actions--single">
            <button type="button" class="ui-btn cx-btn-no" data-reject="<?= (int)$s['id'] ?>"><i class="bi bi-x-lg"></i>Rechazar solicitud</button>
          </div>
        <?php else: ?>
          <span class="cx-locked"><i class="bi bi-lock"></i>Pide el PIN a un administrador y escríbelo arriba</span>
        <?php endif; ?>
      </footer>
    </article>
  <?php endforeach; endif; ?>
</section>

<?php if (!empty($verHistorial) && $historial): ?>
<section class="ui-card cx-log">
  <div class="ui-card-header">
    <h2><i class="bi bi-journal-text"></i> Movimientos recientes</h2>
    <a class="cx-log-more" href="index.php?page=autorizaciones&amp;vista=historial">Ver historial completo <i class="bi bi-arrow-right"></i></a>
  </div>
  <ul>
    <?php foreach ($historial as $h): [$label, $icon, $tone] = $acciones[$h['accion']] ?? [$h['accion'], 'bi-dot', 'neutral']; ?>
      <li>
        <span class="cx-log-icon is-<?= $tone ?>"><i class="bi <?= $icon ?>"></i></span>
        <div class="cx-log-text">
          <div><b><?= $e($label) ?></b> · <?= $e($h['mesa'] ?: 'Sin mesa') ?>
            <a href="index.php?page=orden_detalle&id=<?= (int)$h['orden_id'] ?>">#<?= $e($h['orden_codigo']) ?></a></div>
          <small><?= $e($h['detalle']) ?></small>
        </div>
        <div class="cx-log-when">
          <span><?= $e($h['usuario'] ?: 'Sistema') ?></span>
          <time datetime="<?= $e($h['fecha_accion']) ?>"><?= $e(date('d/m H:i', strtotime($h['fecha_accion']))) ?></time>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
