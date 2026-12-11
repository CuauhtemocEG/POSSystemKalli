<?php
namespace POS\Gateway;

use POS\Saas\ControlDb;
use POS\Saas\Http;

/**
 * Llaves de API por restaurante.
 *
 * Formato: kp_live_ + 40 caracteres base62 (≈238 bits de entropía).
 * Solo se guarda el SHA-256 de la llave; la llave completa se muestra UNA vez al crearla.
 * Se envía como cabecera  X-Api-Key: kp_live_…  o  Authorization: Bearer kp_live_…
 *
 * Alcances (scopes): "*", "read", "write" o por recurso: "orders:read", "tables:*".
 */
final class ApiKeyService
{
    public const PREFIX = 'kp_live_';
    public const SCOPES = ['read' => 'Solo lectura', 'write' => 'Lectura y escritura', '*' => 'Acceso total'];

    public static function extractFromRequest(): ?string
    {
        $key = trim((string) ($_SERVER['HTTP_X_API_KEY'] ?? ''));
        if ($key === '') {
            $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
            if (preg_match('/^Bearer\s+(' . self::PREFIX . '\S+)$/', trim($auth), $m)) {
                $key = $m[1];
            }
        }
        return $key === '' ? null : $key;
    }

    /** @return array{plain:string,id:int,prefix:string} */
    public static function generate(int $tenantId, string $name, array $scopes, ?int $ratePerMin = null, ?string $expiresAt = null, ?string $allowedIps = null): array
    {
        $plain = self::PREFIX . self::randomBase62(40);
        $prefix = substr($plain, 0, 16);
        $id = ControlDb::insert(
            'INSERT INTO api_keys (tenant_id, name, prefix, key_hash, scopes, rate_limit_per_min, allowed_ips, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$tenantId, $name, $prefix, hash('sha256', $plain), json_encode(array_values($scopes)), $ratePerMin, $allowedIps ?: null, $expiresAt]
        );
        return ['plain' => $plain, 'id' => $id, 'prefix' => $prefix];
    }

    /** @return array{key:?array,error:?string} */
    public static function authenticate(string $plain): array
    {
        if (!preg_match('/^' . self::PREFIX . '[A-Za-z0-9]{40}$/', $plain)) {
            return ['key' => null, 'error' => 'invalid_api_key'];
        }
        $hash = hash('sha256', $plain);
        $row = ControlDb::fetch(
            'SELECT k.*, t.slug AS tenant_slug FROM api_keys k JOIN tenants t ON t.id = k.tenant_id WHERE k.key_hash = ?',
            [$hash]
        );
        if ($row === null || !hash_equals((string) $row['key_hash'], $hash)) {
            return ['key' => null, 'error' => 'invalid_api_key'];
        }
        if ($row['revoked_at'] !== null) {
            return ['key' => null, 'error' => 'revoked_api_key'];
        }
        if ($row['expires_at'] !== null && strtotime((string) $row['expires_at']) <= time()) {
            return ['key' => null, 'error' => 'expired_api_key'];
        }
        if (!self::ipAllowed((string) ($row['allowed_ips'] ?? ''), Http::clientIp())) {
            return ['key' => null, 'error' => 'ip_not_allowed'];
        }
        $row['scopes'] = json_decode((string) $row['scopes'], true) ?: [];
        unset($row['key_hash']);
        return ['key' => $row, 'error' => null];
    }

    /** ¿La llave permite esta operación? verb = read | write */
    public static function allows(array $key, string $resource, string $verb): bool
    {
        $scopes = $key['scopes'] ?? [];
        return in_array('*', $scopes, true)
            || in_array($verb, $scopes, true)
            || ($verb === 'read' && in_array('write', $scopes, true))
            || in_array($resource . ':*', $scopes, true)
            || in_array($resource . ':' . $verb, $scopes, true);
    }

    /** Registra el último uso (como mucho una escritura por minuto por llave). */
    public static function touch(array $key): void
    {
        if ($key['last_used_at'] === null || strtotime((string) $key['last_used_at']) < time() - 60) {
            ControlDb::exec('UPDATE api_keys SET last_used_at = ?, last_used_ip = ? WHERE id = ?', [ControlDb::now(), Http::clientIp(), $key['id']]);
        }
    }

    public static function listForTenant(int $tenantId): array
    {
        $rows = ControlDb::all('SELECT id, name, prefix, scopes, rate_limit_per_min, allowed_ips, last_used_at, last_used_ip, expires_at, revoked_at, created_at FROM api_keys WHERE tenant_id = ? ORDER BY revoked_at IS NULL DESC, id DESC', [$tenantId]);
        foreach ($rows as &$r) {
            $r['scopes'] = json_decode((string) $r['scopes'], true) ?: [];
        }
        return $rows;
    }

    public static function revoke(int $keyId, int $tenantId): bool
    {
        return ControlDb::exec('UPDATE api_keys SET revoked_at = ? WHERE id = ? AND tenant_id = ? AND revoked_at IS NULL', [ControlDb::now(), $keyId, $tenantId]) > 0;
    }

    /** Lista de IPs o rangos CIDR separados por comas; vacío = cualquiera. */
    public static function ipAllowed(string $list, string $ip): bool
    {
        $list = trim($list);
        if ($list === '') {
            return true;
        }
        foreach (array_filter(array_map('trim', explode(',', $list))) as $rule) {
            if (strpos($rule, '/') === false ? $rule === $ip : self::inCidr($ip, $rule)) {
                return true;
            }
        }
        return false;
    }

    private static function inCidr(string $ip, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr, 2) + [1 => ''];
        $ipBin = @inet_pton($ip);
        $netBin = @inet_pton($net);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin) || !ctype_digit($bits)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        $rem = $bits % 8;
        if (strncmp($ipBin, $netBin, $bytes) !== 0) {
            return false;
        }
        if ($rem === 0) {
            return true;
        }
        $mask = chr((0xFF << (8 - $rem)) & 0xFF);
        return (($ipBin[$bytes] & $mask) === ($netBin[$bytes] & $mask));
    }

    private static function randomBase62(int $length): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        $out = '';
        while (strlen($out) < $length) {
            $byte = ord(random_bytes(1));
            if ($byte < 248) { // 248 = 62*4: sin sesgo de módulo
                $out .= $alphabet[$byte % 62];
            }
        }
        return $out;
    }
}
