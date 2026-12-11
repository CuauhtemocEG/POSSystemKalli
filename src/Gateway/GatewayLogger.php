<?php
namespace POS\Gateway;

use POS\Saas\ControlDb;

/**
 * Bitácora estructurada del API Gateway.
 *  - Archivo: storage/logs/gateway-AAAA-MM-DD.log, una línea JSON por petición
 *    (lista para enviarse a Loki, Datadog, CloudWatch, ELK…).
 *  - BD de control: tabla api_request_logs, para el panel de administración.
 * Nunca registra cuerpos, cabeceras de autenticación ni valores sensibles de la query.
 */
final class GatewayLogger
{
    public static function log(int $status, int $bytesOut): void
    {
        $entry = [
            'ts'          => date('c'),
            'level'       => $status >= 500 ? 'error' : ($status >= 400 ? 'warn' : 'info'),
            'request_id'  => RequestContext::$requestId,
            'method'      => RequestContext::$method,
            'path'        => RequestContext::$path,
            'query'       => RequestContext::$query,
            'status'      => $status,
            'duration_ms' => RequestContext::durationMs(),
            'bytes_out'   => $bytesOut,
            'tenant_id'   => RequestContext::$tenantId,
            'api_key_id'  => RequestContext::$apiKeyId,
            'auth'        => RequestContext::$authType,
            'ip'          => RequestContext::$ip,
            'ua'          => RequestContext::$userAgent,
            'error_code'  => RequestContext::$errorCode,
        ];

        if (GATEWAY_LOG_FILE) {
            $dir = APP_ROOT . '/storage/logs';
            if (!is_dir($dir)) {
                @mkdir($dir, 0700, true);
            }
            @file_put_contents($dir . '/gateway-' . date('Y-m-d') . '.log', json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
        }

        if (GATEWAY_LOG_DB && SAAS_ENABLED) {
            try {
                ControlDb::exec(
                    'INSERT INTO api_request_logs (request_id, tenant_id, api_key_id, auth_type, method, path, query, status, duration_ms, bytes_out, ip, user_agent, error_code, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $entry['request_id'], $entry['tenant_id'], $entry['api_key_id'], $entry['auth'],
                        $entry['method'], mb_substr($entry['path'], 0, 255), $entry['query'] ?: null,
                        $status, $entry['duration_ms'], $bytesOut, $entry['ip'], $entry['ua'] ?: null,
                        $entry['error_code'], date('Y-m-d H:i:s') . sprintf('.%03d', (int) (fmod(microtime(true), 1) * 1000)),
                    ]
                );
            } catch (\Throwable $e) {
                error_log('[gateway] No se pudo guardar el log en BD: ' . $e->getMessage());
            }
        }
    }
}
