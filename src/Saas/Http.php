<?php
namespace POS\Saas;

/** Utilidades HTTP compartidas por el portal, el panel y el API Gateway. */
final class Http
{
    /**
     * IP real del cliente. Solo se confía en X-Forwarded-For si la petición
     * viene de un proxy listado en TRUSTED_PROXIES (evita falsificar la IP).
     */
    public static function clientIp(): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $trusted = defined('TRUSTED_PROXIES') ? TRUSTED_PROXIES : [];
        if ($trusted && in_array($remote, $trusted, true)) {
            $xff = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
            foreach (array_reverse(array_map('trim', explode(',', $xff))) as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP) && !in_array($ip, $trusted, true)) {
                    return $ip;
                }
            }
        }
        return $remote;
    }

    public static function isHttps(): bool
    {
        return function_exists('app_is_https') ? app_is_https() : !empty($_SERVER['HTTPS']);
    }

    /** ¿La petición espera JSON (AJAX, controladores o API)? */
    public static function wantsJson(): bool
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        return stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
            || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || strpos($uri, '/api/') !== false
            || strpos($uri, '/controllers/') !== false
            || strpos($uri, '/auth/') !== false;
    }

    public static function userAgent(): string
    {
        return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }
}
