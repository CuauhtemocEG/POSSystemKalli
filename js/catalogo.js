/**
 * catalogo.js — Catálogo de productos (views/productos.php).
 *
 * Lectura:  api/productController/api.php?action=get_products | get_variedades
 * Guardado: api/productController/crud.php  (FormData: action=add|edit|delete, …)
 *   variedades = JSON [{ nombre, obligatorio, orden, opciones: [{ nombre, precio_adicional }] }]
 */
(function () {
    const root = document.getElementById('catalog');
    if (!root) return;

    const can = JSON.parse(root.dataset.can || '{}');
    const tipos = JSON.parse(root.dataset.tipos || '[]');
    const limits = window.PRODUCT_IMAGE_LIMITS || { mb: 20, types: ['jpg', 'jpeg', 'png', 'gif', 'webp'] };
    const READ = 'api/productController/api.php';
    const WRITE = 'api/productController/crud.php';
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const money = v => '$' + (Number(v) || 0).toLocaleString((window.APP_CONFIG || {}).locale || 'es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const AREAS = {
        comidas:   { label: 'Cocina',    icon: 'bi-fire',      tag: 'cocina' },
        bebidas:   { label: 'Bar',       icon: 'bi-cup-straw', tag: 'bar' },
        desayunos: { label: 'Desayunos', icon: 'bi-sunrise',   tag: 'desayunos' },
    };

    let products = [];
    let area = '';
    let tipo = '';
    let query = '';

    function toast(icon, title) {
        Swal.fire({ toast: true, position: 'top-end', icon, title, timer: 2600, timerProgressBar: true, showConfirmButton: false });
    }

    // ── Render ──
    function renderStats() {
        const withVar = products.filter(p => Number(p.tiene_variedades) === 1).length;
        const noImg = products.filter(p => !p.imagen).length;
        const avg = products.length ? products.reduce((s, p) => s + Number(p.precio), 0) / products.length : 0;
        const stats = [
            ['--c-sky', 'bi-box-seam', products.length, 'Productos'],
            ['--c-violet', 'bi-grid-3x3-gap', tipos.length, 'Categorías'],
            ['--c-amber', 'bi-sliders', withVar, 'Con variedades'],
            ['--c-emerald', 'bi-tag', money(avg), 'Precio promedio'],
            ['--k-500', 'bi-image', noImg, 'Sin foto'],
        ];
        $('c-stats').innerHTML = stats.map(([tone, icon, n, label]) => `
            <div class="mg-stat" style="--tone: var(${tone})">
                <span class="mg-stat-icon"><i class="bi ${icon}"></i></span>
                <div><b>${n}</b><span>${label}</span></div>
            </div>`).join('');
    }

    function renderAreas() {
        const count = a => products.filter(p => p.categoria === a).length;
        const chips = [['', 'Todas', products.length, 'bi-grid'], ...Object.entries(AREAS).map(([k, v]) => [k, v.label, count(k), v.icon])];
        $('c-areas').innerHTML = chips.map(([k, label, n, icon]) =>
            `<button type="button" class="mg-chip" data-area="${k}" aria-pressed="${area === k}"><i class="bi ${icon}"></i>${label} <span class="n">${n}</span></button>`).join('');
    }

    function visible(p) {
        if (area && p.categoria !== area) return false;
        if (tipo && String(p.type) !== tipo) return false;
        if (query && !`${p.nombre} ${p.descripcion || ''} ${p.categoria_nombre || ''}`.toLowerCase().includes(query)) return false;
        return true;
    }

    function renderGrid() {
        const list = products.filter(visible);
        if (!list.length) {
            $('c-grid').innerHTML = `<div class="mg-empty"><i class="bi bi-box-seam"></i>${products.length ? 'No hay productos con ese filtro' : 'Aún no hay productos'}</div>`;
            return;
        }
        $('c-grid').innerHTML = list.map(p => {
            const a = AREAS[p.categoria] || { label: p.categoria, icon: 'bi-box', tag: '' };
            const actions = [];
            if (can.editar) actions.push(`<button type="button" class="mg-icon is-edit" data-act="edit" data-id="${p.id}" title="Editar" aria-label="Editar ${esc(p.nombre)}"><i class="bi bi-pencil"></i></button>`);
            if (can.eliminar) actions.push(`<button type="button" class="mg-icon is-del" data-act="delete" data-id="${p.id}" title="Eliminar" aria-label="Eliminar ${esc(p.nombre)}"><i class="bi bi-trash"></i></button>`);
            return `
            <article class="pcard">
                <div class="pcard-media">
                    ${p.imagen ? `<img src="assets/img/${esc(p.imagen)}" alt="" loading="lazy" onerror="this.replaceWith(Object.assign(document.createElement('i'),{className:'bi bi-image'}))">` : '<i class="bi bi-image"></i>'}
                    <span class="tag tag--${a.tag}"><i class="bi ${a.icon}"></i>${esc(a.label)}</span>
                </div>
                <div class="pcard-body">
                    <div class="pcard-name">${esc(p.nombre)}</div>
                    ${p.descripcion ? `<div class="pcard-desc">${esc(p.descripcion)}</div>` : ''}
                    <div class="pcard-meta">
                        ${p.categoria_nombre ? `<span class="tag">${esc(p.categoria_nombre)}</span>` : ''}
                        ${Number(p.tiene_variedades) === 1 ? '<span class="tag tag--warn"><i class="bi bi-sliders"></i>Variedades</span>' : ''}
                    </div>
                </div>
                <div class="pcard-foot">
                    <span class="pcard-price">${money(p.precio)}</span>
                    <div class="pcard-actions">${actions.join('')}</div>
                </div>
            </article>`;
        }).join('');
    }

    function render() { renderStats(); renderAreas(); renderGrid(); }

    async function load() {
        try {
            const r = await fetch(`${READ}?action=get_products&limit=1000&_=${Date.now()}`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            const json = await r.json();
            if (!json.success) throw new Error(json.message);
            products = json.products || [];
            render();
        } catch (e) {
            $('c-grid').innerHTML = `<div class="mg-empty"><i class="bi bi-exclamation-triangle"></i>No se pudo cargar el catálogo</div>`;
        }
    }

    // ── Modal ──
    const form = $('c-form');
    const modal = $('c-modal');
    let groupSeq = 0;

    function setPreview(file) {
        const img = $('c-drop-img');
        if (file) {
            img.src = URL.createObjectURL(file);
            img.hidden = false;
            $('c-drop-empty').hidden = true;
            $('c-drop-remove').hidden = false;
        } else {
            img.hidden = true;
            img.removeAttribute('src');
            $('c-drop-empty').hidden = false;
            $('c-drop-remove').hidden = true;
        }
    }

    function showCurrentImage(name) {
        const img = $('c-drop-img');
        if (name) {
            img.src = 'assets/img/' + name;
            img.hidden = false;
            $('c-drop-empty').hidden = true;
        } else {
            setPreview(null);
        }
        $('c-drop-remove').hidden = true;
    }

    function validateImage(file) {
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (!limits.types.includes(ext)) return `Formato no permitido. Usa: ${limits.types.join(', ')}`;
        if (file.size > limits.mb * 1024 * 1024) return `La imagen supera ${limits.mb} MB`;
        return null;
    }

    // Variedades
    function optionRow(opt = {}) {
        const row = document.createElement('div');
        row.className = 'vopt';
        row.innerHTML = `
            <input class="mg-input opt-name" placeholder="Opción (p. ej. Verde)" value="${esc(opt.nombre || '')}" aria-label="Nombre de la opción">
            <div class="mg-prefix"><span>+$</span><input class="mg-input opt-price" type="number" min="0" step="0.01" placeholder="0.00" value="${opt.precio_adicional && Number(opt.precio_adicional) ? esc(opt.precio_adicional) : ''}" aria-label="Precio adicional" style="padding-left:32px"></div>
            <button type="button" class="mg-icon is-del" data-remove-opt aria-label="Quitar opción"><i class="bi bi-x-lg"></i></button>`;
        return row;
    }

    function addGroup(group = {}) {
        groupSeq++;
        const el = document.createElement('div');
        el.className = 'vgroup';
        el.innerHTML = `
            <div class="vgroup-head">
                <input class="mg-input grp-name" placeholder="Grupo (p. ej. Tipo de salsa)" value="${esc(group.nombre || '')}" aria-label="Nombre del grupo">
                <label class="vgroup-check"><input type="checkbox" class="grp-required" ${group.obligatorio === undefined || Number(group.obligatorio) ? 'checked' : ''}> Obligatorio</label>
                <button type="button" class="mg-icon is-del" data-remove-group aria-label="Quitar grupo"><i class="bi bi-trash"></i></button>
            </div>
            <div class="grp-options" style="display:flex;flex-direction:column;gap:6px"></div>
            <button type="button" class="mg-btn mg-btn--ghost" data-add-opt style="min-height:36px;font-size:.8rem"><i class="bi bi-plus"></i> Agregar opción</button>`;
        const opts = el.querySelector('.grp-options');
        (group.opciones && group.opciones.length ? group.opciones : [{}, {}]).forEach(o => opts.appendChild(optionRow(o)));
        $('c-groups').appendChild(el);
        return el;
    }

    function collectVarieties() {
        if (!$('c-has-var').checked) return [];
        return [...$('c-groups').querySelectorAll('.vgroup')].map((g, i) => ({
            nombre: g.querySelector('.grp-name').value.trim(),
            obligatorio: g.querySelector('.grp-required').checked ? 1 : 0,
            orden: i + 1,
            opciones: [...g.querySelectorAll('.vopt')].map(o => ({
                nombre: o.querySelector('.opt-name').value.trim(),
                precio_adicional: parseFloat(o.querySelector('.opt-price').value) || 0,
            })).filter(o => o.nombre),
        })).filter(g => g.nombre && g.opciones.length);
    }

    async function openForm(product) {
        form.reset();
        $('c-groups').innerHTML = '';
        groupSeq = 0;
        const editing = !!product;
        $('c-modal-title').textContent = editing ? `Editar: ${product.nombre}` : 'Nuevo producto';
        form.elements.id.value = editing ? product.id : '';
        form.elements.action.value = editing ? 'edit' : 'add';
        form.nombre.value = product?.nombre || '';
        form.precio.value = product?.precio || '';
        form.type.value = product?.type || (tipo || '');
        form.querySelector(`input[name="categoria"][value="${product?.categoria || area || 'comidas'}"]`)?.click();
        form.descripcion.value = product?.descripcion || '';
        $('c-drop-hint').textContent = `${limits.types.join(', ').toUpperCase()} · hasta ${limits.mb} MB`;
        showCurrentImage(product?.imagen || null);

        const hasVar = editing && Number(product.tiene_variedades) === 1;
        $('c-has-var').checked = hasVar;
        $('c-var-box').hidden = !hasVar;
        if (hasVar) {
            try {
                const r = await fetch(`${READ}?action=get_variedades&producto_id=${product.id}&_=${Date.now()}`);
                const json = await r.json();
                (json.variedades || []).forEach(g => addGroup(g));
            } catch (e) { toast('error', 'No se pudieron cargar las variedades'); }
        }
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
        if (!form.nombre.value.trim() || form.precio.value === '' || !form.type.value) {
            Swal.fire({ icon: 'warning', title: 'Faltan datos', text: 'Nombre, precio y categoría son obligatorios.' });
            return;
        }
        const variedades = collectVarieties();
        if ($('c-has-var').checked && !variedades.length) {
            Swal.fire({ icon: 'warning', title: 'Variedades incompletas', text: 'Agrega al menos un grupo con nombre y una opción, o desactiva las variedades.' });
            return;
        }
        const fd = new FormData(form);
        fd.set('tiene_variedades', variedades.length ? '1' : '0');
        if (variedades.length) fd.set('variedades', JSON.stringify(variedades));
        if (!$('c-image').files.length) fd.delete('imagen');

        const btn = $('c-save');
        btn.disabled = true;
        try {
            const r = await fetch(WRITE, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
            const json = await r.json();
            if (json.success) {
                closeForm();
                toast('success', form.elements.action.value === 'edit' ? 'Producto actualizado' : 'Producto creado');
                load();
            } else {
                Swal.fire({ icon: 'error', title: 'No se pudo guardar', text: json.message || '' });
            }
        } catch (err) {
            Swal.fire({ icon: 'error', title: 'Error de conexión' });
        } finally {
            btn.disabled = false;
        }
    });

    async function deleteProduct(p) {
        const ok = await Swal.fire({
            icon: 'warning', title: `¿Eliminar "${p.nombre}"?`, text: 'Se quitará del catálogo y del POS.',
            showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: 'rgb(244 63 94)',
        });
        if (!ok.isConfirmed) return;
        const fd = new FormData();
        fd.append('action', 'delete');
        fd.append('id', p.id);
        try {
            const r = await fetch(WRITE, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
            const json = await r.json();
            json.success ? toast('success', 'Producto eliminado') : Swal.fire({ icon: 'error', title: 'No se pudo eliminar', text: json.message || '' });
            load();
        } catch (e) { Swal.fire({ icon: 'error', title: 'Error de conexión' }); }
    }

    // ── Eventos ──
    root.addEventListener('click', e => {
        const a = e.target.closest('[data-area]');
        if (a) { area = a.dataset.area; renderAreas(); renderGrid(); return; }
        const b = e.target.closest('[data-act]');
        if (!b) return;
        const p = products.find(x => String(x.id) === b.dataset.id);
        if (!p) return;
        b.dataset.act === 'edit' ? openForm(p) : deleteProduct(p);
    });
    $('c-new')?.addEventListener('click', () => openForm(null));
    $('c-search').addEventListener('input', e => { query = e.target.value.trim().toLowerCase(); renderGrid(); });
    $('c-tipo').addEventListener('change', e => { tipo = e.target.value; renderGrid(); });

    $('c-image').addEventListener('change', e => {
        const file = e.target.files[0];
        if (!file) return;
        const err = validateImage(file);
        if (err) { e.target.value = ''; Swal.fire({ icon: 'warning', title: 'Imagen no válida', text: err }); return; }
        setPreview(file);
    });
    $('c-drop-remove').addEventListener('click', e => { e.preventDefault(); $('c-image').value = ''; setPreview(null); });
    ['dragenter', 'dragover'].forEach(ev => $('c-drop').addEventListener(ev, () => $('c-drop').classList.add('is-over')));
    ['dragleave', 'drop'].forEach(ev => $('c-drop').addEventListener(ev, () => $('c-drop').classList.remove('is-over')));

    $('c-has-var').addEventListener('change', e => {
        $('c-var-box').hidden = !e.target.checked;
        if (e.target.checked && !$('c-groups').children.length) addGroup().querySelector('.grp-name').focus();
    });
    $('c-add-group').addEventListener('click', () => addGroup().querySelector('.grp-name').focus());
    $('c-groups').addEventListener('click', e => {
        if (e.target.closest('[data-remove-group]')) e.target.closest('.vgroup').remove();
        else if (e.target.closest('[data-remove-opt]')) {
            const g = e.target.closest('.vgroup');
            e.target.closest('.vopt').remove();
            if (!g.querySelector('.vopt')) g.querySelector('.grp-options').appendChild(optionRow());
        } else if (e.target.closest('[data-add-opt]')) {
            const row = optionRow();
            e.target.closest('.vgroup').querySelector('.grp-options').appendChild(row);
            row.querySelector('.opt-name').focus();
        }
    });

    modal.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', closeForm));
    modal.addEventListener('click', e => { if (e.target === modal) closeForm(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && modal.classList.contains('open')) closeForm(); });

    load();
})();
