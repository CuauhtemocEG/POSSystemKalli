<?php
if (!isset($userInfo) || !$userInfo) {
  $userInfo = function_exists('getUserInfo') ? getUserInfo() : null;
}

$userInfo = $userInfo ?: [
  'username' => 'Usuario',
  'rol' => 'Sin rol',
  'permisos' => []
];

$currentPage = $_GET['page'] ?? 'mesas';

$navItems = [
  'operacion' => [
    'label' => 'Operación',
    'icon' => 'lightning',
    'items' => [
      ['page' => 'mesas', 'permission' => 'mesas', 'icon' => 'grid-3x3', 'label' => 'Mesas', 'title' => 'Gestión de mesas'],
      ['page' => 'ordenes', 'permission' => 'ordenes', 'icon' => 'receipt-cutoff', 'label' => 'Órdenes', 'title' => 'Seguimiento de órdenes'],
    ],
  ],
  'comanderas' => [
    'label' => 'Comanderas',
    'icon' => 'display',
    'items' => [
      ['page' => 'cocina', 'permission' => 'cocina', 'icon' => 'fire', 'label' => 'Cocina', 'title' => 'Área de cocina'],
      ['page' => 'bar', 'permission' => 'bar', 'icon' => 'cup-straw', 'label' => 'Bar', 'title' => 'Área de bar'],
      ['page' => 'desayunos', 'permission' => 'desayunos', 'icon' => 'sunrise', 'label' => 'Desayunos', 'title' => 'Área de desayunos'],
    ],
  ],
  'gestion' => [
    'label' => 'Gestión',
    'icon' => 'gear',
    'items' => [
      ['page' => 'productos', 'permission' => 'productos', 'icon' => 'box-seam', 'label' => 'Catálogo', 'title' => 'Productos y servicios'],
      ['page' => 'promociones', 'permission' => 'promociones', 'icon' => 'tags', 'label' => 'Promociones', 'title' => 'Gestión de ofertas'],
      ['page' => 'reportes', 'permission' => 'reportes', 'icon' => 'graph-up-arrow', 'label' => 'Reportes', 'title' => 'Análisis y estadísticas'],
      ['page' => 'usuarios', 'permission' => 'usuarios', 'icon' => 'people', 'label' => 'Usuarios', 'title' => 'Gestión de usuarios'],
      ['page' => 'configuracion', 'permission' => 'configuracion', 'icon' => 'gear', 'label' => 'Configuración', 'title' => 'Ajustes del sistema'],
      ['page' => 'autorizaciones', 'permission' => 'configuracion', 'icon' => 'shield-check', 'label' => 'Autorizaciones', 'title' => 'Permisos y roles'],
    ],
  ],
];
?>

<aside class="app-sidebar" id="app-sidebar" aria-label="Navegación principal" data-collapsed="false">
  <div class="app-brand">
    <a href="index.php?page=mesas" class="app-brand-link" aria-label="Ir a mesas">
      <span class="app-brand-mark">
        <img src="assets/img/kalliblanco.png" alt="Kalli Jaguar POS" class="app-logo">
      </span>
      <span class="app-brand-copy">
        <strong>Kalli Jaguar</strong>
        <small>Punto de venta</small>
      </span>
    </a>
    <button type="button" class="app-sidebar-close" id="app-sidebar-close" aria-label="Cerrar menú">
      <i class="bi bi-x-lg"></i>
    </button>
  </div>

  <nav class="app-navigation">
    <?php foreach ($navItems as $group): ?>
      <div class="app-nav-group">
        <div class="app-nav-label-wrapper">
          <span class="app-nav-label" data-group="<?= array_key_first($navItems) === array_key_first([$group]) ? 'operacion' : '' ?>">
            <?= htmlspecialchars($group['label']) ?>
          </span>
          <i class="bi bi-<?= htmlspecialchars($group['icon'] ?? 'circle') ?> app-nav-group-icon"></i>
        </div>
        
        <div class="app-nav-items">
          <?php foreach ($group['items'] as $item):
            $action = $item['permission'] === 'ordenes' ? 'ver' : 'ver';
            if (!hasPermission($item['permission'], $action)) continue;
            $active = $currentPage === $item['page'];
          ?>
            <a href="index.php?page=<?= htmlspecialchars($item['page']) ?>"
               class="app-nav-link <?= $active ? 'active' : '' ?>"
               title="<?= htmlspecialchars($item['title'] ?? $item['label']) ?>"
               <?= $active ? 'aria-current="page"' : '' ?>>
              <span class="app-nav-icon"><i class="bi bi-<?= htmlspecialchars($item['icon']) ?>"></i></span>
              <span class="app-nav-text"><?= htmlspecialchars($item['label']) ?></span>
              <?php if ($active): ?>
                <span class="app-nav-indicator"></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </nav>

  <div class="app-sidebar-footer">
    <button type="button" class="app-user-card" id="app-user-button" aria-expanded="false" title="Menú de usuario">
      <span class="app-avatar"><?= strtoupper(substr((string)$userInfo['username'], 0, 1)) ?></span>
      <span class="app-user-copy">
        <strong><?= htmlspecialchars($userInfo['username']) ?></strong>
        <small><?= htmlspecialchars($userInfo['rol']) ?></small>
      </span>
      <i class="bi bi-chevron-up app-user-chevron"></i>
    </button>
    <div class="app-user-menu" id="app-user-menu">
      <a href="index.php?page=configuracion"><i class="bi bi-sliders"></i> Configuración</a>
      <a href="index.php?page=usuarios"><i class="bi bi-person-gear"></i> Usuarios</a>
      <hr class="my-1">
      <button type="button" onclick="logout()" class="w-100 text-start"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</button>
    </div>
  </div>

  <!-- Botón de comprimir barra -->
  <button type="button" class="app-sidebar-collapse-btn" id="app-sidebar-collapse-toggle" 
          aria-label="Comprimir barra lateral" title="Comprimir/expandir menú">
    <i class="bi bi-chevron-left"></i>
  </button>
</aside>

<div class="app-sidebar-backdrop" id="app-sidebar-backdrop"></div>

<header class="app-topbar">
  <div class="app-topbar-left">
    <button type="button" class="app-icon-button app-sidebar-toggle" id="app-sidebar-toggle" aria-label="Abrir menú" title="Abrir menú">
      <i class="bi bi-layout-sidebar-inset" id="app-sidebar-toggle-icon"></i>
    </button>
    <div class="app-breadcrumb">
      <span>Kalli Jaguar</span>
      <i class="bi bi-chevron-right"></i>
      <strong id="app-page-title">
        <?= htmlspecialchars($currentPage === 'mesa'
          ? 'POS de mesa'
          : ucfirst(str_replace(['_', '-'], ' ', $currentPage))) ?>
      </strong>
    </div>
  </div>

  <div class="app-topbar-actions">
    <div class="app-status-chip">
      <span class="app-status-pulse"></span>
      <span>Sistema activo</span>
    </div>
    <button type="button" class="app-icon-button" id="theme-toggle" aria-label="Cambiar tema" title="Tema claro/oscuro">
      <i class="bi bi-moon-stars-fill" id="theme-icon"></i>
    </button>
  </div>
</header>

<script>
(function() {
  const root = document.documentElement;
  const body = document.body;
  const sidebar = document.getElementById('app-sidebar');
  const collapseBtn = document.getElementById('app-sidebar-collapse-toggle');
  
  // Gestión de tema claro/oscuro
  const savedTheme = localStorage.getItem('kalli-theme');
  const preferredTheme = window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
  let theme = savedTheme === 'light' || savedTheme === 'dark' ? savedTheme : preferredTheme;

  function applyTheme(nextTheme, persist) {
    theme = nextTheme;
    root.dataset.theme = theme;
    body.classList.toggle('theme-light', theme === 'light');
    body.classList.toggle('theme-dark', theme === 'dark');
    const icon = document.getElementById('theme-icon');
    if (icon) {
      icon.className = theme === 'light'
        ? 'bi bi-sun-fill'
        : 'bi bi-moon-stars-fill';
    }
    if (persist) localStorage.setItem('kalli-theme', theme);
  }

  applyTheme(theme, false);

  document.addEventListener('DOMContentLoaded', function() {
    const themeToggle = document.getElementById('theme-toggle');
    if (themeToggle) {
      themeToggle.addEventListener('click', () => applyTheme(theme === 'light' ? 'dark' : 'light', true));
    }

    // Gestión de barra lateral comprimida
    const sidebarState = localStorage.getItem('kalli-sidebar-collapsed') === 'true';
    if (sidebarState) {
      sidebar.setAttribute('data-collapsed', 'true');
    }

    if (collapseBtn) {
      collapseBtn.addEventListener('click', () => {
        const isCollapsed = sidebar.getAttribute('data-collapsed') === 'true';
        sidebar.setAttribute('data-collapsed', !isCollapsed);
        localStorage.setItem('kalli-sidebar-collapsed', !isCollapsed);
      });
    }

    // Menú de usuario
    const userBtn = document.getElementById('app-user-button');
    const userMenu = document.getElementById('app-user-menu');
    if (userBtn && userMenu) {
      userBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        const isOpen = userBtn.getAttribute('aria-expanded') === 'true';
        userBtn.setAttribute('aria-expanded', !isOpen);
        userMenu.style.display = !isOpen ? 'flex' : 'none';
      });

      document.addEventListener('click', () => {
        userBtn.setAttribute('aria-expanded', 'false');
        userMenu.style.display = 'none';
      });
    }

    // Cerrar sidebar en móvil cuando se hace clic en un enlace
    const navLinks = document.querySelectorAll('.app-nav-link');
    const backdrop = document.getElementById('app-sidebar-backdrop');
    const sidebarToggle = document.getElementById('app-sidebar-toggle');
    
    navLinks.forEach(link => {
      link.addEventListener('click', () => {
        if (window.innerWidth < 768) {
          sidebar.setAttribute('data-open', 'false');
          backdrop.style.display = 'none';
        }
      });
    });

    if (sidebarToggle) {
      sidebarToggle.addEventListener('click', () => {
        const isOpen = sidebar.getAttribute('data-open') === 'true';
        sidebar.setAttribute('data-open', !isOpen);
        backdrop.style.display = !isOpen ? 'block' : 'none';
      });
    }

    if (backdrop) {
      backdrop.addEventListener('click', () => {
        sidebar.setAttribute('data-open', 'false');
        backdrop.style.display = 'none';
      });
    }
  });

  // Función logout
  window.logout = function() {
    if (confirm('¿Estás seguro de que deseas cerrar sesión?')) {
      window.location.href = 'auth/logout.php';
    }
  };
})();
</script>

<style>
/* Variables de diseño */
:root {
  --sidebar-width: 280px;
  --sidebar-width-collapsed: 80px;
  --topbar-height: 60px;
  --transition-time: 0.3s;
}

/* Tema oscuro (por defecto) */
html[data-theme="dark"] {
  --bg-primary: #1a1a1a;
  --bg-secondary: #2d2d2d;
  --text-primary: #ffffff;
  --text-secondary: #b0b0b0;
  --border-color: #404040;
  --hover-bg: #353535;
}

/* Tema claro */
html[data-theme="light"] {
  --bg-primary: #ffffff;
  --bg-secondary: #f5f5f5;
  --text-primary: #1a1a1a;
  --text-secondary: #666666;
  --border-color: #e0e0e0;
  --hover-bg: #f0f0f0;
}

.app-sidebar {
  position: fixed;
  left: 0;
  top: 0;
  width: var(--sidebar-width);
  height: 100vh;
  background: var(--bg-secondary);
  border-right: 1px solid var(--border-color);
  display: flex;
  flex-direction: column;
  transition: width var(--transition-time) ease;
  z-index: 1000;
  overflow-y: auto;
  overflow-x: hidden;
}

.app-sidebar[data-collapsed="true"] {
  width: var(--sidebar-width-collapsed);
}

.app-sidebar[data-collapsed="true"] .app-brand-copy,
.app-sidebar[data-collapsed="true"] .app-nav-text,
.app-sidebar[data-collapsed="true"] .app-nav-label {
  opacity: 0;
  pointer-events: none;
  display: none;
}

.app-brand {
  padding: 1rem;
  display: flex;
  align-items: center;
  justify-content: space-between;
  border-bottom: 1px solid var(--border-color);
}

.app-brand-link {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  text-decoration: none;
  color: var(--text-primary);
  flex: 1;
}

.app-brand-mark img {
  width: 40px;
  height: 40px;
  object-fit: contain;
}

.app-brand-copy {
  display: flex;
  flex-direction: column;
  line-height: 1.2;
}

.app-brand-copy strong {
  font-size: 0.95rem;
  font-weight: 600;
  color: var(--text-primary);
}

.app-brand-copy small {
  font-size: 0.75rem;
  color: var(--text-secondary);
}

.app-navigation {
  flex: 1;
  overflow-y: auto;
  padding: 1rem 0.5rem;
}

.app-nav-group {
  margin-bottom: 0.5rem;
}

.app-nav-label-wrapper {
  display: flex;
  align-items: center;
  padding: 0.5rem 1rem;
  gap: 0.5rem;
}

.app-nav-label {
  font-size: 0.75rem;
  font-weight: 600;
  text-transform: uppercase;
  color: var(--text-secondary);
  letter-spacing: 0.5px;
  flex: 1;
}

.app-nav-group-icon {
  font-size: 0.8rem;
  color: var(--text-secondary);
}

.app-nav-items {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.app-nav-link {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.65rem 1rem;
  margin: 0 0.5rem;
  border-radius: 0.5rem;
  color: var(--text-secondary);
  text-decoration: none;
  font-size: 0.95rem;
  transition: all var(--transition-time) ease;
  position: relative;
}

.app-nav-link:hover {
  color: var(--text-primary);
  background: var(--hover-bg);
}

.app-nav-link.active {
  color: var(--text-primary);
  background: rgba(66, 153, 225, 0.1);
  font-weight: 500;
}

.app-nav-link.active::before {
  content: '';
  position: absolute;
  left: 0;
  top: 0;
  bottom: 0;
  width: 3px;
  background: #4299e1;
  border-radius: 0 3px 3px 0;
}

.app-nav-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.1rem;
  min-width: 20px;
}

.app-nav-text {
  flex: 1;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* Topbar */
.app-topbar {
  position: fixed;
  top: 0;
  left: var(--sidebar-width);
  right: 0;
  height: var(--topbar-height);
  background: var(--bg-secondary);
  border-bottom: 1px solid var(--border-color);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 1.5rem;
  z-index: 999;
  transition: left var(--transition-time) ease;
}

.app-sidebar[data-collapsed="true"] ~ .app-topbar {
  left: var(--sidebar-width-collapsed);
}

.app-topbar-left {
  display: flex;
  align-items: center;
  gap: 1rem;
  flex: 1;
}

.app-breadcrumb {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.95rem;
  color: var(--text-secondary);
}

.app-breadcrumb strong {
  color: var(--text-primary);
}

.app-topbar-actions {
  display: flex;
  align-items: center;
  gap: 1rem;
}

.app-status-chip {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.4rem 0.8rem;
  background: rgba(76, 175, 80, 0.1);
  border-radius: 2rem;
  font-size: 0.85rem;
  color: var(--text-secondary);
}

.app-status-pulse {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #4caf50;
  animation: pulse 2s infinite;
}

@keyframes pulse {
  0%, 100% { opacity: 1; }
  50% { opacity: 0.5; }
}

.app-icon-button {
  background: none;
  border: none;
  color: var(--text-secondary);
  font-size: 1.2rem;
  cursor: pointer;
  padding: 0.5rem;
  border-radius: 0.5rem;
  transition: all var(--transition-time) ease;
}

.app-icon-button:hover {
  color: var(--text-primary);
  background: var(--hover-bg);
}

/* User menu */
.app-user-card {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  background: none;
  border: 1px solid var(--border-color);
  border-radius: 0.5rem;
  color: var(--text-secondary);
  cursor: pointer;
  transition: all var(--transition-time) ease;
  font-family: inherit;
  font-size: 0.95rem;
}

.app-user-card:hover {
  background: var(--hover-bg);
  color: var(--text-primary);
}

.app-avatar {
  width: 36px;
  height: 36px;
  border-radius: 50%;
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  font-weight: 600;
  font-size: 0.9rem;
  flex-shrink: 0;
}

.app-user-copy {
  flex: 1;
  text-align: left;
  line-height: 1.2;
}

.app-user-copy strong {
  display: block;
  color: var(--text-primary);
  font-size: 0.9rem;
}

.app-user-copy small {
  display: block;
  color: var(--text-secondary);
  font-size: 0.8rem;
}

.app-user-chevron {
  transition: transform var(--transition-time) ease;
}

#app-user-button[aria-expanded="true"] .app-user-chevron {
  transform: rotate(180deg);
}

.app-user-menu {
  display: none;
  flex-direction: column;
  margin-top: 0.5rem;
  background: var(--bg-primary);
  border: 1px solid var(--border-color);
  border-radius: 0.5rem;
  overflow: hidden;
  position: absolute;
  bottom: 0;
  left: 0;
  right: 0;
  z-index: 10;
}

.app-user-menu a,
.app-user-menu button {
  padding: 0.75rem 1rem;
  color: var(--text-secondary);
  text-decoration: none;
  border: none;
  background: none;
  font-family: inherit;
  font-size: 0.95rem;
  cursor: pointer;
  transition: all var(--transition-time) ease;
}

.app-user-menu a:hover,
.app-user-menu button:hover {
  background: var(--hover-bg);
  color: var(--text-primary);
}

.app-user-menu i {
  margin-right: 0.5rem;
  width: 16px;
  text-align: center;
}

/* Collapse button */
.app-sidebar-collapse-btn {
  position: absolute;
  bottom: 1rem;
  left: 50%;
  transform: translateX(-50%);
  width: 40px;
  height: 40px;
  border-radius: 50%;
  background: var(--hover-bg);
  border: 1px solid var(--border-color);
  color: var(--text-secondary);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1rem;
  transition: all var(--transition-time) ease;
}

.app-sidebar-collapse-btn:hover {
  background: rgba(66, 153, 225, 0.1);
  color: #4299e1;
}

.app-sidebar[data-collapsed="true"] .app-sidebar-collapse-btn i {
  transform: rotate(180deg);
}

/* Responsive */
@media (max-width: 767px) {
  :root {
    --sidebar-width: 100%;
  }

  .app-sidebar {
    transform: translateX(-100%);
    transition: transform var(--transition-time) ease;
  }

  .app-sidebar[data-open="true"] {
    transform: translateX(0);
  }

  .app-topbar {
    left: 0 !important;
  }

  .app-sidebar-backdrop {
    display: none !important;
  }

  .app-sidebar-backdrop.visible {
    display: block !important;
  }
}

/* Main content area */
.app-view-shell {
  margin-left: var(--sidebar-width);
  margin-top: var(--topbar-height);
  transition: margin-left var(--transition-time) ease;
  min-height: 100vh;
  background: var(--bg-primary);
  color: var(--text-primary);
}

.app-sidebar[data-collapsed="true"] ~ .app-view-shell {
  margin-left: var(--sidebar-width-collapsed);
}

/* Scrollbar personalizado */
.app-sidebar::-webkit-scrollbar {
  width: 6px;
}

.app-sidebar::-webkit-scrollbar-track {
  background: var(--bg-secondary);
}

.app-sidebar::-webkit-scrollbar-thumb {
  background: var(--border-color);
  border-radius: 3px;
}

.app-sidebar::-webkit-scrollbar-thumb:hover {
  background: var(--text-secondary);
}

/* Animación de carga */
@keyframes fadeIn {
  from {
    opacity: 0;
  }
  to {
    opacity: 1;
  }
}

.app-view-shell {
  animation: fadeIn 0.3s ease;
}
</style>
