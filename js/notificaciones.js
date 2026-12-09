/**
 * notificaciones.js — Centro de notificaciones (campana de la barra superior).
 *
 * Consulta api/notificaciones.php cada NOTIF_POLL_SECONDS (NOTIF_POLL_HIDDEN_SECONDS con la
 * pestaña en segundo plano); ambos vienen del .env vía window.APP_CONFIG.
 * Cuando aparece una alerta con un id que no se había visto:
 *   - toast dentro de la app, sonido y vibración (móvil)
 *   - notificación del sistema si la pestaña está oculta y el usuario dio permiso
 * Los ids vistos/leídos se guardan en localStorage para no repetir avisos al cambiar de página.
 */
(function () {
    const btn = document.getElementById('notif-btn');
    const panel = document.getElementById('notif-panel');
    if (!btn || !panel) return;

    const els = {
        badge: document.getElementById('notif-badge'),
        list: document.getElementById('notif-list'),
        sound: document.getElementById('notif-sound'),
        desktop: document.getElementById('notif-desktop'),
    };

    const KEY = 'kalli-notif';
    const canNotify = () => typeof Notification === 'function' && typeof Notification.permission === 'string';
    const store = load();
    let items = [];
    let firstRun = !store.initialized;
    let timer = null;
    let audioCtx = null;

    function load() {
        try {
            return Object.assign({ seen: [], read: [], sound: true, initialized: false, snap: {}, recent: {} }, JSON.parse(localStorage.getItem(KEY)) || {});
        } catch (e) {
            return { seen: [], read: [], sound: true, initialized: false, snap: {}, recent: {} };
        }
    }
    function save() {
        try { localStorage.setItem(KEY, JSON.stringify(store)); } catch (e) { /* sin almacenamiento */ }
    }
    const label = p => `${p.n} × ${p.nombre}${p.variante ? ` (${p.variante})` : ''}`;

    /** Productos que subieron de 'listos' desde la última instantánea de esa orden */
    function readyDelta(item) {
        const prev = store.snap[item.grupo];
        const delta = [];
        (item.productos || []).forEach(p => {
            const before = prev ? (prev[p.op] || 0) : 0;
            if (p.listos > before) delta.push({ nombre: p.nombre, variante: p.variante, area: p.area, n: p.listos - before });
        });
        // Agrupar iguales (mismo producto y variante en renglones distintos)
        const grouped = {};
        delta.forEach(d => {
            const k = d.nombre + '|' + (d.variante || '');
            grouped[k] = grouped[k] ? (grouped[k].n += d.n, grouped[k]) : { ...d };
        });
        return { hadSnapshot: !!prev, items: Object.values(grouped) };
    }

    function ago(ts) {
        const s = Math.round((Date.now() - ts) / 1000);
        return s < 60 ? 'hace un momento' : s < 3600 ? `hace ${Math.floor(s / 60)} min` : `hace ${Math.floor(s / 3600)} h`;
    }

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // ── Sonido (WebAudio, sin archivos) ──
    function chime(level) {
        if (!store.sound) return;
        try {
            audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
            const notes = level === 'danger' ? [880, 660, 880] : level === 'success' ? [660, 990] : [740];
            notes.forEach((f, i) => {
                const o = audioCtx.createOscillator(), g = audioCtx.createGain();
                const t = audioCtx.currentTime + i * 0.16;
                o.type = 'sine'; o.frequency.value = f;
                g.gain.setValueAtTime(0.0001, t);
                g.gain.exponentialRampToValueAtTime(0.25, t + 0.02);
                g.gain.exponentialRampToValueAtTime(0.0001, t + 0.15);
                o.connect(g).connect(audioCtx.destination);
                o.start(t); o.stop(t + 0.16);
            });
        } catch (e) { /* audio no disponible */ }
    }
    // El navegador solo permite audio tras una interacción del usuario
    document.addEventListener('pointerdown', () => { if (audioCtx?.state === 'suspended') audioCtx.resume(); }, { passive: true });

    // ── Avisos ──
    function announce(item) {
        try { chime(item.nivel); } catch (e) { /* audio no disponible */ }
        if (navigator.vibrate) navigator.vibrate(item.nivel === 'danger' ? [150, 80, 150, 80, 150] : [120, 60, 120]);
        btn.classList.remove('is-ringing'); void btn.offsetWidth; btn.classList.add('is-ringing');

        if (document.hidden && canNotify() && Notification.permission === 'granted') {
            const n = new Notification(item.titulo, { body: item.aviso || item.mensaje, tag: item.grupo || item.id, icon: 'assets/icons/icon-192x192.png', renotify: true });
            n.onclick = () => { window.focus(); if (item.url) window.location.href = item.url; n.close(); };
        } else if (typeof Swal !== 'undefined' && !Swal.isVisible()) {
            Swal.fire({
                toast: true, position: 'top-end', timer: item.nivel === 'danger' ? 8000 : 5000, timerProgressBar: true,
                showConfirmButton: !!item.url, confirmButtonText: 'Ver',
                icon: item.nivel === 'danger' ? 'warning' : item.nivel === 'success' ? 'success' : 'info',
                title: item.titulo, text: item.aviso || item.mensaje,
            }).then(r => { if (r.isConfirmed && item.url) window.location.href = item.url; });
        }
    }

    // ── Render ──
    function remaining(sec) {
        if (sec == null) return '';
        const m = Math.floor(sec / 60), s = sec % 60;
        return sec > 0 ? `Caduca en ${m}:${String(s).padStart(2, '0')}` : 'Caducada';
    }

    function render() {
        const unread = items.filter(i => !store.read.includes(i.id)).length;
        els.badge.hidden = unread === 0;
        els.badge.textContent = unread > 9 ? '9+' : unread;
        btn.setAttribute('aria-label', unread ? `Notificaciones, ${unread} sin leer` : 'Notificaciones');

        els.list.innerHTML = items.length ? items.map(i => {
            const recent = i.tipo === 'listo' ? store.recent[i.grupo] : null;
            let body;
            if (i.tipo === 'listo') {
                // Solo lo que se acaba de marcar como preparado (no todo lo listo de la mesa)
                body = recent
                    ? `<span class="notif-recent"><i class="bi bi-box-arrow-up-right"></i> Recoger en barra: <b>${esc(recent.text)}</b></span>
                       <span class="notif-meta" style="display:block">Marcado ${ago(recent.at)}</span>`
                    : `<span class="notif-recent"><i class="bi bi-box-arrow-up-right"></i> Recoger en barra</span>
                       <span class="notif-meta" style="display:block">${esc(i.avance || '')}</span>`;
            } else {
                body = `<span class="notif-msg" style="display:block">${esc(i.mensaje)}</span>`;
            }
            return `
            <a class="notif-item is-${esc(i.nivel)} ${store.read.includes(i.id) ? '' : 'is-unread'}" href="${esc(i.url || '#')}">
                <span class="notif-icon"><i class="bi ${esc(i.icono)}"></i></span>
                <span>
                    <span class="notif-title">${esc(i.titulo)}</span>
                    ${body}
                    ${i.detalle ? `<span class="notif-msg" style="display:block">“${esc(i.detalle)}”</span>` : ''}
                    ${i.expira != null ? `<span class="notif-meta" style="display:block" data-expira="${i.expira}">${remaining(i.expira)}</span>` : ''}
                </span>
            </a>`;
        }).join('')
            : '<p class="notif-empty"><i class="bi bi-check2-circle"></i> Todo en orden, sin notificaciones</p>';

        els.sound.setAttribute('aria-pressed', String(store.sound));
        els.sound.querySelector('i').className = store.sound ? 'bi bi-volume-up' : 'bi bi-volume-mute';
        els.desktop.hidden = !canNotify() || Notification.permission !== 'default';
    }

    // ── Datos ──
    async function poll() {
        try {
            const r = await fetch('api/notificaciones.php?_=' + Date.now(), { cache: 'no-store', headers: { Accept: 'application/json' } });
            if (!r.ok) return;
            const json = await r.json();
            if (!json.success) return;
            items = json.items || [];

            // Lo recién preparado por orden (comparado con la última instantánea de este equipo)
            items.filter(i => i.tipo === 'listo').forEach(i => {
                const d = readyDelta(i);
                if (d.items.length && d.hadSnapshot) {
                    store.recent[i.grupo] = { text: d.items.map(label).join(', '), at: Date.now() };
                    i.aviso = 'Recoger en barra: ' + store.recent[i.grupo].text;
                } else if (!d.hadSnapshot && !firstRun && d.items.length) {
                    // Orden que aparece por primera vez con productos listos
                    store.recent[i.grupo] = { text: d.items.map(label).join(', '), at: Date.now() };
                    i.aviso = 'Recoger en barra: ' + store.recent[i.grupo].text;
                }
                store.snap[i.grupo] = Object.fromEntries((i.productos || []).map(p => [p.op, p.listos]));
            });

            const fresh = items.filter(i => !store.seen.includes(i.id));
            fresh.forEach(i => {
                // En la primera ejecución no se anuncia lo que ya existía (salvo cancelaciones, que caducan)
                if (!(firstRun && i.silencioso_inicial)) {
                    if (!firstRun || i.tipo === 'cancelacion') announce(i);
                } else {
                    store.read.push(i.id);
                }
            });

            const ids = new Set(items.map(i => i.id));
            store.seen = [...new Set([...store.seen.filter(id => ids.has(id)), ...items.map(i => i.id)])];
            store.read = store.read.filter(id => ids.has(id));
            const groups = new Set(items.map(i => i.grupo).filter(Boolean));
            Object.keys(store.snap).forEach(g => { if (!groups.has(g)) delete store.snap[g]; });
            Object.keys(store.recent).forEach(g => { if (!groups.has(g)) delete store.recent[g]; });
            store.initialized = true;
            firstRun = false;
            save();
            render();
        } catch (e) {
            /* sin conexión: se reintenta en el siguiente ciclo */
        }
    }

    function schedule() {
        clearInterval(timer);
        const n = (window.APP_CONFIG && window.APP_CONFIG.notificaciones) || {};
        timer = setInterval(poll, (document.hidden ? (n.pollHidden || 45) : (n.poll || 20)) * 1000);
    }

    // ── Interacción ──
    function open(state) {
        panel.hidden = !state;
        btn.setAttribute('aria-expanded', String(state));
        if (state) {
            store.read = [...new Set([...store.read, ...items.map(i => i.id)])];
            save();
            // Se marca como leído al abrir, pero el punto se quita al cerrar para que se vea qué era nuevo
        } else {
            render();
        }
    }

    btn.addEventListener('click', e => { e.stopPropagation(); open(panel.hidden); });
    panel.addEventListener('click', e => e.stopPropagation());
    document.addEventListener('click', () => { if (!panel.hidden) open(false); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !panel.hidden) { open(false); btn.focus(); } });

    els.sound.addEventListener('click', () => {
        store.sound = !store.sound; save(); render();
        if (store.sound) chime('success');
    });
    els.desktop.addEventListener('click', async () => {
        try { if (canNotify()) await Notification.requestPermission(); } catch (e) { /* no soportado */ }
        render();
    });

    // Cuenta regresiva de cancelaciones
    setInterval(() => {
        panel.querySelectorAll('[data-expira]').forEach(el => {
            const s = Math.max(0, Number(el.dataset.expira) - 1);
            el.dataset.expira = s;
            el.textContent = remaining(s);
        });
        items.forEach(i => { if (i.expira != null) i.expira = Math.max(0, i.expira - 1); });
    }, 1000);

    document.addEventListener('visibilitychange', () => { schedule(); if (!document.hidden) poll(); });

    render();
    poll();
    schedule();
})();
