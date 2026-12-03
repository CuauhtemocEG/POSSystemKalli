<?php
/**
 * TestCase Base - POSSystemKalli
 * 
 * Clase base para todos los tests
 */

namespace Tests;

use PHPUnit\Framework\TestCase as PHPUnitTestCase;

class TestCase extends PHPUnitTestCase
{
    /**
     * Setup test environment
     */
    protected function setUp(): void
    {
        parent::setUp();
        // Puede ser usado por subclases para inicializar datos de test
    }

    /**
     * Teardown test environment
     */
    protected function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * Helper: crear objeto mock con expectativas
     */
    protected function createMockDatabase()
    {
        // Puede ser extendido para mocking de DB
    }

    /**
     * Helper: Verificar respuesta JSON válida
     */
    protected function assertValidJsonResponse(string $json)
    {
        $this->assertIsString($json);
        $decoded = json_decode($json, true);
        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('success', $decoded);
        $this->assertArrayHasKey('timestamp', $decoded);
    }

    /**
     * Helper: Crear datos de orden de prueba
     */
    protected function createTestOrderData()
    {
        return [
            'mesa_id' => 1,
            'mesero_id' => 1,
            'items' => [
                [
                    'producto_id' => 1,
                    'cantidad' => 2,
                    'precio' => 100.00
                ]
            ]
        ];
    }

    /**
     * Helper: Crear datos de mesa de prueba
     */
    protected function createTestTableData()
    {
        return [
            'nombre' => 'A1',
            'capacidad' => 4,
            'ubicacion' => 'Comedor'
        ];
    }

    /**
     * Helper: Crear datos de producto de prueba
     */
    protected function createTestProductData()
    {
        return [
            'nombre' => 'Ceviche',
            'descripcion' => 'Ceviche de camarón',
            'precio' => 150.00,
            'categoria_id' => 1,
            'activo' => true
        ];
    }

    /**
     * Helper: Crear datos de usuario de prueba
     */
    protected function createTestUserData()
    {
        return [
            'nombre' => 'Test User',
            'email' => 'test@example.com',
            'username' => 'testuser',
            'password' => 'password123',
            'rol_id' => 2, // mesero
            'activo' => true
        ];
    }
}
?>
