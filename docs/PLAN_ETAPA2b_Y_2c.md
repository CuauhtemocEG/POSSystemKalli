# ETAPA 2b y 2c - Plan de Integración y Testing

## Resumen

Después de completar Etapa 2a con 5 Helpers y 4 Services (~2,470 líneas), la siguiente fase es:

**Fase 2b - Integración de Lógica (3-4 horas)**
- Integrar Helpers y Services en 11 Controllers
- Reemplazar lógica duplicada con llamadas a Services
- Implementar validaciones con ValidationHelper
- Implementar respuestas con ResponseHelper

**Fase 2c - Testing (2-3 horas)**
- Unit tests para cada Helper
- Integration tests para cada Service
- E2E tests para flujos completos
- Crear archivo `tests/test_etapa2_completa.php`

---

## FASE 2b - INTEGRACIÓN EN CONTROLLERS

### 1. AuthController - 45 minutos

**Métodos a integrar:**
- `login()`: Usar AuthHelper::hashPassword, AuthHelper::generateJWT, ResponseHelper
- `logout()`: Limpiar sesión/token, ResponseHelper
- `refresh()`: AuthHelper::verifyJWT, generar nuevo token
- `me()`: Retornar usuario actual con ResponseHelper::success

**Cambios:**
```php
// Antes
function login() {
    $password = md5($_POST['password']);  // ❌ Inseguro
    // ... lógica ad-hoc
    echo json_encode(['success' => true, 'token' => $token]);
}

// Después
function login() {
    $data = ValidationHelper::validate($_POST, [
        'email' => ['required', 'email'],
        'password' => ['required', 'minLen:8']
    ]);
    
    if (!empty($data['errors'])) {
        return ResponseHelper::validationFailed($data['errors']);
    }
    
    $user = $this->getUserByEmail($data['email']);
    
    if (!$user || !AuthHelper::verifyPassword($data['password'], $user['password'])) {
        return ResponseHelper::unauthorized('Credenciales inválidas');
    }
    
    $token = AuthHelper::generateJWT(
        ['user_id' => $user['id'], 'role' => $user['role']],
        env('JWT_SECRET')
    );
    
    return ResponseHelper::success(['token' => $token, 'user' => $user]);
}
```

---

### 2. OrderController - 60 minutos

**Métodos a integrar:**
- `list()`: Usar DateHelper para filtros de fecha, ResponseHelper::paginated
- `get()`: ResponseHelper::success o ResponseHelper::notFound
- `create()`: Usar ValidationHelper, CalculationService::calculateOrderTotal, PrinterService
- `update()`: Validaciones, actualizar en BD
- `delete()`: Soft delete o validar
- `close()`: CalculationService::calculateClosing, PrinterService::generateReceipt
- `pay()`: CalculationService::calculateChange, actualizar BD

**Cambios principales:**
```php
// Crear orden
function create() {
    $data = ValidationHelper::validate($_POST, [
        'table_id' => ['required', 'integer'],
        'items' => ['required', 'array'],
        'promotion_id' => ['integer']
    ]);
    
    if (!empty($data['errors'])) {
        return ResponseHelper::validationFailed($data['errors']);
    }
    
    // Usar CalculationService para calcular total
    $calculationService = new CalculationService();
    $totals = $calculationService->calculateOrderTotal($data['items']);
    
    // Guardar en BD con OrderService
    $orderService = new OrderService($this->pdo);
    $order = $orderService->create([
        'table_id' => $data['table_id'],
        'items' => $data['items'],
        'totals' => $totals
    ]);
    
    if (!$order) {
        return ResponseHelper::internalError('No se pudo crear la orden');
    }
    
    // Imprimir comanda con PrinterService
    $printerService = new PrinterService();
    $printerService->registerPrinter('cocina', env('PRINTER_KITCHEN'));
    $comanda = $printerService->generateOrderTicket($order, 'cocina');
    $printerService->print('cocina', $comanda);
    
    return ResponseHelper::success($order, 'Orden creada', 201);
}
```

---

### 3. ProductController - 45 minutos

**Métodos a integrar:**
- `list()`: StringHelper::slugify para búsqueda, ResponseHelper::paginated
- `get()`: ResponseHelper con producto completo
- `create()`: ValidationHelper, ResponseHelper
- `update()`: ValidationHelper, ResponseHelper
- `delete()`: Soft delete
- `import()`: ImportService::importProducts, ResponseHelper

**Cambios:**
```php
// Importar productos
function import() {
    $this->checkPermission('productos', 'importar');
    
    if (!isset($_FILES['csv'])) {
        return ResponseHelper::validationFailed(['csv' => 'Archivo requerido']);
    }
    
    $file = $_FILES['csv'];
    $tmpPath = $file['tmp_name'];
    
    $importService = new ImportService($this->pdo);
    $result = $importService->importProducts($tmpPath);
    
    if (!$result['success']) {
        return ResponseHelper::error('Error durante importación: ' . json_encode($result['errors']), 400);
    }
    
    return ResponseHelper::success($result, 'Productos importados: ' . $result['imported']);
}
```

---

### 4. ReportController - 60 minutos

**Métodos a integrar:**
- `sales()`: ReportService::getSalesReport, ResponseHelper
- `topProducts()`: ReportService::getTopProducts, ResponseHelper
- `paymentMethods()`: ReportService::getPaymentMethodReport, ResponseHelper
- `categories()`: ReportService::getCategoryReport, ResponseHelper
- `monthly()`: ReportService::getMonthlyReport, ResponseHelper
- `tables()`: ReportService::getTablePerformanceReport, ResponseHelper
- `comparison()`: ReportService::getComparisonReport, ResponseHelper

**Cambios:**
```php
// Reporte de ventas
function sales() {
    $period = $this->get('period', 'today');  // today, this_week, this_month, etc
    
    if (!in_array($period, ['today', 'this_week', 'this_month', 'last_week', 'last_month'])) {
        return ResponseHelper::validationFailed(['period' => 'Período inválido']);
    }
    
    $reportService = new ReportService($this->pdo);
    $report = $reportService->getSalesReport($period);
    
    return ResponseHelper::success($report);
}

// Comparativa
function comparison() {
    $period = $this->get('period', 'this_week');
    
    $reportService = new ReportService($this->pdo);
    $report = $reportService->getComparisonReport($period);
    
    // Incluir gráficos simulados
    $report['charts'] = [
        'sales_trend' => [
            ['label' => 'Periodo Actual', 'value' => $report['current']['total_sales']],
            ['label' => 'Periodo Anterior', 'value' => $report['previous']['total_sales']]
        ],
        'orders_trend' => [
            ['label' => 'Periodo Actual', 'value' => $report['current']['order_count']],
            ['label' => 'Periodo Anterior', 'value' => $report['previous']['order_count']]
        ]
    ];
    
    return ResponseHelper::success($report);
}
```

---

### 5. TableController - 30 minutos

**Métodos a integrar:**
- `list()`: ResponseHelper::paginated
- `get()`: ResponseHelper::success
- `switchTable()`: Mover orden de una mesa a otra, ResponseHelper
- `status()`: Obtener estado actual

**Cambios:**
```php
// Cambiar mesa (nuevo método)
function switchTable() {
    $data = ValidationHelper::validate($_POST, [
        'order_id' => ['required', 'integer'],
        'from_table_id' => ['required', 'integer'],
        'to_table_id' => ['required', 'integer']
    ]);
    
    if (!empty($data['errors'])) {
        return ResponseHelper::validationFailed($data['errors']);
    }
    
    // Usar TableService para mover orden
    $tableService = new TableService($this->pdo);
    $result = $tableService->switchTableForOrder(
        $data['order_id'],
        $data['from_table_id'],
        $data['to_table_id']
    );
    
    if (!$result) {
        return ResponseHelper::error('No se pudo cambiar la mesa');
    }
    
    return ResponseHelper::success(['order_id' => $data['order_id']], 'Mesa cambiada');
}
```

---

### 6. KitchenController - 30 minutos

**Métodos a integrar:**
- `pending()`: Órdenes pendientes, ResponseHelper
- `complete()`: Marcar orden como completa
- `status()`: Estado de órdenes por estación

---

### 7. BarController - 30 minutos

**Similar a KitchenController, pero para bebidas**

---

### 8. BreakfastController - 30 minutos

**Similar a KitchenController, pero para desayunos**

---

### 9. PromotionController - 30 minutos

**Métodos a integrar:**
- `apply()`: CalculationService::applyPromotion
- `list()`, `create()`, `update()`, `delete()`: CRUD estándar

---

### 10. UserController - 30 minutos

**Métodos a integrar:**
- `list()`, `get()`, `create()`, `update()`, `delete()`: CRUD con validaciones

---

### 11. SettingsController - 20 minutos

**Métodos a integrar:**
- `get()`: Obtener configuración
- `update()`: Actualizar configuración

---

### 12. PrinterController - 20 minutos

**Métodos a integrar:**
- `list()`: Listar impresoras configuradas
- `test()`: PrinterService::print con contenido de test
- `configure()`: Registrar nuevas impresoras

---

## FASE 2c - TESTING (2-3 horas)

### Unit Tests para Helpers

**tests/HelpersTest.php**

```php
<?php
namespace Tests;

class ResponseHelperTest {
    public function testSuccessResponse() {
        $response = ResponseHelper::success(['id' => 1], 'Created');
        assert($response['success'] === true);
        assert($response['statusCode'] === 200);
        assert(isset($response['timestamp']));
    }
    
    public function testValidationFailedResponse() {
        $errors = ['email' => 'Email inválido'];
        $response = ResponseHelper::validationFailed($errors);
        assert($response['success'] === false);
        assert($response['statusCode'] === 422);
        assert($response['error'] === $errors);
    }
}

class ValidationHelperTest {
    public function testEmailValidation() {
        assert(ValidationHelper::email('test@example.com') === true);
        assert(ValidationHelper::email('invalid-email') === false);
    }
    
    public function testIntegerValidation() {
        assert(ValidationHelper::integer('123') === true);
        assert(ValidationHelper::integer('abc') === false);
    }
}

class DateHelperTest {
    public function testTodayRange() {
        $range = DateHelper::getPeriodRange('today');
        assert(strpos($range['start'], date('Y-m-d')) === 0);
        assert(strpos($range['end'], date('Y-m-d')) === 0);
    }
    
    public function testWeekRange() {
        $range = DateHelper::getPeriodRange('this_week');
        assert(!empty($range['start']));
        assert(!empty($range['end']));
    }
}

class StringHelperTest {
    public function testSlugify() {
        assert(StringHelper::slugify('Orden Especial') === 'orden-especial');
        assert(StringHelper::slugify('  spaces  ') === 'spaces');
    }
    
    public function testUUID4() {
        $uuid = StringHelper::uuid4();
        assert(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid));
    }
}

class AuthHelperTest {
    public function testPasswordHashing() {
        $password = 'MySecurePassword123';
        $hash = AuthHelper::hashPassword($password);
        assert(AuthHelper::verifyPassword($password, $hash) === true);
        assert(AuthHelper::verifyPassword('WrongPassword', $hash) === false);
    }
    
    public function testJWT() {
        $payload = ['user_id' => 1, 'role' => 'admin'];
        $token = AuthHelper::generateJWT($payload, 'secret123', 3600);
        
        $decoded = AuthHelper::verifyJWT($token, 'secret123');
        assert($decoded['user_id'] === 1);
        assert($decoded['role'] === 'admin');
    }
}
```

### Integration Tests para Services

**tests/ServicesTest.php**

```php
<?php
namespace Tests;

class CalculationServiceTest {
    public function testOrderTotalCalculation() {
        $service = new CalculationService(0.16);
        
        $items = [
            ['precio' => 100, 'cantidad' => 2, 'descuento' => 0],
            ['precio' => 50, 'cantidad' => 1, 'descuento' => 10]
        ];
        
        $result = $service->calculateOrderTotal($items);
        
        assert($result['subtotal'] === 250.00);
        assert($result['discount'] === 5.00);
        assert($result['subtotal_after_discount'] === 245.00);
        assert($result['tax'] === 39.20);
        assert($result['total'] === 284.20);
    }
    
    public function testChangeCalculation() {
        $service = new CalculationService();
        
        $result = $service->calculateChange(100.00, 150.00);
        
        assert($result['is_paid'] === true);
        assert($result['change'] === 50.00);
        assert($result['pending'] === 0);
    }
    
    public function testPromotionApplication() {
        $service = new CalculationService();
        
        // Promoción fija
        $result = $service->applyPromotion(500.00, ['tipo' => 'fijo', 'valor' => 50]);
        assert($result['discount'] === 50.00);
        assert($result['final_total'] === 450.00);
        
        // Promoción porcentual
        $result = $service->applyPromotion(500.00, ['tipo' => 'porcentaje', 'valor' => 10]);
        assert($result['discount'] === 50.00);
        assert($result['final_total'] === 450.00);
    }
}

class ReportServiceTest {
    public function testSalesReport() {
        // Crear BD de test con datos
        $pdo = $this->getTestDB();
        $service = new ReportService($pdo);
        
        $report = $service->getSalesReport('today');
        
        assert(isset($report['order_count']));
        assert(isset($report['total_sales']));
        assert(isset($report['average_sale']));
    }
}

class ImportServiceTest {
    public function testImportProducts() {
        $pdo = $this->getTestDB();
        $service = new ImportService($pdo);
        
        $result = $service->importProducts('/path/to/test.csv');
        
        assert($result['success'] === true);
        assert($result['imported'] > 0);
        assert(empty($result['errors']));
    }
}
```

### E2E Tests para Flujos Completos

**tests/E2ETest.php**

```php
<?php
namespace Tests;

class OrderFlowTest {
    public function testCompleteOrderFlow() {
        // 1. Crear orden
        $response = $this->post('/api/v1/orders', [
            'table_id' => 1,
            'items' => [
                ['product_id' => 1, 'cantidad' => 2],
                ['product_id' => 2, 'cantidad' => 1]
            ]
        ]);
        
        assert($response['success'] === true);
        $orderId = $response['data']['id'];
        
        // 2. Obtener orden
        $response = $this->get("/api/v1/orders/$orderId");
        assert($response['success'] === true);
        assert($response['data']['estado'] === 'abierta');
        
        // 3. Cerrar orden
        $response = $this->post("/api/v1/orders/$orderId/close", [
            'reason' => 'Cliente listo para pagar'
        ]);
        assert($response['success'] === true);
        
        // 4. Pagar orden
        $response = $this->post("/api/v1/orders/$orderId/pay", [
            'payment_method' => 'efectivo',
            'payment_amount' => $response['data']['total']
        ]);
        
        assert($response['success'] === true);
        assert($response['data']['estado'] === 'pagada');
        assert($response['data']['change'] >= 0);
    }
    
    public function testSwitchTableFlow() {
        // Crear orden en mesa A1
        $orderResponse = $this->post('/api/v1/orders', [
            'table_id' => 1
        ]);
        $orderId = $orderResponse['data']['id'];
        
        // Cambiar a mesa A2
        $switchResponse = $this->post('/api/v1/tables/switch', [
            'order_id' => $orderId,
            'from_table_id' => 1,
            'to_table_id' => 2
        ]);
        
        assert($switchResponse['success'] === true);
        
        // Verificar que orden está en nueva mesa
        $getResponse = $this->get("/api/v1/orders/$orderId");
        assert($getResponse['data']['table_id'] === 2);
    }
}

class ReportFlowTest {
    public function testComparisonReport() {
        $response = $this->get('/api/v1/reports/comparison?period=this_week');
        
        assert($response['success'] === true);
        assert(isset($response['data']['current']));
        assert(isset($response['data']['previous']));
        assert(isset($response['data']['sales_variation_percent']));
        assert(isset($response['data']['charts']));
    }
}
```

---

## ARCHIVO DE TEST COMPLETO

**tests/test_etapa2_completa.php**

```php
<?php
/**
 * Test Etapa 2 - Helpers, Services e Integración
 * 
 * Ejecutar: php tests/test_etapa2_completa.php
 */

require_once __DIR__ . '/../config/bootstrap.php';

$results = [
    'passed' => 0,
    'failed' => 0,
    'tests' => []
];

function assert_equals($actual, $expected, $message = '') {
    global $results;
    
    if ($actual === $expected) {
        $results['passed']++;
        $results['tests'][] = "✓ $message";
        return true;
    } else {
        $results['failed']++;
        $results['tests'][] = "✗ $message (Expected: $expected, Got: $actual)";
        return false;
    }
}

// HELPERS TESTS
echo "=== TESTING HELPERS ===\n";

// ResponseHelper
$response = ResponseHelper::success(['id' => 1]);
assert_equals($response['success'], true, 'ResponseHelper::success returns success=true');
assert_equals($response['statusCode'], 200, 'ResponseHelper::success returns statusCode=200');

// ValidationHelper
assert_equals(ValidationHelper::email('test@example.com'), true, 'ValidationHelper::email validates correct email');
assert_equals(ValidationHelper::email('invalid'), false, 'ValidationHelper::email rejects invalid email');

// DateHelper
$range = DateHelper::getPeriodRange('today');
assert_equals(strpos($range['start'], date('Y-m-d')), 0, 'DateHelper::getPeriodRange returns today start date');

// StringHelper
assert_equals(StringHelper::slugify('Test String'), 'test-string', 'StringHelper::slugify converts to slug');

// AuthHelper
$password = 'TestPassword123';
$hash = AuthHelper::hashPassword($password);
assert_equals(AuthHelper::verifyPassword($password, $hash), true, 'AuthHelper verifies password correctly');

// SERVICES TESTS
echo "=== TESTING SERVICES ===\n";

// CalculationService
$calc = new CalculationService(0.16);
$items = [['precio' => 100, 'cantidad' => 2, 'descuento' => 0]];
$result = $calc->calculateOrderTotal($items);
assert_equals($result['subtotal'], 200.00, 'CalculationService calculates subtotal');
assert_equals($result['total'], 232.00, 'CalculationService includes IVA');

// PrinterService
$printer = new PrinterService();
$printer->registerPrinter('test', ['device' => '/dev/null']);
assert_equals(!empty($printer->getPrinter('test')), true, 'PrinterService registers printer');

echo "\n=== RESULTS ===\n";
echo "Passed: {$results['passed']}\n";
echo "Failed: {$results['failed']}\n";
echo "Total: " . ($results['passed'] + $results['failed']) . "\n";

foreach ($results['tests'] as $test) {
    echo $test . "\n";
}

exit($results['failed'] > 0 ? 1 : 0);
```

---

## TIMELINE ESTIMADO

| Fase | Componente | Tiempo | Status |
|------|-----------|--------|--------|
| 2b | AuthController | 45 min | ⏳ Próximo |
| 2b | OrderController | 60 min | ⏳ Próximo |
| 2b | ProductController | 45 min | ⏳ Próximo |
| 2b | ReportController | 60 min | ⏳ Próximo |
| 2b | Otros 7 Controllers | 150 min | ⏳ Próximo |
| 2b | **TOTAL FASE 2b** | **360 min (6h)** | ⏳ |
| 2c | Unit Tests | 60 min | ⏳ Próximo |
| 2c | Integration Tests | 60 min | ⏳ Próximo |
| 2c | E2E Tests | 60 min | ⏳ Próximo |
| 2c | **TOTAL FASE 2c** | **180 min (3h)** | ⏳ |

---

## PRÓXIMO PASO

Comenzar con **Fase 2b**, integrando AuthController y OrderController como los más críticos.

Después: ProductController y ReportController.

---

**Creado:** 2024-01-15  
**Versión:** 1.0
