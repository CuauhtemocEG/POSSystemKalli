<?php
/**
 * POSSystemKalli API - Settings Endpoint
 * 
 * Router para operaciones de configuración
 * URL patterns:
 * GET    /api/v1/settings              → lista de configuraciones
 * GET    /api/v1/settings/:key        → obtener valor de configuración
 * PUT    /api/v1/settings/:key        → actualizar configuración
 * POST   /api/v1/settings/reset       → resetear a valores por defecto
 * 
 * La lógica real está en:
 * - src/Controllers/SettingsController.php
 * - Métodos: list(), get(), update(), reset()
 * 
 * @package Kalli\POS\API\v1
 */
?>
