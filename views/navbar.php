<?php
if (!isset($userInfo) || !$userInfo) {
  $userInfo = function_exists('getUserInfo') ? getUserInfo() : null;
}

$userInfo = $userInfo ?: [
  'username' => 'Usuario',
  'rol' => 'Sin rol',
  'permisos' => []
];

// $page lo resuelve index.php (incluye alias y página por defecto según el rol)
$currentPage = $page ?? ($_GET['page'] ?? 'mesas');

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
      ['page' => 'autorizaciones', 'permission' => 'configuracion', 'icon' => 'shield-check', 'label' => 'Autorizaciones', 'title' => 'Permisos y roles'],
    ],
  ],
];
?>

<aside class="app-sidebar" id="app-sidebar" aria-label="Navegación principal" data-collapsed="false">
  <div class="app-brand">
    <a href="index.php?page=mesas" class="app-brand-link" aria-label="Ir a mesas">
      <?php
        // Logo y nombre del restaurante (Configuración → Negocio → Logo del sistema)
        $navLogo = \POS\Branding\Logos::appLogo();
        $navName = \POS\Branding\Logos::businessName();
      ?>
      <span class="app-brand-mark">
        <?php if ($navLogo !== null): ?>
          <img src="<?= htmlspecialchars(\POS\Branding\Logos::url($navLogo), ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($navName, ENT_QUOTES, 'UTF-8') ?>" class="app-logo<?= $navLogo === 'kalliblanco.png' ? ' app-logo--mono' : '' ?>">
        <?php else: ?>
          <span class="app-logo app-logo--initial" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($navName, 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
      </span>
      <span class="app-brand-copy">
        <strong><?= htmlspecialchars($navName, ENT_QUOTES, 'UTF-8') ?></strong>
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
      <?php
      // Solo se muestran los accesos que el rol puede abrir (el mesero no ve ninguno)
      $userMenuLinks = array_filter([
          hasPermission('configuracion', 'ver') ? ['configuracion', 'bi-sliders', 'Configuración'] : null,
          hasPermission('usuarios', 'ver') ? ['usuarios', 'bi-person-gear', 'Usuarios'] : null,
      ]);
      foreach ($userMenuLinks as [$linkPage, $linkIcon, $linkLabel]): ?>
        <a href="index.php?page=<?= $linkPage ?>"><i class="bi <?= $linkIcon ?>"></i> <?= $linkLabel ?></a>
      <?php endforeach; ?>
      <?php if ($userMenuLinks): ?><hr class="my-1"><?php endif; ?>
      <button type="button" onclick="logout()" class="w-100 text-start"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</button>
    </div>
  </div>

</aside>

<div class="app-sidebar-backdrop" id="app-sidebar-backdrop"></div>

<header class="app-topbar">
  <div class="app-topbar-left">
    <button type="button" class="app-icon-button app-sidebar-toggle" id="app-sidebar-toggle" aria-label="Mostrar u ocultar menú" aria-controls="app-sidebar" aria-expanded="false" title="Menú">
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
    <div class="notif" id="notif">
      <button type="button" class="app-icon-button notif-btn" id="notif-btn" aria-haspopup="dialog" aria-expanded="false" aria-controls="notif-panel" title="Notificaciones">
        <i class="bi bi-bell"></i>
        <span class="notif-badge" id="notif-badge" hidden>0</span>
      </button>
      <div class="notif-panel" id="notif-panel" role="dialog" aria-label="Notificaciones" hidden>
        <div class="notif-head">
          <strong>Notificaciones</strong>
          <div class="notif-tools">
            <button type="button" class="notif-tool" id="notif-sound" aria-pressed="true" title="Sonido"><i class="bi bi-volume-up"></i></button>
            <button type="button" class="notif-tool" id="notif-desktop" title="Avisos del sistema" hidden><i class="bi bi-display"></i><span>Activar avisos</span></button>
          </div>
        </div>
        <div class="notif-list" id="notif-list">
          <p class="notif-empty"><i class="bi bi-check2-circle"></i> Sin notificaciones</p>
        </div>
      </div>
    </div>
    <div class="app-status-chip" role="status" title="Sistema activo">
      <span class="app-status-pulse" aria-hidden="true"></span>
      <span class="app-status-label">Sistema activo</span>
    </div>
    <button type="button" class="app-icon-button" id="theme-toggle" aria-label="Cambiar tema" title="Tema claro/oscuro">
      <i class="bi bi-moon-stars-fill" id="theme-icon"></i>
    </button>
  </div>
</header>

<script>
(function () {
  const root = document.documentElement;
  const body = document.body;
  const DESKTOP = window.matchMedia('(min-width: 1024px)');

  // ── Tema claro / oscuro ──
  const savedTheme = localStorage.getItem('kalli-theme');
  let theme = savedTheme === 'light' || savedTheme === 'dark' ? savedTheme : 'dark';

  function applyTheme(nextTheme, persist) {
    theme = nextTheme;
    root.dataset.theme = theme;
    body.classList.toggle('theme-light', theme === 'light');
    body.classList.toggle('theme-dark', theme === 'dark');
    const icon = document.getElementById('theme-icon');
    if (icon) icon.className = theme === 'light' ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill';
    if (persist) localStorage.setItem('kalli-theme', theme);
    document.dispatchEvent(new CustomEvent('kalli:theme', { detail: theme }));
  }
  applyTheme(theme, false);

  // Sidebar colapsado (web) se aplica antes de pintar para evitar saltos
  if (localStorage.getItem('kalli-sidebar-collapsed') === 'true') {
    body.classList.add('sidebar-collapsed');
  }

  document.addEventListener('DOMContentLoaded', function () {
    const sidebar = document.getElementById('app-sidebar');
    const backdrop = document.getElementById('app-sidebar-backdrop');
    const toggle = document.getElementById('app-sidebar-toggle');
    const closeBtn = document.getElementById('app-sidebar-close');
    const userBtn = document.getElementById('app-user-button');
    const userMenu = document.getElementById('app-user-menu');
    const themeToggle = document.getElementById('theme-toggle');

    if (themeToggle) {
      themeToggle.addEventListener('click', () => applyTheme(theme === 'light' ? 'dark' : 'light', true));
    }

    // ── Cajón (tablet / móvil) ──
    function setDrawer(open) {
      sidebar.classList.toggle('open', open);
      backdrop.classList.toggle('open', open);
      body.classList.toggle('menu-open', open);
      toggle.setAttribute('aria-expanded', String(open));
    }

    // ── Colapsar (web) ──
    function setCollapsed(collapsed) {
      body.classList.toggle('sidebar-collapsed', collapsed);
      toggle.setAttribute('aria-expanded', String(!collapsed));
      localStorage.setItem('kalli-sidebar-collapsed', String(collapsed));
    }

    function syncToggleState() {
      if (DESKTOP.matches) {
        setDrawer(false);
        toggle.setAttribute('aria-expanded', String(!body.classList.contains('sidebar-collapsed')));
      } else {
        toggle.setAttribute('aria-expanded', String(sidebar.classList.contains('open')));
      }
    }

    toggle.addEventListener('click', () => {
      if (DESKTOP.matches) {
        setCollapsed(!body.classList.contains('sidebar-collapsed'));
      } else {
        setDrawer(!sidebar.classList.contains('open'));
      }
    });

    if (closeBtn) closeBtn.addEventListener('click', () => setDrawer(false));
    if (backdrop) backdrop.addEventListener('click', () => setDrawer(false));

    document.querySelectorAll('.app-nav-link').forEach(link => {
      link.addEventListener('click', () => { if (!DESKTOP.matches) setDrawer(false); });
    });

    document.addEventListener('keydown', e => {
      if (e.key !== 'Escape') return;
      if (sidebar.classList.contains('open')) setDrawer(false);
      if (userMenu && userMenu.classList.contains('open')) closeUserMenu();
    });

    if (DESKTOP.addEventListener) DESKTOP.addEventListener('change', syncToggleState);
    syncToggleState();

    // ── Menú de usuario ──
    function closeUserMenu() {
      userMenu.classList.remove('open');
      userBtn.setAttribute('aria-expanded', 'false');
    }

    if (userBtn && userMenu) {
      userBtn.addEventListener('click', e => {
        e.stopPropagation();
        const open = !userMenu.classList.contains('open');
        userMenu.classList.toggle('open', open);
        userBtn.setAttribute('aria-expanded', String(open));
      });
      userMenu.addEventListener('click', e => e.stopPropagation());
      document.addEventListener('click', closeUserMenu);
    }
  });

  // ── Cerrar sesión ──
  window.logout = function () {
    if (typeof Swal !== 'undefined') {
      Swal.fire({
        title: '¿Cerrar sesión?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Cerrar sesión',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#a8696a'
      }).then(r => { if (r.isConfirmed) window.location.href = 'auth/logout.php'; });
    } else if (confirm('¿Estás seguro de que deseas cerrar sesión?')) {
      window.location.href = 'auth/logout.php';
    }
  };
})();
</script>
