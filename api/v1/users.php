<?php
/**
 * POSSystemKalli API - Users Endpoint
 * 
 * Router para operaciones de usuarios
 * URL patterns:
 * GET    /api/v1/users              → lista de usuarios
 * GET    /api/v1/users/:id          → detalles de usuario
 * POST   /api/v1/users              → crear usuario
 * PUT    /api/v1/users/:id          → actualizar usuario
 * DELETE /api/v1/users/:id          → eliminar usuario
 * PUT    /api/v1/users/:id/password → cambiar contraseña
 * 
 * La lógica real está en:
 * - src/Controllers/UserController.php
 * - Métodos: list(), get(), create(), update(), delete(), changePassword()
 * 
 * @package Kalli\POS\API\v1
 */
?>
