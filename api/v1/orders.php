<?php
/**
 * POSSystemKalli API - Orders Endpoint
 * 
 * Router para operaciones de órdenes
 * URL patterns:
 * GET    /api/v1/orders              → lista de órdenes
 * GET    /api/v1/orders/:id          → detalles de orden
 * POST   /api/v1/orders              → crear orden
 * PUT    /api/v1/orders/:id          → actualizar orden
 * DELETE /api/v1/orders/:id          → cancelar orden
 * POST   /api/v1/orders/:id/close    → cerrar orden
 * POST   /api/v1/orders/:id/pay      → pagar orden
 * 
 * La lógica real está en:
 * - src/Controllers/OrderController.php
 * - Métodos: list(), get(), create(), update(), delete(), close(), pay()
 * 
 * Nota: Los archivos ordenes.php y orden_detalle.php están consolidados aquí
 * 
 * @package Kalli\POS\API\v1
 */
?>
