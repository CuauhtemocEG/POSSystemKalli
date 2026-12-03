<?php
/**
 * POSSystemKalli API - Tables Endpoint
 * 
 * Router para operaciones de mesas
 * URL patterns:
 * GET    /api/v1/tables              → lista de mesas con estado
 * GET    /api/v1/tables/:id          → detalles de mesa
 * POST   /api/v1/tables              → crear mesa
 * PUT    /api/v1/tables/:id          → actualizar mesa
 * DELETE /api/v1/tables/:id          → eliminar mesa
 * GET    /api/v1/tables/status       → estado de todas las mesas
 * 
 * La lógica real está en:
 * - src/Controllers/TableController.php
 * - Métodos: list(), get(), create(), update(), delete(), status()
 * 
 * Nota: El archivo estado_mesas.php está consolidado aquí
 * 
 * @package Kalli\POS\API\v1
 */
?>
