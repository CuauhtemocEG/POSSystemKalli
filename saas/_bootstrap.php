<?php
/**
 * Arranque de las páginas del portal (/saas) y del panel (/saas/admin).
 * SAAS_PORTAL evita que config.php exija un restaurante en la petición.
 */
define('SAAS_PORTAL', true);
require_once dirname(__DIR__) . '/config.php';
require_once __DIR__ . '/_layout.php';

\POS\Saas\Web::boot(defined('SAAS_ADMIN_ZONE') ? 'admin' : 'portal');
