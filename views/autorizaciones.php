<?php
require_once 'auth-check.php';
require_once __DIR__ . '/../includes/ConfiguracionSistema.php';

use POS\Orders\Cancellations;

if (!hasPermission('configuracion', 'ver')) {
    header('Location: index.php?page=error-403');
    exit;
}

$pdo = conexion();
$esAutorizador = Cancellations::canAuthorize();
$verPin = Cancellations::canSeePin();
$verHistorial = (getUserInfo()['rol'] ?? '') === 'administrador';
$vista = ($verHistorial && ($_GET['vista'] ?? '') === 'historial') ? 'historial' : 'solicitudes';
$cx = new Cancellations($pdo);
$tablaError = false;
try {
    $cx->expire();
    $solicitudes = $cx->pending();
    $historial = ($verHistorial && $vista === 'solicitudes') ? $cx->recent() : [];
} catch (PDOException $e) {
    error_log('autorizaciones: ' . $e->getMessage());
    $tablaError = true;
    $solicitudes = $historial = [];
}
$nPend = count($solicitudes);
$minPin = (int)round((new ConfiguracionSistema($pdo))->tiempoExpiracionPIN() / 60);

?>
<div class="ui-page cx-page">
  <?php renderToolbar([
    'meta' => $vista === 'historial'
        ? '<span class="app-actionbar-label cx-status"><i class="bi bi-journal-text"></i>&nbsp;Historial de cancelaciones</span>'
        : '<span class="app-actionbar-label cx-status"><span class="cx-live" id="cx-live"></span>'
            . '<b id="cx-count">' . $nPend . '</b> <span id="cx-count-label">' . ($nPend === 1 ? 'solicitud pendiente' : 'solicitudes pendientes') . '</span>'
            . '<span class="cx-status-sub">· se actualiza sola</span></span>',
    'actions' => $verPin
        ? '<span class="ui-badge ui-badge--info"><i class="bi bi-shield-lock"></i> Ves los PIN</span>'
        : '<span class="ui-badge ui-badge--neutral"><i class="bi bi-person"></i> Necesitas PIN</span>',
]);
 ?>

  <?php if ($verHistorial): ?>
    <nav class="cx-tabs" aria-label="Secciones de autorizaciones">
      <a href="index.php?page=autorizaciones" class="cx-tab<?= $vista === 'solicitudes' ? ' is-active' : '' ?>"<?= $vista === 'solicitudes' ? ' aria-current="page"' : '' ?>>
        <i class="bi bi-hourglass-split"></i>Solicitudes<span class="cx-tab-count" id="cx-tab-count"<?= $nPend ? '' : ' hidden' ?>><?= $nPend ?></span>
      </a>
      <a href="index.php?page=autorizaciones&amp;vista=historial" class="cx-tab<?= $vista === 'historial' ? ' is-active' : '' ?>"<?= $vista === 'historial' ? ' aria-current="page"' : '' ?>>
        <i class="bi bi-journal-text"></i>Historial
      </a>
    </nav>
  <?php endif; ?>

  <?php if ($tablaError): ?>
    <div class="ui-alert"><i class="bi bi-database-exclamation"></i> No se pudieron leer las solicitudes. Revisa que exista la tabla <code>codigos_cancelacion</code>.</div>
  <?php endif; ?>

<?php if ($vista === 'historial'): ?>
  <?php require __DIR__ . '/partials/autorizaciones_historial.php'; ?>
</div>
<?php return; endif; ?>

  <form id="cx-pin-form" class="ui-card cx-pinbox" autocomplete="off">
    <div class="cx-pinbox-text">
      <span class="cx-pinbox-icon"><i class="bi bi-key-fill"></i></span>
      <div>
        <h2>Autorizar con PIN</h2>
        <p><?= $verPin
            ? 'Usa «Autorizar» en la solicitud, o escribe aquí el PIN que llegó por correo.'
            : 'Escribe el PIN de 6 dígitos que te dio el administrador.' ?>
          Cada PIN vence a los <?= $minPin ?> min.</p>
      </div>
    </div>
    <div class="cx-pinbox-field">
      <input id="cx-pin" class="cx-pin-input" inputmode="numeric" pattern="\d{6}" maxlength="6"
             placeholder="000000" aria-label="PIN de 6 dígitos" required>
      <button type="submit" class="ui-btn ui-btn--primary"><i class="bi bi-unlock"></i>Autorizar</button>
    </div>
  </form>

<div id="cx-content">
    <?php require __DIR__ . '/partials/autorizaciones_lista.php'; ?>
  </div>
</div>

<script>
(() => {
  const puedeAutorizar = <?= json_encode($esAutorizador) ?>;
  const intervalo = puedeAutorizar ? 10000 : 20000;
  const content = document.getElementById('cx-content');
  const live = document.getElementById('cx-live');
  const count = document.getElementById('cx-count');
  const countLabel = document.getElementById('cx-count-label');
  const pinInput = document.getElementById('cx-pin');
  let deadlines = new Map();

  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const toast = (icon, title, text) => Swal.fire({ toast: true, position: 'top-end', icon, title, text, timer: 3500, showConfirmButton: false, timerProgressBar: true });

  function armCountdowns() {
    deadlines = new Map();
    const now = Date.now();
    content.querySelectorAll('.cx-req').forEach((card) => {
      deadlines.set(card, { end: now + (+card.dataset.restantes) * 1000, ttl: +card.dataset.ttl });
    });
    tick();
  }

  function tick() {
    const now = Date.now();
    deadlines.forEach(({ end, ttl }, card) => {
      const s = Math.max(0, Math.round((end - now) / 1000));
      card.querySelector('.cx-countdown').textContent = `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
      card.querySelector('.cx-progress span').style.width = `${(s / ttl) * 100}%`;
      card.classList.toggle('is-urgent', s <= 120);
      card.classList.toggle('is-warn', s > 120 && s <= 300);
      if (s === 0 && !card.classList.contains('is-expired')) {
        card.classList.add('is-expired');
        card.querySelectorAll('button').forEach((b) => (b.disabled = true));
        setTimeout(refresh, 1200);
      }
    });
  }

  async function refresh() {
    live.classList.add('is-loading');
    try {
      const r = await fetch('controllers/newPos/actualizar_autorizaciones.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: new URLSearchParams({ ajax_update: '1' }),
      });
      const data = await r.json();
      if (!data.success) throw new Error(data.message);
      content.innerHTML = data.html;
      count.textContent = data.total_solicitudes;
      const tabCount = document.getElementById('cx-tab-count');
      if (tabCount) { tabCount.textContent = data.total_solicitudes; tabCount.hidden = !+data.total_solicitudes; }
      countLabel.textContent = +data.total_solicitudes === 1 ? 'solicitud pendiente' : 'solicitudes pendientes';
      live.classList.remove('is-error');
      armCountdowns();
    } catch (err) {
      live.classList.add('is-error');
    } finally {
      live.classList.remove('is-loading');
    }
  }

  async function post(url, body) {
    const r = await fetch(url, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: new URLSearchParams(body) });
    return r.json();
  }

  async function autorizar(pin) {
    Swal.fire({ title: 'Autorizando…', allowOutsideClick: false });
    Swal.showLoading();
    try {
      const data = await post('controllers/newPos/autorizar_cancelacion.php', { pin });
      if (!data.success) {
        Swal.fire({ icon: 'error', title: 'No se autorizó', text: data.message });
        return;
      }
      const d = data.data.detalles;
      pinInput.value = '';
      Swal.fire({
        icon: 'success',
        title: 'Cancelación autorizada',
        html: `<div class="cx-result">
            <div><span>Producto</span><b>${esc(d.cantidad)} × ${esc(d.producto)}</b></div>
            <div><span>Mesa</span><b>${esc(d.mesa)} · #${esc(d.orden)}</b></div>
            <div><span>Solicitó</span><b>${esc(d.solicitante)}</b></div>
            <div><span>Nuevo total</span><b class="cx-result-total">$${esc(data.nuevo_total)}</b></div>
          </div>`,
        timer: 4000,
        timerProgressBar: true,
      });
      refresh();
    } catch {
      Swal.fire({ icon: 'error', title: 'Sin conexión', text: 'No se pudo contactar al servidor.' });
    }
  }

  async function rechazar(id, card) {
    const nombre = card?.querySelector('.cx-req-product strong')?.textContent || 'el producto';
    const res = await Swal.fire({
      icon: 'question',
      title: 'Rechazar solicitud',
      html: `<p class="cx-swal-note">${esc(nombre)} seguirá en la orden y la cocina lo volverá a ver.</p>`,
      input: 'text',
      inputPlaceholder: 'Motivo (opcional)',
      showCancelButton: true,
      confirmButtonText: 'Rechazar',
      cancelButtonText: 'Volver',
      confirmButtonColor: 'rgb(var(--c-rose))',
    });
    if (!res.isConfirmed) return;
    const data = await post('controllers/newPos/rechazar_cancelacion.php', { id, motivo: res.value || '' });
    toast(data.success ? 'success' : 'error', data.success ? 'Solicitud rechazada' : 'No se pudo rechazar', data.message);
    refresh();
  }

  content.addEventListener('click', (ev) => {
    const ok = ev.target.closest('[data-approve]');
    const no = ev.target.closest('[data-reject]');
    const pin = ev.target.closest('[data-pin]');
    if (ok) autorizar(ok.dataset.approve);
    else if (no) rechazar(no.dataset.reject, no.closest('.cx-req'));
    else if (pin) {
      navigator.clipboard?.writeText(pin.dataset.pin).then(() => toast('success', 'PIN copiado')).catch(() => {});
    }
  });

  document.getElementById('cx-pin-form').addEventListener('submit', (ev) => {
    ev.preventDefault();
    const pin = pinInput.value.replace(/\D/g, '');
    if (pin.length !== 6) {
      pinInput.focus();
      pinInput.classList.add('is-invalid');
      setTimeout(() => pinInput.classList.remove('is-invalid'), 600);
      return;
    }
    autorizar(pin);
  });
  pinInput.addEventListener('input', () => { pinInput.value = pinInput.value.replace(/\D/g, '').slice(0, 6); });

  armCountdowns();
  setInterval(tick, 1000);
  setInterval(() => { if (!document.hidden) refresh(); }, intervalo);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
})();
</script>
