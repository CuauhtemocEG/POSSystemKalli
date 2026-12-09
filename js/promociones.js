/**
 * promociones.js — Promociones (views/promociones.php).
 *
 * API: api/promotionsController/api.php
 *   ?action=list | get&id=        (GET)
 *   ?action=create | update       (POST JSON)
 *   ?action=toggle | delete       (POST id=)
 * Respuestas: { status: 'ok' | 'error', data, msg }
 */
(function () {
    const root = document.getElementById('promos');
    if (!root) return;

    const can = JSON.parse(root.dataset.can || '{}');
    const API = 'api/promotionsController/api.php';
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const locale = (window.APP_CONFIG || {}).locale || 'es-MX';

    const TIPOS = {
        '2x1':                  { badge: '2×1', label: '2×1', valor: false, hint: 'Lleva 2 y paga 1 de los productos elegidos.' },
        '3x2':                  { badge: '3×2', label: '3×2', valor: false, hint: 'Lleva 3 y paga 2 de los productos elegidos.' },
        'descuento_porcentaje': { badge: v => `${fmtNum(v)}%`, label: 'Descuento %', valor: '%', hint: 'Porcentaje de descuento sobre los productos elegidos.' },
        'descuento_fijo':       { badge: v => `$${fmtNum(v)}`, label: 'Descuento fijo', valor: '$', hint: 'Monto fijo que se descuenta del total.' },
        'descuento_personal':   { badge: v => `${fmtNum(v)}%`, label: 'Personal', valor: '%', hint: 'Solo se aplica a órdenes marcadas como "personal" (consumo del equipo).' },
    };
    const AREAS = { comidas: 'Cocina', bebidas: 'Bar', desayunos: 'Desayunos' };
    const fmtNum = v => (Number(v) || 0).toLocaleString(locale, { maximumFractionDigits: 2 });

    let promos = [];
    let products = [];
    let areas = [];
    let state = 'todas';
    let tipoFilter = '';
    let query = '';

    function toast(icon, title) {
        Swal.fire({ toast: true, position: 'top-end', icon, title, timer: 2600, timerProgressBar: true, showConfirmButton: false });
    }
    async function getJSON(url) {
        const r = await fetch(url + (url.includes('?') ? '&' : '?') + '_=' + Date.now(), { headers: { Accept: 'application/json' }, cache: 'no-store' });
        return r.json();
    }
    async function post(action, body, asJson) {
        const r = await fetch(`${API}?action=${action}`, {
            method: 'POST',
            headers: asJson ? { 'Content-Type': 'application/json' } : { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: asJson ? JSON.stringify(body) : new URLSearchParams(body),
        });
        return r.json();
    }

    // ── Estado de vigencia ──
    function status(p) {
        const now = Date.now();
        const ini = p.fecha_inicio ? new Date(p.fecha_inicio.replace(' ', 'T')).getTime() : null;
        const fin = p.fecha_fin ? new Date(p.fecha_fin.replace(' ', 'T')).getTime() : null;
        if (!Number(p.activa)) return { key: 'inactiva', label: 'Inactiva', tag: 'off' };
        if (fin && fin < now) return { key: 'vencida', label: 'Vencida', tag: 'danger' };
        if (ini && ini > now) return { key: 'programada', label: 'Programada', tag: 'warn' };
        return { key: 'vigente', label: 'Vigente', tag: 'ok' };
    }
    const fmtDate = s => s ? new Date(s.replace(' ', 'T')).toLocaleString(locale, { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '';

    // ── Render ──
    function renderStats() {
        const c = k => promos.filter(p => status(p).key === k).length;
        const stats = [
            ['--c-violet', 'bi-tags', promos.length, 'Promociones'],
            ['--c-emerald', 'bi-lightning-charge', c('vigente'), 'Vigentes ahora'],
            ['--c-amber', 'bi-calendar-event', c('programada'), 'Programadas'],
            ['--k-500', 'bi-pause-circle', c('inactiva') + c('vencida'), 'Inactivas o vencidas'],
        ];
        $('p-stats').innerHTML = stats.map(([tone, icon, n, label]) => `
            <div class="mg-stat" style="--tone: var(${tone})">
                <span class="mg-stat-icon"><i class="bi ${icon}"></i></span>
                <div><b>${n}</b><span>${label}</span></div>
            </div>`).join('');
    }

    function renderStates() {
        const c = k => promos.filter(p => status(p).key === k).length;
        const chips = [['todas', 'Todas', promos.length], ['vigente', 'Vigentes', c('vigente')], ['programada', 'Programadas', c('programada')], ['inactiva', 'Inactivas', c('inactiva')], ['vencida', 'Vencidas', c('vencida')]];
        $('p-states').innerHTML = chips.map(([k, label, n]) =>
            `<button type="button" class="mg-chip" data-state="${k}" aria-pressed="${state === k}">${label} <span class="n">${n}</span></button>`).join('');
    }

    function visible(p) {
        if (state !== 'todas' && status(p).key !== state) return false;
        if (tipoFilter && p.tipo !== tipoFilter) return false;
        if (query && !`${p.nombre} ${p.descripcion || ''}`.toLowerCase().includes(query)) return false;
        return true;
    }

    function renderGrid() {
        const list = promos.filter(visible);
        if (!list.length) {
            $('p-grid').innerHTML = `<div class="mg-empty"><i class="bi bi-tags"></i>${promos.length ? 'No hay promociones con ese filtro' : 'Aún no hay promociones'}</div>`;
            return;
        }
        $('p-grid').innerHTML = list.map(p => {
            const t = TIPOS[p.tipo] || { badge: p.tipo, label: p.tipo };
            const badge = typeof t.badge === 'function' ? t.badge(p.valor) : t.badge;
            const st = status(p);
            const aplica = p.aplica_a === 'todos' ? 'Todo el menú' : p.aplica_a === 'categorias' ? 'Áreas seleccionadas' : 'Productos seleccionados';
            const vigencia = p.fecha_inicio || p.fecha_fin
                ? `${p.fecha_inicio ? fmtDate(p.fecha_inicio) : 'Desde siempre'} → ${p.fecha_fin ? fmtDate(p.fecha_fin) : 'sin fin'}`
                : 'Sin límite de fechas';
            return `
            <article class="prcard ${st.key === 'vigente' ? '' : 'is-off'}">
                <div class="prcard-head">
                    <div class="prcard-badge">${esc(badge)}</div>
                    <div style="min-width:0">
                        <div class="prcard-title">${esc(p.nombre)}</div>
                        ${p.descripcion ? `<div class="prcard-desc">${esc(p.descripcion)}</div>` : ''}
                    </div>
                    <span class="tag tag--${st.tag}">${st.label}</span>
                </div>
                <div class="prcard-info">
                    <div><small>Aplica a</small><span>${aplica}</span></div>
                    <div><small>Mínimo</small><span>${Number(p.minimo_productos) || 1} productos</span></div>
                    <div><small>Prioridad</small><span>${Number(p.prioridad) || 0}</span></div>
                    <div style="grid-column:1/-1"><small>Vigencia</small><span>${esc(vigencia)}</span></div>
                </div>
                <div class="prcard-foot">
                    ${can.editar ? `<label class="switch" title="${Number(p.activa) ? 'Desactivar' : 'Activar'}"><input type="checkbox" data-toggle="${p.id}" ${Number(p.activa) ? 'checked' : ''} aria-label="Activa"><span></span></label>` : '<span></span>'}
                    <div class="pcard-actions">
                        ${can.editar ? `<button type="button" class="mg-icon is-edit" data-act="edit" data-id="${p.id}" title="Editar" aria-label="Editar ${esc(p.nombre)}"><i class="bi bi-pencil"></i></button>` : ''}
                        ${can.eliminar ? `<button type="button" class="mg-icon is-del" data-act="delete" data-id="${p.id}" title="Eliminar" aria-label="Eliminar ${esc(p.nombre)}"><i class="bi bi-trash"></i></button>` : ''}
                    </div>
                </div>
            </article>`;
        }).join('');
    }

    function render() { renderStats(); renderStates(); renderGrid(); }

    async function load() {
        try {
            const r = await getJSON(`${API}?action=list`);
            if (r.status !== 'ok') throw new Error(r.msg);
            promos = r.data || [];
            render();
        } catch (e) {
            $('p-grid').innerHTML = `<div class="mg-empty"><i class="bi bi-exclamation-triangle"></i>No se pudieron cargar las promociones</div>`;
        }
    }

    // ── Formulario ──
    const form = $('p-form');
    const modal = $('p-modal');

    function syncTipo() {
        const t = TIPOS[form.querySelector('input[name="tipo"]:checked').value];
        $('p-tipo-hint').textContent = t.hint;
        $('p-valor-field').hidden = !t.valor;
        $('p-valor-prefix').textContent = t.valor || '';
        $('p-valor-label').textContent = t.valor === '$' ? 'Monto a descontar' : 'Porcentaje de descuento';
    }
    function syncAplica() {
        const a = form.querySelector('input[name="aplica_a"]:checked').value;
        $('p-prod-field').hidden = a !== 'productos';
        $('p-cat-field').hidden = a !== 'categorias';
    }
    function updateProdCount() {
        const n = $('p-prod-list').querySelectorAll('input:checked').length;
        $('p-prod-count').textContent = n ? `${n} producto${n === 1 ? '' : 's'} seleccionado${n === 1 ? '' : 's'}` : 'Ningún producto seleccionado';
    }

    function renderPickers(selectedProducts = [], selectedAreas = []) {
        const sel = new Set(selectedProducts.map(Number));
        $('p-prod-list').innerHTML = products.map(p => `
            <label data-name="${esc(p.nombre.toLowerCase())}">
                <input type="checkbox" name="productos[]" value="${p.id}" ${sel.has(Number(p.id)) ? 'checked' : ''}>
                <span>${esc(p.nombre)}</span><small>$${fmtNum(p.precio)}</small>
            </label>`).join('');
        const selA = new Set(selectedAreas);
        $('p-cat-list').innerHTML = areas.map(a => `
            <label><input type="checkbox" name="categorias[]" value="${esc(a)}" ${selA.has(a) ? 'checked' : ''}><span>${esc(AREAS[a] || a)}</span></label>`).join('');
        $('p-prod-search').value = '';
        updateProdCount();
    }

    const toLocalInput = s => s ? s.replace(' ', 'T').slice(0, 16) : '';

    async function openForm(id) {
        form.reset();
        let p = null;
        if (id) {
            const r = await getJSON(`${API}?action=get&id=${id}`);
            if (r.status !== 'ok') { Swal.fire({ icon: 'error', title: 'No se pudo cargar', text: r.msg || '' }); return; }
            p = r.data;
        }
        if (!products.length) {
            try {
                const [pr, ar] = await Promise.all([getJSON('api/promotionsController/productos.php'), getJSON('api/promotionsController/categorias.php')]);
                products = pr.data || [];
                areas = ar.data || [];
            } catch (e) { toast('error', 'No se pudieron cargar los productos'); }
        }
        $('p-modal-title').textContent = p ? `Editar: ${p.nombre}` : 'Nueva promoción';
        form.elements.promo_id.value = p ? p.id : '';
        form.nombre.value = p?.nombre || '';
        form.descripcion.value = p?.descripcion || '';
        form.querySelector(`input[name="tipo"][value="${p?.tipo || '2x1'}"]`).checked = true;
        form.valor.value = p?.valor ?? '';
        form.prioridad.value = p?.prioridad ?? 10;
        form.querySelector(`input[name="aplica_a"][value="${p?.aplica_a || 'productos'}"]`).checked = true;
        form.minimo_productos.value = p?.minimo_productos ?? 2;
        form.aplicar_mayor_valor.checked = p ? !!Number(p.aplicar_mayor_valor) : false;
        form.fecha_inicio.value = toLocalInput(p?.fecha_inicio);
        form.fecha_fin.value = toLocalInput(p?.fecha_fin);
        form.activa.checked = p ? !!Number(p.activa) : true;
        renderPickers(p?.productos || [], p?.categorias || []);
        syncTipo();
        syncAplica();
        modal.classList.add('open');
        document.body.classList.add('menu-open');
        setTimeout(() => form.nombre.focus(), 50);
    }

    function closeForm() {
        modal.classList.remove('open');
        document.body.classList.remove('menu-open');
    }

    form.addEventListener('submit', async e => {
        e.preventDefault();
        const tipo = form.querySelector('input[name="tipo"]:checked').value;
        const aplica = form.querySelector('input[name="aplica_a"]:checked').value;
        const productos = [...$('p-prod-list').querySelectorAll('input:checked')].map(c => Number(c.value));
        const categorias = [...$('p-cat-list').querySelectorAll('input:checked')].map(c => c.value);
        const valor = TIPOS[tipo].valor ? parseFloat(form.valor.value) : null;

        const problems = [];
        if (!form.nombre.value.trim()) problems.push('Escribe un nombre.');
        if (TIPOS[tipo].valor && !(valor > 0)) problems.push('Indica el valor del descuento.');
        if (TIPOS[tipo].valor === '%' && valor > 100) problems.push('El porcentaje no puede pasar de 100.');
        if (aplica === 'productos' && !productos.length) problems.push('Selecciona al menos un producto.');
        if (aplica === 'categorias' && !categorias.length) problems.push('Selecciona al menos un área.');
        if (form.fecha_inicio.value && form.fecha_fin.value && form.fecha_fin.value < form.fecha_inicio.value) problems.push('La fecha final es anterior a la inicial.');
        if (problems.length) { Swal.fire({ icon: 'warning', title: 'Revisa la promoción', html: problems.map(esc).join('<br>') }); return; }

        const id = form.elements.promo_id.value;
        const data = {
            nombre: form.nombre.value.trim(),
            descripcion: form.descripcion.value.trim(),
            tipo,
            valor,
            aplica_a: aplica,
            activa: form.activa.checked ? 1 : 0,
            fecha_inicio: form.fecha_inicio.value || null,
            fecha_fin: form.fecha_fin.value || null,
            prioridad: form.prioridad.value || 0,
            aplicar_mayor_valor: form.aplicar_mayor_valor.checked ? 1 : 0,
            minimo_productos: form.minimo_productos.value || 1,
            productos: aplica === 'productos' ? productos : [],
            categorias: aplica === 'categorias' ? categorias : [],
        };
        if (id) data.id = Number(id);

        const btn = $('p-save');
        btn.disabled = true;
        try {
            const r = await post(id ? 'update' : 'create', data, true);
            if (r.status === 'ok') {
                closeForm();
                toast('success', id ? 'Promoción actualizada' : 'Promoción creada');
                load();
            } else {
                Swal.fire({ icon: 'error', title: 'No se pudo guardar', text: r.msg || '' });
            }
        } catch (err) {
            Swal.fire({ icon: 'error', title: 'Error de conexión' });
        } finally {
            btn.disabled = false;
        }
    });

    async function toggle(id, input) {
        input.disabled = true;
        try {
            const r = await post('toggle', { id });
            r.status === 'ok' ? toast('success', input.checked ? 'Promoción activada' : 'Promoción desactivada') : (Swal.fire({ icon: 'error', title: 'No se pudo cambiar', text: r.msg || '' }), input.checked = !input.checked);
        } catch (e) { input.checked = !input.checked; }
        input.disabled = false;
        load();
    }

    async function remove(p) {
        const ok = await Swal.fire({
            icon: 'warning', title: `¿Eliminar "${p.nombre}"?`, text: 'Si solo quieres pausarla, desactívala con el interruptor.',
            showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: 'rgb(244 63 94)',
        });
        if (!ok.isConfirmed) return;
        const r = await post('delete', { id: p.id });
        r.status === 'ok' ? toast('success', 'Promoción eliminada') : Swal.fire({ icon: 'error', title: 'No se pudo eliminar', text: r.msg || '' });
        load();
    }

    // ── Eventos ──
    root.addEventListener('click', e => {
        const s = e.target.closest('[data-state]');
        if (s) { state = s.dataset.state; renderStates(); renderGrid(); return; }
        const b = e.target.closest('[data-act]');
        if (!b) return;
        const p = promos.find(x => String(x.id) === b.dataset.id);
        if (!p) return;
        b.dataset.act === 'edit' ? openForm(p.id) : remove(p);
    });
    root.addEventListener('change', e => {
        const t = e.target.closest('[data-toggle]');
        if (t) toggle(Number(t.dataset.toggle), t);
    });
    $('p-new')?.addEventListener('click', () => openForm(null));
    $('p-search').addEventListener('input', e => { query = e.target.value.trim().toLowerCase(); renderGrid(); });
    $('p-tipo').addEventListener('change', e => { tipoFilter = e.target.value; renderGrid(); });

    form.addEventListener('change', e => {
        if (e.target.name === 'tipo') syncTipo();
        if (e.target.name === 'aplica_a') syncAplica();
        if (e.target.name === 'productos[]') updateProdCount();
    });
    $('p-prod-search').addEventListener('input', e => {
        const q = e.target.value.trim().toLowerCase();
        $('p-prod-list').querySelectorAll('label').forEach(l => { l.hidden = q && !l.dataset.name.includes(q); });
    });

    modal.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', closeForm));
    modal.addEventListener('click', e => { if (e.target === modal) closeForm(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && modal.classList.contains('open')) closeForm(); });

    load();
})();
