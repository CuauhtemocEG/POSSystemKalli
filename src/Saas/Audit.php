<?php
namespace POS\Saas;

use POS\Gateway\RequestContext;

/** Bitácora de auditoría del plano de control (quién hizo qué, cuándo y desde dónde). */
final class Audit
{
    public static function log(string $actorType, ?int $actorId, ?int $tenantId, string $action, array $details = []): void
    {
        try {
            ControlDb::exec(
                'INSERT INTO audit_log (actor_type, actor_id, tenant_id, action, details, ip, request_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [
                    $actorType, $actorId, $tenantId, $action,
                    $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                    PHP_SAPI === 'cli' ? null : Http::clientIp(),
                    RequestContext::$requestId !== '' ? RequestContext::$requestId : null,
                ]
            );
        } catch (\Throwable $e) {
            error_log('[audit] ' . $action . ': ' . $e->getMessage());
        }
    }

    public static function forTenant(int $tenantId, int $limit = 50): array
    {
        return ControlDb::all('SELECT * FROM audit_log WHERE tenant_id = ? ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)), [$tenantId]);
    }
}
