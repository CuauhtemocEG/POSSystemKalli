<?php
/**
 * Aplica un archivo SQL a la BD de TODOS los restaurantes (modo SaaS).
 * Úselo para cada cambio de esquema; también actualice database/saas/tenant_schema.sql
 * para que los restaurantes nuevos nazcan con el esquema al día.
 *
 *   php scripts/saas_migrate.php database/migrations/2026_12_04_usuarios_email_opcional.sql [--dry-run]
 *
 * Registra cada migración aplicada en la tabla schema_migrations de cada BD,
 * así es seguro volver a ejecutarlo: solo corre donde falta.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config.php';

use POS\Saas\ControlDb;

$file = $argv[1] ?? '';
$dry = in_array('--dry-run', $argv, true);
if ($file === '' || !is_file($file)) {
    fwrite(STDERR, "Uso: php scripts/saas_migrate.php ruta/al/archivo.sql [--dry-run]\n");
    exit(1);
}
$name = basename($file);
$sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($file));
$statements = array_values(array_filter(array_map('trim', preg_split('/;\s*(\r?\n|$)/', (string) $sql) ?: [])));

$tenants = ControlDb::all("SELECT id, slug, db_name FROM tenants WHERE status IN ('active', 'suspended') ORDER BY id");
$pdo = new PDO('mysql:host=' . SAAS_DB_HOST . ';port=' . SAAS_DB_PORT . ';charset=utf8mb4', SAAS_PROVISION_DB_USER, SAAS_PROVISION_DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$applied = $skipped = $failed = 0;
foreach ($tenants as $t) {
    $db = $t['db_name'];
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $db)) {
        continue;
    }
    try {
        $pdo->exec("USE `$db`");
        $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(190) PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
        $st = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE name = ?');
        $st->execute([$name]);
        if ($st->fetchColumn()) {
            $skipped++;
            continue;
        }
        if ($dry) {
            echo "· {$t['slug']} ($db): pendiente\n";
            continue;
        }
        foreach ($statements as $stmt) {
            $pdo->exec($stmt);
        }
        $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
        echo "✔ {$t['slug']} ($db)\n";
        $applied++;
    } catch (Throwable $e) {
        echo "✘ {$t['slug']} ($db): " . $e->getMessage() . "\n";
        $failed++;
    }
}
echo "\n$name → aplicadas: $applied · ya estaban: $skipped · fallidas: $failed" . ($dry ? ' (simulación)' : '') . "\n";
exit($failed ? 1 : 0);
