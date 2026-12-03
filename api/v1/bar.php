<?php
/**
 * POSSystemKalli API - Bar Endpoint
 * 
 * Router para operaciones de bar
 * URL patterns:
 * GET    /api/v1/bar              → lista de órdenes en bar
 * GET    /api/v1/bar/:id          → detalles de orden
 * PUT    /api/v1/bar/:id/prepare  → marcar como en preparación
 * PUT    /api/v1/bar/:id/ready    → marcar como lista
 * GET    /api/v1/bar/search       → búsqueda
 * 
 * La lógica real está en:
 * - src/Controllers/BarController.php
 * - Métodos: list(), markPrepared(), markReady(), search()
 * 
 * @package Kalli\POS\API\v1
 */
?>
