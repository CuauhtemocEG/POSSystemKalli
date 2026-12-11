<?php
namespace POS\Saas;

use POS\Gateway\ApiKeyService;

/**
 * Identifica el restaurante (tenant) de la petición, en este orden:
 *   1. TENANT_FORCE_SLUG (scripts de CLI)
 *   2. Llave de API (solo peticiones del API Gateway)
 *   3. Subdominio: mi-restaurante.SAAS_BASE_DOMAIN
 *   4. Cookie firmada "kalli_tenant" (la fija /saas/acceso.php; útil en local o sin subdominios)
 *
 * Si la BD de control no responde, NUNCA se cae a la BD por defecto: se
 * registra el error y guardWebRequest() responde 503.
 */
final class TenantResolver
{
    public const COOKIE = 'kalli_tenant';

    private const RESERVED = [
        'www', 'app', 'api', 'admin', 'saas', 'portal', 'mail', 'smtp', 'ftp', 'soporte', 'support',
        'ayuda', 'help', 'blog', 'static', 'cdn', 'assets', 'status', 'billing', 'pagos', 'cuenta', 'login',
    ];

    private static ?array $tenant = null;
    private static ?array $access = null;
    private static ?array $apiKey = null;
    private static ?string $apiKeyError = null;
    private static ?string $hostSlug = null;
    private static ?string $source = null;
    private static ?string $error = null;

    public static function resolve(): ?array
    {
        try {
            self::$hostSlug = self::slugFromHost();
            $slug = null;

            if (defined('TENANT_FORCE_SLUG')) {
                $slug = (string) TENANT_FORCE_SLUG;
                self::$source = 'forced';
            } elseif (defined('GATEWAY_REQUEST') && ($plain = ApiKeyService::extractFromRequest()) !== null) {
                $result = ApiKeyService::authenticate($plain);
                if ($result['key'] === null) {
                    self::$apiKeyError = $result['error'];
                    return null;
                }
                self::$apiKey = $result['key'];
                $slug = (string) $result['key']['tenant_slug'];
                self::$source = 'api_key';
            } elseif (self::$hostSlug !== null) {
                $slug = self::$hostSlug;
                self::$source = 'host';
            } elseif (($cookieSlug = self::slugFromCookie()) !== null) {
                $slug = $cookieSlug;
                self::$source = 'cookie';
            }

            if ($slug === null) {
                return null;
            }

            $tenant = TenantRepository::findBySlug($slug);
            if ($tenant === null) {
                if (self::$source === 'cookie' && !headers_sent()) {
                    self::clearCookie();
                }
                return null;
            }

            self::$tenant = $tenant;
            self::$access = TenantAccess::evaluate($tenant);
            return $tenant;
        } catch (\Throwable $e) {
            self::$error = 'control_db_unavailable';
            error_log('[saas] No se pudo resolver el restaurante: ' . $e->getMessage());
            return null;
        }
    }

    /** Detiene la petición web del POS si no hay restaurante válido o su suscripción no lo permite. */
    public static function guardWebRequest(): void
    {
        $json = Http::wantsJson();

        if (self::$error !== null) {
            self::stop(503, $json, 'service_unavailable', 'El servicio no está disponible en este momento. Intenta de nuevo en unos minutos.');
        }

        if (self::$tenant === null) {
            if ($json) {
                self::stop(404, true, 'tenant_required', 'No se identificó el restaurante. Vuelve a entrar desde el portal.');
            }
            header('Location: ' . SAAS_PORTAL_URL . '/acceso.php');
            exit;
        }

        if (!self::$access['allowed']) {
            if ($json) {
                self::stop(402, true, 'subscription_inactive', 'La suscripción de este restaurante no está activa (' . self::$access['label'] . ').', [
                    'state' => self::$access['state'],
                ]);
            }
            header('Location: ' . SAAS_PORTAL_URL . '/suspendido.php?r=' . rawurlencode((string) self::$tenant['slug']));
            exit;
        }
    }

    private static function stop(int $status, bool $json, string $code, string $message, array $extra = []): void
    {
        http_response_code($status);
        header('Cache-Control: no-store');
        if ($json) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'code' => $code, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE);
        } else {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html><meta charset="utf-8"><title>' . htmlspecialchars(SAAS_PRODUCT_NAME) . '</title>'
               . '<body style="font-family:system-ui;background:#1a1a1a;color:#e0e0e0;display:grid;place-items:center;min-height:100vh;margin:0">'
               . '<p style="max-width:420px;text-align:center">' . htmlspecialchars($message) . '</p></body>';
        }
        exit;
    }

    // ── Accesores ───────────────────────────────────────────
    public static function tenant(): ?array { return self::$tenant; }
    public static function access(): ?array { return self::$access; }
    public static function apiKey(): ?array { return self::$apiKey; }
    public static function apiKeyError(): ?string { return self::$apiKeyError; }
    public static function hostSlug(): ?string { return self::$hostSlug; }
    public static function source(): ?string { return self::$source; }
    public static function error(): ?string { return self::$error; }

    // ── Slugs ───────────────────────────────────────────────
    public static function isValidSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/', $slug)
            && strpos($slug, '--') === false;
    }

    public static function isReserved(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true);
    }

    /** "Café La Jaguar" → "cafe-la-jaguar" */
    public static function slugify(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ò' => 'o', 'ç' => 'c']);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        $text = trim(preg_replace('/-+/', '-', $text) ?? '', '-');
        return rtrim(substr($text, 0, 40), '-');
    }

    private static function slugFromHost(): ?string
    {
        if (SAAS_BASE_DOMAIN === '' || empty($_SERVER['HTTP_HOST'])) {
            return null;
        }
        $host = strtolower(preg_replace('/:\d+$/', '', (string) $_SERVER['HTTP_HOST']) ?? '');
        $suffix = '.' . SAAS_BASE_DOMAIN;
        if (substr($host, -strlen($suffix)) !== $suffix) {
            return null;
        }
        $sub = substr($host, 0, -strlen($suffix));
        if (strpos($sub, '.') !== false || !self::isValidSlug($sub) || self::isReserved($sub)) {
            return null;
        }
        return $sub;
    }

    // ── Cookie firmada ──────────────────────────────────────
    public static function cookieValue(string $slug): string
    {
        return $slug . '.' . substr(hash_hmac('sha256', 'tenant-cookie|' . $slug, SAAS_SECRET), 0, 32);
    }

    public static function setCookie(string $slug): void
    {
        setcookie(self::COOKIE, self::cookieValue($slug), [
            'expires'  => time() + 365 * 86400,
            'path'     => '/',
            'secure'   => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function clearCookie(): void
    {
        setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => Http::isHttps(), 'httponly' => true, 'samesite' => 'Lax']);
    }

    private static function slugFromCookie(): ?string
    {
        $raw = (string) ($_COOKIE[self::COOKIE] ?? '');
        $dot = strrpos($raw, '.');
        if ($dot === false) {
            return null;
        }
        $slug = substr($raw, 0, $dot);
        return self::isValidSlug($slug) && hash_equals(self::cookieValue($slug), $raw) ? $slug : null;
    }
}
