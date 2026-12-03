<?php
/**
 * POSSystemKalli API - Promotions Endpoint
 * 
 * Router para operaciones de promociones y descuentos
 * URL patterns:
 * GET    /api/v1/promotions              → lista de promociones
 * GET    /api/v1/promotions/:id          → detalles de promoción
 * POST   /api/v1/promotions              → crear promoción
 * PUT    /api/v1/promotions/:id          → actualizar promoción
 * DELETE /api/v1/promotions/:id          → eliminar promoción
 * POST   /api/v1/promotions/:id/calculate → calcular descuento para orden
 * GET    /api/v1/promotions/active      → promociones activas
 * 
 * La lógica real está en:
 * - src/Controllers/PromotionController.php
 * - Services/CalculationService.php (para cálculos)
 * - Métodos: list(), get(), create(), update(), delete(), calculate(), getActive()
 * 
 * Nota: Los archivos en promotionsController/ están consolidados aquí
 * 
 * @package Kalli\POS\API\v1
 */
?>
