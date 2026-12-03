<?php
/**
 * Tests Bootstrap - POSSystemKalli
 * 
 * Inicializa el entorno de testing
 */

// Definir raíz del proyecto
define('PROJECT_ROOT', dirname(__DIR__));

// Cargar autoloader de Composer
require PROJECT_ROOT . '/vendor/autoload.php';

// Cargar variables de entorno
if (file_exists(PROJECT_ROOT . '/.env')) {
    $dotenv_lines = file(PROJECT_ROOT . '/.env');
    foreach ($dotenv_lines as $line) {
        $line = trim($line);
        if (empty($line) || strpos($line, '#') === 0) continue;
        
        if (strpos($line, '=') !== false) {
            [$key, $value] = explode('=', $line, 2);
            putenv(trim($key) . '=' . trim($value));
        }
    }
}

// Fallback a valores de testing
if (!getenv('APP_ENV')) {
    putenv('APP_ENV=testing');
}

// Cargar configuración de base de datos de testing
putenv('DB_HOST=' . (getenv('DB_HOST') ?: 'localhost'));
putenv('DB_PORT=' . (getenv('DB_PORT') ?: '3306'));
putenv('DB_NAME=' . (getenv('DB_NAME') ?: 'kallijag_pos_test'));
putenv('DB_USER=' . (getenv('DB_USER') ?: 'root'));
putenv('DB_PASS=' . (getenv('DB_PASS') ?: ''));

// Cargar clases de configuración necesarias
require PROJECT_ROOT . '/config/Application.php';

// Crear directorios necesarios para tests
@mkdir(PROJECT_ROOT . '/.phpunit.cache', 0777, true);
@mkdir(PROJECT_ROOT . '/coverage', 0777, true);

echo "✓ Testing environment initialized\n";
echo "  - APP_ENV: " . getenv('APP_ENV') . "\n";
echo "  - DB_NAME: " . getenv('DB_NAME') . "\n";
?>
