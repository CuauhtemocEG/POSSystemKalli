<?php
/**
 * usuarios.php — Gestión de usuarios.
 * Datos y acciones: controllers/usuarios.php  ·  Lógica: js/usuarios.js  ·  Estilos: assets/css/gestion.css
 */
$can = [
    'crear'    => hasPermission('usuarios', 'crear'),
    'editar'   => hasPermission('usuarios', 'editar'),
    'eliminar' => hasPermission('usuarios', 'eliminar'),
];
?>
<link rel="stylesheet" href="<?= asset('css/gestion.css') ?>">

<section class="mg" id="users" data-can='<?= htmlspecialchars(json_encode($can), ENT_QUOTES) ?>'>
    <div class="mg-bar">
        <label class="mg-search">
            <i class="bi bi-search"></i>
            <input id="u-search" type="search" placeholder="Buscar por nombre, usuario o correo…" autocomplete="off" aria-label="Buscar usuarios">
        </label>
        <div class="mg-chips" id="u-filters" role="group" aria-label="Filtrar por rol"></div>
        <?php if ($can['crear']): ?>
            <button type="button" class="mg-btn mg-btn--primary" id="u-new"><i class="bi bi-person-plus"></i> Nuevo usuario</button>
        <?php endif; ?>
    </div>

    <div class="mg-stats" id="u-stats"></div>

    <div class="ulist" id="u-list" aria-live="polite">
        <div class="mg-empty"><i class="bi bi-hourglass-split"></i>Cargando usuarios…</div>
    </div>
</section>

<!-- Modal: crear / editar -->
<div class="ui-modal" id="u-modal" role="dialog" aria-modal="true" aria-labelledby="u-modal-title">
    <form class="ui-modal-dialog" id="u-form" novalidate style="max-width:620px">
        <div class="ui-modal-header">
            <h2 id="u-modal-title">Nuevo usuario</h2>
            <button type="button" class="mg-btn mg-btn--ghost mg-btn--icon" data-close aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="ui-modal-body">
            <input type="hidden" name="user_id">
            <div class="mg-form">
                <div class="mg-section">Datos de la cuenta</div>
                <div class="mg-field full">
                    <label for="u-nombre">Nombre completo <span class="req">*</span></label>
                    <input class="mg-input" id="u-nombre" name="nombre_completo" maxlength="100" autocomplete="name" required>
                    <span class="mg-error" data-error="nombre_completo"></span>
                </div>
                <div class="mg-field">
                    <label for="u-username">Usuario <span class="req">*</span></label>
                    <input class="mg-input" id="u-username" name="username" maxlength="50" autocomplete="off" autocapitalize="none" spellcheck="false" required>
                    <span class="mg-hint">Con este nombre inicia sesión</span>
                    <span class="mg-error" data-error="username"></span>
                </div>
                <div class="mg-field">
                    <label for="u-email">Correo</label>
                    <input class="mg-input" id="u-email" name="email" type="email" maxlength="100" autocomplete="off" placeholder="Opcional">
                    <span class="mg-hint">También sirve para iniciar sesión</span>
                    <span class="mg-error" data-error="email"></span>
                </div>

                <div class="mg-section">Rol</div>
                <div class="mg-field full">
                    <div class="mg-seg" id="u-roles" role="radiogroup" aria-label="Rol"></div>
                    <span class="mg-error" data-error="rol_id"></span>
                </div>

                <div class="mg-section" id="u-pass-title">Contraseña</div>
                <div class="mg-field">
                    <label for="u-pass">Contraseña <span class="req" id="u-pass-req">*</span></label>
                    <input class="mg-input" id="u-pass" name="password" type="password" autocomplete="new-password">
                    <span class="mg-hint" id="u-pass-hint"></span>
                    <span class="mg-error" data-error="password"></span>
                </div>
                <div class="mg-field">
                    <label for="u-pass2">Confirmar contraseña</label>
                    <input class="mg-input" id="u-pass2" type="password" autocomplete="new-password">
                    <span class="mg-error" data-error="password2"></span>
                </div>
            </div>
        </div>
        <div class="ui-modal-footer">
            <button type="button" class="mg-btn mg-btn--ghost" data-close>Cancelar</button>
            <button type="submit" class="mg-btn mg-btn--primary" id="u-save"><i class="bi bi-check-lg"></i> Guardar</button>
        </div>
    </form>
</div>

<script src="<?= versioned('js/usuarios.js') ?>"></script>
