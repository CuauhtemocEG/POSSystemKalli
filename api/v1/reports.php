<?php
/**
 * POSSystemKalli API - Reports Endpoint
 * 
 * Router para operaciones de reportes
 * URL patterns:
 * GET    /api/v1/reports              → lista de reportes disponibles
 * GET    /api/v1/reports/:id          → detalles de reporte
 * POST   /api/v1/reports              → generar nuevo reporte
 * GET    /api/v1/reports/:id/download → descargar reporte
 * GET    /api/v1/reports/:id/stats    → estadísticas
 * 
 * La lógica real está en:
 * - src/Controllers/ReportController.php
 * - Métodos: list(), get(), create(), download(), getStats()
 * 
 * @package Kalli\POS\API\v1
 */
?>
