<?php
namespace POS\Saas;

use POS\Auth\LoginThrottle;

/**
 * Utilidades de las páginas del portal (/saas) y del panel de administración (/saas/admin).
 * Cada zona usa su PROPIA cookie de sesión, distinta de la del POS:
 *   kalli_portal  → dueños de restaurante
 *   kalli_admin   → administradores de la plataforma
 */
final class Web
{
    private static string $nonce = '';

    public static function boot(string $zone): void
    {
        if (!SAAS_ENABLED) {
            http_response_code(404);
            exit('Modo SaaS desactivado (SAAS_ENABLED=false).');
        }
        if (session_status() === PHP_SESSION_NONE) {
            session_name($zone === 'admin' ? 'kalli_admin' : 'kalli_portal');
            session_start();
        }
        self::$nonce = base64_encode(random_bytes(16));
        header_remove('X-Powered-By');
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Cache-Control: no-store');
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . self::$nonce . "'; style-src 'self' 'nonce-" . self::$nonce . "'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; form-action 'self' https://checkout.stripe.com https://billing.stripe.com; base-uri 'self'; object-src 'none'");
        if (Http::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    public static function nonce(): string
    {
        return self::$nonce;
    }

    public static function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    // ── CSRF ────────────────────────────────────────────────
    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="csrf" value="' . self::e(self::csrfToken()) . '">';
    }

    public static function checkCsrf(): void
    {
        $sent = (string) ($_POST['csrf'] ?? '');
        if ($sent === '' || empty($_SESSION['csrf']) || !hash_equals((string) $_SESSION['csrf'], $sent)) {
            http_response_code(419);
            exit('La página expiró. Recarga e intenta de nuevo.');
        }
    }

    public static function isPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    // ── Flash y redirecciones ───────────────────────────────
    public static function flash(string $type, string $message): void
    {
        $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
    }

    public static function takeFlash(): array
    {
        $f = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $f;
    }

    public static function redirect(string $url): void
    {
        header('Location: ' . $url);
        exit;
    }

    // ── Dueños (portal) ─────────────────────────────────────
    public static function loginOwner(array $owner): void
    {
        session_regenerate_id(true);
        $_SESSION['owner_id'] = (int) $owner['id'];
        $_SESSION['owner_tenant_id'] = (int) $owner['tenant_id'];
        $_SESSION['owner_at'] = time();
        ControlDb::exec('UPDATE owners SET last_login_at = ? WHERE id = ?', [ControlDb::now(), $owner['id']]);
    }

    /** @return array{0:array,1:array} [dueño, restaurante con suscripción] */
    public static function requireOwner(): array
    {
        $id = (int) ($_SESSION['owner_id'] ?? 0);
        if ($id > 0 && time() - (int) ($_SESSION['owner_at'] ?? 0) < 12 * 3600) {
            $owner = ControlDb::fetch('SELECT * FROM owners WHERE id = ?', [$id]);
            $tenant = $owner ? TenantRepository::findById((int) $owner['tenant_id']) : null;
            if ($owner && $tenant && $tenant['status'] !== 'deleted') {
                $_SESSION['owner_at'] = time();
                return [$owner, $tenant];
            }
        }
        $_SESSION = [];
        self::redirect(SAAS_PORTAL_URL . '/entrar.php');
    }

    // ── Administradores (panel) ─────────────────────────────
    public static function guardAdminIp(): void
    {
        if (SAAS_ADMIN_ALLOWED_IPS && !in_array(Http::clientIp(), SAAS_ADMIN_ALLOWED_IPS, true)) {
            http_response_code(404);
            exit;
        }
    }

    public static function loginAdmin(array $admin): void
    {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['admin_at'] = time();
        ControlDb::exec('UPDATE platform_admins SET last_login_at = ? WHERE id = ?', [ControlDb::now(), $admin['id']]);
    }

    public static function requireAdmin(): array
    {
        self::guardAdminIp();
        $id = (int) ($_SESSION['admin_id'] ?? 0);
        // Sesión de administrador: 2 h de inactividad como máximo
        if ($id > 0 && time() - (int) ($_SESSION['admin_at'] ?? 0) < 2 * 3600) {
            $admin = ControlDb::fetch('SELECT id, name, email FROM platform_admins WHERE id = ? AND active = 1', [$id]);
            if ($admin) {
                $_SESSION['admin_at'] = time();
                return $admin;
            }
        }
        $_SESSION = [];
        self::redirect(SAAS_PORTAL_URL . '/admin/entrar.php');
    }

    /** Límite de intentos de acceso, separado del login del POS. */
    public static function throttle(string $zone): LoginThrottle
    {
        return new LoginThrottle(APP_ROOT . '/storage/cache/saas_throttle_' . $zone);
    }

    // ── Formato ─────────────────────────────────────────────
    public static function date(?string $value, bool $withTime = false): string
    {
        if (!$value) {
            return '—';
        }
        $t = strtotime($value);
        $months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $out = date('j', $t) . ' ' . $months[(int) date('n', $t) - 1] . ' ' . date('Y', $t);
        return $withTime ? $out . ', ' . date('H:i', $t) : $out;
    }

    /** URL para abrir el POS de un restaurante (subdominio o acceso con cookie firmada). */
    public static function posUrl(string $slug): string
    {
        if (SAAS_BASE_DOMAIN !== '') {
            return (Http::isHttps() ? 'https' : 'http') . '://' . $slug . '.' . SAAS_BASE_DOMAIN . APP_BASE_PATH . '/';
        }
        return SAAS_PORTAL_URL . '/acceso.php?r=' . rawurlencode($slug);
    }
}
