<?php
namespace POS\Gateway;

use POS\Saas\Http;

/**
 * Datos de trazabilidad de la petición en curso. El request_id viaja en la
 * cabecera X-Request-Id (se respeta el del cliente si es válido), aparece en
 * cada respuesta de error y en cada línea de log, para seguir una petición de punta a punta.
 */
final class RequestContext
{
    public static string $requestId = '';
    public static float $start = 0.0;
    public static string $method = 'GET';
    public static string $path = '/';
    public static string $query = '';
    public static string $ip = '';
    public static string $userAgent = '';
    public static ?int $tenantId = null;
    public static ?int $apiKeyId = null;
    public static ?string $authType = null;   // api_key | session | anonymous
    public static ?string $errorCode = null;

    public static function init(): void
    {
        self::$start = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
        $incoming = (string) ($_SERVER['HTTP_X_REQUEST_ID'] ?? '');
        self::$requestId = preg_match('/^[A-Za-z0-9._:-]{8,64}$/', $incoming) ? $incoming : self::newId();
        self::$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        self::$path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
        self::$query = self::redactQuery((string) ($_SERVER['QUERY_STRING'] ?? ''));
        self::$ip = Http::clientIp();
        self::$userAgent = Http::userAgent();
    }

    public static function durationMs(): int
    {
        return (int) round((microtime(true) - self::$start) * 1000);
    }

    /** ID ordenable en el tiempo: 12 hex de milisegundos + 20 hex aleatorios. */
    public static function newId(): string
    {
        return sprintf('%012x', (int) (microtime(true) * 1000)) . bin2hex(random_bytes(10));
    }

    /** Oculta valores sensibles de la query string antes de registrarla. */
    public static function redactQuery(string $query): string
    {
        if ($query === '') {
            return '';
        }
        parse_str($query, $params);
        array_walk_recursive($params, static function (&$v, $k) {
            if (preg_match('/pass|token|secret|key|auth|signature|pin|card/i', (string) $k)) {
                $v = '[redacted]';
            }
        });
        return mb_substr(http_build_query($params), 0, 500);
    }
}
