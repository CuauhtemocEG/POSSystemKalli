/**
 * comandera.js — Pantalla de preparación (KDS) para cocina, bar y desayunos.
 *
 * Lee su configuración de los data-* del elemento .kds:
 *   data-area="cocina|bar|desayunos"  data-categoria="comidas|bebidas|desayunos"
 *   data-warn="10" data-late="20" (minutos)  data-interval="10" (segundos)
 *
 * El tiempo de espera de cada comanda se mide desde que sus productos aparecieron
 * en esta pantalla (se recuerda en localStorage), porque orden_productos no guarda
 * la hora de captura. En la primera carga se usa la hora de apertura de la orden.
 */
(function () {
    const root = document.querySelector('.kds');
    if (!root) return;

    const cfg = {
        area: root.dataset.area,
        categoria: root.dataset.categoria,
        warn: Number(root.dataset.warn || 10) * 60000,
        late: Number(root.dataset.late || 20) * 60000,
        interval: Number(root.dataset.interval || 10) * 1000,
    };

    const $ = sel => root.querySelector(sel);
    const els = {
        grid: $('#kds-grid'),
        batch: $('#kds-batch'),
        live: $('#kds-live'),
        liveText: $('#kds-live-text'),
        comandas: $('#kds-c-comandas'),
        piezas: $('#kds-c-piezas'),
        urgentes: $('#kds-c-urgentes'),
        cancel: $('#kds-c-cancel'),
        cancelBox: $('#kds-c-cancel-box'),
        sound: $('#kds-sound'),
        fullscreen: $('#kds-fullscreen'),
        refresh: $('#kds-refresh'),
    };

    const storeKey = `kds-seen-${cfg.area}`;
    const prefKey = `kds-prefs-${cfg.area}`;
    let seen = load(storeKey, null);
    const firstVisit = seen === null;
    seen = seen || {};
    const prefs = Object.assign({ view: 'tickets', sound: true }, load(prefKey, {}));
    const knownCancels = new Set();
    let knownOrders = null;
    let data = null;
    let lastOk = 0;
    let timer = null;

    function load(key, fallback) {
        try { return JSON.parse(localStorage.getItem(key)) ?? fallback; } catch (e) { return fallback; }
    }
    function save(key, value) {
        try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* almacenamiento no disponible */ }
    }
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const shortCode = code => String(code || '').split('-').pop();
    const parseDate = s => new Date(String(s).replace(' ', 'T')).getTime();

    function clock(ms) {
        const total = Math.max(0, Math.floor(ms / 1000));
        const h = Math.floor(total / 3600), m = Math.floor((total % 3600) / 60), s = total % 60;
        return h ? `${h}h ${String(m).padStart(2, '0')}m` : `${m}:${String(s).padStart(2, '0')}`;
    }

    // ── Antigüedad ──
    function trackSeen(queue) {
        const now = Date.now();
        const current = new Set();
        queue.ordenes.forEach(o => o.items.forEach(it => {
            current.add(String(it.op_id));
            if (!seen[it.op_id]) seen[it.op_id] = firstVisit ? Math.min(now, parseDate(o.creada_en)) : now;
        }));
        Object.keys(seen).forEach(id => { if (!current.has(id)) delete seen[id]; });
        save(storeKey, seen);
    }

    function ticketSince(o) {
        const times = o.items.filter(it => it.faltan > 0 || it.pendiente_cancelacion > 0).map(it => seen[it.op_id] || Date.now());
        return times.length ? Math.min(...times) : Date.now();
    }

    function stateFor(ms) {
        return ms >= cfg.late ? 'is-late' : ms >= cfg.warn ? 'is-warn' : '';
    }

    // ── Render: comandas ──
    function renderVars(vars) {
        return vars.length ? `<div class="kds-vars">${vars.map(v => {
            const without = /^sin\b/i.test(v.opcion);
            return `<span class="kds-var ${without ? 'is-without' : ''}"><small>${esc(v.grupo)}:</small> ${esc(v.opcion)}</span>`;
        }).join('')}</div>` : '';
    }

    function renderItem(it) {
        const lines = [];
        if (it.faltan > 0) {
            lines.push(`
            <div class="kds-item">
                <div class="kds-qty">${it.faltan}</div>
                <div class="kds-product">
                    <div class="kds-product-name">${esc(it.producto)}</div>
                    ${it.tipo ? `<div class="kds-product-sub">${esc(it.tipo)}</div>` : ''}
                    ${renderVars(it.variedades)}
                    ${it.nota ? `<div class="kds-note"><i class="bi bi-pencil-square"></i><span>${esc(it.nota)}</span></div>` : ''}
                    ${it.preparado > 0 ? `<div class="kds-progress"><i class="bi bi-check2-circle"></i> ${it.preparado} de ${it.cantidad} entregados</div>` : ''}
                </div>
                <div class="kds-item-actions">
                    ${it.faltan > 1 ? `
                        <button type="button" class="kds-done" data-action="item" data-op="${it.op_id}" data-qty="${it.faltan}" aria-label="Marcar las ${it.faltan} piezas listas">Todo</button>
                        <button type="button" class="kds-done is-small" data-action="item" data-op="${it.op_id}" data-qty="1" aria-label="Marcar una pieza lista">+1</button>`
                    : `<button type="button" class="kds-done" data-action="item" data-op="${it.op_id}" data-qty="1" aria-label="Marcar ${esc(it.producto)} listo"><i class="bi bi-check-lg"></i></button>`}
                </div>
            </div>`);
        }
        if (it.pendiente_cancelacion > 0) {
            lines.push(`
            <div class="kds-item is-cancel">
                <div class="kds-qty">${it.pendiente_cancelacion}</div>
                <div class="kds-product">
                    <div class="kds-product-name">${esc(it.producto)}</div>
                    ${renderVars(it.variedades)}
                    <div class="kds-cancel-label"><i class="bi bi-slash-circle"></i> No preparar · cancelación pendiente</div>
                </div>
                <span></span>
            </div>`);
        }
        return lines.join('');
    }

    function renderTickets(queue, newOrders) {
        if (!queue.ordenes.length) {
            els.grid.innerHTML = `<div class="kds-empty" style="grid-column:1/-1"><i class="bi bi-check2-all"></i><strong>Todo al día</strong><span>No hay comandas pendientes en esta área</span></div>`;
            return;
        }
        const now = Date.now();
        const sorted = queue.ordenes.slice().sort((a, b) => ticketSince(a) - ticketSince(b));
        els.grid.innerHTML = sorted.map(o => {
            const since = ticketSince(o);
            const opened = new Date(parseDate(o.creada_en)).toLocaleTimeString((window.APP_CONFIG && window.APP_CONFIG.locale) || 'es-MX', { hour: '2-digit', minute: '2-digit' });
            return `
            <article class="kds-ticket ${stateFor(now - since)} ${newOrders.has(o.orden_id) ? 'is-new' : ''}" data-orden="${o.orden_id}" data-since="${since}">
                <div class="kds-ticket-body">
                    <aside class="kds-ticket-side">
                        <header class="kds-ticket-head">
                            <div class="kds-mesa">${o.para_llevar ? '<i class="bi bi-bag"></i> ' : ''}${esc(o.mesa)}</div>
                            <div class="kds-timer" title="En espera desde que llegó a esta pantalla"><i class="bi bi-stopwatch"></i><span data-clock>${clock(now - since)}</span></div>
                            <div class="kds-meta">
                                <span><i class="bi bi-person-badge"></i>${esc(o.mesero)}</span>
                                <span><i class="bi bi-hash"></i>${esc(shortCode(o.codigo))}${o.personas ? ` · <i class="bi bi-people"></i>${o.personas}` : ''}</span>
                                <span title="Hora de apertura de la orden"><i class="bi bi-clock"></i>Abierta ${opened}</span>
                                ${o.para_llevar || o.personal ? `<span class="kds-tags">${o.para_llevar ? '<span class="kds-tag">Para llevar</span>' : ''}${o.personal ? '<span class="kds-tag">Personal</span>' : ''}</span>` : ''}
                            </div>
                        </header>
                        ${o.piezas > 0 ? `
                        <button type="button" class="kds-ready" data-action="order" data-orden="${o.orden_id}" data-mesa="${esc(o.mesa)}">
                            <i class="bi bi-check2-all"></i> Comanda lista · ${o.piezas}
                        </button>` : ''}
                    </aside>
                    <div class="kds-items">${o.items.map(renderItem).join('')}</div>
                </div>
            </article>`;
        }).join('');
    }

    // ── Render: por producto ──
    function renderBatch(queue) {
        if (!queue.productos.length) {
            els.batch.innerHTML = `<div class="kds-empty" style="grid-column:1/-1"><i class="bi bi-check2-all"></i><strong>Todo al día</strong><span>No hay productos por preparar</span></div>`;
            return;
        }
        els.batch.innerHTML = queue.productos.map(p => `
            <article class="kds-batch-item">
                <div class="kds-batch-qty">${p.piezas}</div>
                <div>
                    <div class="kds-product-name">${esc(p.producto)}</div>
                    ${p.variante ? `<div class="kds-vars"><span class="kds-var">${esc(p.variante)}</span></div>` : ''}
                    ${p.notas ? `<div class="kds-note" style="margin-top:6px"><i class="bi bi-pencil-square"></i><span>${p.notas} con nota especial · revisar comanda</span></div>` : ''}
                    <div class="kds-batch-tables">${p.mesas.map(m => `<span>${esc(m.mesa)} × ${m.piezas}</span>`).join('')}</div>
                </div>
            </article>`).join('');
    }

    function renderCounters(queue) {
        const now = Date.now();
        const urgent = queue.ordenes.filter(o => now - ticketSince(o) >= cfg.late).length;
        els.comandas.textContent = queue.totales.comandas;
        els.piezas.textContent = queue.totales.piezas;
        els.urgentes.textContent = urgent;
        els.urgentes.closest('.kds-counter').classList.toggle('is-late', urgent > 0);
        els.cancel.textContent = queue.totales.cancelaciones;
        els.cancelBox.hidden = queue.totales.cancelaciones === 0;
    }

    function applyView() {
        const tickets = prefs.view === 'tickets';
        els.grid.hidden = !tickets;
        els.batch.hidden = tickets;
        root.querySelectorAll('[data-view]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.view === prefs.view)));
        els.sound.setAttribute('aria-pressed', String(prefs.sound));
        els.sound.querySelector('i').className = prefs.sound ? 'bi bi-bell-fill' : 'bi bi-bell-slash';
    }

    // ── Avisos ──
    function notify(queue, newOrders) {
        if (prefs.sound && window.notificationSound) {
            const list = [];
            queue.ordenes.forEach(o => o.items.forEach(it => { if (it.faltan > 0) list.push({ op_id: it.op_id, mesa_id: o.mesa }); }));
            window.notificationSound.checkAndNotify(list);
        }
        const fresh = [];
        queue.ordenes.forEach(o => o.items.forEach(it => {
            if (it.pendiente_cancelacion > 0 && !knownCancels.has(it.op_id)) {
                knownCancels.add(it.op_id);
                fresh.push({ mesa: o.mesa, producto: it.producto, n: it.pendiente_cancelacion });
            }
        }));
        if (fresh.length && knownOrders !== null && typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'warning',
                title: 'No preparar',
                html: `<p style="margin-bottom:8px">Se solicitó cancelar:</p>${fresh.map(c => `<div style="text-align:left;padding:6px 0;border-top:1px solid rgb(var(--k-700))"><strong>${c.n} × ${esc(c.producto)}</strong><br><small>${esc(c.mesa)}</small></div>`).join('')}`,
                confirmButtonText: 'Enterado',
                confirmButtonColor: 'rgb(244 63 94)',
            });
        }
    }

    // ── Datos ──
    async function refresh() {
        try {
            const res = await fetch(`controllers/comanda_ajax.php?area=${encodeURIComponent(cfg.area)}&_=${Date.now()}`, { cache: 'no-store', headers: { Accept: 'application/json' } });
            if (res.status === 401) { window.location.href = 'login.php'; return; }
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Error');

            trackSeen(json);
            const ids = new Set(json.ordenes.map(o => o.orden_id));
            const newOrders = knownOrders === null ? new Set() : new Set([...ids].filter(id => !knownOrders.has(id)));
            knownOrders = ids;
            data = json;
            lastOk = Date.now();

            renderTickets(json, newOrders);
            renderBatch(json);
            renderCounters(json);
            notify(json, newOrders);
            els.live.classList.remove('is-error');
        } catch (e) {
            console.error('Comandera:', e);
            els.live.classList.add('is-error');
            if (!data) {
                els.grid.innerHTML = `<div class="kds-empty is-error" style="grid-column:1/-1"><i class="bi bi-wifi-off"></i><strong>Sin conexión con el servidor</strong><span>Se reintentará automáticamente</span></div>`;
            }
        }
    }

    function tick() {
        const now = Date.now();
        root.querySelectorAll('.kds-ticket[data-since]').forEach(t => {
            const ms = now - Number(t.dataset.since);
            t.querySelector('[data-clock]').textContent = clock(ms);
            t.classList.toggle('is-warn', ms >= cfg.warn && ms < cfg.late);
            t.classList.toggle('is-late', ms >= cfg.late);
        });
        if (lastOk) {
            const s = Math.round((now - lastOk) / 1000);
            els.liveText.textContent = els.live.classList.contains('is-error') ? 'Reconectando…' : s < 5 ? 'En vivo' : `Actualizado hace ${s}s`;
        }
    }

    function start() {
        stop();
        refresh();
        timer = setInterval(refresh, cfg.interval);
    }
    function stop() { if (timer) clearInterval(timer); timer = null; }

    // ── Acciones ──
    async function post(url, body) {
        const res = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams(body) });
        return res.json();
    }

    function toast(icon, title) {
        if (typeof Swal === 'undefined') return;
        Swal.fire({ toast: true, position: 'top-end', icon, title, showConfirmButton: false, timer: 1800, timerProgressBar: true });
    }

    root.addEventListener('click', async e => {
        const btn = e.target.closest('button');
        if (!btn || !root.contains(btn)) return;

        if (btn.dataset.view) {
            prefs.view = btn.dataset.view; save(prefKey, prefs); applyView(); return;
        }
        if (btn === els.sound) {
            prefs.sound = !prefs.sound; save(prefKey, prefs); applyView();
            if (prefs.sound && window.notificationSound?.audioContext) window.notificationSound.audioContext.resume();
            return;
        }
        if (btn === els.refresh) { refresh(); return; }
        if (btn === els.fullscreen) {
            if (document.fullscreenElement) document.exitFullscreen(); else root.requestFullscreen?.().catch(() => {});
            return;
        }

        if (btn.dataset.action === 'item') {
            btn.disabled = true;
            try {
                const r = await post('controllers/marcar_preparado.php', { op_id: btn.dataset.op, marcar: btn.dataset.qty });
                toast(r.status === 'ok' ? 'success' : 'error', r.msg || (r.status === 'ok' ? 'Listo' : 'No se pudo marcar'));
            } catch (err) { toast('error', 'Error de conexión'); }
            refresh();
            return;
        }

        if (btn.dataset.action === 'order') {
            btn.disabled = true;
            try {
                const r = await post('controllers/marcar_todo_listo.php', { orden_id: btn.dataset.orden, categoria: cfg.categoria });
                toast(r.status === 'ok' ? 'success' : 'error', r.status === 'ok' ? `${btn.dataset.mesa}: comanda lista` : (r.msg || 'No se pudo marcar'));
            } catch (err) { toast('error', 'Error de conexión'); }
            refresh();
        }
    });

    document.addEventListener('visibilitychange', () => (document.hidden ? stop() : start()));
    document.addEventListener('fullscreenchange', () => {
        els.fullscreen.querySelector('i').className = document.fullscreenElement ? 'bi bi-fullscreen-exit' : 'bi bi-arrows-fullscreen';
    });

    applyView();
    start();
    setInterval(tick, 1000);
})();
