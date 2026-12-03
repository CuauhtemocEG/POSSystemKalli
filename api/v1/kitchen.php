<?php
/**
 * POSSystemKalli API - Kitchen Endpoint
 * 
 * Router para operaciones de cocina
 * URL patterns:
 * GET    /api/v1/kitchen              → lista de órdenes en cocina
 * GET    /api/v1/kitchen/:id          → detalles de orden
 * PUT    /api/v1/kitchen/:id/prepare  → marcar como en preparación
 * PUT    /api/v1/kitchen/:id/ready    → marcar como lista
 * GET    /api/v1/kitchen/:id/stats    → estadísticas
 * GET    /api/v1/kitchen/search       → búsqueda
 * 
 * @package Kalli\POS\API\v1
 */

// Este archivo es cargado por v1.php router
// El router detecta el recurso 'kitchen' y usa este mapeo
// La lógica está en KitchenController

// Este archivo actúa como delegador/wrapper
// Mantiene la compatibilidad con la estructura de archivos individual

// La lógica real está en:
// - src/Controllers/KitchenController.php
// - Métodos: list(), markPrepared(), markReady(), search(), getStats()

// Si necesitas hacer lógica específica de API, agrégala aquí
// Por ejemplo: validación, transformación de datos, etc.

// Ejemplo de endpoint personalizado:
// if ($_SERVER['REQUEST_METHOD'] === 'GET' && preg_match('#/api/v1/kitchen/stats#', $_SERVER['REQUEST_URI'])) {
//     $controller->getStats();
//     exit;
// }

// Por defecto, el router en v1.php maneja todo según el patrón REST
// y delega a los métodos del controller
?>
