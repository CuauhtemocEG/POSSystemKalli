<div class="app-error-page">
    <div class="app-error-card">
        <div class="app-error-icon">
            <i class="bi bi-shield-exclamation"></i>
        </div>
        <h1>Acceso denegado</h1>
        <p>No tienes permisos suficientes para acceder a esta sección.</p>

        <div class="app-error-meta">
            <p><strong>Usuario:</strong> <?= htmlspecialchars($userInfo['username'] ?? 'Desconocido') ?></p>
            <p><strong>Rol:</strong> <?= htmlspecialchars($userInfo['rol'] ?? 'Sin rol') ?></p>
        </div>

        <a href="index.php?page=mesas" class="app-header-action">
            <i class="bi bi-arrow-left"></i>
            <span>Volver al inicio</span>
        </a>
    </div>
</div>

