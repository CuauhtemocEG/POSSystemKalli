<?php
/**
 * POSSystemKalli API - Breakfast Endpoint
 * 
 * Router para operaciones de desayunos
 * URL patterns:
 * GET    /api/v1/breakfast              → lista de órdenes en desayunos
 * GET    /api/v1/breakfast/:id          → detalles de orden
 * PUT    /api/v1/breakfast/:id/prepare  → marcar como en preparación
 * PUT    /api/v1/breakfast/:id/ready    → marcar como lista
 * GET    /api/v1/breakfast/search       → búsqueda
 * 
 * La lógica real está en:
 * - src/Controllers/BreakfastController.php
 * - Métodos: list(), markPrepared(), markReady(), search()
 * 
 * @package Kalli\POS\API\v1
 */
?>
