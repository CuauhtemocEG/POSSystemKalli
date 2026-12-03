<?php
/**
 * POSSystemKalli API - Products Endpoint
 * 
 * Router para operaciones de productos
 * URL patterns:
 * GET    /api/v1/products              → lista de productos
 * GET    /api/v1/products/:id          → detalles de producto
 * POST   /api/v1/products              → crear producto
 * PUT    /api/v1/products/:id          → actualizar producto
 * DELETE /api/v1/products/:id          → eliminar producto
 * GET    /api/v1/products/categories   → lista de categorías
 * GET    /api/v1/products/:category    → productos por categoría
 * POST   /api/v1/products/import       → importar desde CSV
 * 
 * La lógica real está en:
 * - src/Controllers/ProductController.php
 * - Services/ImportService.php (para CSV)
 * - Métodos: list(), get(), create(), update(), delete(), getCategories(), getByCategory(), import()
 * 
 * Nota: Los archivos en productController/ están consolidados aquí
 * 
 * @package Kalli\POS\API\v1
 */
?>
