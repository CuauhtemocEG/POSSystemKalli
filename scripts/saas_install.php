<?php
/**
 * Instalación del modo SaaS (ejecutar en terminal).
 *
 *   php scripts/saas_install.php --admin-email=tu@correo.com [--admin-name="Tu Nombre"] [--admin-password=...]
 *
 * Opciones adicionales:
 *   --import-legacy=SLUG --legacy-name="Kalli Jaguar" --legacy-email=dueno@correo.com
 *       Registra la BD actual (DB_NAME del .env) como restaurante SLUG con acceso
 *       permanente, para que siga funcionando con SAAS_ENABLED=true.
 *   --demo
 *       Crea un restaurante de demostración "demo" en prueba gratuita.
 *
 * Es idempotente: puede ejecutarse varias veces.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config.php';

use POS\Saas\Audit;
use POS\Saas\ControlDb;
use POS\Saas\Provisioner;
use POS\Saas\SubscriptionService;
use POS\Saas\TenantResolver;

$opt = getopt('', ['admin-email:', 'admin-name::', 'admin-password::', 'import-legacy::', 'legacy-name::', 'legacy-email::', 'demo']);

function out(string $msg): void { fwrite(STDOUT, $msg . PHP_EOL); }
function fail(string $msg): void { fwrite(STDERR, "ERROR: $msg" . PHP_EOL); exit(1); }

// 1. BD de control
$db = SAAS_DB_NAME;
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $db)) {
    fail('SAAS_DB_NAME inválido');
}
$server = new PDO('mysql:host=' . SAAS_DB_HOST . ';port=' . SAAS_DB_PORT . ';charset=utf8mb4', SAAS_PROVISION_DB_USER, SAAS_PROVISION_DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$server->exec("USE `$db`");
$sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(__DIR__ . '/../database/saas/control_schema.sql'));
foreach (preg_split('/;\s*(\r?\n|$)/', $sql) as $stmt) {
    if (trim($stmt) !== '') {
        $server->exec($stmt);
    }
}
out("✔ BD de control lista: $db");

// 2. Administrador de la plataforma
if (!empty($opt['admin-email'])) {
    $email = strtolower(trim($opt['admin-email']));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        fail('--admin-email inválido');
    }
    $exists = ControlDb::value('SELECT id FROM platform_admins WHERE email = ?', [$email]);
    if ($exists) {
        out("• El administrador $email ya existe (sin cambios).");
    } else {
        $password = $opt['admin-password'] ?? bin2hex(random_bytes(8));
        if (strlen($password) < 12) {
            fail('La contraseña del administrador debe tener al menos 12 caracteres.');
        }
        ControlDb::insert('INSERT INTO platform_admins (name, email, password_hash) VALUES (?, ?, ?)', [$opt['admin-name'] ?? 'Administrador', $email, password_hash($password, PASSWORD_DEFAULT)]);
        out("✔ Administrador creado: $email");
        if (!isset($opt['admin-password'])) {
            out("  Contraseña generada: $password   (cámbiala o guárdala en un gestor)");
        }
    }
}

// 3. Restaurante existente como tenant
if (!empty($opt['import-legacy'])) {
    $slug = strtolower((string) $opt['import-legacy']);
    if (!TenantResolver::isValidSlug($slug)) {
        fail('Slug inválido: use 3-40 letras minúsculas, números o guiones.');
    }
    $legacyDb = (string) env('DB_NAME', 'kallijaguarpos');
    if (ControlDb::value('SELECT id FROM tenants WHERE slug = ?', [$slug])) {
        out("• El restaurante '$slug' ya está registrado.");
    } else {
        $email = strtolower((string) ($opt['legacy-email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            fail('--legacy-email es obligatorio con --import-legacy');
        }
        $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4));
        $tenantId = ControlDb::insert(
            "INSERT INTO tenants (uuid, slug, business_name, db_name, status, signup_source) VALUES (?, ?, ?, ?, 'active', 'legacy')",
            [$uuid, $slug, $opt['legacy-name'] ?? 'Mi restaurante', $legacyDb]
        );
        $password = bin2hex(random_bytes(8));
        ControlDb::insert('INSERT INTO owners (tenant_id, name, email, password_hash) VALUES (?, ?, ?, ?)', [$tenantId, $opt['legacy-name'] ?? 'Dueño', $email, password_hash($password, PASSWORD_DEFAULT)]);
        $plan = SubscriptionService::planByCode('anual');
        // Acceso permanente (sin fecha de fin): es el restaurante propio
        ControlDb::insert("INSERT INTO subscriptions (tenant_id, plan_id, status, provider, current_period_start) VALUES (?, ?, 'active', 'manual', NOW())", [$tenantId, $plan['id'] ?? null]);
        Audit::log('system', null, $tenantId, 'tenant.imported', ['db' => $legacyDb]);
        out("✔ Restaurante '$slug' registrado sobre la BD $legacyDb con acceso permanente.");
        out("  Portal del dueño: " . SAAS_PORTAL_URL . "/entrar.php  ($email / $password)");
    }
}

// 4. Demo
if (isset($opt['demo'])) {
    if (ControlDb::value("SELECT id FROM tenants WHERE slug = 'demo'")) {
        out("• El restaurante 'demo' ya existe.");
    } else {
        $password = 'demo' . bin2hex(random_bytes(4));
        $r = Provisioner::signup([
            'slug' => 'demo', 'business_name' => 'Restaurante Demo', 'owner_name' => 'Demo',
            'email' => 'demo@kallipos.mx', 'phone' => '', 'password' => $password, 'source' => 'cli-demo',
        ]);
        out($r['provisioned'] ? "✔ Demo creado (BD " . Provisioner::dbNameFor('demo') . "). Dueño y POS: demo@kallipos.mx / admin — contraseña $password" : '✘ Demo registrado pero falló la BD: ' . $r['error']);
    }
}

out('Listo. Active SAAS_ENABLED=true en .env para usar el modo SaaS.');
