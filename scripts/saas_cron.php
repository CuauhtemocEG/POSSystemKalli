<?php
/**
 * Mantenimiento del modo SaaS. Programar cada hora:
 *   0 * * * *  php /ruta/al/proyecto/scripts/saas_cron.php >> storage/logs/saas_cron.log 2>&1
 *
 *  - Marca como vencidas las pruebas terminadas y los periodos sin renovar (fuera de la gracia).
 *  - Borra bitácora del gateway más vieja que GATEWAY_LOG_RETENTION_DAYS (BD y archivos).
 *  - Limpia contadores de rate limiting y la caché de restaurantes.
 *
 * El acceso NO depende de este script (se evalúa en cada petición); solo mantiene
 * los estados al día para reportes y limpia datos viejos.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config.php';

use POS\Gateway\RateLimiter;
use POS\Saas\Audit;
use POS\Saas\ControlDb;

$now = ControlDb::now();
$latest = 'SELECT MAX(id) FROM subscriptions GROUP BY tenant_id';

$trials = ControlDb::all("SELECT id, tenant_id FROM subscriptions WHERE id IN ($latest) AND status = 'trialing' AND trial_ends_at < ?", [$now]);
foreach ($trials as $s) {
    ControlDb::exec("UPDATE subscriptions SET status = 'expired' WHERE id = ?", [$s['id']]);
    Audit::log('system', null, (int) $s['tenant_id'], 'subscription.trial_expired');
}

$expired = ControlDb::all(
    "SELECT id, tenant_id FROM subscriptions
      WHERE id IN ($latest) AND status IN ('active', 'past_due', 'canceled')
        AND current_period_end IS NOT NULL AND current_period_end < ? - INTERVAL ? DAY",
    [$now, SAAS_GRACE_DAYS]
);
foreach ($expired as $s) {
    ControlDb::exec("UPDATE subscriptions SET status = 'expired' WHERE id = ?", [$s['id']]);
    Audit::log('system', null, (int) $s['tenant_id'], 'subscription.expired');
}

$logs = ControlDb::exec('DELETE FROM api_request_logs WHERE created_at < NOW() - INTERVAL ? DAY', [GATEWAY_LOG_RETENTION_DAYS]);
$files = 0;
foreach (glob(APP_ROOT . '/storage/logs/gateway-*.log') ?: [] as $f) {
    if (filemtime($f) < time() - GATEWAY_LOG_RETENTION_DAYS * 86400 && @unlink($f)) {
        $files++;
    }
}
$counters = (new RateLimiter())->purge();
foreach (glob(APP_ROOT . '/storage/cache/tenants/*.json') ?: [] as $f) {
    @unlink($f);
}

printf("[%s] pruebas vencidas: %d · periodos vencidos: %d · logs borrados: %d filas, %d archivos · contadores: %d\n",
    date('c'), count($trials), count($expired), $logs, $files, $counters);
