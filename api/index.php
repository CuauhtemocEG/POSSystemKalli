<?php
/**
 * Punto de entrada único de la API: todo /api/* pasa por el API Gateway
 * (src/Gateway/Gateway.php): trazabilidad, seguridad, autenticación por llave
 * o sesión, límite de peticiones, alcances, errores uniformes y bitácora.
 *
 *   GET  /api/v1/health      estado del servicio (público)
 *   GET  /api/v1/me          quién llama, restaurante, plan y límite
 *   *    /api/v1/{recurso}…  router v1 (api/v1.php → src/Controllers)
 *
 * Las URLs llegan aquí por api/.htaccess.
 */

define('GATEWAY_REQUEST', true);

// Lee la llave de API (si la hay) para resolver el restaurante y su BD
require_once __DIR__ . '/../config.php';

\POS\Gateway\Gateway::handle(static function (string $route, string $resource): void {
    require __DIR__ . '/v1.php';
});
