<?php
/**
 * POSSystemKalli API - Authentication Endpoint
 * 
 * Router para operaciones de autenticación
 * URL patterns:
 * POST   /api/v1/auth/login            → autenticar usuario
 * POST   /api/v1/auth/logout           → cerrar sesión
 * POST   /api/v1/auth/refresh          → refrescar token JWT
 * GET    /api/v1/auth/me               → obtener usuario actual
 * POST   /api/v1/auth/change-password  → cambiar contraseña
 * 
 * La lógica real está en:
 * - src/Controllers/AuthController.php
 * - Métodos: login(), logout(), refresh(), me(), changePassword()
 * 
 * @package Kalli\POS\API\v1
 */
?>
