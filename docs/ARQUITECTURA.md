# Arquitectura de POSSystemKalli

## Descripción General

POSSystemKalli es un Sistema de Punto de Venta escalable organizado siguiendo patrones MVC modernos. La arquitectura está diseñada para ser mantenible, extensible y fácil de navegar.

## Estructura de Directorios

```
POSSystemKalli/
├── src/
│   ├── Controllers/           # Controladores por dominio
│   │   ├── BaseController.php # Clase base con métodos comunes
│   │   ├── OrderController.php
│   │   ├── TableController.php
│   │   ├── ProductController.php
│   │   ├── KitchenController.php
│   │   ├── PrinterController.php
│   │   ├── PromotionController.php
│   │   ├── ReportController.php
│   │   ├── SettingsController.php
│   │   └── UserController.php
│   ├── Models/               # Modelos de datos
│   ├── Services/             # Lógica de negocio reutilizable
│   └── Helpers/              # Funciones de utilidad
├── api/
│   ├── index.php             # Router central de API
│   └── v1/                   # Endpoints versión 1
├── controllers/              # Legacy controllers (a deprecar)
├── config.php                # Configuración (carga de .env)
├── .env                      # Variables de entorno locales
├── .env.example              # Template con todas las variables
└── docs/
    ├── PLAN_ESCALABILIDAD.md # Plan de reorganización
    └── ARQUITECTURA.md       # Este archivo
```

## Patrón de Controladores

### BaseController

Todos los controladores heredan de `BaseController.php` ubicado en `src/Controllers/BaseController.php`.

**Responsabilidades:**
- Autenticación y autorización
- Respuestas JSON estandarizadas
- Validación de datos
- Manejo de base de datos
- Logging de acciones

**Métodos principales:**

```php
// Autenticación
$this->checkAuth();              // Verificar que está autenticado
$this->checkPermission('ordenes', 'crear');  // Verificar permisos
$this->checkAdmin();             // Verificar que es admin

// Respuestas
$this->success($data);           // Respuesta exitosa
$this->error($message, $code);   // Respuesta de error
$this->json($data, $code);       // JSON genérico

// Parámetros
$this->post($key);               // GET POST value
$this->get($key);                // GET GET value
$this->param($key);              // GET POST or GET value
$this->getJSON();                // Parse JSON body

// Base de datos
$this->prepare($sql, $params);   // Preparar statement
$this->query($sql, $params);     // Ejecutar y obtener resultados
$this->queryOne($sql, $params);  // Obtener un resultado

// Validación
$this->validate($data, $rules);  // Validar datos

// Logging
$this->log($action, $resource, $data);  // Registrar acción
```

### Controladores por Dominio

Los controladores están organizados por dominio de negocio, no por tipo de acción:

#### **OrderController** - Gestión de Órdenes
Consolida la lógica de:
- Crear órdenes nuevas
- Agregar/remover productos a órdenes
- Cerrar órdenes
- Cancelar órdenes
- Cambiar estado de órdenes

**Métodos:**
```php
public function create()      // POST /api/v1/orders
public function addProduct()  // POST /api/v1/orders/:id/products
public function removeProduct() // DELETE /api/v1/orders/:id/products/:productId
public function close()       // POST /api/v1/orders/:id/close
public function cancel()      // POST /api/v1/orders/:id/cancel
public function getOrder()    // GET /api/v1/orders/:id
public function list()        // GET /api/v1/orders
```

#### **TableController** - Gestión de Mesas
Consolida la lógica de:
- Crear mesas
- Verificar disponibilidad de mesas
- Asignar/desasignar órdenes a mesas
- Cambiar estado de mesas

**Métodos:**
```php
public function create()      // POST /api/v1/tables
public function list()        // GET /api/v1/tables
public function getTable()    // GET /api/v1/tables/:id
public function update()      // PUT /api/v1/tables/:id
public function delete()      // DELETE /api/v1/tables/:id
public function checkStatus() // GET /api/v1/tables/:id/status
public function assign()      // POST /api/v1/tables/:id/assign-order
```

#### **ProductController** - Gestión de Productos
Consolida la lógica de:
- CRUD de productos
- Gestión de categorías
- Búsqueda de productos
- Importar/exportar productos

**Métodos:**
```php
public function create()      // POST /api/v1/products
public function update()      // PUT /api/v1/products/:id
public function delete()      // DELETE /api/v1/products/:id
public function get()         // GET /api/v1/products/:id
public function list()        // GET /api/v1/products
public function search()      // GET /api/v1/products/search?q=...
public function getCategories() // GET /api/v1/products/categories
```

#### **KitchenController** - Gestión de Cocina/Bar
Consolida la lógica de:
- Marcar productos como listos (cocina, bar, desayunos)
- Cambiar estados de cocina
- Cancelar productos en preparación

**Métodos:**
```php
public function getKitchenOrders()  // GET /api/v1/kitchen/orders
public function markReady()         // POST /api/v1/kitchen/:productId/ready
public function markCancelled()     // POST /api/v1/kitchen/:productId/cancel
public function getBarOrders()      // GET /api/v1/kitchen/bar-orders
public function getBreakfastOrders() // GET /api/v1/kitchen/breakfast-orders
```

#### **PrinterController** - Gestión de Impresoras Térmicas
Consolida la lógica de:
- Imprimir órdenes
- Imprimir comanda de cocina
- Configuración de impresoras

**Métodos:**
```php
public function printOrder()   // POST /api/v1/printer/order
public function printKitchen() // POST /api/v1/printer/kitchen
public function getConfig()    // GET /api/v1/printer/config
public function setConfig()    // PUT /api/v1/printer/config
```

#### **PromotionController** - Gestión de Promociones
Consolida la lógica de:
- Crear/editar promociones
- Aplicar descuentos
- Gestionar cupones

**Métodos:**
```php
public function list()         // GET /api/v1/promotions
public function create()       // POST /api/v1/promotions
public function update()       // PUT /api/v1/promotions/:id
public function delete()       // DELETE /api/v1/promotions/:id
public function apply()        // POST /api/v1/promotions/:id/apply
```

#### **ReportController** - Reportes y Análisis
Consolida la lógica de:
- Generar reportes de ventas
- Análisis de productos
- Reportes por período

**Métodos:**
```php
public function salesReport()  // GET /api/v1/reports/sales
public function productReport() // GET /api/v1/reports/products
public function summary()      // GET /api/v1/reports/summary
```

#### **UserController** - Gestión de Usuarios
Consolida la lógica de:
- Login/logout
- CRUD de usuarios
- Gestión de permisos
- Cambio de contraseña

**Métodos:**
```php
public function login()        // POST /api/v1/users/login
public function logout()       // POST /api/v1/users/logout
public function list()         // GET /api/v1/users
public function create()       // POST /api/v1/users
public function update()       // PUT /api/v1/users/:id
public function delete()       // DELETE /api/v1/users/:id
public function changePassword() // POST /api/v1/users/:id/change-password
public function getPermissions() // GET /api/v1/users/:id/permissions
```

#### **SettingsController** - Configuración del Sistema
Consolida la lógica de:
- Configuración general del sistema
- Gestión de parámetros
- Configuración de módulos

**Métodos:**
```php
public function list()         // GET /api/v1/settings
public function get()          // GET /api/v1/settings/:key
public function update()       // PUT /api/v1/settings/:key
public function test()         // POST /api/v1/settings/test
```

## Router de API

**Ubicación:** `api/index.php`

El router centralizado mapea requests HTTP a métodos de controladores. Sigue convenios RESTful:

```php
// GET /api/v1/orders → OrderController@list()
// GET /api/v1/orders/123 → OrderController@get(123)
// POST /api/v1/orders → OrderController@create()
// PUT /api/v1/orders/123 → OrderController@update(123)
// DELETE /api/v1/orders/123 → OrderController@delete(123)
// POST /api/v1/orders/123/close → OrderController@close(123)
```

**Ejemplo de mapeo en router:**

```php
<?php
// api/index.php

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = str_replace('/api/v1', '', $path);

// Parse ruta: /orders/123/products/456
preg_match('/^\/(\w+)(?:\/(\d+))?(?:\/(\w+))?(?:\/(\d+))?(?:\/(\w+))?/', $path, $matches);

$resource = $matches[1] ?? null;
$id = $matches[2] ?? null;
$subresource = $matches[3] ?? null;
$subid = $matches[4] ?? null;
$action = $matches[5] ?? null;

// Mapeo de controllers
$controllers = [
    'orders' => 'OrderController',
    'tables' => 'TableController',
    'products' => 'ProductController',
    'kitchen' => 'KitchenController',
    'printer' => 'PrinterController',
    'promotions' => 'PromotionController',
    'reports' => 'ReportController',
    'users' => 'UserController',
    'settings' => 'SettingsController',
];

$controllerClass = $controllers[$resource] ?? null;
if (!$controllerClass) {
    http_response_code(404);
    echo json_encode(['error' => 'Endpoint not found']);
    exit;
}

// Cargar controller
require_once __DIR__ . '/../src/Controllers/' . $controllerClass . '.php';
$controllerFqn = 'Kalli\\POS\\Controllers\\' . $controllerClass;
$controller = new $controllerFqn();

// Mapeo de métodos por HTTP method y ruta
$methodMap = [
    'GET' => [
        'default' => 'list',
        'with_id' => 'get',
        'search' => 'search',
        'status' => 'checkStatus',
        'categories' => 'getCategories',
    ],
    'POST' => [
        'default' => 'create',
        'with_action' => 'close|cancel|ready|apply|login|logout',
    ],
    'PUT' => [
        'default' => 'update',
    ],
    'DELETE' => [
        'default' => 'delete',
    ]
];

// Determinar método a llamar
$methodToCall = determineMethod($method, $id, $subresource, $action);

// Ejecutar
if (method_exists($controller, $methodToCall)) {
    $controller->$methodToCall($id, $subid);
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
}
?>
```

## Variables de Entorno (.env)

Todas las configuraciones se cargan desde `.env` usando la función `env()`.

**Estructura de secciones:**

```ini
# Application
APP_NAME=POSSystemKalli
APP_DEBUG=true
APP_ENV=development

# Database
DB_HOST=localhost
DB_USER=root
DB_PASS=
DB_NAME=pos_system

# Security
JWT_SECRET_KEY=cambiar-en-produccion
SESSION_TIMEOUT=3600
LOGIN_LOCKOUT_TIME=900

# Logging
LOG_LEVEL=info
LOG_USER_ACTIONS=false

# CORS
CORS_ALLOWED_ORIGINS=localhost,127.0.0.1

# Paths
THERMAL_PRINTER_PATH=/dev/null
EXPORT_PATH=/exports

# Thermal Printers
PRINTER_COLUMNS=42
PRINTER_ENCODING=UTF-8
```

**Ver `.env.example` para lista completa de variables.**

## Configuración

**Ubicación:** `config.php`

```php
// Cargar desde .env
$debug = env('APP_DEBUG', false);
$dbHost = env('DB_HOST');
$jwtSecret = env('JWT_SECRET_KEY');

// Helpers disponibles
config('app.debug');           // Lee APP_DEBUG
appDebug();                    // ¿Está en modo debug?
appProduction();               // ¿Está en producción?
appDevelopment();              // ¿Está en desarrollo?
logError($message, $context);  // Log de error
logInfo($message, $context);   // Log de info
```

## Convenciones de Código

### Namespaces
```php
namespace Kalli\POS\Controllers;
```

### Nombres de Clases
- PascalCase: `OrderController`, `ProductService`
- Sufijo según tipo: `Controller`, `Service`, `Model`, `Helper`

### Nombres de Métodos
- camelCase: `getOrder()`, `addProduct()`, `closeOrder()`
- Verbos en presente: `create()`, `get()`, `update()`, `delete()`
- Acciones específicas: `close()`, `cancel()`, `markReady()`

### Nombres de Parámetros
- snake_case: `user_id`, `product_name`, `order_status`
- En URLs se pueden usar tanto: `/orders/123` o `/orders/order-123`

### Respuestas JSON
```json
{
  "success": true,
  "data": { ... },
  "message": "Acción realizada",
  "timestamp": 1234567890
}
```

Error:
```json
{
  "success": false,
  "error": "Mensaje de error",
  "validation_errors": { ... },
  "timestamp": 1234567890
}
```

## Fases de Implementación

### Fase 1: Configuración (Ya completada)
- ✅ Crear .env.example con todas las variables
- ✅ Crear config.php que carga desde .env
- ✅ Crear BaseController.php
- ⏳ Reemplazar config.php original

### Fase 2: Controllers por Dominio
- ⏳ OrderController (semana 1)
- ⏳ TableController (semana 1)
- ⏳ ProductController (semana 1-2)
- ⏳ KitchenController (semana 2)
- ⏳ PrinterController (semana 2)
- ⏳ PromotionController (semana 3)
- ⏳ ReportController (semana 3)
- ⏳ UserController (semana 3)
- ⏳ SettingsController (semana 4)

### Fase 3: Router Centralizado
- ⏳ Crear api/index.php router
- ⏳ Implementar mapeo RESTful
- ⏳ Versionamiento (/api/v1)
- ⏳ Autenticación centralizada

### Fase 4: Deprecación de Viejos Controllers
- ⏳ Mantener controllers/ para backward compatibility
- ⏳ Redireccionar llamadas a nuevos controllers
- ⏳ Documentar migración
- ⏳ Eventual removalización (fase 5)

## Migración desde Código Legacy

### Paso 1: Identificar funcionalidad
1. Revisar controllers/ legacy
2. Identificar qué dominio pertenece
3. Mapear a nuevo controller

### Paso 2: Crear controller nuevo
```php
<?php
namespace Kalli\POS\Controllers;

class OrderController extends BaseController {
    public function create() {
        $this->checkAuth();
        $data = $this->validate($_POST, [
            'table_id' => ['required', 'integer'],
            'notes' => ['string']
        ]);
        
        // Lógica de negocio
        $this->log('create', 'order', $data);
        $this->success(['order_id' => 123]);
    }
}
?>
```

### Paso 3: Mapear en router
```php
// api/index.php
'orders' => 'OrderController'
```

### Paso 4: Crear wrapper en controllers/ legacy (opcional)
```php
<?php
// controllers/nueva_orden.php
// Wrapper para backward compatibility
require_once __DIR__ . '/../src/Controllers/OrderController.php';
$controller = new \Kalli\POS\Controllers\OrderController();
$controller->create();
?>
```

## Seguridad

### Autenticación
- Verificar `$this->checkAuth()` antes de operaciones sensibles
- Usar JWT tokens con expiration
- Session timeout configurable via `.env`

### Autorización
- Verificar permisos específicos: `$this->checkPermission('ordenes', 'crear')`
- Verificar admin: `$this->checkAdmin()`
- Mantener matriz de permisos en BD

### Validación
```php
$validated = $this->validate($_POST, [
    'email' => ['required', 'email'],
    'quantity' => ['required', 'integer', 'min:1', 'max:999'],
    'name' => ['required', 'string']
]);
```

### Sanitización
```php
$email = $this->sanitize($_POST['email'], 'email');
$quantity = $this->sanitize($_POST['qty'], 'integer');
```

### SQL Injection Prevention
```php
// ✅ Correcto - usar prepared statements
$results = $this->query(
    "SELECT * FROM products WHERE id = :id",
    ['id' => $_GET['id']]
);

// ❌ Evitar - concatenación directa
$results = $this->query("SELECT * FROM products WHERE id = {$_GET['id']}");
```

## Testing

### Estructura de Tests
```
tests/
├── Unit/
│   ├── OrderControllerTest.php
│   ├── ProductServiceTest.php
│   └── ...
└── Feature/
    ├── OrderAPITest.php
    ├── AuthenticationTest.php
    └── ...
```

### Ejecutar Tests
```bash
./vendor/bin/phpunit tests/
./vendor/bin/phpunit tests/Feature/OrderAPITest.php
```

## Logging

### Configuración
```ini
# .env
LOG_LEVEL=info           # debug, info, warning, error
LOG_USER_ACTIONS=false   # Registrar acciones de usuario
```

### Uso
```php
logError("Error en crear orden", ['order_id' => 123, 'error' => $e->getMessage()]);
logInfo("Orden creada", ['order_id' => 123, 'user_id' => 456]);
```

## Próximos Pasos

1. **Reemplazar config.php** con la nueva versión
2. **Crear OrderController** consolidando controllers de órdenes
3. **Crear API router** en api/index.php
4. **Documentar endpoints** en docs/API_ENDPOINTS.md
5. **Implementar autenticación JWT** completa
6. **Crear tests** para validar funcionamiento
7. **Deprecar controllers/ legacy** gradualmente

---

**Última actualización:** 2024
**Versión:** 1.0
