# Quick Reference - Helpers y Services

## 📚 HELPERS - Acceso Rápido

### ResponseHelper
```php
ResponseHelper::success($data, $message = '', $statusCode = 200)
ResponseHelper::error($message, $statusCode = 400)
ResponseHelper::paginated($items, $total, $page, $per_page, $message = '')
ResponseHelper::withMeta($data, $meta, $message = '')
ResponseHelper::unauthorized($message = '')
ResponseHelper::notFound($message = '')
ResponseHelper::validationFailed($errors)
ResponseHelper::internalError($message = '')
```

### ValidationHelper
```php
// Validaciones individuales
ValidationHelper::string($value, $minLen = 0, $maxLen = null)
ValidationHelper::integer($value, $min = null, $max = null)
ValidationHelper::float($value, $min = null, $max = null)
ValidationHelper::boolean($value)
ValidationHelper::email($value)
ValidationHelper::url($value)
ValidationHelper::phone($value)
ValidationHelper::uuid($value)
ValidationHelper::uuid4($value)
ValidationHelper::slug($value)
ValidationHelper::array($value, $minSize = 0, $maxSize = null)
ValidationHelper::inArray($value, $allowed)
ValidationHelper::notInArray($value, $forbidden)
ValidationHelper::equals($value, $expected)
ValidationHelper::min($value, $min)
ValidationHelper::max($value, $max)
ValidationHelper::between($value, $min, $max)

// Validación múltiple
ValidationHelper::validate($data, $rules)  // Retorna array de errores
```

### DateHelper
```php
// Períodos
DateHelper::getPeriodRange($period)  // today, this_week, this_month, last_week, last_month
DateHelper::getTodayStart()          // 2024-01-15 00:00:00
DateHelper::getTodayEnd()            // 2024-01-15 23:59:59
DateHelper::getWeekStart()
DateHelper::getWeekEnd()
DateHelper::getMonthStart()
DateHelper::getMonthEnd()

// Chequeos
DateHelper::isToday($date)
DateHelper::isThisWeek($date)
DateHelper::isThisMonth($date)

// Formato
DateHelper::format($date, $format)
DateHelper::humanize($date)          // "hace 2 horas"

// Aritmética
DateHelper::addDays($date, $days)
DateHelper::subDays($date, $days)
DateHelper::diffInDays($date1, $date2)
```

### StringHelper
```php
// Transformación
StringHelper::slugify($text)
StringHelper::camelCase($text)
StringHelper::snake_case($text)
StringHelper::uppercase($text)
StringHelper::lowercase($text)

// Sanitización
StringHelper::sanitizeSQL($text)
StringHelper::sanitizeHTML($text)
StringHelper::sanitizeJSON($text)
StringHelper::removeSpecialChars($text)
StringHelper::removeSpaces($text)

// Generación
StringHelper::uuid4()
StringHelper::random($length, $chars)
StringHelper::randomAlphaNumeric($length)
StringHelper::randomNumeric($length)

// Búsqueda
StringHelper::contains($text, $search)
StringHelper::startsWith($text, $prefix)
StringHelper::endsWith($text, $suffix)
StringHelper::count($text, $search)

// Formato
StringHelper::truncate($text, $length, $suffix)
StringHelper::pad($text, $length, $padStr, $direction)
StringHelper::repeat($text, $times)
```

### AuthHelper
```php
// JWT
AuthHelper::generateJWT($payload, $secret, $expiresIn = 28800)
AuthHelper::verifyJWT($token, $secret)

// Contraseñas
AuthHelper::hashPassword($password)
AuthHelper::verifyPassword($password, $hash)
AuthHelper::needsRehash($hash)

// Recuperación
AuthHelper::generateRecoveryToken($length = 32)

// Permisos
AuthHelper::hasPermission($user, $permission)
AuthHelper::hasAnyPermission($user, $permissions)
AuthHelper::hasAllPermissions($user, $permissions)
```

---

## 🔧 SERVICES - Acceso Rápido

### ImportService
```php
$service = new ImportService($pdo);

$result = $service->importProducts(
    '/path/to/file.csv',
    ['nombre' => 0, 'precio' => 1, 'descripcion' => 2, 'categoria' => 3, 'stock' => 4]
);

// Retorna: ['success' => bool, 'imported' => int, 'errors' => [], 'warnings' => []]
```

### CalculationService
```php
$service = new CalculationService($taxRate = 0.16);

// Totales
$totals = $service->calculateOrderTotal($items);
// Retorna: ['subtotal', 'discount', 'subtotal_after_discount', 'tax', 'total']

// Cambio
$change = $service->calculateChange($total, $payment);
// Retorna: ['total', 'payment', 'change', 'is_paid', 'pending']

// Promociones
$result = $service->applyPromotion($total, $promotion);
// promotion: ['tipo' => 'fijo|porcentaje', 'valor' => 100 o 10, 'max_discount' => 500]
// Retorna: ['original_total', 'discount', 'discount_type', 'final_total', 'applied']

// Cierre
$closing = $service->calculateClosing($orders);
// Retorna: ['total_sales', 'subtotal', 'tax', 'order_count', 'payment_methods', 'average_sale']

// Utilidades
CalculationService::roundMoney($amount, $decimals)
CalculationService::formatMoney($amount, $currency)  // "$ 1,234.56"
```

### ReportService
```php
$service = new ReportService($pdo, $taxRate = 0.16);

// Ventas por período
$report = $service->getSalesReport('today');  // today, this_week, this_month, last_week, last_month
// Retorna: ['period', 'date_range', 'order_count', 'total_sales', 'average_sale', 'tables_served', 'tax']

// Top productos
$products = $service->getTopProducts('this_week', 10);
// Retorna: [['id', 'nombre', 'precio', 'quantity_sold', 'total_items', 'total_revenue'], ...]

// Métodos de pago
$methods = $service->getPaymentMethodReport('today');
// Retorna: [['payment_method', 'order_count', 'total', 'average'], ...]

// Categorías
$categories = $service->getCategoryReport('today');
// Retorna: [['category', 'order_count', 'total_items', 'total_revenue', 'avg_price'], ...]

// Mensual
$monthly = $service->getMonthlyReport($year);
// Retorna: [['month', 'month_name', 'order_count', 'total_sales'], ...]

// Mesas
$tables = $service->getTablePerformanceReport('today');
// Retorna: [['table_id', 'table_number', 'order_count', 'total_revenue', 'average_sale'], ...]

// Comparativa
$comparison = $service->getComparisonReport('this_week');
// Retorna: ['period', 'current', 'previous', 'sales_variation_percent', 'orders_improved']
```

### PrinterService
```php
$printer = new PrinterService();

// Registrar
$printer->registerPrinter('cocina', [
    'device' => '/dev/ttyUSB0',
    'type' => 'thermal',
    'enabled' => true
]);

// Listar
$printers = $printer->listPrinters();

// Generar contenido
$comanda = $printer->generateOrderTicket($order, 'cocina');
$recibo = $printer->generateReceipt($order, $business);
$reporte = $printer->generateClosingReport($closing, $business);

// Imprimir
$success = $printer->print('cocina', $comanda);
```

---

## 📋 PATRONES DE USO

### En un Controller

```php
class OrderController extends BaseController {
    
    public function create() {
        // 1. Validar entrada
        $data = ValidationHelper::validate($_POST, [
            'table_id' => ['required', 'integer'],
            'items' => ['required', 'array']
        ]);
        
        if (!empty($data['errors'])) {
            return ResponseHelper::validationFailed($data['errors']);
        }
        
        // 2. Usar Service para lógica
        $calculationService = new CalculationService();
        $totals = $calculationService->calculateOrderTotal($data['items']);
        
        // 3. Usar otra lógica
        $orderService = new OrderService($this->pdo);
        $order = $orderService->create(['items' => $data['items'], 'totals' => $totals]);
        
        // 4. Imprimir
        $printerService = new PrinterService();
        $printerService->registerPrinter('cocina', env('PRINTER_KITCHEN'));
        $comanda = $printerService->generateOrderTicket($order, 'cocina');
        $printerService->print('cocina', $comanda);
        
        // 5. Responder
        return ResponseHelper::success($order, 'Orden creada', 201);
    }
    
    public function close() {
        // 1. Obtener orden
        $orderId = $this->get('id');
        $orderService = new OrderService($this->pdo);
        $order = $orderService->get($orderId);
        
        // 2. Cerrar y obtener recibo
        $result = $orderService->close($order);
        
        // 3. Imprimir recibo
        $printerService = new PrinterService();
        $recibo = $printerService->generateReceipt($result['order'], env('BUSINESS_INFO'));
        $printerService->print('caja', $recibo);
        
        // 4. Responder
        return ResponseHelper::success($result);
    }
}
```

### En un Service

```php
class OrderService {
    
    public function create($data) {
        $calculationService = new CalculationService();
        $totals = $calculationService->calculateOrderTotal($data['items']);
        
        // Guardar en BD
        $stmt = $this->pdo->prepare('INSERT INTO ordenes (total, created_at) VALUES (?, NOW())');
        $stmt->execute([$totals['total']]);
        
        return $this->get($this->pdo->lastInsertId());
    }
}
```

---

## 🔐 SEGURIDAD

### Autenticación
```php
// En AuthController
$user = $this->getUserByEmail($email);
if (!AuthHelper::verifyPassword($password, $user['password'])) {
    return ResponseHelper::unauthorized('Credenciales inválidas');
}

$token = AuthHelper::generateJWT(
    ['user_id' => $user['id'], 'role' => $user['role']],
    env('JWT_SECRET')
);
```

### Autorización
```php
// En BaseController
protected function checkPermission($resource, $action) {
    if (!$this->user) {
        return $this->unauthorized();
    }
    
    if (!AuthHelper::hasPermission($this->user, "$resource:$action")) {
        return $this->forbidden();
    }
}

// En Controller
public function delete() {
    $this->checkPermission('productos', 'eliminar');
    // ... lógica
}
```

### Validación
```php
// No confíes en entrada del usuario
$search = $_GET['q'];  // ❌ NUNCA

// Usa ValidationHelper
$search = ValidationHelper::string($_GET['q'] ?? '', 1, 255);
if (!$search) {
    return ResponseHelper::validationFailed(['q' => 'Búsqueda inválida']);
}

// O en BD
$search = StringHelper::sanitizeSQL($_GET['q'] ?? '');
```

---

## 📊 REPORTES

### Generar reporte de ventas
```php
$reportService = new ReportService($this->pdo);

// Esta semana
$thisWeek = $reportService->getSalesReport('this_week');

// Comparar con semana pasada
$comparison = $reportService->getComparisonReport('this_week');

// Responder
return ResponseHelper::success([
    'this_week' => $thisWeek,
    'comparison' => $comparison,
    'charts' => [
        'trend' => [$thisWeek['total_sales'], $comparison['previous']['total_sales']]
    ]
]);
```

---

## 🧪 TESTING

```php
// Unit test
public function testCalculationService() {
    $service = new CalculationService(0.16);
    $items = [['precio' => 100, 'cantidad' => 2, 'descuento' => 0]];
    
    $result = $service->calculateOrderTotal($items);
    
    assert($result['subtotal'] === 200.00);
    assert($result['total'] === 232.00);  // Con IVA
}

// Integration test
public function testOrderCreation() {
    $response = $this->post('/api/v1/orders', [
        'table_id' => 1,
        'items' => [['product_id' => 1, 'cantidad' => 2]]
    ]);
    
    assert($response['success'] === true);
    assert(isset($response['data']['id']));
}
```

---

## 🚀 PRÓXIMOS PASOS

1. **Leer documentación completa:**
   ```bash
   cat docs/HELPERS_Y_SERVICES.md
   cat docs/PLAN_ETAPA2b_Y_2c.md
   ```

2. **Comenzar integración en Controllers**
   - Empezar con AuthController
   - Seguir con OrderController
   - Luego ProductController y ReportController

3. **Crear tests**
   - Unit tests para Helpers
   - Integration tests para Services
   - E2E tests para flujos

4. **Documentar API**
   - Swagger/OpenAPI spec
   - Ejemplos de integración

---

**Referencia rápida creada:** 2024-01-15  
**Versión:** 1.0  
**Para más detalles:** Ver `docs/HELPERS_Y_SERVICES.md`
