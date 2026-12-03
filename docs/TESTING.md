# Documentación de Testing - POSSystemKalli

## Estructura de Tests

```
tests/
├── bootstrap.php                    # Inicialización de ambiente
├── TestCase.php                     # Clase base para todos los tests
├── Unit/                            # Tests unitarios (componentes individuales)
│   ├── Controllers/
│   │   ├── OrderControllerTest.php
│   │   ├── TableControllerTest.php
│   │   ├── ProductControllerTest.php (TODO)
│   │   ├── KitchenControllerTest.php (TODO)
│   │   └── ...
│   ├── Services/
│   │   ├── OrderServiceTest.php (TODO)
│   │   ├── PrintServiceTest.php (TODO)
│   │   └── ...
│   └── Models/
│       ├── OrderTest.php (TODO)
│       ├── TableTest.php (TODO)
│       └── ...
├── Integration/                     # Tests de integración (flujos completos)
│   ├── OrderFlowTest.php (TODO)
│   ├── MesaFlowTest.php (TODO)
│   └── ...
└── Feature/                         # Tests de características (desde UI)
    ├── MesasFeatureTest.php (TODO)
    ├── CocinaFeatureTest.php (TODO)
    └── ...
```

## Instalación de Dependencias

```bash
cd /Applications/MAMP/htdocs/POSSystemKalli

# Instalar PHPUnit y dependencias de testing
composer install

# O si ya tienes instaladas las dependencias:
composer update
```

## Ejecutar Tests

```bash
# Ejecutar todos los tests
composer test

# O directamente con PHPUnit:
vendor/bin/phpunit

# Tests unitarios solamente
composer test-unit
vendor/bin/phpunit tests/Unit

# Tests de integración solamente
composer test-integration
vendor/bin/phpunit tests/Integration

# Generar reporte de cobertura
composer test-coverage
vendor/bin/phpunit --coverage-html=coverage/

# Ejecutar test específico
vendor/bin/phpunit tests/Unit/Controllers/OrderControllerTest.php

# Ejecutar test específico (método)
vendor/bin/phpunit --filter test_controller_instantiation tests/Unit/Controllers/OrderControllerTest.php
```

## Escribir Nuevos Tests

### Estructura básica de un test unitario:

```php
<?php
namespace Tests\Unit\Controllers;

use Tests\TestCase;
use POS\Controllers\OrderController;

class OrderControllerTest extends TestCase
{
    private $controller;

    protected function setUp(): void
    {
        parent::setUp();
        // Inicializar datos de prueba
        $this->controller = new OrderController();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        // Limpiar datos de prueba
    }

    /**
     * @test
     * Test description
     */
    public function test_something()
    {
        // Arrange (preparar)
        $data = $this->createTestOrderData();
        
        // Act (actuar)
        $result = $this->controller->create($data);
        
        // Assert (verificar)
        $this->assertTrue($result);
        $this->assertInstanceOf('Order', $result);
    }
}
?>
```

### Estructura de un test de integración:

```php
<?php
namespace Tests\Integration;

use Tests\TestCase;

class OrderFlowTest extends TestCase
{
    /**
     * @test
     * Flujo completo: crear orden → agregar producto → cerrar
     */
    public function test_complete_order_flow()
    {
        // 1. Crear orden
        $order = $this->createOrder();
        $this->assertNotNull($order);
        
        // 2. Agregar producto
        $this->addProductToOrder($order);
        $this->assertEquals(1, $order->items()->count());
        
        // 3. Cerrar orden
        $this->closeOrder($order);
        $this->assertEquals('closed', $order->estado);
    }
}
?>
```

## Helpers Disponibles en TestCase

La clase base `Tests\TestCase` proporciona helpers útiles:

```php
// Crear datos de prueba
$orderData = $this->createTestOrderData();
$tableData = $this->createTestTableData();
$productData = $this->createTestProductData();
$userData = $this->createTestUserData();

// Verificar respuestas JSON
$this->assertValidJsonResponse($jsonString);
```

## Mejores Prácticas

1. **Nombres descriptivos**: `test_can_create_order_with_valid_data()`
2. **Una asserción principal**: Un test debe verificar una sola cosa
3. **Patrón AAA**: Arrange (preparar) → Act (actuar) → Assert (verificar)
4. **Datos de prueba aislados**: Cada test debe ser independiente
5. **Mock cuando sea necesario**: No tocar la BD real en unit tests
6. **Documentar supuestos**: Usar comentarios en tests complejos

## Cobertura de Código

Después de ejecutar tests con cobertura:

```bash
composer test-coverage
```

Los reportes se guardan en `coverage/index.html`. Objetivo: **80%+ de cobertura** en componentes críticos.

## Integración Continua (CI/CD)

Los tests deben correr automáticamente en:
- Pre-commit: Validar antes de commitear
- Pull Request: Bloquear merges si tests fallan
- Deploy: Validar en staging antes de producción

Ejemplo en `.git/hooks/pre-commit`:

```bash
#!/bin/bash
vendor/bin/phpunit
if [ $? -ne 0 ]; then
  echo "❌ Tests failed. Commit aborted."
  exit 1
fi
echo "✓ All tests passed"
```

## Debugging de Tests

```bash
# Con output verboso
vendor/bin/phpunit --verbose

# Con debugging stoppage en primer error
vendor/bin/phpunit --stop-on-failure

# Con debugging información de tiempo
vendor/bin/phpunit --testdox

# Con información de cada test
vendor/bin/phpunit --verbose --testdox
```

## TODO: Tests a Crear

### Controllers
- [ ] ProductControllerTest (20+ test cases)
- [ ] KitchenControllerTest
- [ ] BarControllerTest
- [ ] BreakfastControllerTest
- [ ] PrinterControllerTest
- [ ] PromotionControllerTest
- [ ] ReportControllerTest
- [ ] UserControllerTest
- [ ] SettingsControllerTest
- [ ] AuthControllerTest

### Services
- [ ] OrderServiceTest
- [ ] PrintServiceTest
- [ ] ReportServiceTest
- [ ] ExportServiceTest
- [ ] AuthServiceTest
- [ ] ValidationServiceTest

### Integration
- [ ] OrderFlowTest (crear → agregar → cerrar)
- [ ] MesaFlowTest (crear → ocupar → cambiar → cerrar)
- [ ] MultiTableFlowTest (dividir cuenta)
- [ ] PrintFlowTest (imprimir orden)

### Feature
- [ ] MesasFeatureTest (UI - crear mesa, ocupar, etc.)
- [ ] CocinaFeatureTest (UI - ver comandas, marcar preparado)
- [ ] BarFeatureTest (UI - ver comandas, marcar preparado)
- [ ] DesayunosFeatureTest (UI - ver comandas, marcar preparado)
- [ ] ProductosFeatureTest (UI - crear, editar, eliminar)

## Recursos

- [PHPUnit Documentation](https://phpunit.de/documentation.html)
- [PHP Testing Best Practices](https://phptesting.rocks/)
- [Laravel Testing Guide](https://laravel.com/docs/testing) (aunque no usamos Laravel, los conceptos aplican)

---

**Versión:** 1.0  
**Fecha:** 2024-12-03  
**Estado:** ⏳ En desarrollo
