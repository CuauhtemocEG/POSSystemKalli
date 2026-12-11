<?php
/**
 * Configuración SaaS (multi-restaurante) y API Gateway.
 *
 * Lo incluye config.php después de definir DB_HOST/DB_PORT/DB_USER/DB_PASS
 * y ANTES de definir DB_NAME: si SAAS_ENABLED=true, aquí se identifica el
 * restaurante (tenant) de la petición y DB_NAME pasa a ser la BD de ese
 * restaurante. El resto del código (conexion(), vistas, controladores) no cambia.
 *
 * Con SAAS_ENABLED=false (valor por defecto) la app funciona como siempre:
 * una sola BD definida en DB_NAME.
 */

if (defined('SAAS_CONFIG_LOADED')) {
    return;
}
define('SAAS_CONFIG_LOADED', true);

require_once dirname(__DIR__) . '/vendor/autoload.php';

// ── SaaS ────────────────────────────────────────────────────
define('SAAS_ENABLED', (bool) env('SAAS_ENABLED', false));

// BD de control (nueva, independiente de las BD de los restaurantes)
define('SAAS_DB_HOST', (string) env('SAAS_DB_HOST', DB_HOST));
define('SAAS_DB_PORT', (string) env('SAAS_DB_PORT', DB_PORT));
define('SAAS_DB_NAME', (string) env('SAAS_DB_NAME', 'kalli_saas'));
define('SAAS_DB_USER', (string) env('SAAS_DB_USER', DB_USER));
define('SAAS_DB_PASS', (string) env('SAAS_DB_PASS', DB_PASS));

// Usuario de MySQL con permiso CREATE DATABASE para dar de alta restaurantes
define('SAAS_PROVISION_DB_USER', (string) env('SAAS_PROVISION_DB_USER', SAAS_DB_USER));
define('SAAS_PROVISION_DB_PASS', (string) env('SAAS_PROVISION_DB_PASS', SAAS_DB_PASS));
define('SAAS_TENANT_DB_PREFIX', (string) env('SAAS_TENANT_DB_PREFIX', 'kalli_t_'));

// Dominio base para subdominios: "kallipos.mx" → https://mi-restaurante.kallipos.mx
// Vacío = sin subdominios (desarrollo local): el restaurante se elige en /saas/acceso.php
define('SAAS_BASE_DOMAIN', strtolower(trim((string) env('SAAS_BASE_DOMAIN', ''), '. ')));
define('SAAS_PORTAL_URL', rtrim((string) env('SAAS_PORTAL_URL', APP_URL . '/saas'), '/'));

// Secreto para firmar cookies de tenant y derivar llaves por restaurante
define('SAAS_SECRET', (string) env('SAAS_SECRET', hash('sha256', 'kalli-saas|' . (string) env('JWT_SECRET_KEY', 'kalli_jaguar_pos_2025_secret_key_super_secure'))));

if (SAAS_ENABLED && APP_ENV === 'production' && strlen((string) env('SAAS_SECRET', '')) < 32) {
    error_log('[config] Defina SAAS_SECRET (mínimo 32 caracteres) en producción.');
}

define('SAAS_PRODUCT_NAME', (string) env('SAAS_PRODUCT_NAME', 'Kalli POS'));
define('SAAS_SUPPORT_EMAIL', (string) env('SAAS_SUPPORT_EMAIL', 'soporte@kallipos.mx'));
define('SAAS_SUPPORT_WHATSAPP', (string) env('SAAS_SUPPORT_WHATSAPP', ''));
define('SAAS_SIGNUP_ENABLED', (bool) env('SAAS_SIGNUP_ENABLED', true));
define('SAAS_TRIAL_DAYS', max(1, (int) env('SAAS_TRIAL_DAYS', 14)));
// Días de gracia tras vencer un pago antes de bloquear el acceso
define('SAAS_GRACE_DAYS', max(0, (int) env('SAAS_GRACE_DAYS', 3)));
// IPs permitidas para el panel de administración (vacío = cualquiera)
define('SAAS_ADMIN_ALLOWED_IPS', env_list('SAAS_ADMIN_ALLOWED_IPS', []));

// ── Cobro ───────────────────────────────────────────────────
// sandbox: pagos simulados (solo fuera de producción) · stripe: Stripe Checkout
define('BILLING_DRIVER', strtolower((string) env('BILLING_DRIVER', 'sandbox')));
define('STRIPE_SECRET_KEY', (string) env('STRIPE_SECRET_KEY', ''));
define('STRIPE_WEBHOOK_SECRET', (string) env('STRIPE_WEBHOOK_SECRET', ''));
define('STRIPE_API_VERSION', (string) env('STRIPE_API_VERSION', ''));

// ── API Gateway ─────────────────────────────────────────────
define('GATEWAY_DEFAULT_RATE_LIMIT', max(1, (int) env('GATEWAY_DEFAULT_RATE_LIMIT', 300)));   // por minuto, sesión web
define('GATEWAY_ANON_RATE_LIMIT', max(1, (int) env('GATEWAY_ANON_RATE_LIMIT', 60)));         // por minuto, por IP sin credenciales
define('GATEWAY_MAX_BODY_KB', max(1, (int) env('GATEWAY_MAX_BODY_KB', 512)));
define('GATEWAY_LOG_FILE', (bool) env('GATEWAY_LOG_FILE', true));
define('GATEWAY_LOG_DB', (bool) env('GATEWAY_LOG_DB', true));
define('GATEWAY_LOG_RETENTION_DAYS', max(1, (int) env('GATEWAY_LOG_RETENTION_DAYS', 30)));
// Proxies de confianza (balanceador, Cloudflare…): solo de ellos se acepta X-Forwarded-For
define('TRUSTED_PROXIES', env_list('TRUSTED_PROXIES', []));

// ── Resolución del restaurante ──────────────────────────────
$__tenant = null;
if (SAAS_ENABLED) {
    $__tenant = \POS\Saas\TenantResolver::resolve();
}

define('TENANT_ID', $__tenant['id'] ?? null);
define('TENANT_SLUG', $__tenant['slug'] ?? null);
define('TENANT_NAME', $__tenant['business_name'] ?? null);
define('TENANT_DB_NAME', $__tenant['db_name'] ?? null);
unset($__tenant);

/**
 * Bloquea las páginas del POS cuando no hay restaurante o su suscripción no permite el acceso.
 * No aplica a: CLI, portal SaaS (define SAAS_PORTAL) ni API (el gateway responde en JSON).
 */
if (SAAS_ENABLED && PHP_SAPI !== 'cli' && !defined('SAAS_PORTAL') && !defined('GATEWAY_REQUEST')) {
    \POS\Saas\TenantResolver::guardWebRequest();
}
