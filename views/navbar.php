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
    'items' => [
      ['page' => 'mesas', 'permission' => 'mesas', 'icon' => 'grid-3x3', 'label' => 'Mesas'],
      ['page' => 'ordenes', 'permission' => 'ordenes', 'icon' => 'receipt-cutoff', 'label' => 'Órdenes'],
    ],
  ],
  'comanderas' => [
    'label' => 'Comanderas',
    'items' => [
      ['page' => 'cocina', 'permission' => 'cocina', 'icon' => 'fire', 'label' => 'Cocina'],
      ['page' => 'bar', 'permission' => 'bar', 'icon' => 'cup-straw', 'label' => 'Bar'],
      ['page' => 'desayunos', 'permission' => 'desayunos', 'icon' => 'sunrise', 'label' => 'Desayunos'],
    ],
  ],
  'gestion' => [
    'label' => 'Gestión',
    'items' => [
      ['page' => 'productos', 'permission' => 'productos', 'icon' => 'box-seam', 'label' => 'Catálogo'],
      ['page' => 'promociones', 'permission' => 'promociones', 'icon' => 'tags', 'label' => 'Promociones'],
      ['page' => 'reportes', 'permission' => 'reportes', 'icon' => 'graph-up-arrow', 'label' => 'Reportes'],
      ['page' => 'usuarios', 'permission' => 'usuarios', 'icon' => 'people', 'label' => 'Usuarios'],
      ['page' => 'configuracion', 'permission' => 'configuracion', 'icon' => 'gear', 'label' => 'Configuración'],
      ['page' => 'autorizaciones', 'permission' => 'configuracion', 'icon' => 'shield-check', 'label' => 'Autorizaciones'],
    ],
  ],
];
?>

<aside class="app-sidebar" id="app-sidebar" aria-label="Navegación principal">
  <div class="app-brand">
    <a href="index.php?page=mesas" class="app-brand-link" aria-label="Ir a mesas">
      <span class="app-brand-mark">
        <img src="assets/img/kalliblanco.png" alt="Kalli Jaguar POS">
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
        <span class="app-nav-label"><?= htmlspecialchars($group['label']) ?></span>
        <?php foreach ($group['items'] as $item):
          $action = $item['permission'] === 'ordenes' ? 'ver' : 'ver';
          if (!hasPermission($item['permission'], $action)) continue;
          $active = $currentPage === $item['page'];
        ?>
          <a href="index.php?page=<?= htmlspecialchars($item['page']) ?>"
             class="app-nav-link <?= $active ? 'active' : '' ?>"
             <?= $active ? 'aria-current="page"' : '' ?>>
            <span class="app-nav-icon"><i class="bi bi-<?= htmlspecialchars($item['icon']) ?>"></i></span>
            <span><?= htmlspecialchars($item['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </nav>

  <div class="app-sidebar-footer">
    <button type="button" class="app-user-card" id="app-user-button" aria-expanded="false">
      <span class="app-avatar"><?= strtoupper(substr((string)$userInfo['username'], 0, 1)) ?></span>
      <span class="app-user-copy">
        <strong><?= htmlspecialchars($userInfo['username']) ?></strong>
        <small><?= htmlspecialchars($userInfo['rol']) ?></small>
      </span>
      <i class="bi bi-chevron-up"></i>
    </button>
    <div class="app-user-menu" id="app-user-menu">
      <a href="index.php?page=configuracion"><i class="bi bi-sliders"></i> Configuración</a>
      <a href="index.php?page=usuarios"><i class="bi bi-person-gear"></i> Usuarios</a>
      <button type="button" onclick="logout()"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</button>
    </div>
  </div>
</aside>

<div class="app-sidebar-backdrop" id="app-sidebar-backdrop"></div>

<header class="app-topbar">
  <div class="app-topbar-left">
    <button type="button" class="app-icon-button app-sidebar-toggle" id="app-sidebar-toggle" aria-label="Comprimir barra lateral" title="Comprimir barra lateral">
      <i class="bi bi-layout-sidebar-inset" id="app-sidebar-toggle-icon"></i>
    </button>
    <div class="app-breadcrumb">
      <span>Kalli Jaguar</span>
      <i class="bi bi-chevron-right"></i>
      <strong id="app-page-title">
        <?= htmlspecialchars($currentPage === 'mesa'
          ? 'POS de mesa'
          : ucfirst(str_replace('-', ' ', $currentPage))) ?>
      </strong>
    </div>
  </div>

  <div class="app-topbar-actions">
    <div class="app-status-chip">
      <span></span>
      Sistema activo
    </div>
    <button type="button" class="app-icon-button" id="theme-toggle" aria-label="Cambiar tema" title="Cambiar tema">
      <i class="bi bi-moon-stars-fill" id="theme-icon"></i>
    </button>
  </div>
</header>

<script>
(function() {
  const root = document.documentElement;
  const body = document.body;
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
    applyTheme(theme, false);

    document.getElementById('theme-toggle')?.addEventListener('click', function() {
      applyTheme(theme === 'light' ? 'dark' : 'light', true);
    });

    const sidebar = document.getElementById('app-sidebar');
    const backdrop = document.getElementById('app-sidebar-backdrop');
    const sidebarToggle = document.getElementById('app-sidebar-toggle');
    const sidebarToggleIcon = document.getElementById('app-sidebar-toggle-icon');
    const closeMenu = document.getElementById('app-sidebar-close');

    const savedCollapsed = localStorage.getItem('kalli-sidebar') === 'collapsed';
    if (savedCollapsed) document.body.classList.add('sidebar-collapsed');

    function isMobileLayout() {
      return window.matchMedia('(max-width: 1024px)').matches;
    }

    function syncSidebarToggle() {
      if (!sidebarToggleIcon) return;
      if (isMobileLayout()) {
        sidebarToggleIcon.className = 'bi bi-list';
        sidebarToggle.setAttribute('aria-label', 'Abrir barra lateral');
      } else {
        const collapsed = document.body.classList.contains('sidebar-collapsed');
        sidebarToggleIcon.className = collapsed
          ? 'bi bi-layout-sidebar'
          : 'bi bi-layout-sidebar-inset';
        sidebarToggle.setAttribute('aria-label', collapsed ? 'Expandir barra lateral' : 'Comprimir barra lateral');
        sidebarToggle.title = collapsed ? 'Expandir barra lateral' : 'Comprimir barra lateral';
      }
    }

    syncSidebarToggle();

    function setMenu(open) {
      sidebar?.classList.toggle('open', open);
      backdrop?.classList.toggle('open', open);
      document.body.classList.toggle('menu-open', open);
    }

    sidebarToggle?.addEventListener('click', function() {
      if (isMobileLayout()) {
        setMenu(!sidebar.classList.contains('open'));
        return;
      }

      const collapsed = document.body.classList.toggle('sidebar-collapsed');
      localStorage.setItem('kalli-sidebar', collapsed ? 'collapsed' : 'expanded');
      syncSidebarToggle();
    });

    closeMenu?.addEventListener('click', () => setMenu(false));
    backdrop?.addEventListener('click', () => setMenu(false));
    window.addEventListener('resize', syncSidebarToggle);

    const userButton = document.getElementById('app-user-button');
    const userMenu = document.getElementById('app-user-menu');

    userButton?.addEventListener('click', function(event) {
      event.stopPropagation();
      const open = userMenu.classList.toggle('open');
      userButton.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    document.addEventListener('click', function() {
      userMenu?.classList.remove('open');
      userButton?.setAttribute('aria-expanded', 'false');
    });

    document.querySelectorAll('.app-nav-link').forEach(link => {
      link.addEventListener('click', function() {
        setMenu(false);
      });
    });
  });

  window.addEventListener('pageshow', function(event) {
    if (event.persisted) applyTheme(localStorage.getItem('kalli-theme') || theme, false);
  });
})();
</script>

<script>
async function logout() {
  const confirmResult = await Swal.fire({
    title: '¿Cerrar sesión?',
    text: 'Se cerrará tu sesión actual',
    icon: 'question',
    showCancelButton: true,
    confirmButtonText: 'Cerrar sesión',
    cancelButtonText: 'Cancelar'
  });

  if (!confirmResult.isConfirmed) return;

  try {
    const response = await fetch('auth/logout.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin'
    });
    const result = await response.json();
    if (result.success) {
      document.cookie.split(';').forEach(cookie => {
        document.cookie = cookie.replace(/^ +/, '').replace(/=.*/, '=;expires=Thu, 01 Jan 1970 00:00:00 UTC;path=/');
      });
      window.location.href = 'login.php';
    } else {
      Swal.fire({ icon: 'error', title: 'Error', text: result.message || 'No se pudo cerrar la sesión' });
    }
  } catch (error) {
    window.location.href = 'login.php';
  }
}
</script>
