/**
 * usuarios.js — Gestión de usuarios (views/usuarios.php).
 * API: controllers/usuarios.php
 */
(function () {
    const root = document.getElementById('users');
    if (!root) return;

    const can = JSON.parse(root.dataset.can || '{}');
    const API = 'controllers/usuarios.php';
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // Apariencia por rol
    const ROLE = {
        administrador: { label: 'Administrador', icon: 'bi-shield-lock', tone: '--c-violet', tag: 'violet' },
        cajero:        { label: 'Cajero',        icon: 'bi-cash-coin',   tone: '--c-emerald', tag: 'ok' },
        mesero:        { label: 'Mesero',        icon: 'bi-person-badge', tone: '--c-sky',    tag: 'sky' },
        cocinero:      { label: 'Cocinero',      icon: 'bi-fire',        tone: '--c-orange',  tag: 'cocina' },
        bartender:     { label: 'Bartender',     icon: 'bi-cup-straw',   tone: '--c-cyan',    tag: 'bar' },
        antojitos:     { label: 'Antojitos',     icon: 'bi-sunrise',     tone: '--c-yellow',  tag: 'desayunos' },
    };
    const role = name => ROLE[String(name || '').toLowerCase()] || { label: name || 'Sin rol', icon: 'bi-person', tone: '--accent-500', tag: '' };

    let users = [];
    let roles = [];
    let passMin = 8;
    let filter = 'todos';
    let query = '';

    // ── Utilidades ──
    const initials = n => String(n || '?').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase();
    function lastLogin(ts) {
        if (!ts) return 'Nunca';
        const d = new Date(ts.replace(' ', 'T'));
        const days = Math.floor((Date.now() - d) / 86400000);
        if (days <= 0) return 'Hoy ' + d.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
        if (days === 1) return 'Ayer';
        if (days < 30) return `Hace ${days} días`;
        return d.toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' });
    }
    function toast(icon, title) {
        Swal.fire({ toast: true, position: 'top-end', icon, title, timer: 2600, timerProgressBar: true, showConfirmButton: false });
    }
    async function api(body) {
        const r = await fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(body) });
        const json = await r.json().catch(() => ({ success: false, message: 'Respuesta inválida del servidor' }));
        return json;
    }

    // ── Render ──
    function renderStats() {
        const active = users.filter(u => u.activo);
        const count = r => active.filter(u => u.rol === r).length;
        const stats = [
            ['--c-sky', 'bi-people', users.length, 'Usuarios'],
            ['--c-emerald', 'bi-person-check', active.length, 'Activos'],
            ['--c-violet', 'bi-shield-lock', count('administrador'), 'Administradores'],
            ['--k-500', 'bi-person-dash', users.length - active.length, 'Inactivos'],
        ];
        $('u-stats').innerHTML = stats.map(([tone, icon, n, label]) => `
            <div class="mg-stat" style="--tone: var(${tone})">
                <span class="mg-stat-icon"><i class="bi ${icon}"></i></span>
                <div><b>${n}</b><span>${label}</span></div>
            </div>`).join('');
    }

    function renderFilters() {
        const counts = {};
        users.forEach(u => { counts[u.rol] = (counts[u.rol] || 0) + 1; });
        const chips = [['todos', 'Todos', users.length], ...roles.filter(r => counts[r.nombre]).map(r => [r.nombre, role(r.nombre).label, counts[r.nombre]]), ['inactivos', 'Inactivos', users.filter(u => !u.activo).length]];
        $('u-filters').innerHTML = chips.map(([key, label, n]) =>
            `<button type="button" class="mg-chip" data-filter="${esc(key)}" aria-pressed="${filter === key}">${esc(label)} <span class="n">${n}</span></button>`).join('');
    }

    function visible(u) {
        if (filter === 'inactivos' && u.activo) return false;
        if (filter !== 'todos' && filter !== 'inactivos' && u.rol !== filter) return false;
        if (query && !`${u.nombre_completo} ${u.username} ${u.email || ''}`.toLowerCase().includes(query)) return false;
        return true;
    }

    function renderList() {
        const list = users.filter(visible);
        const head = `
            <div class="urow is-head" role="row">
                <span>Usuario</span><span>Correo</span><span>Rol</span><span>Estado</span><span>Último acceso</span><span></span>
            </div>`;
        if (!list.length) {
            $('u-list').innerHTML = head + '<div class="mg-empty"><i class="bi bi-person-x"></i>No hay usuarios con ese filtro</div>';
            return;
        }
        $('u-list').innerHTML = head + list.map(u => {
            const r = role(u.rol);
            const actions = [];
            if (can.editar) {
                actions.push(`<button type="button" class="mg-icon is-edit" data-act="edit" data-id="${u.id}" title="Editar" aria-label="Editar a ${esc(u.nombre_completo)}"><i class="bi bi-pencil"></i></button>`);
                actions.push(`<button type="button" class="mg-icon is-warn" data-act="reset" data-id="${u.id}" title="Restablecer contraseña" aria-label="Restablecer contraseña"><i class="bi bi-key"></i></button>`);
                if (!u.es_yo) {
                    actions.push(u.activo
                        ? `<button type="button" class="mg-icon is-del" data-act="toggle" data-id="${u.id}" title="Desactivar" aria-label="Desactivar"><i class="bi bi-person-slash"></i></button>`
                        : `<button type="button" class="mg-icon is-ok" data-act="toggle" data-id="${u.id}" title="Activar" aria-label="Activar"><i class="bi bi-person-check"></i></button>`);
                }
            }
            if (can.eliminar && !u.es_yo) {
                actions.push(`<button type="button" class="mg-icon is-del" data-act="delete" data-id="${u.id}" title="Eliminar" aria-label="Eliminar"><i class="bi bi-trash"></i></button>`);
            }
            return `
            <div class="urow ${u.activo ? '' : 'is-off'}" role="row">
                <div class="uwho">
                    <span class="uavatar" style="--tone: var(${r.tone})">${esc(initials(u.nombre_completo))}</span>
                    <div style="min-width:0">
                        <div class="uname">${esc(u.nombre_completo)} ${u.es_yo ? '<span class="tag tag--sky">Tú</span>' : ''}</div>
                        <div class="usub">@${esc(u.username)}</div>
                    </div>
                </div>
                <div class="ucell u-mail"><span class="urow-label">Correo: </span>${u.email ? esc(u.email) : '<span style="color:rgb(var(--k-500))">Sin correo</span>'}</div>
                <div class="u-role"><span class="tag tag--${r.tag}"><i class="bi ${r.icon}"></i>${esc(r.label)}</span></div>
                <div class="u-state">${u.activo ? '<span class="tag tag--ok"><i class="bi bi-circle-fill" style="font-size:.45rem"></i>Activo</span>' : '<span class="tag tag--off">Inactivo</span>'}</div>
                <div class="ucell u-last"><span class="urow-label">Último acceso: </span>${esc(lastLogin(u.ultimo_login))}</div>
                <div class="uactions">${actions.join('')}</div>
            </div>`;
        }).join('');
    }

    function render() { renderStats(); renderFilters(); renderList(); }

    async function load() {
        try {
            const r = await fetch(API + '?_=' + Date.now(), { headers: { Accept: 'application/json' }, cache: 'no-store' });
            const json = await r.json();
            if (!json.success) throw new Error(json.message);
            users = json.usuarios; roles = json.roles; passMin = json.password_min || 8;
            render();
        } catch (e) {
            $('u-list').innerHTML = `<div class="mg-empty"><i class="bi bi-exclamation-triangle"></i>${esc(e.message || 'No se pudieron cargar los usuarios')}</div>`;
        }
    }

    // ── Modal ──
    const form = $('u-form');
    const modal = $('u-modal');

    function clearErrors() {
        form.querySelectorAll('[data-error]').forEach(e => { e.textContent = ''; });
        form.querySelectorAll('.is-invalid').forEach(e => e.classList.remove('is-invalid'));
    }
    function showErrors(errors) {
        Object.entries(errors || {}).forEach(([field, msg]) => {
            const slot = form.querySelector(`[data-error="${field}"]`);
            if (slot) slot.textContent = msg;
            form.querySelector(`[name="${field}"]`)?.classList.add('is-invalid');
        });
    }

    function openForm(user) {
        clearErrors();
        form.reset();
        const editing = !!user;
        $('u-modal-title').textContent = editing ? `Editar a ${user.nombre_completo}` : 'Nuevo usuario';
        form.elements.user_id.value = editing ? user.id : '';
        form.nombre_completo.value = user?.nombre_completo || '';
        form.username.value = user?.username || '';
        form.email.value = user?.email || '';
        $('u-roles').innerHTML = roles.map(r => {
            const ro = role(r.nombre);
            const checked = editing ? user.rol_id === Number(r.id) : r.nombre === 'mesero';
            return `<label title="${esc(r.descripcion || '')}"><input type="radio" name="rol_id" value="${r.id}" ${checked ? 'checked' : ''}><i class="bi ${ro.icon}"></i>${esc(ro.label)}</label>`;
        }).join('');
        $('u-pass-title').textContent = editing ? 'Cambiar contraseña (opcional)' : 'Contraseña';
        $('u-pass-req').hidden = editing;
        $('u-pass-hint').textContent = editing ? 'Déjala vacía para conservar la actual' : `Mínimo ${passMin} caracteres`;
        modal.classList.add('open');
        document.body.classList.add('menu-open');
        setTimeout(() => form.nombre_completo.focus(), 50);
    }

    function closeForm() {
        modal.classList.remove('open');
        document.body.classList.remove('menu-open');
    }

    form.addEventListener('submit', async e => {
        e.preventDefault();
        clearErrors();
        const editing = !!form.elements.user_id.value;
        const pass = form.password.value;
        if (pass !== $('u-pass2').value) {
            showErrors({ password2: 'Las contraseñas no coinciden' });
            $('u-pass2').classList.add('is-invalid');
            return;
        }
        const body = {
            action: editing ? 'update' : 'create',
            id: editing ? Number(form.elements.user_id.value) : undefined,
            nombre_completo: form.nombre_completo.value,
            username: form.username.value,
            email: form.email.value,
            rol_id: Number(form.querySelector('input[name="rol_id"]:checked')?.value || 0),
            password: pass,
        };
        const btn = $('u-save');
        btn.disabled = true;
        try {
            const r = await api(body);
            if (r.success) {
                closeForm();
                toast('success', editing ? 'Usuario actualizado' : 'Usuario creado');
                load();
            } else {
                showErrors(r.errors);
                if (!r.errors) Swal.fire({ icon: 'error', title: 'No se pudo guardar', text: r.message || '' });
            }
        } catch (err) {
            Swal.fire({ icon: 'error', title: 'Error de conexión' });
        } finally {
            btn.disabled = false;
        }
    });

    // ── Acciones de fila ──
    async function toggleUser(u) {
        const off = u.activo;
        const ok = await Swal.fire({
            icon: off ? 'warning' : 'question',
            title: off ? `¿Desactivar a ${u.nombre_completo}?` : `¿Activar a ${u.nombre_completo}?`,
            text: off ? 'No podrá iniciar sesión y se cerrarán sus sesiones abiertas. Su historial se conserva.' : 'Podrá volver a iniciar sesión.',
            showCancelButton: true, confirmButtonText: off ? 'Desactivar' : 'Activar', cancelButtonText: 'Cancelar',
            confirmButtonColor: off ? 'rgb(244 63 94)' : 'rgb(16 185 129)',
        });
        if (!ok.isConfirmed) return;
        const r = await api({ action: 'toggle', id: u.id });
        r.success ? toast('success', r.message) : Swal.fire({ icon: 'error', title: 'No se pudo', text: r.message });
        load();
    }

    async function resetPassword(u) {
        const ok = await Swal.fire({
            icon: 'question', title: `¿Restablecer la contraseña de ${u.nombre_completo}?`,
            text: 'Se generará una contraseña temporal y se cerrarán sus sesiones abiertas.',
            showCancelButton: true, confirmButtonText: 'Restablecer', cancelButtonText: 'Cancelar',
        });
        if (!ok.isConfirmed) return;
        const r = await api({ action: 'reset_password', id: u.id });
        if (!r.success) { Swal.fire({ icon: 'error', title: 'No se pudo', text: r.message }); return; }
        await Swal.fire({
            icon: 'success', title: 'Contraseña temporal',
            html: `<p style="margin-bottom:10px">Entrégala a <b>${esc(u.nombre_completo)}</b>. Solo se muestra esta vez.</p>
                   <div style="display:flex;gap:8px;justify-content:center;align-items:center">
                     <code id="tmp-pass" style="padding:10px 14px;border-radius:8px;background:rgb(var(--k-900));font-size:1.2rem;letter-spacing:.06em;user-select:all">${esc(r.password)}</code>
                   </div>`,
            showDenyButton: !!navigator.clipboard, denyButtonText: 'Copiar', denyButtonColor: 'rgb(var(--accent-600))',
            confirmButtonText: 'Listo',
            preDeny: () => navigator.clipboard.writeText(r.password).then(() => { toast('success', 'Copiada'); return false; }).catch(() => false),
        });
    }

    async function deleteUser(u) {
        const ok = await Swal.fire({
            icon: 'warning', title: `¿Eliminar a ${u.nombre_completo}?`,
            text: 'Solo se pueden eliminar usuarios sin historial. Esta acción no se puede deshacer.',
            showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', confirmButtonColor: 'rgb(244 63 94)',
        });
        if (!ok.isConfirmed) return;
        const r = await api({ action: 'delete', id: u.id });
        if (r.success) { toast('success', 'Usuario eliminado'); load(); return; }
        const result = await Swal.fire({
            icon: 'info', title: 'No se puede eliminar', text: r.message,
            showCancelButton: !!r.history && u.activo, confirmButtonText: r.history && u.activo ? 'Desactivar' : 'Entendido', cancelButtonText: 'Cancelar',
        });
        if (result.isConfirmed && r.history && u.activo) {
            const t = await api({ action: 'toggle', id: u.id });
            t.success ? toast('success', t.message) : Swal.fire({ icon: 'error', title: 'No se pudo', text: t.message });
            load();
        }
    }

    // ── Eventos ──
    root.addEventListener('click', e => {
        const f = e.target.closest('[data-filter]');
        if (f) { filter = f.dataset.filter; renderFilters(); renderList(); return; }
        const b = e.target.closest('[data-act]');
        if (!b) return;
        const u = users.find(x => x.id === Number(b.dataset.id));
        if (!u) return;
        ({ edit: () => openForm(u), toggle: () => toggleUser(u), reset: () => resetPassword(u), delete: () => deleteUser(u) })[b.dataset.act]?.();
    });
    $('u-new')?.addEventListener('click', () => openForm(null));
    $('u-search').addEventListener('input', e => { query = e.target.value.trim().toLowerCase(); renderList(); });
    modal.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', closeForm));
    modal.addEventListener('click', e => { if (e.target === modal) closeForm(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && modal.classList.contains('open')) closeForm(); });

    load();
})();
