/**
 * ticket-preview.js — Vista previa del ticket térmico (auditoría).
 *
 *   TicketPreview.open(ordenId)
 *
 * Pide a controllers/ticket_preview.php los MISMOS comandos ESC/POS que se envían a la
 * impresora y los interpreta para dibujarlos en un <canvas> con la resolución real
 * del papel (203 dpi: 576 puntos en 80 mm, 384 en 58 mm). Nada se imprime.
 *
 * Comandos soportados: ESC @, ESC a (alineación), ESC ! (modo), ESC E (negrita),
 * ESC - (subrayado), ESC d (avance), ESC 2/3 (interlineado), ESC * (imagen por columnas),
 * GS ! (tamaño), GS v 0 (imagen raster), GS V (corte), LF/CR.
 */
(function () {
    const DOTS = { 80: 576, 58: 384 };
    const CHAR_W = 12;            // Fuente A: 12 × 24 puntos
    const CHAR_H = 24;
    const MARGIN = 16;            // margen blanco alrededor del área imprimible (en puntos)
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    let overlay = null;

    // ── Intérprete ESC/POS → operaciones de dibujo ────────────
    function layout(bytes, width) {
        const ops = [];
        let y = 0;
        let st = reset();
        let line = [];               // elementos de la línea en curso
        let lineAlign = null;

        function reset() {
            return { align: 'left', bold: false, under: false, wide: 1, tall: 1, spacing: 30 };
        }

        function pushChar(ch) {
            if (lineAlign === null) lineAlign = st.align;
            line.push({ type: 'char', ch, w: CHAR_W * st.wide, h: CHAR_H * st.tall, bold: st.bold, under: st.under, wide: st.wide, tall: st.tall });
        }

        function flush(force) {
            if (!line.length) {
                if (force) y += st.spacing;
                lineAlign = null;
                return;
            }
            // El papel corta la línea si no cabe (como la impresora)
            const rows = [[]];
            let used = 0;
            for (const el of line) {
                if (used + el.w > width && rows[rows.length - 1].length) { rows.push([]); used = 0; }
                rows[rows.length - 1].push(el);
                used += el.w;
            }
            for (const row of rows) {
                const w = row.reduce((s, e) => s + e.w, 0);
                const h = Math.max(...row.map(e => e.h));
                let x = lineAlign === 'center' ? Math.floor((width - w) / 2) : lineAlign === 'right' ? width - w : 0;
                for (const el of row) {
                    ops.push({ ...el, x, y: y + h - el.h });
                    x += el.w;
                }
                y += Math.max(h + (row.some(e => e.type === 'char') ? 6 : 0), st.spacing);
            }
            line = [];
            lineAlign = null;
        }

        let i = 0;
        const n = bytes.length;
        const u8 = k => bytes[i + k] ?? 0;
        while (i < n) {
            const b = bytes[i];
            if (b === 0x0A) { flush(true); i++; continue; }
            if (b === 0x0D) { i++; continue; }
            if (b === 0x1B) {                       // ESC
                const c = u8(1);
                if (c === 0x40) { flush(false); st = reset(); i += 2; continue; }               // ESC @
                if (c === 0x61) { const v = u8(2) % 48; st.align = ['left', 'center', 'right'][v] || 'left'; if (!line.length) lineAlign = null; i += 3; continue; }
                if (c === 0x21) { const v = u8(2); st.bold = !!(v & 8); st.tall = v & 16 ? 2 : 1; st.wide = v & 32 ? 2 : 1; st.under = !!(v & 128); i += 3; continue; }
                if (c === 0x45) { st.bold = !!(u8(2) & 1); i += 3; continue; }                   // ESC E
                if (c === 0x2D) { st.under = (u8(2) % 48) > 0; i += 3; continue; }               // ESC -
                if (c === 0x64) { flush(false); y += st.spacing * u8(2); i += 3; continue; }     // ESC d
                if (c === 0x32) { st.spacing = 30; i += 2; continue; }                           // ESC 2
                if (c === 0x33) { st.spacing = u8(2); i += 3; continue; }                        // ESC 3
                if (c === 0x2A) {                                                                // ESC * m nL nH d…
                    const m = u8(2), cols = u8(3) + u8(4) * 256;
                    const dots24 = m === 32 || m === 33;
                    const per = dots24 ? 3 : 1;
                    const sx = (m === 0 || m === 32) ? 2 : 1;      // densidad simple = puntos al doble de ancho
                    const data = bytes.subarray(i + 5, i + 5 + cols * per);
                    if (lineAlign === null) lineAlign = st.align;
                    line.push({ type: 'cols', data, cols, per, sx, w: cols * sx, h: per * 8 });
                    i += 5 + cols * per;
                    continue;
                }
                i += 3;                              // comando desconocido: se ignora con su parámetro
                continue;
            }
            if (b === 0x1D) {                       // GS
                const c = u8(1);
                if (c === 0x21) { const v = u8(2); st.wide = ((v >> 4) & 7) + 1; st.tall = (v & 7) + 1; i += 3; continue; }
                if (c === 0x56) {                                                                // GS V corte
                    flush(false);
                    const m = u8(2);
                    ops.push({ type: 'cut', y: y + 18, partial: m === 1 || m === 49 });
                    y += 36;
                    i += (m === 65 || m === 66) ? 4 : 3;
                    continue;
                }
                if (c === 0x76 && u8(2) === 0x30) {                                              // GS v 0 m xL xH yL yH
                    const m = u8(3), wb = u8(4) + u8(5) * 256, h = u8(6) + u8(7) * 256;
                    const data = bytes.subarray(i + 8, i + 8 + wb * h);
                    const sx = (m & 1) ? 2 : 1, sy = (m & 2) ? 2 : 1;
                    flush(false);
                    const w = wb * 8 * sx;
                    const x = st.align === 'center' ? Math.floor((width - w) / 2) : st.align === 'right' ? width - w : 0;
                    ops.push({ type: 'raster', data, wb, h, sx, sy, x, y });
                    y += h * sy;
                    i += 8 + wb * h;
                    continue;
                }
                i += 3;
                continue;
            }
            if (b >= 0x20 && b < 0x7F) { pushChar(String.fromCharCode(b)); i++; continue; }
            if (b >= 0xA0) { pushChar(String.fromCharCode(b)); i++; continue; }   // Latin-1
            i++;                                     // otros controles se ignoran
        }
        flush(false);
        return { ops, height: y };
    }

    function draw(bytes, paperMm) {
        const width = DOTS[paperMm] || 576;
        const { ops, height } = layout(bytes, width);
        const canvas = document.createElement('canvas');
        canvas.width = width + MARGIN * 2;
        canvas.height = Math.max(200, height + MARGIN * 2);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.fillStyle = '#111';
        ctx.textBaseline = 'alphabetic';

        const probe = '20px "Courier New", Courier, monospace';
        ctx.font = probe;
        const glyphW = ctx.measureText('M').width || 12;

        for (const op of ops) {
            const ox = MARGIN + op.x, oy = MARGIN + op.y;
            if (op.type === 'char') {
                ctx.save();
                ctx.font = (op.bold ? 'bold ' : '') + probe;
                ctx.translate(ox, oy + op.h - 5 * op.tall);
                ctx.scale((CHAR_W * op.wide) / glyphW, op.tall * 1.08);
                ctx.fillText(op.ch, 0, 0);
                ctx.restore();
                if (op.under) ctx.fillRect(ox, oy + op.h - 2, op.w, 2);
            } else if (op.type === 'raster') {
                for (let r = 0; r < op.h; r++) {
                    for (let bx = 0; bx < op.wb; bx++) {
                        const byte = op.data[r * op.wb + bx];
                        if (!byte) continue;
                        for (let bit = 0; bit < 8; bit++) {
                            if (byte & (0x80 >> bit)) ctx.fillRect(ox + (bx * 8 + bit) * op.sx, oy + r * op.sy, op.sx, op.sy);
                        }
                    }
                }
            } else if (op.type === 'cols') {
                for (let c = 0; c < op.cols; c++) {
                    for (let k = 0; k < op.per; k++) {
                        const byte = op.data[c * op.per + k];
                        if (!byte) continue;
                        for (let bit = 0; bit < 8; bit++) {
                            if (byte & (0x80 >> bit)) ctx.fillRect(ox + c * op.sx, oy + k * 8 + bit, op.sx, 1);
                        }
                    }
                }
            } else if (op.type === 'cut') {
                ctx.save();
                ctx.strokeStyle = '#9ca3af';
                ctx.setLineDash([10, 8]);
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(0, oy);
                ctx.lineTo(canvas.width, oy);
                ctx.stroke();
                ctx.restore();
                ctx.save();
                ctx.font = '600 16px system-ui, sans-serif';
                ctx.fillStyle = '#9ca3af';
                const label = op.partial ? 'CORTE PARCIAL' : 'CORTE';
                const lw = ctx.measureText(label).width + 16;
                ctx.fillStyle = '#fff';
                ctx.fillRect((canvas.width - lw) / 2, oy - 11, lw, 22);
                ctx.fillStyle = '#9ca3af';
                ctx.fillText(label, (canvas.width - lw) / 2 + 8, oy + 6);
                ctx.restore();
            }
        }
        return canvas;
    }

    // ── Ventana ───────────────────────────────────────────────
    function fmtDate(s) {
        if (!s) return '—';
        const d = new Date(String(s).replace(' ', 'T'));
        return isNaN(d) ? s : d.toLocaleString(window.APP_CONFIG?.locale || 'es-MX', { dateStyle: 'short', timeStyle: 'short' });
    }

    function close() {
        if (!overlay) return;
        overlay.remove();
        overlay = null;
        document.body.classList.remove('menu-open');
        document.removeEventListener('keydown', onKey);
    }

    function onKey(e) { if (e.key === 'Escape') close(); }

    async function open(ordenId) {
        close();
        overlay = document.createElement('div');
        overlay.className = 'tp-overlay';
        overlay.innerHTML = `
            <div class="tp" role="dialog" aria-modal="true" aria-label="Vista previa del ticket">
                <div class="tp-head">
                    <span class="tp-icon"><i class="bi bi-receipt-cutoff"></i></span>
                    <div class="tp-heading">
                        <h2>Vista previa del ticket</h2>
                        <small class="tp-sub">Cargando…</small>
                    </div>
                    <button type="button" class="ui-btn ui-btn--icon" data-tp-close aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
                </div>
                <div class="tp-body"><div class="tp-paper is-loading"><i class="bi bi-arrow-repeat"></i></div></div>
                <div class="tp-foot">
                    <span class="tp-note"><i class="bi bi-shield-check"></i> Solo vista previa: no se envía a la impresora</span>
                    <button type="button" class="ui-btn ui-btn--primary" data-tp-save disabled><i class="bi bi-download"></i> Guardar imagen</button>
                </div>
            </div>`;
        overlay.addEventListener('click', e => {
            if (e.target === overlay || e.target.closest('[data-tp-close]')) close();
        });
        document.body.appendChild(overlay);
        document.body.classList.add('menu-open');
        document.addEventListener('keydown', onKey);

        const current = overlay;
        const paper = overlay.querySelector('.tp-paper');
        const sub = overlay.querySelector('.tp-sub');
        try {
            const res = await fetch('controllers/ticket_preview.php?orden_id=' + encodeURIComponent(ordenId), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            const data = await res.json().catch(() => ({}));
            if (current !== overlay) return;
            if (!res.ok || !data.success) throw new Error(data.error || 'No se pudo generar el ticket');

            const bin = atob(data.comandos);
            const bytes = new Uint8Array(bin.length);
            for (let k = 0; k < bin.length; k++) bytes[k] = bin.charCodeAt(k);
            const canvas = draw(bytes, data.ancho_papel);
            canvas.setAttribute('role', 'img');
            canvas.setAttribute('aria-label', 'Ticket de la orden ' + (data.orden.codigo || ordenId));
            paper.classList.remove('is-loading');
            paper.style.setProperty('--tp-w', data.ancho_papel === 58 ? '290px' : '380px');
            paper.replaceChildren(canvas);

            const o = data.orden;
            const estados = { abierta: 'Abierta (cuenta preliminar)', cerrada: 'Cobrada', cancelada: 'Cancelada' };
            sub.innerHTML = `<b>#${esc(o.codigo)}</b> · ${esc(o.mesa)} · ${esc(estados[o.estado] || o.estado)} · papel ${data.ancho_papel} mm`;
            overlay.querySelector('.tp-note').innerHTML = `<i class="bi bi-shield-check"></i> Abierta ${esc(fmtDate(o.creada_en))}${o.cerrada_en ? ' · cobrada ' + esc(fmtDate(o.cerrada_en)) : ''} · no se envía a la impresora`;

            const save = overlay.querySelector('[data-tp-save]');
            save.disabled = false;
            save.addEventListener('click', () => {
                const a = document.createElement('a');
                a.href = canvas.toDataURL('image/png');
                a.download = `ticket_${o.codigo || ordenId}.png`;
                document.body.appendChild(a);
                a.click();
                a.remove();
            });
        } catch (err) {
            if (current !== overlay) return;
            paper.classList.remove('is-loading');
            paper.classList.add('is-error');
            paper.innerHTML = `<i class="bi bi-exclamation-triangle"></i><span>${esc(err.message)}</span>`;
            sub.textContent = 'Error';
        }
    }

    window.TicketPreview = { open, close, render: draw };
})();
