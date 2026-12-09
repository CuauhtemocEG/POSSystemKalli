<?php
/**
 * Pantalla de preparación compartida (cocina, bar, desayunos).
 *
 * La vista que la incluye define $comandera:
 *   ['area' => 'cocina', 'label' => 'Cocina', 'icon' => 'bi-fire', 'warn' => min, 'late' => min, 'interval' => s]
 * Los tiempos salen del .env (KDS_*).
 *
 * Datos: controllers/comanda_ajax.php  ·  Lógica: js/comandera.js  ·  Estilos: assets/css/comandera.css
 */
use POS\Kitchen\KitchenQueue;

$c = ($comandera ?? []) + ['area' => 'cocina', 'label' => 'Cocina', 'icon' => 'bi-fire'] + KDS_THRESHOLDS['cocina'] + ['interval' => KDS_REFRESH_SECONDS];
$categoria = KitchenQueue::categoryFor($c['area']);
?>
<link rel="stylesheet" href="<?= asset('css/comandera.css') ?>">

<section class="kds" data-area="<?= htmlspecialchars($c['area']) ?>" data-categoria="<?= htmlspecialchars($categoria) ?>"
         data-warn="<?= (int)$c['warn'] ?>" data-late="<?= (int)$c['late'] ?>" data-interval="<?= (int)$c['interval'] ?>">

    <div class="kds-bar" role="toolbar" aria-label="Controles de la comandera">
        <span class="kds-area">
            <span class="kds-area-icon"><i class="bi <?= htmlspecialchars($c['icon']) ?>"></i></span>
            <span class="kds-area-label"><?= htmlspecialchars($c['label']) ?></span>
        </span>
        <span class="kds-live" id="kds-live" role="status"><span class="kds-live-text" id="kds-live-text">Conectando…</span></span>

        <div class="kds-counters">
            <span class="kds-counter"><strong id="kds-c-comandas">0</strong> comandas</span>
            <span class="kds-counter"><strong id="kds-c-piezas">0</strong> piezas</span>
            <span class="kds-counter" title="Más de <?= (int)$c['late'] ?> min en espera"><strong id="kds-c-urgentes">0</strong> urgentes</span>
            <span class="kds-counter is-cancel" id="kds-c-cancel-box" hidden><i class="bi bi-slash-circle"></i><strong id="kds-c-cancel">0</strong> no preparar</span>
        </div>

        <div class="kds-tools">
            <div class="kds-view" role="group" aria-label="Vista">
                <button type="button" data-view="tickets" aria-pressed="true"><i class="bi bi-receipt"></i><span>Comandas</span></button>
                <button type="button" data-view="batch" aria-pressed="false"><i class="bi bi-stack"></i><span>Por producto</span></button>
            </div>
            <button type="button" class="kds-icon-btn" id="kds-sound" aria-pressed="true" title="Sonido de nuevas comandas" aria-label="Sonido"><i class="bi bi-bell-fill"></i></button>
            <button type="button" class="kds-icon-btn" id="kds-fullscreen" title="Pantalla completa" aria-label="Pantalla completa"><i class="bi bi-arrows-fullscreen"></i></button>
            <button type="button" class="kds-icon-btn" id="kds-refresh" title="Actualizar ahora" aria-label="Actualizar"><i class="bi bi-arrow-clockwise"></i></button>
        </div>
    </div>

    <div class="kds-grid" id="kds-grid" aria-live="polite">
        <div class="kds-empty" style="grid-column:1/-1"><i class="bi bi-hourglass-split"></i><strong>Cargando comandas…</strong></div>
    </div>
    <div class="kds-batch" id="kds-batch" hidden></div>
</section>

<script src="<?= versioned('js/notification-sound.js') ?>"></script>
<script src="<?= versioned('js/comandera.js') ?>"></script>
