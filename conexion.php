<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/vendor/autoload.php';

function conexion() {
    try {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true // Habilitar buffering para evitar errores de consultas múltiples
            ]
        );
        return $pdo;
    } catch (PDOException $e) {
        error_log("Error de conexión a la base de datos: " . $e->getMessage());
        throw new Exception("Error de conexión a la base de datos");
    }
}

// Inicializar sesión si no está iniciada (las opciones seguras de la cookie se fijan en config.php)
// Las llamadas con llave de API (API Gateway) no usan sesión ni reciben cookie.
if (session_status() === PHP_SESSION_NONE && (!defined('GATEWAY_PRINCIPAL') || GATEWAY_PRINCIPAL['type'] !== 'api_key')) {
    session_start();
}