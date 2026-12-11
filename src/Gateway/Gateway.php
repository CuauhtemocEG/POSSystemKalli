<?php
namespace POS\Gateway;

use POS\Saas\Http;
use POS\Saas\TenantResolver;

/**
 * API Gateway: puerta única de /api/*. Cada petición pasa por:
 *
 *   1. Trazabilidad     X-Request-Id (se respeta el del cliente), tiempo de respuesta
 *   2. Cabeceras        seguridad (nosniff, DENY, CSP, HSTS, no-store), sin X-Powered-By
 *   3. CORS             solo orígenes de CORS_ALLOWED_ORIGINS; preflight 204
 *   4. Validación       método permitido, ruta sana, tamaño del cuerpo, JSON válido
 *   5. Autenticación    llave de API (X-Api-Key / Bearer) o sesión web del POS
 *   6. Restaurante      la llave fija el tenant; debe coincidir con el subdominio
 *   7. Suscripción      sin suscripción activa → 402
 *   8. Rate limiting    por llave (según plan), por sesión o por IP; cabeceras X-RateLimit-*
 *   9. Autorización     alcances de la llave (read / write / recurso:verbo)
 *  10. Despacho         rutas propias (/health, /me) o el router v1
 *  11. Respuesta        errores uniformes application/problem+json (RFC 9457) con request_id
 *  12. Bitácora         una línea JSON por petición (archivo + BD), también si hubo fatal o exit
 */
final class Gateway
{
    private const METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];
    private const PUBLIC_ROUTES = ['/v1/health'];

    /** @var array{type:string,tenant_id:?int,api_key_id:?int,user_id:?int,name:string,scopes:array} */
    private static array $principal = ['type' => 'anonymous', 'tenant_id' => null, 'api_key_id' => null, 'user_id' => null, 'name' => '', 'scopes' => []];
    private static ?array $rate = null;
    private static bool $finished = false;

    /**
     * @param callable(string $route, string $resource):void $dispatchV1 ejecuta el router v1
     */
    public static function handle(callable $dispatchV1): void
    {
        RequestContext::init();
        ob_start();
        register_shutdown_function([self::class, 'finish']);

        try {
            self::securityHeaders();
            self::cors();
            self::validateRequest();

            $route = self::route();
            $resource = explode('/', trim(substr($route, 3), '/'))[0] ?? '';

            if (in_array($route, self::PUBLIC_ROUTES, true)) {
                self::rateLimit('ip:' . RequestContext::$ip, GATEWAY_ANON_RATE_LIMIT);
                self::json(200, ['status' => 'ok', 'service' => SAAS_PRODUCT_NAME, 'version' => APP_VERSION, 'time' => date('c'), 'request_id' => RequestContext::$requestId]);
                return;
            }

            self::authenticate();
            self::applyRateLimit();
            self::authorize($resource);

            if ($route === '/v1/me') {
                self::json(200, self::meResponse());
                return;
            }

            if ($resource === '') {
                throw new HttpError(404, 'not_found', 'Recurso no encontrado.');
            }

            define('GATEWAY_ROUTE', substr($route, 3));            // "/tables/5"
            define('GATEWAY_PRINCIPAL', self::$principal);
            $dispatchV1($route, $resource);
        } catch (HttpError $e) {
            self::problem($e->status, $e->errorCode, $e->getMessage(), $e->headers, $e->extra);
        } catch (\Throwable $e) {
            error_log(sprintf('[gateway] %s %s request_id=%s: %s en %s:%d', RequestContext::$method, RequestContext::$path, RequestContext::$requestId, $e->getMessage(), $e->getFile(), $e->getLine()));
            self::problem(500, 'internal_error', 'Error interno. Reporta el request_id a soporte.');
        }
    }

    // ── 2. Cabeceras de seguridad ───────────────────────────
    private static function securityHeaders(): void
    {
        header_remove('X-Powered-By');
        header('X-Request-Id: ' . RequestContext::$requestId);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');
        if (Http::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    // ── 3. CORS ─────────────────────────────────────────────
    private static function cors(): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $allowed = cors_allowed_origin($origin);
        if ($allowed !== null) {
            header('Access-Control-Allow-Origin: ' . $allowed);
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Expose-Headers: X-Request-Id, X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset, Retry-After');
        }
        header('Vary: Origin');

        if (RequestContext::$method === 'OPTIONS') {
            if ($origin !== null && $allowed === null) {
                throw new HttpError(403, 'origin_not_allowed', 'Origen no permitido por la política CORS.');
            }
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Api-Key, X-Request-Id, Idempotency-Key');
            header('Access-Control-Max-Age: 600');
            http_response_code(204);
            exit;
        }
    }

    // ── 4. Validación ───────────────────────────────────────
    private static function validateRequest(): void
    {
        if (!in_array(RequestContext::$method, self::METHODS, true)) {
            throw new HttpError(405, 'method_not_allowed', 'Método HTTP no permitido.', ['Allow' => implode(', ', self::METHODS)]);
        }

        $maxBytes = GATEWAY_MAX_BODY_KB * 1024;
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $maxBytes) {
            throw new HttpError(413, 'payload_too_large', 'El cuerpo de la petición excede ' . GATEWAY_MAX_BODY_KB . ' KB.');
        }

        if (in_array(RequestContext::$method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $body = (string) file_get_contents('php://input', false, null, 0, $maxBytes + 1);
            if (strlen($body) > $maxBytes) {
                throw new HttpError(413, 'payload_too_large', 'El cuerpo de la petición excede ' . GATEWAY_MAX_BODY_KB . ' KB.');
            }
            $type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
            if ($body !== '' && strpos($type, 'application/json') === 0) {
                json_decode($body);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new HttpError(400, 'invalid_json', 'El cuerpo no es JSON válido: ' . json_last_error_msg());
                }
            }
        }
    }

    /** Ruta relativa a /api, normalizada y con versión: "/v1/tables/5". */
    private static function route(): string
    {
        $path = RequestContext::$path;
        if (strpos($path, "\0") !== false || strpos($path, '..') !== false || strpos($path, '//') !== false) {
            throw new HttpError(400, 'invalid_path', 'Ruta inválida.');
        }
        $pos = strpos($path, '/api');
        $route = $pos === false ? '/' : substr($path, $pos + 4);
        $route = '/' . trim(preg_replace('#/index\.php$#', '', $route) ?? '', '/');

        if (!preg_match('#^/v\d+(/|$)#', $route)) {
            $route = '/v1' . ($route === '/' ? '' : $route);   // sin versión = v1 (compatibilidad)
        }
        if (!preg_match('#^/v1(/|$)#', $route)) {
            throw new HttpError(404, 'unsupported_version', 'Versión de API no disponible. Versiones: v1.', [], ['available_versions' => ['v1']]);
        }
        if (!preg_match('#^/v1(/[A-Za-z0-9_.-]+)*$#', $route)) {
            throw new HttpError(400, 'invalid_path', 'Ruta inválida.');
        }
        return $route;
    }

    // ── 5-7. Autenticación, restaurante y suscripción ───────
    private static function authenticate(): void
    {
        $presentedKey = ApiKeyService::extractFromRequest();

        if ($presentedKey !== null) {
            if (!SAAS_ENABLED) {
                self::failedAuth('invalid_api_key');
            }
            if (TenantResolver::error() !== null) {
                throw new HttpError(503, 'service_unavailable', 'Servicio no disponible temporalmente.', ['Retry-After' => '30']);
            }
            $key = TenantResolver::apiKey();
            if ($key === null) {
                self::failedAuth(TenantResolver::apiKeyError() ?? 'invalid_api_key');
            }
            $host = TenantResolver::hostSlug();
            if ($host !== null && $host !== $key['tenant_slug']) {
                throw new HttpError(403, 'tenant_mismatch', 'La llave de API no pertenece a este restaurante.');
            }
            self::$principal = [
                'type'       => 'api_key',
                'tenant_id'  => (int) $key['tenant_id'],
                'api_key_id' => (int) $key['id'],
                'user_id'    => null,
                'name'       => (string) $key['name'],
                'scopes'     => $key['scopes'],
            ];
            RequestContext::$tenantId = (int) $key['tenant_id'];
            RequestContext::$apiKeyId = (int) $key['id'];
            RequestContext::$authType = 'api_key';
            self::requireActiveSubscription();
            ApiKeyService::touch($key);
            return;
        }

        // Sesión web del POS (las pantallas que llaman a la API con su cookie)
        if (isset($_COOKIE[session_name()]) && session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!empty($_SESSION['authenticated']) && !empty($_SESSION['user_data'])) {
            if (SAAS_ENABLED) {
                if (TENANT_SLUG === null || ($_SESSION['tenant_slug'] ?? null) !== TENANT_SLUG) {
                    throw new HttpError(401, 'session_tenant_mismatch', 'La sesión no corresponde a este restaurante. Inicia sesión de nuevo.');
                }
                self::requireActiveSubscription();
            }
            // Peticiones que cambian datos con cookie: exigir JSON o X-Requested-With (anti-CSRF)
            if (!in_array(RequestContext::$method, ['GET', 'HEAD'], true)) {
                $type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
                if (strpos($type, 'application/json') !== 0 && strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest') {
                    throw new HttpError(403, 'csrf_protection', 'Las peticiones con sesión deben enviarse como JSON o con X-Requested-With.');
                }
            }
            self::$principal = [
                'type'       => 'session',
                'tenant_id'  => TENANT_ID,
                'api_key_id' => null,
                'user_id'    => (int) ($_SESSION['user_data']['user_id'] ?? 0),
                'name'       => (string) ($_SESSION['user_data']['username'] ?? ''),
                'scopes'     => ['*'],
            ];
            RequestContext::$tenantId = TENANT_ID;
            RequestContext::$authType = 'session';
            return;
        }

        RequestContext::$authType = 'anonymous';
        self::rateLimit('ip:' . RequestContext::$ip, GATEWAY_ANON_RATE_LIMIT);
        throw new HttpError(401, 'authentication_required', 'Se requiere una llave de API (X-Api-Key) o una sesión iniciada.', ['WWW-Authenticate' => 'Bearer realm="api"']);
    }

    /** Credencial inválida: 401 y un límite estricto por IP contra fuerza bruta de llaves. */
    private static function failedAuth(string $code): void
    {
        RequestContext::$authType = 'api_key';
        $limiter = new RateLimiter();
        $hit = $limiter->hit('authfail:' . RequestContext::$ip, 20, 300);
        if (!$hit['allowed']) {
            throw new HttpError(429, 'too_many_auth_failures', 'Demasiados intentos con credenciales inválidas. Espera unos minutos.', ['Retry-After' => (string) max(1, $hit['reset'] - time())]);
        }
        $messages = [
            'invalid_api_key' => 'Llave de API inválida.',
            'revoked_api_key' => 'La llave de API fue revocada.',
            'expired_api_key' => 'La llave de API expiró.',
            'ip_not_allowed'  => 'La llave de API no está autorizada desde esta IP.',
        ];
        throw new HttpError($code === 'ip_not_allowed' ? 403 : 401, $code, $messages[$code] ?? 'Credencial inválida.', ['WWW-Authenticate' => 'Bearer realm="api", error="invalid_token"']);
    }

    private static function requireActiveSubscription(): void
    {
        $access = TenantResolver::access();
        if ($access === null || !$access['allowed']) {
            throw new HttpError(402, 'subscription_inactive', 'La suscripción del restaurante no está activa.', [], ['subscription_state' => $access['state'] ?? 'unknown']);
        }
    }

    // ── 8. Rate limiting ────────────────────────────────────
    private static function applyRateLimit(): void
    {
        $p = self::$principal;
        if ($p['type'] === 'api_key') {
            $key = TenantResolver::apiKey();
            $tenant = TenantResolver::tenant();
            $limit = (int) ($key['rate_limit_per_min'] ?? 0) ?: (int) ($tenant['api_rate_limit_per_min'] ?? 0) ?: GATEWAY_DEFAULT_RATE_LIMIT;
            self::rateLimit('key:' . $p['api_key_id'], $limit);
        } else {
            self::rateLimit('sess:' . ($p['tenant_id'] ?? 0) . ':' . $p['user_id'], GATEWAY_DEFAULT_RATE_LIMIT);
        }
    }

    private static function rateLimit(string $bucket, int $limit): void
    {
        $r = (new RateLimiter())->hit($bucket, $limit);
        self::$rate = $r;
        header('X-RateLimit-Limit: ' . $r['limit']);
        header('X-RateLimit-Remaining: ' . $r['remaining']);
        header('X-RateLimit-Reset: ' . $r['reset']);
        if (!$r['allowed']) {
            $retry = (string) max(1, $r['reset'] - time());
            throw new HttpError(429, 'rate_limited', 'Límite de peticiones excedido (' . $r['limit'] . ' por minuto).', ['Retry-After' => $retry]);
        }
    }

    // ── 9. Autorización por alcances ────────────────────────
    private static function authorize(string $resource): void
    {
        if (self::$principal['type'] !== 'api_key') {
            return; // la sesión web usa los permisos de rol del POS (auth-check + controladores)
        }
        $verb = in_array(RequestContext::$method, ['GET', 'HEAD'], true) ? 'read' : 'write';
        if ($resource === 'auth' || $resource === 'users' || $resource === 'settings') {
            // Recursos sensibles: requieren alcance explícito o total
            if (!in_array('*', self::$principal['scopes'], true) && !in_array($resource . ':' . $verb, self::$principal['scopes'], true)) {
                throw new HttpError(403, 'insufficient_scope', "La llave no tiene permiso para {$resource}:{$verb}.");
            }
            return;
        }
        if ($resource !== '' && $resource !== 'me' && !ApiKeyService::allows(TenantResolver::apiKey(), $resource, $verb)) {
            throw new HttpError(403, 'insufficient_scope', "La llave no tiene permiso para {$resource}:{$verb}.");
        }
    }

    private static function meResponse(): array
    {
        $t = TenantResolver::tenant();
        $access = TenantResolver::access();
        return [
            'success'    => true,
            'request_id' => RequestContext::$requestId,
            'principal'  => [
                'type'   => self::$principal['type'],
                'name'   => self::$principal['name'],
                'scopes' => self::$principal['scopes'],
            ],
            'tenant' => $t ? [
                'slug'         => $t['slug'],
                'name'         => $t['business_name'],
                'plan'         => $t['plan_code'],
                'subscription' => $access['state'] ?? null,
                'valid_until'  => $access['until'] ?? null,
            ] : null,
            'rate_limit' => self::$rate,
        ];
    }

    // ── Respuestas ──────────────────────────────────────────
    private static function json(int $status, array $data): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Error uniforme (RFC 9457). Incluye "success"/"error" por compatibilidad con los clientes actuales. */
    public static function problem(int $status, string $code, string $detail, array $headers = [], array $extra = []): void
    {
        RequestContext::$errorCode = $code;
        while (ob_get_level() > 1) {
            ob_end_clean();
        }
        if (ob_get_level() === 1) {
            ob_clean();
        }
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/problem+json; charset=utf-8');
            foreach ($headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }
        echo json_encode([
            'type'       => 'about:blank',
            'title'      => self::reason($status),
            'status'     => $status,
            'code'       => $code,
            'detail'     => $detail,
            'request_id' => RequestContext::$requestId,
            'timestamp'  => date('c'),
            'success'    => false,
            'error'      => $detail,
        ] + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // ── 12. Cierre: errores fatales, cabeceras finales y bitácora ──
    public static function finish(): void
    {
        if (self::$finished) {
            return;
        }
        self::$finished = true;

        $fatal = error_get_last();
        if ($fatal !== null && in_array($fatal['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            error_log(sprintf('[gateway] FATAL request_id=%s: %s en %s:%d', RequestContext::$requestId, $fatal['message'], $fatal['file'], $fatal['line']));
            self::problem(500, 'internal_error', 'Error interno. Reporta el request_id a soporte.');
        }

        $status = (int) http_response_code();
        if ($status === 0) {
            $status = 200;
        }

        // Respuestas de error de los controladores v1: añadir request_id para trazarlas
        if ($status >= 400 && RequestContext::$errorCode === null && ob_get_level() > 0) {
            $body = (string) ob_get_contents();
            $data = json_decode($body, true);
            if (is_array($data) && !isset($data['request_id'])) {
                $data['request_id'] = RequestContext::$requestId;
                RequestContext::$errorCode = isset($data['code']) && is_string($data['code']) ? $data['code'] : 'http_' . $status;
                ob_clean();
                echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        $bytes = 0;
        for ($i = ob_get_level(); $i > 0; $i--) {
            $bytes += (int) ob_get_length();
        }
        if (!headers_sent()) {
            header('X-Response-Time: ' . RequestContext::durationMs() . 'ms');
            header('Server-Timing: app;dur=' . RequestContext::durationMs());
        }

        GatewayLogger::log($status, $bytes);
    }

    private static function reason(int $status): string
    {
        return [
            400 => 'Bad Request', 401 => 'Unauthorized', 402 => 'Payment Required', 403 => 'Forbidden',
            404 => 'Not Found', 405 => 'Method Not Allowed', 413 => 'Payload Too Large', 415 => 'Unsupported Media Type',
            429 => 'Too Many Requests', 500 => 'Internal Server Error', 503 => 'Service Unavailable',
        ][$status] ?? 'Error';
    }
}
