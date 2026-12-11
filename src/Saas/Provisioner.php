<?php
namespace POS\Saas;

/**
 * Da de alta restaurantes: registro en la BD de control + BD propia del restaurante
 * (esquema de database/saas/tenant_schema.sql, datos base y usuario administrador).
 *
 * provision() es idempotente: si falla a la mitad se puede reintentar desde el
 * panel de administración sin duplicar tablas ni usuarios.
 */
final class Provisioner
{
    /**
     * Crea restaurante, dueño y prueba gratuita, y aprovisiona su BD.
     * @return array{tenant_id:int,owner_id:int,slug:string,provisioned:bool,error:?string}
     */
    public static function signup(array $in): array
    {
        $pdo = ControlDb::pdo();
        $slug = $in['slug'];
        $uuid = self::uuid();
        $dbName = self::dbNameFor($slug);
        $trialEnds = date('Y-m-d H:i:s', time() + SAAS_TRIAL_DAYS * 86400);

        $pdo->beginTransaction();
        try {
            $tenantId = ControlDb::insert(
                'INSERT INTO tenants (uuid, slug, business_name, db_name, status, signup_ip, signup_source) VALUES (?, ?, ?, ?, \'provisioning\', ?, ?)',
                [$uuid, $slug, $in['business_name'], $dbName, Http::clientIp(), $in['source'] ?? null]
            );
            $ownerId = ControlDb::insert(
                'INSERT INTO owners (tenant_id, name, email, phone, password_hash) VALUES (?, ?, ?, ?, ?)',
                [$tenantId, $in['owner_name'], strtolower($in['email']), $in['phone'] ?: null, password_hash($in['password'], PASSWORD_DEFAULT)]
            );
            ControlDb::insert(
                'INSERT INTO subscriptions (tenant_id, plan_id, status, trial_ends_at) VALUES (?, ?, \'trialing\', ?)',
                [$tenantId, $in['plan_id'] ?? null, $trialEnds]
            );
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        Audit::log('owner', $ownerId, $tenantId, 'tenant.signup', ['slug' => $slug, 'trial_ends_at' => $trialEnds]);

        $error = null;
        try {
            self::provision($tenantId, $in['password']);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            error_log('[saas] Falló el aprovisionamiento de ' . $slug . ': ' . $error);
            Audit::log('system', null, $tenantId, 'tenant.provision_failed', ['error' => mb_substr($error, 0, 250)]);
        }

        return ['tenant_id' => $tenantId, 'owner_id' => $ownerId, 'slug' => $slug, 'provisioned' => $error === null, 'error' => $error];
    }

    /**
     * Crea (o completa) la BD del restaurante y lo marca activo.
     * $adminPassword: contraseña del usuario "admin" del POS; si es null y el usuario no existe,
     * se genera una temporal y se devuelve.
     */
    public static function provision(int $tenantId, ?string $adminPassword = null): ?string
    {
        $tenant = ControlDb::fetch('SELECT t.*, o.name AS owner_name, o.email AS owner_email FROM tenants t LEFT JOIN owners o ON o.tenant_id = t.id WHERE t.id = ? ORDER BY o.id LIMIT 1', [$tenantId]);
        if (!$tenant) {
            throw new \RuntimeException('Restaurante no encontrado');
        }
        $db = (string) $tenant['db_name'];
        if (!preg_match('/^[a-z0-9_]{1,64}$/', $db)) {
            throw new \RuntimeException('Nombre de BD inválido');
        }

        $server = new \PDO(
            'mysql:host=' . SAAS_DB_HOST . ';port=' . SAAS_DB_PORT . ';charset=utf8mb4',
            SAAS_PROVISION_DB_USER,
            SAAS_PROVISION_DB_PASS,
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]
        );
        $server->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $server->exec("USE `$db`");
        // El esquema actual usa fechas por defecto '0000-00-00'; se crean sin modo estricto
        $server->exec("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
        $server->exec('SET FOREIGN_KEY_CHECKS = 0');

        $hasSchema = (bool) $server->query("SHOW TABLES LIKE 'usuarios'")->fetchColumn();
        if (!$hasSchema) {
            self::runSqlFile($server, APP_ROOT . '/database/saas/tenant_schema.sql');
            self::runSqlFile($server, APP_ROOT . '/database/saas/tenant_seed.sql');
        }
        $server->exec('SET FOREIGN_KEY_CHECKS = 1');

        $cfg = $server->prepare('INSERT INTO configuracion (clave, valor, tipo, descripcion) VALUES (?, ?, \'string\', ?) ON DUPLICATE KEY UPDATE valor = IF(valor = \'\' OR valor IS NULL, VALUES(valor), valor)');
        $cfg->execute(['empresa_nombre', $tenant['business_name'], 'Nombre del negocio']);
        $cfg->execute(['empresa_email', (string) $tenant['owner_email'], 'Correo del negocio']);

        $generated = null;
        $exists = $server->query("SELECT COUNT(*) FROM usuarios WHERE username = 'admin'")->fetchColumn();
        if (!(int) $exists) {
            if ($adminPassword === null) {
                $adminPassword = $generated = bin2hex(random_bytes(6));
            }
            $server->prepare('INSERT INTO usuarios (username, email, password_hash, nombre_completo, rol_id, activo) VALUES (\'admin\', ?, ?, ?, 1, 1)')
                ->execute([strtolower((string) $tenant['owner_email']) ?: null, password_hash($adminPassword, PASSWORD_DEFAULT), $tenant['owner_name'] ?: 'Administrador']);
        }

        ControlDb::exec("UPDATE tenants SET status = 'active' WHERE id = ? AND status = 'provisioning'", [$tenantId]);
        TenantRepository::forget((string) $tenant['slug']);
        Audit::log('system', null, $tenantId, 'tenant.provisioned', ['db' => $db]);
        return $generated;
    }

    public static function dbNameFor(string $slug): string
    {
        return substr(SAAS_TENANT_DB_PREFIX . str_replace('-', '_', $slug), 0, 64);
    }

    private static function runSqlFile(\PDO $pdo, string $file): void
    {
        $sql = (string) file_get_contents($file);
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
        foreach (preg_split('/;\s*(\r?\n|$)/', $sql) ?: [] as $stmt) {
            $stmt = trim($stmt);
            if ($stmt !== '') {
                $pdo->exec($stmt);
            }
        }
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
