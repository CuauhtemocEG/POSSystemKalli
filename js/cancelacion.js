/**
 * cancelacion.js — Diálogos de cancelación (producto y orden completa).
 *
 *   Cancelacion.producto({ ordenId, opId, nombre, precio, cantidad, preparado, cancelado,
 *                          pendiente, onDone })
 *   Cancelacion.pin({ ordenId, nombre, pendiente, onDone })   // escribir el PIN en la mesa
 *   Cancelacion.orden({ ordenId, onDone })
 *   Cancelacion.eliminar({ ordenId, opId, nombre, precio, cantidad, preparado, cancelado,
 *                          pendiente, onDone })   // solo administrador, sin PIN
 *
 * Toda solicitud de cancelación genera un PIN; solo el administrador puede quitar un
 * producto completo sin PIN (Cancelacion.eliminar). El PIN
 * llega por correo / Autorizaciones y se escribe en la mesa o en Autorizaciones.
 * Requiere SweetAlert2.
 */
(function () {
  'use strict';

  const MOTIVOS_PRODUCTO = ['Cliente cambió de opinión', 'Error al capturar', 'Tardó demasiado', 'Producto agotado'];
  const MOTIVOS_ORDEN = ['El cliente se retiró', 'Orden duplicada o de prueba', 'Mesa equivocada'];

  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const money = (n) => '$' + Number(n || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`;

  function toast(icon, title, text) {
    Swal.fire({ toast: true, position: 'top-end', icon, title, text, timer: 4500, timerProgressBar: true, showConfirmButton: false });
  }

  async function post(url, body) {
    const r = await fetch(url, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: new URLSearchParams(body) });
    let data;
    try { data = await r.json(); } catch { throw new Error('Respuesta inválida del servidor'); }
    return data;
  }

  function motivosHtml(lista) {
    return `<div class="cx-field">
        <span class="cx-label">Motivo</span>
        <div class="cx-chips" role="radiogroup" aria-label="Motivo">
          ${lista.map((m) => `<button type="button" class="cx-chip" role="radio" aria-checked="false" data-motivo="${esc(m)}">${esc(m)}</button>`).join('')}
          <button type="button" class="cx-chip" role="radio" aria-checked="false" data-motivo="">Otro…</button>
        </div>
        <textarea id="cx-detalle" class="cx-textarea" rows="2" maxlength="200" placeholder="Detalle (opcional)"></textarea>
      </div>`;
  }

  function bindMotivos(root) {
    const chips = root.querySelectorAll('.cx-chip');
    const detalle = root.querySelector('#cx-detalle');
    chips.forEach((chip) => chip.addEventListener('click', () => {
      chips.forEach((c) => c.setAttribute('aria-checked', String(c === chip)));
      detalle.placeholder = chip.dataset.motivo ? 'Detalle (opcional)' : 'Escribe el motivo';
      if (!chip.dataset.motivo) detalle.focus();
    }));
  }

  function leerMotivo(root) {
    const chip = root.querySelector('.cx-chip[aria-checked="true"]');
    const detalle = root.querySelector('#cx-detalle').value.trim();
    if (!chip && !detalle) return { error: 'Elige o escribe el motivo de la cancelación.' };
    if (chip && !chip.dataset.motivo && !detalle) return { error: 'Escribe el motivo.' };
    const base = chip?.dataset.motivo || '';
    return { razon: base && detalle ? `${base}: ${detalle}` : (base || detalle) };
  }

  // ─────────────────────────── Producto ───────────────────────────

  function producto(o) {
    const cantidad = +o.cantidad || 0;
    const preparado = +o.preparado || 0;
    const cancelado = +o.cancelado || 0;
    const pendiente = +o.pendiente || 0;
    const libres = Math.max(0, cantidad - preparado - cancelado - pendiente);
    const max = libres;
    const precio = +o.precio || 0;

    if (max === 0 && pendiente > 0) {
      pin({ ordenId: o.ordenId, nombre: o.nombre, pendiente, onDone: o.onDone });
      return;
    }
    if (max === 0) {
      const motivo = pendiente > 0
        ? null
        : preparado > 0
          ? { icon: 'check2-circle', tone: 'success', title: 'Ya está preparado', text: 'Las unidades ya preparadas no se pueden cancelar.' }
          : { icon: 'slash-circle', tone: 'danger', title: 'Sin unidades por cancelar', text: 'Todas las unidades de este producto ya están canceladas.' };
      Swal.fire({
        customClass: { popup: 'cx-swal' },
        html: `<div class="cx-head"><span class="cx-head-icon is-${motivo.tone}"><i class="bi bi-${motivo.icon}"></i></span>
               <div><h2>${motivo.title}</h2><p>${esc(o.nombre)}</p></div></div><p class="cx-note">${motivo.text}</p>`,
        confirmButtonText: 'Entendido',
      });
      return;
    }

    const seg = (n, cls, label) => (n > 0 ? `<span class="cx-seg ${cls}" style="flex:${n}" title="${label}: ${n}"></span>` : '');
    const leyenda = (n, cls, label) => (n > 0 ? `<span class="cx-legend ${cls}"><i></i>${label} <b>${n}</b></span>` : '');

    const html = `
      <div class="cx-head">
        <span class="cx-head-icon is-danger"><i class="bi bi-slash-circle"></i></span>
        <div><h2>Cancelar producto</h2><p>${esc(o.nombre)} · ${money(precio)} c/u</p></div>
      </div>

      <div class="cx-units" aria-label="Estado de las unidades">
        <div class="cx-bar">${seg(libres, 'is-free', 'Sin preparar')}${seg(preparado, 'is-ready', 'Preparadas')}${seg(pendiente, 'is-pending', 'En autorización')}${seg(cancelado, 'is-cancel', 'Canceladas')}</div>
        <div class="cx-legends">${leyenda(libres, 'is-free', 'Sin preparar')}${leyenda(preparado, 'is-ready', 'Preparadas')}${leyenda(pendiente, 'is-pending', 'En autorización')}${leyenda(cancelado, 'is-cancel', 'Canceladas')}</div>
      </div>

      <div class="cx-field">
        <span class="cx-label">Unidades a cancelar</span>
        <div class="cx-qty-row">
          <div class="cx-stepper">
            <button type="button" data-step="-1" aria-label="Menos"><i class="bi bi-dash-lg"></i></button>
            <output id="cx-qty">1</output>
            <button type="button" data-step="1" aria-label="Más"><i class="bi bi-plus-lg"></i></button>
          </div>
          <span class="cx-of">de ${max}</span>
          ${max > 1 ? '<button type="button" class="cx-all" id="cx-all">Todas</button>' : ''}
          <span class="cx-amount" id="cx-amount">−${money(precio)}</span>
        </div>
      </div>

      ${motivosHtml(MOTIVOS_PRODUCTO)}

      ${preparado > 0 ? `<p class="cx-warn cx-warn--block"><i class="bi bi-info-circle"></i><span>${plural(preparado, 'unidad ya preparada no se puede', 'unidades ya preparadas no se pueden')} cancelar.</span></p>` : ''}
      <p class="cx-info">
        <i class="bi bi-key"></i>
        <span>Se genera un PIN para el administrador. Mientras se autoriza, la cocina no preparará estas unidades.</span>
      </p>`;

    let qty = 1;

    Swal.fire({
      customClass: { popup: 'cx-swal', confirmButton: 'cx-confirm' },
      html,
      showCancelButton: true,
      focusConfirm: false,
      reverseButtons: true,
      confirmButtonText: 'Solicitar cancelación',
      cancelButtonText: 'Volver',
      showLoaderOnConfirm: true,
      allowOutsideClick: () => !Swal.isLoading(),
      didOpen: (popup) => {
        const out = popup.querySelector('#cx-qty');
        const amount = popup.querySelector('#cx-amount');
        const render = () => {
          out.textContent = qty;
          amount.textContent = '−' + money(qty * precio);
          popup.querySelector('[data-step="-1"]').disabled = qty <= 1;
          popup.querySelector('[data-step="1"]').disabled = qty >= max;
        };
        popup.querySelectorAll('[data-step]').forEach((b) => b.addEventListener('click', () => {
          qty = Math.min(max, Math.max(1, qty + Number(b.dataset.step)));
          render();
        }));
        popup.querySelector('#cx-all')?.addEventListener('click', () => { qty = max; render(); });
        bindMotivos(popup);
        render();
      },
      preConfirm: async () => {
        const m = leerMotivo(Swal.getPopup());
        if (m.error) { Swal.showValidationMessage(m.error); return false; }
        try {
          const data = await post('controllers/newPos/solicitar_cancelacion.php', {
            orden_id: o.ordenId, orden_producto_id: o.opId, cantidad_cancelar: qty, razon: m.razon,
          });
          if (!data.success) { Swal.showValidationMessage(data.message || 'No se pudo cancelar'); return false; }
          return data;
        } catch (e) {
          Swal.showValidationMessage('Sin conexión con el servidor. Intenta de nuevo.');
          return false;
        }
      },
    }).then((res) => {
      if (!res.isConfirmed) return;
      const d = res.value;
      o.onDone?.(d);
      pin({ ordenId: o.ordenId, nombre: o.nombre, pendiente: d.cantidad_cancelar, enviada: d, onDone: o.onDone });
    });
  }

  // ─────────────────────────── PIN en la mesa ───────────────────────────

  function pin(o) {
    const head = o.enviada
      ? `<div class="cx-head"><span class="cx-head-icon is-warning"><i class="bi bi-send-check"></i></span>
           <div><h2>Solicitud enviada</h2><p>${esc(o.enviada.message)}</p></div></div>`
      : `<div class="cx-head"><span class="cx-head-icon is-warning"><i class="bi bi-hourglass-split"></i></span>
           <div><h2>Esperando autorización</h2><p>${esc(o.nombre)} · ${plural(+o.pendiente || 0, 'unidad', 'unidades')} por cancelar</p></div></div>`;

    Swal.fire({
      customClass: { popup: 'cx-swal' },
      html: `${head}
        <div class="cx-field cx-pin-field">
          <label class="cx-label" for="cx-pin-mesa">PIN del administrador</label>
          <input id="cx-pin-mesa" class="cx-pin-input" inputmode="numeric" maxlength="6" placeholder="000000" autocomplete="one-time-code">
          <p class="cx-hint">El administrador recibe el PIN por correo y en Autorizaciones. ${o.enviada ? esc(o.enviada.detalle) : 'Si expira, las unidades vuelven a la orden.'}</p>
        </div>`,
      showCancelButton: true,
      reverseButtons: true,
      focusConfirm: false,
      confirmButtonText: '<i class="bi bi-unlock"></i> Autorizar',
      cancelButtonText: 'Más tarde',
      showLoaderOnConfirm: true,
      allowOutsideClick: () => !Swal.isLoading(),
      didOpen: (popup) => {
        const input = popup.querySelector('#cx-pin-mesa');
        input.addEventListener('input', () => { input.value = input.value.replace(/\D/g, '').slice(0, 6); });
        input.addEventListener('keydown', (e) => { if (e.key === 'Enter') Swal.clickConfirm(); });
        setTimeout(() => input.focus(), 50);
      },
      preConfirm: async () => {
        const value = Swal.getPopup().querySelector('#cx-pin-mesa').value;
        if (value.length !== 6) { Swal.showValidationMessage('El PIN tiene 6 dígitos.'); return false; }
        try {
          const data = await post('controllers/newPos/autorizar_cancelacion.php', { pin: value, orden_id: o.ordenId });
          if (!data.success) { Swal.showValidationMessage(data.message || 'PIN incorrecto'); return false; }
          return data;
        } catch (e) {
          Swal.showValidationMessage('Sin conexión con el servidor. Intenta de nuevo.');
          return false;
        }
      },
    }).then((res) => {
      if (!res.isConfirmed) return;
      const d = res.value.data.detalles;
      toast('success', 'Cancelación autorizada', `${d.cantidad} × ${d.producto} · nuevo total $${res.value.nuevo_total}`);
      o.onDone?.(res.value);
    });
  }

  // ─────────────────────────── Orden ───────────────────────────

  async function orden(o) {
    Swal.fire({ title: 'Revisando la orden…', allowOutsideClick: false });
    Swal.showLoading();
    let r;
    try {
      const resp = await fetch(`controllers/newPos/cancelar_orden.php?orden_id=${encodeURIComponent(o.ordenId)}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' });
      const data = await resp.json();
      if (!data.success) throw new Error(data.msg || 'No se pudo revisar la orden');
      r = data.resumen;
    } catch (e) {
      Swal.fire({ icon: 'error', title: 'No se puede cancelar', text: e.message });
      return;
    }

    if (r.pagos > 0) {
      Swal.fire({
        customClass: { popup: 'cx-swal' },
        html: `<div class="cx-head"><span class="cx-head-icon is-warning"><i class="bi bi-cash-coin"></i></span>
               <div><h2>La orden tiene pagos</h2><p>${esc(r.mesa)} · #${esc(r.codigo)}</p></div></div>
               <p class="cx-note">Hay ${plural(r.pagos, 'pago parcial registrado', 'pagos parciales registrados')}. Anúlalos en «Dividir cuenta» antes de cancelar la orden.</p>`,
        confirmButtonText: 'Entendido',
      });
      return;
    }

    const avisos = [];
    if (r.preparadas > 0) avisos.push(`<li><i class="bi bi-fire"></i>${plural(r.preparadas, 'unidad ya se preparó', 'unidades ya se prepararon')}: quedarán como merma.</li>`);
    if (r.solicitudes > 0) avisos.push(`<li><i class="bi bi-hourglass-split"></i>${r.solicitudes === 1 ? 'Se cerrará 1 solicitud de cancelación pendiente.' : `Se cerrarán ${r.solicitudes} solicitudes de cancelación pendientes.`}</li>`);
    avisos.push('<li><i class="bi bi-door-open"></i>La mesa quedará libre.</li>');

    const html = `
      <div class="cx-head">
        <span class="cx-head-icon is-danger"><i class="bi bi-x-octagon"></i></span>
        <div><h2>Cancelar orden</h2><p>${esc(r.mesa)} · #${esc(r.codigo)}</p></div>
      </div>
      <div class="cx-summary">
        <div><span>Unidades</span><b>${r.unidades}</b></div>
        <div><span>Importe</span><b>${money(r.importe)}</b></div>
        <div><span>Preparadas</span><b>${r.preparadas}</b></div>
      </div>
      <ul class="cx-bullets">${avisos.join('')}</ul>
      ${motivosHtml(MOTIVOS_ORDEN)}
      <label class="cx-check"><input type="checkbox" id="cx-ok"> Entiendo que la orden no se podrá reabrir.</label>`;

    Swal.fire({
      customClass: { popup: 'cx-swal', confirmButton: 'cx-confirm' },
      html,
      showCancelButton: true,
      reverseButtons: true,
      focusConfirm: false,
      confirmButtonText: 'Cancelar orden',
      cancelButtonText: 'Mantener orden',
      showLoaderOnConfirm: true,
      allowOutsideClick: () => !Swal.isLoading(),
      didOpen: (popup) => bindMotivos(popup),
      preConfirm: async () => {
        const popup = Swal.getPopup();
        const m = leerMotivo(popup);
        if (m.error) { Swal.showValidationMessage(m.error); return false; }
        if (!popup.querySelector('#cx-ok').checked) { Swal.showValidationMessage('Confirma que entiendes que no se puede deshacer.'); return false; }
        try {
          const data = await post('controllers/newPos/cancelar_orden.php', { orden_id: o.ordenId, razon: m.razon });
          if (!data.success) { Swal.showValidationMessage(data.msg || 'No se pudo cancelar la orden'); return false; }
          return data;
        } catch (e) {
          Swal.showValidationMessage('Sin conexión con el servidor. Intenta de nuevo.');
          return false;
        }
      },
    }).then((res) => {
      if (!res.isConfirmed) return;
      Swal.fire({ icon: 'success', title: 'Orden cancelada', text: `${r.mesa} quedó libre.`, timer: 1800, showConfirmButton: false })
        .then(() => o.onDone?.(res.value));
    });
  }

  // ─────────────────── Quitar producto (administrador) ───────────────────

  /**
   * Quita un producto enviado en cualquier etapa, sin PIN. Solo administrador
   * (el servidor lo valida). Las unidades quedan canceladas y en la bitácora.
   */
  function eliminar(o) {
    const cantidad = Number(o.cantidad) || 0;
    const preparado = Number(o.preparado) || 0;
    const cancelado = Number(o.cancelado) || 0;
    const pendiente = Number(o.pendiente) || 0;
    const activas = Math.max(0, cantidad - cancelado);
    const listas = Math.min(preparado, activas);
    const enCocina = Math.max(0, activas - listas - pendiente);

    const avisos = [];
    if (listas > 0) avisos.push(`<li><i class="bi bi-fire"></i>${plural(listas, 'unidad ya se preparó', 'unidades ya se prepararon')}: quedarán como merma.</li>`);
    if (enCocina > 0) avisos.push(`<li><i class="bi bi-egg-fried"></i>${plural(enCocina, 'unidad sale', 'unidades salen')} de la comanda de cocina/bar.</li>`);
    if (pendiente > 0) avisos.push(`<li><i class="bi bi-key"></i>Se cierra la solicitud de PIN de ${plural(pendiente, 'unidad', 'unidades')}.</li>`);
    avisos.push('<li><i class="bi bi-journal-text"></i>Queda registrado en la bitácora con tu usuario y el motivo.</li>');

    const html = `
      <div class="cx-head">
        <span class="cx-head-icon is-danger"><i class="bi bi-trash3"></i></span>
        <div><h2>Quitar de la orden</h2><p>${esc(o.nombre)}</p></div>
      </div>
      <div class="cx-summary">
        <div><span>Unidades</span><b>${activas}</b></div>
        <div><span>Importe</span><b>${money(activas * (Number(o.precio) || 0))}</b></div>
        <div><span>Preparadas</span><b>${listas}</b></div>
      </div>
      <ul class="cx-bullets">${avisos.join('')}</ul>
      ${motivosHtml(MOTIVOS_PRODUCTO)}
      <p class="cx-info is-admin"><i class="bi bi-shield-check"></i><span>Como administrador lo quitas sin PIN, en cualquier etapa.</span></p>`;

    Swal.fire({
      customClass: { popup: 'cx-swal', confirmButton: 'cx-confirm' },
      html,
      showCancelButton: true,
      reverseButtons: true,
      focusConfirm: false,
      confirmButtonText: activas === 1 ? 'Quitar producto' : `Quitar ${activas} unidades`,
      cancelButtonText: 'Volver',
      showLoaderOnConfirm: true,
      allowOutsideClick: () => !Swal.isLoading(),
      didOpen: (popup) => bindMotivos(popup),
      preConfirm: async () => {
        const m = leerMotivo(Swal.getPopup());
        if (m.error) { Swal.showValidationMessage(m.error); return false; }
        try {
          const data = await post('controllers/newPos/eliminar_producto_orden.php', {
            orden_id: o.ordenId, orden_producto_id: o.opId, razon: m.razon,
          });
          if (!data.success) { Swal.showValidationMessage(data.message || 'No se pudo quitar el producto'); return false; }
          return data;
        } catch (e) {
          Swal.showValidationMessage('Sin conexión con el servidor. Intenta de nuevo.');
          return false;
        }
      },
    }).then((res) => {
      if (!res.isConfirmed) return;
      toast('success', 'Producto quitado', res.value.message);
      o.onDone?.(res.value);
    });
  }

  window.Cancelacion = { producto, pin, orden, eliminar };
})();
