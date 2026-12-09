<?php
/**
 * promociones.php — Promociones y descuentos automáticos.
 * API: api/promotionsController/api.php (+ productos.php, categorias.php)
 * Lógica: js/promociones.js · Estilos: assets/css/gestion.css
 */
$can = [
    'crear'    => hasPermission('promociones', 'crear'),
    'editar'   => hasPermission('promociones', 'editar'),
    'eliminar' => hasPermission('promociones', 'eliminar'),
];
?>
<link rel="stylesheet" href="<?= asset('css/gestion.css') ?>">

<section class="mg" id="promos" data-can='<?= htmlspecialchars(json_encode($can), ENT_QUOTES) ?>'>
    <div class="mg-bar">
        <label class="mg-search">
            <i class="bi bi-search"></i>
            <input id="p-search" type="search" placeholder="Buscar promoción…" autocomplete="off" aria-label="Buscar promociones">
        </label>
        <select class="mg-select" id="p-tipo" aria-label="Tipo">
            <option value="">Todos los tipos</option>
            <option value="2x1">2×1</option>
            <option value="3x2">3×2</option>
            <option value="descuento_porcentaje">Descuento %</option>
            <option value="descuento_fijo">Descuento fijo</option>
            <option value="descuento_personal">Descuento personal</option>
        </select>
        <?php if ($can['crear']): ?>
            <button type="button" class="mg-btn mg-btn--primary" id="p-new"><i class="bi bi-plus-lg"></i> Nueva promoción</button>
        <?php endif; ?>
    </div>

    <div class="mg-chips" id="p-states" role="group" aria-label="Estado"></div>

    <div class="mg-stats" id="p-stats"></div>

    <div class="mg-grid" id="p-grid" style="grid-template-columns:repeat(auto-fill,minmax(min(100%,340px),1fr))" aria-live="polite">
        <div class="mg-empty"><i class="bi bi-hourglass-split"></i>Cargando promociones…</div>
    </div>
</section>

<!-- Modal: crear / editar promoción -->
<div class="ui-modal" id="p-modal" role="dialog" aria-modal="true" aria-labelledby="p-modal-title">
    <form class="ui-modal-dialog" id="p-form" novalidate style="max-width:820px">
        <div class="ui-modal-header">
            <h2 id="p-modal-title">Nueva promoción</h2>
            <button type="button" class="mg-btn mg-btn--ghost mg-btn--icon" data-close aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="ui-modal-body">
            <input type="hidden" name="promo_id">
            <div class="mg-form">
                <div class="mg-section">Promoción</div>
                <div class="mg-field full">
                    <label for="p-nombre">Nombre <span class="req">*</span></label>
                    <input class="mg-input" id="p-nombre" name="nombre" maxlength="120" placeholder="Ej. 2×1 en pozole los martes" required>
                </div>
                <div class="mg-field full">
                    <label for="p-desc">Descripción</label>
                    <textarea class="mg-input" id="p-desc" name="descripcion" maxlength="500" placeholder="Cómo se aplica, condiciones…"></textarea>
                </div>

                <div class="mg-field full">
                    <label>Tipo de beneficio <span class="req">*</span></label>
                    <div class="mg-seg" role="radiogroup" aria-label="Tipo de beneficio">
                        <label><input type="radio" name="tipo" value="2x1" checked>2×1</label>
                        <label><input type="radio" name="tipo" value="3x2">3×2</label>
                        <label><input type="radio" name="tipo" value="descuento_porcentaje">% descuento</label>
                        <label><input type="radio" name="tipo" value="descuento_fijo">$ descuento</label>
                        <label><input type="radio" name="tipo" value="descuento_personal">Personal %</label>
                    </div>
                    <span class="mg-hint" id="p-tipo-hint"></span>
                </div>
                <div class="mg-field" id="p-valor-field" hidden>
                    <label for="p-valor" id="p-valor-label">Valor</label>
                    <div class="mg-prefix"><span id="p-valor-prefix">%</span><input class="mg-input" id="p-valor" name="valor" type="number" min="0" step="0.01" inputmode="decimal"></div>
                </div>
                <div class="mg-field">
                    <label for="p-prioridad">Prioridad</label>
                    <input class="mg-input" id="p-prioridad" name="prioridad" type="number" min="0" max="1000" value="10">
                    <span class="mg-hint">Si dos promociones aplican, gana la de mayor prioridad</span>
                </div>

                <div class="mg-section">¿A qué aplica?</div>
                <div class="mg-field full">
                    <div class="mg-seg" role="radiogroup" aria-label="Aplica a">
                        <label><input type="radio" name="aplica_a" value="productos" checked><i class="bi bi-box-seam"></i>Productos</label>
                        <label><input type="radio" name="aplica_a" value="categorias"><i class="bi bi-grid"></i>Áreas</label>
                        <label><input type="radio" name="aplica_a" value="todos"><i class="bi bi-stars"></i>Todo el menú</label>
                    </div>
                </div>
                <div class="mg-field full" id="p-prod-field">
                    <label class="mg-search" style="flex:none">
                        <i class="bi bi-search"></i>
                        <input id="p-prod-search" type="search" placeholder="Filtrar productos…" autocomplete="off" aria-label="Filtrar productos">
                    </label>
                    <div class="mg-pick" id="p-prod-list"></div>
                    <span class="mg-hint" id="p-prod-count"></span>
                </div>
                <div class="mg-field full" id="p-cat-field" hidden>
                    <div class="mg-pick" id="p-cat-list" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr))"></div>
                </div>
                <div class="mg-field">
                    <label for="p-minimo">Mínimo de productos</label>
                    <input class="mg-input" id="p-minimo" name="minimo_productos" type="number" min="1" value="2">
                </div>
                <div class="mg-field">
                    <label>&nbsp;</label>
                    <div class="mg-toggle-row">
                        <div><b>Gratis el de mayor valor</b><small>En 2×1 / 3×2, descontar el más caro</small></div>
                        <label class="switch"><input type="checkbox" name="aplicar_mayor_valor"><span></span></label>
                    </div>
                </div>

                <div class="mg-section">Vigencia</div>
                <div class="mg-field">
                    <label for="p-inicio">Desde</label>
                    <input class="mg-input" id="p-inicio" name="fecha_inicio" type="datetime-local">
                </div>
                <div class="mg-field">
                    <label for="p-fin">Hasta</label>
                    <input class="mg-input" id="p-fin" name="fecha_fin" type="datetime-local">
                    <span class="mg-hint">Vacío = sin fecha de fin</span>
                </div>
                <div class="mg-field full">
                    <div class="mg-toggle-row">
                        <div><b>Promoción activa</b><small>Se aplica automáticamente en el POS durante su vigencia</small></div>
                        <label class="switch"><input type="checkbox" name="activa" checked><span></span></label>
                    </div>
                </div>
            </div>
        </div>
        <div class="ui-modal-footer">
            <button type="button" class="mg-btn mg-btn--ghost" data-close>Cancelar</button>
            <button type="submit" class="mg-btn mg-btn--primary" id="p-save"><i class="bi bi-check-lg"></i> Guardar</button>
        </div>
    </form>
</div>

<script src="<?= versioned('js/promociones.js') ?>"></script>
