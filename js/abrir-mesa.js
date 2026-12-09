/**
 * abrir-mesa.js — Selector "¿Cuántas personas?" para abrir una orden.
 *
 *   AbrirMesa.open({ mesaId, mesaNombre, paraLlevar, promosActivas, promociones })
 *       → hoja (móvil) / ventana (tablet y web), usado en Mesas
 *   AbrirMesa.mount(contenedor, { ... })
 *       → versión en línea, usada en el POS cuando la mesa no tiene orden
 *
 * Envía un formulario normal (POST) a controllers/nueva_orden.php con mesa_id y
 * numero_personas; ese controlador valida 1–99, evita órdenes duplicadas y
 * redirige al POS de la mesa.
 */
(function () {
    const MAX = 99;
    const QUICK = [1, 2, 3, 4, 5, 6, 7, 8];
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    let overlay = null;

    function build(opts, inline) {
        const user = (window.APP_CONFIG && window.APP_CONFIG.user) || {};
        const promos = (opts.promociones || []).slice(0, 3);
        let people = Math.min(MAX, Math.max(1, Number(opts.personas) || 2));

        const notes = [];
        if (opts.paraLlevar) {
            notes.push(`<div class="om-note om-note--warn"><i class="bi bi-bag"></i><span>Mesa <b>para llevar</b>: no se aplican promociones.</span></div>`);
        } else if (opts.promosActivas === false) {
            notes.push(`<div class="om-note om-note--warn"><i class="bi bi-tag"></i><span>Esta mesa tiene las <b>promociones desactivadas</b>.</span></div>`);
        } else if (promos.length) {
            notes.push(`<div class="om-note om-note--promo"><i class="bi bi-stars"></i><span>Promociones vigentes: ${promos.map(p => `<b>${esc(p.beneficio || '')}</b> ${esc(p.nombre)}`).join(' · ')}</span></div>`);
        }

        const el = document.createElement('form');
        el.className = 'om' + (inline ? ' om--inline' : '');
        el.method = 'post';
        el.action = 'controllers/nueva_orden.php';
        el.setAttribute('role', inline ? 'region' : 'dialog');
        el.setAttribute('aria-label', `Abrir ${opts.mesaNombre || 'mesa'}`);
        el.innerHTML = `
            <div class="om-head">
                <span class="om-icon"><i class="bi ${opts.paraLlevar ? 'bi-bag' : 'bi-grid-3x3-gap-fill'}"></i></span>
                <div>
                    <h2 class="om-title">Abrir ${esc(opts.mesaNombre || 'mesa')}</h2>
                    ${user.nombre ? `<div class="om-sub"><i class="bi bi-person-badge"></i> Atiende: ${esc(user.nombre)}</div>` : ''}
                </div>
                ${inline ? '<span></span>' : '<button type="button" class="om-close" data-om-close aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>'}
            </div>
            <div class="om-body">
                <div class="om-label" id="om-label-${opts.mesaId}">¿Cuántas personas?</div>
                <div class="om-people" role="group" aria-labelledby="om-label-${opts.mesaId}">
                    ${QUICK.map(n => `<button type="button" data-n="${n}" aria-pressed="false">${n}</button>`).join('')}
                </div>
                <div class="om-stepper">
                    <span>Otra cantidad</span>
                    <div class="om-stepper-ctrl">
                        <button type="button" data-step="-1" aria-label="Una persona menos"><i class="bi bi-dash-lg"></i></button>
                        <span class="om-count" aria-live="polite"></span>
                        <button type="button" data-step="1" aria-label="Una persona más"><i class="bi bi-plus-lg"></i></button>
                    </div>
                </div>
                ${notes.length ? `<div class="om-info">${notes.join('')}</div>` : ''}
            </div>
            <div class="om-foot">
                <input type="hidden" name="mesa_id" value="${Number(opts.mesaId)}">
                <input type="hidden" name="numero_personas" value="">
                <button type="submit" class="om-submit"><i class="bi bi-check2-circle"></i><span></span><i class="bi bi-arrow-right"></i></button>
            </div>`;

        const countEl = el.querySelector('.om-count');
        const submitText = el.querySelector('.om-submit span');
        const minus = el.querySelector('[data-step="-1"]');
        const plus = el.querySelector('[data-step="1"]');

        function sync() {
            el.querySelectorAll('[data-n]').forEach(b => b.setAttribute('aria-pressed', String(Number(b.dataset.n) === people)));
            countEl.textContent = people;
            minus.disabled = people <= 1;
            plus.disabled = people >= MAX;
            el.numero_personas.value = people;
            submitText.textContent = `Abrir para ${people} ${people === 1 ? 'persona' : 'personas'}`;
        }

        el.addEventListener('click', e => {
            const quick = e.target.closest('[data-n]');
            if (quick) { people = Number(quick.dataset.n); sync(); return; }
            const step = e.target.closest('[data-step]');
            if (step) { people = Math.min(MAX, Math.max(1, people + Number(step.dataset.step))); sync(); }
        });

        el.addEventListener('submit', () => {
            const btn = el.querySelector('.om-submit');
            btn.disabled = true;
            btn.innerHTML = '<i class="bi bi-arrow-repeat is-spin"></i><span>Abriendo mesa…</span>';
            // El formulario se envía de forma normal: el servidor redirige al POS
        });

        sync();
        return el;
    }

    function close() {
        if (!overlay) return;
        overlay.remove();
        overlay = null;
        document.body.classList.remove('menu-open');
        document.removeEventListener('keydown', onKey);
    }

    function onKey(e) {
        if (e.key === 'Escape') close();
    }

    function open(opts) {
        close();
        overlay = document.createElement('div');
        overlay.className = 'om-overlay';
        const form = build(opts, false);
        overlay.appendChild(form);
        overlay.addEventListener('click', e => {
            if (e.target === overlay || e.target.closest('[data-om-close]')) close();
        });
        document.body.appendChild(overlay);
        document.body.classList.add('menu-open');
        document.addEventListener('keydown', onKey);
        form.querySelector('[aria-pressed="true"]')?.focus();
    }

    function mount(container, opts) {
        if (!container) return;
        container.replaceChildren(build(opts, true));
    }

    window.AbrirMesa = { open, close, mount };
})();
