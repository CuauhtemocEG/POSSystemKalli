/**
 * mesas.js — Vista del salón.
 *
 * Datos: api/mesas_resumen.php (cada 15 s) y, por mesa ocupada,
 * controllers/newPos/orden_actual.php para las promociones aplicadas y el descuento.
 * Acciones: crear/eliminar (controllers/crear_mesa.php), mover orden
 * (controllers/cambiar_mesa.php) e imprimir ticket (js/impresion-termica.js).
 */
(function () {
    const root = document.getElementById('floor');
    if (!root) return;

    const canMove = root.dataset.canMove === '1';
    // Valores del .env (MESAS_*), expuestos en window.APP_CONFIG por views/header.php
    const cfg = window.APP_CONFIG || {};
    const REFRESH_MS = (cfg.mesas?.refresh || 15) * 1000;
    const WARN_MIN = cfg.mesas?.warn || 60, LATE_MIN = cfg.mesas?.late || 120;

    let state = JSON.parse(document.getElementById('floor-data').textContent);
    let filter = 'all';
    let query = '';
    const promoCache = new Map(); // orden_id → { total, data }
    let moveFrom = null;

    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const money = v => '$' + (Number(v) || 0).toLocaleString(cfg.locale || 'es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const initials = name => String(name || '?').split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase();
    const duration = min => min >= 60 ? `${Math.floor(min / 60)} h ${min % 60} min` : `${min} min`;

    /** Total a cobrar de una mesa ocupada: con promociones y descuentos si ya se calcularon */
    function finalTotal(m) {
        const c = promoCache.get(m.orden.id);
        const t = c ? Number(c.data.total) : NaN;
        return Number.isFinite(t) && t >= 0 ? t : m.orden.total;
    }

    // ── Indicadores ──
    function renderKpis() {
        const mesas = state.mesas;
        const busy = mesas.filter(m => m.ocupada);
        const total = busy.reduce((s, m) => s + finalTotal(m), 0);
        const people = busy.reduce((s, m) => s + (m.orden.personas || 0), 0);
        const areas = { cocina: 0, bar: 0, desayunos: 0 };
        let pend = 0, alerts = 0;
        busy.forEach(m => {
            const a = m.orden.avance;
            pend += a.pendientes;
            alerts += a.cancelacion + (a.sin_enviar > 0 ? 1 : 0);
            Object.keys(areas).forEach(k => { areas[k] += a.areas[k]; });
        });
        const pct = mesas.length ? Math.round(busy.length / mesas.length * 100) : 0;

        $('kpi-ocupacion').textContent = `${busy.length}/${mesas.length}`;
        $('kpi-ocupacion-bar').style.width = pct + '%';
        $('kpi-venta').textContent = money(total);
        $('kpi-personas').textContent = people;
        $('kpi-pendientes').textContent = pend;
        $('kpi-areas').innerHTML = [
            ['cocina', 'bi-fire'], ['bar', 'bi-cup-straw'], ['desayunos', 'bi-sunrise'],
        ].filter(([k]) => areas[k] > 0).map(([k, i]) => `<span class="chip chip--${k}"><i class="bi ${i}"></i>${areas[k]}</span>`).join('') || '<span class="floor-kpi-label">Todo entregado</span>';
        $('kpi-alertas').textContent = alerts;

        $('count-all').textContent = mesas.length;
        $('count-busy').textContent = busy.length;
        $('count-free').textContent = mesas.length - busy.length;
        $('count-pending').textContent = busy.filter(m => m.orden.avance.pendientes > 0).length;
    }

    function renderPromos() {
        const box = $('floor-promos');
        const promos = state.promociones || [];
        box.classList.toggle('is-empty', promos.length === 0);
        box.innerHTML = promos.length
            ? `<span class="floor-promos-title"><i class="bi bi-stars"></i> Vigentes</span>` + promos.map(p => `
                <span class="floor-promo" title="${esc(p.nombre)}">
                    <b>${esc(p.beneficio)}</b>${esc(p.nombre)}
                    ${p.horario ? `<small><i class="bi bi-clock"></i> ${esc(p.horario)}</small>` : ''}
                    ${p.hasta ? `<small>hasta ${new Date(p.hasta.replace(' ', 'T')).toLocaleDateString(cfg.locale || 'es-MX', { day: '2-digit', month: 'short' })}</small>` : ''}
                </span>`).join('')
            : '<i class="bi bi-tag"></i> No hay promociones vigentes en este momento';
    }

    // ── Tarjetas ──
    function promoBlock(m) {
        if (!m.promos) {
            return `<div class="table-chips"><span class="chip chip--off"><i class="bi bi-tag"></i>${m.para_llevar ? 'Para llevar · sin promociones' : 'Promociones desactivadas'}</span></div>`;
        }
        const cached = promoCache.get(m.orden.id);
        if (!cached) return `<div class="table-chips" data-promos><span class="chip"><i class="bi bi-hourglass-split"></i>Calculando promociones…</span></div>`;
        const d = cached.data;
        const chips = [];
        (d.promociones || []).forEach(p => {
            const off = Number(p.monto ?? 0);
            chips.push(`<span class="chip chip--promo"><i class="bi bi-gift"></i>${esc(p.nombre)}${off > 0 ? ` −${money(off)}` : ''}</span>`);
        });
        const dp = d.descuento_porcentaje;
        if (dp && dp.aplicado && dp.monto > 0) chips.push(`<span class="chip chip--promo"><i class="bi bi-percent"></i>Descuento ${dp.porcentaje}% −${money(dp.monto)}</span>`);
        if (!chips.length) chips.push('<span class="chip"><i class="bi bi-tag"></i>Sin promociones aplicadas</span>');
        return `<div class="table-chips">${chips.join('')}</div>`;
    }

    function discountOf(m) {
        const c = m.ocupada && promoCache.get(m.orden.id);
        if (!c) return 0;
        const d = c.data;
        const dp = d.descuento_porcentaje;
        return (Number(d.total_descuentos_promociones) || 0) + (dp && dp.aplicado ? Number(dp.monto) || 0 : 0) + (Number(d.descuento) || 0);
    }

    function busyCard(m) {
        const o = m.orden;
        const a = o.avance;
        const tone = o.minutos >= LATE_MIN ? 'is-late' : o.minutos >= WARN_MIN ? 'is-warn' : '';
        const off = discountOf(m);
        const total = finalTotal(m);
        const pctReady = a.piezas ? Math.round(a.listas / a.piezas * 100) : 0;
        const areaChips = [['cocina', 'bi-fire'], ['bar', 'bi-cup-straw'], ['desayunos', 'bi-sunrise']]
            .filter(([k]) => a.areas[k] > 0)
            .map(([k, i]) => `<span class="chip chip--${k}" title="${k}"><i class="bi ${i}"></i>${a.areas[k]}</span>`).join('');
        const alerts = [];
        if (a.cancelacion > 0) alerts.push(`<span class="chip chip--alert"><i class="bi bi-slash-circle"></i>${a.cancelacion} por autorizar</span>`);
        if (a.sin_enviar > 0) alerts.push(`<span class="chip chip--off"><i class="bi bi-send"></i>${a.sin_enviar} sin enviar</span>`);
        if (o.dividida) alerts.push(`<span class="chip chip--info"><i class="bi bi-people"></i>Dividida · pagado ${money(o.pagado)}</span>`);
        if (o.personal) alerts.push('<span class="chip chip--info"><i class="bi bi-person-badge"></i>Personal</span>');

        return `
        <article class="tcard is-busy ${tone}" data-id="${m.id}" data-name="${esc(m.nombre)}" tabindex="0" aria-label="${esc(m.nombre)}, ocupada">
            <header class="tcard-head">
                <span class="tcard-icon"><i class="bi ${m.para_llevar ? 'bi-bag' : 'bi-grid-3x3-gap-fill'}"></i></span>
                <div class="tcard-title">
                    <div class="tcard-name">${esc(m.nombre)}</div>
                    <div class="tcard-sub">
                        <span><span class="table-avatar">${esc(initials(o.mesero))}</span>${esc(o.mesero)}</span>
                        ${o.personas ? `<span><i class="bi bi-people"></i>${o.personas}</span>` : ''}
                        <span class="tcard-code">#${esc(String(o.codigo).split('-').pop())}</span>
                    </div>
                </div>
                <span class="tcard-time"><i class="bi bi-stopwatch"></i>${duration(o.minutos)}</span>
            </header>

            <div class="tcard-body">
                <div class="tcard-money">
                    <span class="tcard-label">Cuenta</span>
                    <span class="tcard-total">${money(total)}</span>
                    ${off > 0.005 ? `<span class="tcard-saving"><s>${money(total + off)}</s><b><i class="bi bi-piggy-bank"></i> −${money(off)}</b></span>` : ''}
                </div>
                <div class="tcard-prep">
                    <span class="tcard-label">Preparación <b>${a.listas}/${a.piezas}</b></span>
                    <div class="table-prep-bar"><span style="width:${pctReady}%"></span></div>
                    <div class="table-chips">${areaChips || (a.piezas ? '<span class="chip chip--ok"><i class="bi bi-check2-all"></i>Todo entregado</span>' : '<span class="chip">Sin productos</span>')}</div>
                </div>
            </div>

            <div class="tcard-extra">
                ${promoBlock(m)}
                ${alerts.length ? `<div class="table-chips">${alerts.join('')}</div>` : ''}
            </div>

            <footer class="tcard-actions">
                <a class="btn btn--pos btn--grow" href="index.php?page=mesa&id=${m.id}"><i class="bi bi-display"></i><span>Ver POS</span></a>
                ${canMove ? `<button type="button" class="btn btn--move btn--grow" data-act="move" title="Cambiar la orden a otra mesa"><i class="bi bi-arrow-left-right"></i><span>Cambiar mesa</span></button>` : ''}
                <button type="button" class="btn btn--print btn--icon" data-act="print" data-orden="${o.id}" title="Imprimir ticket" aria-label="Imprimir ticket"><i class="bi bi-printer"></i></button>
            </footer>
        </article>`;
    }

    function freeCard(m) {
        const tags = [];
        if (m.para_llevar) tags.push('<span><i class="bi bi-bag"></i>Para llevar</span>');
        tags.push(m.promos ? '<span class="is-promo"><i class="bi bi-stars"></i>Promos</span>' : '<span class="is-off"><i class="bi bi-tag"></i>Sin promos</span>');
        return `
        <article class="fcard" data-id="${m.id}" data-name="${esc(m.nombre)}" tabindex="0" aria-label="${esc(m.nombre)}, libre">
            <span class="fcard-icon"><i class="bi ${m.para_llevar ? 'bi-bag' : 'bi-grid-3x3-gap'}"></i></span>
            <div class="fcard-info">
                <div class="fcard-name">${esc(m.nombre)}</div>
                <div class="fcard-tags"><span class="is-free"><i class="bi bi-circle-fill"></i>Libre</span>${tags.join('')}</div>
            </div>
            <button type="button" class="btn btn--open fcard-open" data-act="open" aria-label="Abrir ${esc(m.nombre)}"><i class="bi bi-plus-lg"></i><span>Abrir</span></button>
            <button type="button" class="fcard-delete" data-act="delete" title="Eliminar mesa" aria-label="Eliminar ${esc(m.nombre)}"><i class="bi bi-trash"></i></button>
        </article>`;
    }

    function visible(m) {
        if (query && !(`${m.nombre} ${m.orden?.mesero || ''} ${m.orden?.codigo || ''}`.toLowerCase().includes(query))) return false;
        if (filter === 'busy') return m.ocupada;
        if (filter === 'free') return !m.ocupada;
        if (filter === 'pending') return m.ocupada && m.orden.avance.pendientes > 0;
        return true;
    }

    function renderGrid() {
        const list = state.mesas.filter(visible);
        const busy = list.filter(m => m.ocupada).sort((a, b) => b.orden.minutos - a.orden.minutos);
        const free = list.filter(m => !m.ocupada).sort((a, b) => a.nombre.localeCompare(b.nombre, 'es', { numeric: true }));
        const section = (title, icon, count, cls, html) => `
            <div class="floor-section">
                <h2 class="floor-section-title"><i class="bi ${icon}"></i>${title}<span>${count}</span></h2>
                <div class="${cls}">${html}</div>
            </div>`;
        $('floor-grid').innerHTML = list.length
            ? (busy.length ? section('Ocupadas', 'bi-person-workspace', busy.length, 'floor-grid-busy', busy.map(busyCard).join('')) : '')
              + (free.length ? section('Libres', 'bi-check2-circle', free.length, 'floor-grid-free', free.map(freeCard).join('')) : '')
            : '<div class="floor-empty"><i class="bi bi-search"></i> No hay mesas con ese filtro</div>';
    }

    function render() {
        renderKpis();
        renderPromos();
        renderGrid();
    }

    // ── Datos ──
    async function loadPromos() {
        const busy = state.mesas.filter(m => m.ocupada && m.promos);
        await Promise.all(busy.map(async m => {
            const c = promoCache.get(m.orden.id);
            if (c && c.total === m.orden.total && Date.now() - c.at < 60000) return;
            try {
                const r = await fetch(`controllers/newPos/orden_actual.php?orden_id=${m.orden.id}&_=${Date.now()}`, { cache: 'no-store' });
                promoCache.set(m.orden.id, { total: m.orden.total, at: Date.now(), data: await r.json() });
            } catch (e) { /* se reintenta en el siguiente ciclo */ }
        }));
        renderKpis();
        renderGrid();
    }

    async function refresh() {
        try {
            const r = await fetch('api/mesas_resumen.php?_=' + Date.now(), { cache: 'no-store', headers: { Accept: 'application/json' } });
            if (r.status === 401) { window.location.href = 'login.php'; return; }
            const json = await r.json();
            if (!json.success) throw new Error(json.message);
            state = json;
            render();
            loadPromos();
        } catch (e) {
            console.error('Mesas:', e);
        }
    }

    // ── Abrir orden en una mesa libre (selector de personas) ──
    function openTable(id) {
        const m = state.mesas.find(x => x.id === id);
        if (!m) return;
        if (m.ocupada) { window.location.href = `index.php?page=mesa&id=${id}`; return; }
        if (typeof AbrirMesa === 'undefined') { window.location.href = `index.php?page=mesa&id=${id}`; return; }
        AbrirMesa.open({ mesaId: m.id, mesaNombre: m.nombre, paraLlevar: m.para_llevar, promosActivas: m.promos, promociones: state.promociones || [] });
    }

    // ── Modales ──
    function openModal(id) { $(id).hidden = false; document.body.classList.add('menu-open'); $(id).querySelector('input')?.focus(); }
    function closeModal(id) { $(id).hidden = true; document.body.classList.remove('menu-open'); }

    function renderMoveOptions() {
        const q = $('move-search').value.trim().toLowerCase();
        const free = state.mesas.filter(m => !m.ocupada && m.id !== moveFrom?.id && m.nombre.toLowerCase().includes(q));
        $('move-list').innerHTML = free.length
            ? free.map(m => `<button type="button" class="floor-option" data-dest="${m.id}" data-dest-name="${esc(m.nombre)}"><i class="bi bi-grid-3x3"></i> ${esc(m.nombre)}</button>`).join('')
            : '<p class="floor-kpi-label">No hay mesas libres disponibles</p>';
    }

    async function postForm(url, body) {
        const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams(body) });
        return r.json();
    }

    // ── Eventos ──
    root.addEventListener('click', async e => {
        const filterBtn = e.target.closest('[data-filter]');
        if (filterBtn) {
            filter = filterBtn.dataset.filter;
            root.querySelectorAll('[data-filter]').forEach(b => b.setAttribute('aria-pressed', String(b === filterBtn)));
            renderGrid();
            return;
        }

        const act = e.target.closest('[data-act]');
        const card = e.target.closest('.tcard, .fcard');
        if (act) {
            e.preventDefault();
            const id = Number(card?.dataset.id);
            const name = card?.dataset.name;
            if (act.dataset.act === 'open') openTable(id);
            if (act.dataset.act === 'print' && typeof imprimirTicketTermico === 'function') imprimirTicketTermico(Number(act.dataset.orden));
            if (act.dataset.act === 'move') { moveFrom = { id, name }; $('move-origin').textContent = name; $('move-search').value = ''; renderMoveOptions(); openModal('modal-move'); }
            if (act.dataset.act === 'delete') {
                const ok = await Swal.fire({ icon: 'warning', title: `¿Eliminar ${name}?`, text: 'Esta acción no se puede deshacer.', showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: 'rgb(244 63 94)' });
                if (!ok.isConfirmed) return;
                try {
                    const r = await postForm('controllers/crear_mesa.php', { action: 'eliminar', mesa_id: id });
                    Swal.fire(r.success ? { icon: 'success', title: 'Mesa eliminada', timer: 1500, showConfirmButton: false } : { icon: 'error', title: 'No se pudo eliminar', text: r.message || r.error || '' });
                } catch (err) { Swal.fire({ icon: 'error', title: 'Error de conexión' }); }
                refresh();
            }
            return;
        }

        if (e.target.closest('#btn-new-table')) { $('new-name').value = ''; openModal('modal-new'); return; }

        // Clic en cualquier otra parte de la tarjeta: mesa libre → abrir orden; ocupada → POS
        if (card && !e.target.closest('a, button')) {
            card.classList.contains('fcard') ? openTable(Number(card.dataset.id)) : (window.location.href = `index.php?page=mesa&id=${card.dataset.id}`);
        }
    });

    root.addEventListener('keydown', e => {
        const card = e.target.closest?.('.tcard, .fcard');
        if (card && e.key === 'Enter' && e.target === card) {
            card.classList.contains('fcard') ? openTable(Number(card.dataset.id)) : (window.location.href = `index.php?page=mesa&id=${card.dataset.id}`);
        }
    });

    $('floor-search').addEventListener('input', e => { query = e.target.value.trim().toLowerCase(); renderGrid(); });

    document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => closeModal(b.dataset.close)));
    document.querySelectorAll('.floor-modal').forEach(m => m.addEventListener('click', e => { if (e.target === m) closeModal(m.id); }));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') document.querySelectorAll('.floor-modal:not([hidden])').forEach(m => closeModal(m.id)); });

    $('form-new').addEventListener('submit', async e => {
        e.preventDefault();
        const nombre = $('new-name').value.trim();
        if (!nombre) return;
        try {
            const r = await postForm('controllers/crear_mesa.php', { nombre });
            if (r.success) {
                closeModal('modal-new');
                Swal.fire({ icon: 'success', title: `Mesa "${nombre}" creada`, timer: 1500, showConfirmButton: false });
                refresh();
            } else {
                Swal.fire({ icon: 'error', title: 'No se pudo crear', text: r.message || r.error || '' });
            }
        } catch (err) { Swal.fire({ icon: 'error', title: 'Error de conexión' }); }
    });

    $('move-search').addEventListener('input', renderMoveOptions);
    $('move-list').addEventListener('click', async e => {
        const opt = e.target.closest('[data-dest]');
        if (!opt || !moveFrom) return;
        const ok = await Swal.fire({ icon: 'question', title: '¿Cambiar de mesa?', html: `De <b>${esc(moveFrom.name)}</b> a <b>${esc(opt.dataset.destName)}</b>`, showCancelButton: true, confirmButtonText: 'Cambiar', cancelButtonText: 'Cancelar' });
        if (!ok.isConfirmed) return;
        try {
            const r = await postForm('controllers/cambiar_mesa.php', { mesa_origen_id: moveFrom.id, mesa_destino_id: opt.dataset.dest });
            if (r.success) {
                closeModal('modal-move');
                Swal.fire({ icon: 'success', title: 'Mesa cambiada', text: r.message || '', timer: 1800, showConfirmButton: false });
                refresh();
            } else {
                Swal.fire({ icon: 'error', title: 'No se pudo cambiar de mesa', text: r.error || r.message || '' });
            }
        } catch (err) { Swal.fire({ icon: 'error', title: 'Error de conexión' }); }
    });

    // Mensajes que llegan por URL (p. ej. al cerrar una orden desde el POS)
    const flash = root.dataset.flash;
    let ticketOffer = null;
    try { ticketOffer = root.dataset.ticketOffer ? JSON.parse(root.dataset.ticketOffer) : null; } catch (e) { ticketOffer = null; }
    // Quita los parámetros de la URL para que al recargar no se repitan el aviso ni la pregunta
    if (flash || ticketOffer) {
        const clean = new URL(window.location.href);
        ['success', 'error', 'orden_id', 'total', 'mensaje', 'impresion_exitosa', 'impresion_error', '_'].forEach(k => clean.searchParams.delete(k));
        try { history.replaceState(null, '', clean.pathname + clean.search + clean.hash); } catch (e) { /* no crítico */ }
    }
    if (ticketOffer && typeof Swal !== 'undefined') {
        offerTicketEmail(ticketOffer, flash ? flash.split('|')[1] : '');
    } else if (flash && typeof Swal !== 'undefined') {
        const [type, text] = flash.split('|');
        Swal.fire({ toast: true, position: 'top-end', icon: type, titleText: text, showConfirmButton: false, timer: 4000, timerProgressBar: true });
    }

    /** Después de cobrar: ¿el cliente quiere su ticket por correo? */
    function offerTicketEmail(orden, resumen) {
        Swal.fire({
            icon: 'success',
            title: 'Orden cobrada',
            html: `
                <p style="margin:0 0 4px;font-size:.92rem">${esc(resumen || ('Total ' + money(orden.total)))}</p>
                <p style="margin:0 0 14px;font-size:.8rem;opacity:.75">#${esc(orden.codigo)}</p>
                <p style="margin:0;font-weight:700"><i class="bi bi-envelope-paper"></i> ¿El cliente quiere su ticket por correo?</p>`,
            input: 'email',
            inputPlaceholder: 'correo@cliente.com',
            inputAttributes: { autocomplete: 'off', autocapitalize: 'off', spellcheck: 'false', 'aria-label': 'Correo del cliente' },
            validationMessage: 'Escribe un correo válido',
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-send"></i> Enviar ticket',
            cancelButtonText: 'No, gracias',
            reverseButtons: true,
            focusConfirm: false,
            allowOutsideClick: () => !Swal.isLoading(),
            showLoaderOnConfirm: true,
            preConfirm: async email => {
                try {
                    const r = await fetch('controllers/enviar_ticket.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                        body: JSON.stringify({ orden_id: orden.id, email }),
                    });
                    const json = await r.json().catch(() => ({}));
                    if (!r.ok || !json.success) throw new Error(json.error || 'No se pudo enviar el correo');
                    return email;
                } catch (err) {
                    Swal.showValidationMessage(err.message);
                    return false;
                }
            },
        }).then(res => {
            if (res.isConfirmed) {
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', titleText: 'Ticket enviado a ' + res.value, showConfirmButton: false, timer: 3500, timerProgressBar: true });
            }
        });
    }

    render();
    loadPromos();
    let timer = setInterval(refresh, REFRESH_MS);
    document.addEventListener('visibilitychange', () => {
        clearInterval(timer);
        if (!document.hidden) { refresh(); timer = setInterval(refresh, REFRESH_MS); }
    });
})();
