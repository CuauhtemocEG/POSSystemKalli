<?php
/**
 * productos.php — Catálogo de productos.
 * Lectura: api/productController/api.php · Guardado: api/productController/crud.php
 * Lógica: js/catalogo.js · Estilos: assets/css/gestion.css
 */
$can = [
    'crear'    => hasPermission('productos', 'crear'),
    'editar'   => hasPermission('productos', 'editar'),
    'eliminar' => hasPermission('productos', 'eliminar'),
];
$tipos = $pdo->query("SELECT id, nombre FROM type ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
?>
<link rel="stylesheet" href="<?= asset('css/gestion.css') ?>">

<section class="mg" id="catalog"
         data-can='<?= htmlspecialchars(json_encode($can), ENT_QUOTES) ?>'
         data-tipos='<?= htmlspecialchars(json_encode($tipos, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>'>
    <div class="mg-bar">
        <label class="mg-search">
            <i class="bi bi-search"></i>
            <input id="c-search" type="search" placeholder="Buscar producto o descripción…" autocomplete="off" aria-label="Buscar productos">
        </label>
        <select class="mg-select" id="c-tipo" aria-label="Categoría">
            <option value="">Todas las categorías</option>
            <?php foreach ($tipos as $t): ?>
                <option value="<?= (int)$t['id'] ?>"><?= htmlspecialchars($t['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($can['crear']): ?>
            <button type="button" class="mg-btn mg-btn--primary" id="c-new"><i class="bi bi-plus-lg"></i> Nuevo producto</button>
        <?php endif; ?>
    </div>

    <div class="mg-chips" id="c-areas" role="group" aria-label="Área de preparación"></div>

    <div class="mg-stats" id="c-stats"></div>

    <div class="mg-grid" id="c-grid" aria-live="polite">
        <div class="mg-empty"><i class="bi bi-hourglass-split"></i>Cargando catálogo…</div>
    </div>
</section>

<!-- Modal: crear / editar producto -->
<div class="ui-modal" id="c-modal" role="dialog" aria-modal="true" aria-labelledby="c-modal-title">
    <form class="ui-modal-dialog" id="c-form" enctype="multipart/form-data" novalidate style="max-width:860px">
        <div class="ui-modal-header">
            <h2 id="c-modal-title">Nuevo producto</h2>
            <button type="button" class="mg-btn mg-btn--ghost mg-btn--icon" data-close aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="ui-modal-body">
            <input type="hidden" name="id">
            <input type="hidden" name="action" value="add">
            <div class="mg-form">
                <div class="mg-section">Información</div>
                <div class="mg-field full">
                    <label for="c-nombre">Nombre <span class="req">*</span></label>
                    <input class="mg-input" id="c-nombre" name="nombre" maxlength="120" required>
                </div>
                <div class="mg-field">
                    <label for="c-precio">Precio <span class="req">*</span></label>
                    <div class="mg-prefix"><span>$</span><input class="mg-input" id="c-precio" name="precio" type="number" min="0" step="0.01" inputmode="decimal" required></div>
                </div>
                <div class="mg-field">
                    <label for="c-type">Categoría <span class="req">*</span></label>
                    <select class="mg-input" id="c-type" name="type" required>
                        <option value="">Selecciona…</option>
                        <?php foreach ($tipos as $t): ?>
                            <option value="<?= (int)$t['id'] ?>"><?= htmlspecialchars($t['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mg-field full">
                    <label>Área que lo prepara <span class="req">*</span></label>
                    <div class="mg-seg" role="radiogroup" aria-label="Área de preparación">
                        <label><input type="radio" name="categoria" value="comidas" checked><i class="bi bi-fire"></i>Cocina</label>
                        <label><input type="radio" name="categoria" value="bebidas"><i class="bi bi-cup-straw"></i>Bar</label>
                        <label><input type="radio" name="categoria" value="desayunos"><i class="bi bi-sunrise"></i>Desayunos</label>
                    </div>
                    <span class="mg-hint">Define a qué comandera llega el pedido</span>
                </div>
                <div class="mg-field full">
                    <label for="c-desc">Descripción</label>
                    <textarea class="mg-input" id="c-desc" name="descripcion" maxlength="500" placeholder="Ingredientes, porción, notas para el mesero…"></textarea>
                </div>

                <div class="mg-section">Foto</div>
                <div class="mg-field full">
                    <div class="mg-drop" id="c-drop">
                        <input type="file" id="c-image" name="imagen" accept="image/*" aria-label="Seleccionar imagen">
                        <div id="c-drop-empty">
                            <i class="bi bi-image"></i>
                            <p style="margin:6px 0 2px;font-weight:700;color:rgb(var(--k-200))">Arrastra una foto o haz clic para elegirla</p>
                            <small id="c-drop-hint"></small>
                        </div>
                        <img id="c-drop-img" alt="Vista previa" hidden>
                        <button type="button" class="mg-btn mg-btn--danger mg-btn--icon mg-drop-remove" id="c-drop-remove" hidden aria-label="Quitar imagen nueva"><i class="bi bi-x-lg"></i></button>
                    </div>
                </div>

                <div class="mg-section">
                    <span>Variedades <small style="font-weight:600;color:rgb(var(--k-500))">(salsa, término, tamaño…)</small></span>
                    <label class="switch" title="El producto tiene variedades"><input type="checkbox" id="c-has-var" aria-label="Tiene variedades"><span></span></label>
                </div>
                <div class="full" id="c-var-box" hidden>
                    <div id="c-groups" style="display:flex;flex-direction:column;gap:10px"></div>
                    <button type="button" class="mg-btn mg-btn--ghost" id="c-add-group" style="margin-top:10px;width:100%"><i class="bi bi-plus-lg"></i> Agregar grupo</button>
                </div>
            </div>
        </div>
        <div class="ui-modal-footer">
            <button type="button" class="mg-btn mg-btn--ghost" data-close>Cancelar</button>
            <button type="submit" class="mg-btn mg-btn--primary" id="c-save"><i class="bi bi-check-lg"></i> Guardar</button>
        </div>
    </form>
</div>

<script>window.PRODUCT_IMAGE_LIMITS = <?= json_encode(['mb' => PRODUCT_IMAGE_MAX_MB, 'types' => PRODUCT_IMAGE_TYPES]) ?>;</script>
<script src="<?= versioned('js/catalogo.js') ?>"></script>
