<?php
namespace POS\Saas;

/**
 * Lectura de restaurantes con su suscripción vigente y plan.
 * findBySlug() usa una caché en archivo de pocos segundos porque se llama
 * en CADA petición del POS; los cambios de suscripción la invalidan.
 */
final class TenantRepository
{
    private const CACHE_TTL = 30;

    private const SELECT = "
        SELECT t.*,
               s.id AS sub_id, s.status AS sub_status, s.plan_id, s.trial_ends_at,
               s.current_period_start, s.current_period_end, s.cancel_at_period_end,
               s.provider, s.provider_customer_id, s.provider_subscription_id,
               p.code AS plan_code, p.name AS plan_name, p.interval_months, p.price_cents,
               p.api_rate_limit_per_min, p.max_users
          FROM tenants t
          LEFT JOIN subscriptions s ON s.id = (SELECT MAX(s2.id) FROM subscriptions s2 WHERE s2.tenant_id = t.id)
          LEFT JOIN plans p ON p.id = s.plan_id";

    public static function findBySlug(string $slug, bool $useCache = true): ?array
    {
        $slug = strtolower($slug);
        if (!TenantResolver::isValidSlug($slug)) {
            return null;
        }
        $file = self::cacheFile($slug);
        if ($useCache && is_file($file) && filemtime($file) > time() - self::CACHE_TTL) {
            $data = json_decode((string) @file_get_contents($file), true);
            if (is_array($data)) {
                return $data['tenant'];
            }
        }
        $row = ControlDb::fetch(self::SELECT . ' WHERE t.slug = ? AND t.status <> \'deleted\'', [$slug]);
        if ($useCache) {
            $dir = dirname($file);
            if (!is_dir($dir)) {
                @mkdir($dir, 0700, true);
            }
            @file_put_contents($file, json_encode(['tenant' => $row]), LOCK_EX);
        }
        return $row;
    }

    public static function findById(int $id): ?array
    {
        return ControlDb::fetch(self::SELECT . ' WHERE t.id = ?', [$id]);
    }

    /** Borra la caché del restaurante (llamar después de cambiar su suscripción o estado). */
    public static function forget(?string $slug): void
    {
        if ($slug !== null && TenantResolver::isValidSlug($slug)) {
            @unlink(self::cacheFile($slug));
        }
    }

    public static function forgetId(int $tenantId): void
    {
        $slug = ControlDb::value('SELECT slug FROM tenants WHERE id = ?', [$tenantId]);
        self::forget($slug !== null ? (string) $slug : null);
    }

    public static function slugTaken(string $slug): bool
    {
        return (bool) ControlDb::value('SELECT 1 FROM tenants WHERE slug = ?', [$slug]);
    }

    private static function cacheFile(string $slug): string
    {
        return APP_ROOT . '/storage/cache/tenants/' . $slug . '.json';
    }
}
