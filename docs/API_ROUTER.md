# API Router - POSSystemKalli

## Descripción

Router centralizado que mapea HTTP requests a controladores utilizando RESTful conventions. Reemplaza la estructura anterior con múltiples archivos dispersos.

## Ubicación de Archivos

```
api/
├── index.php          # Entry point (maneja versioning)
└── v1.php             # Router v1 (mapea requests a controllers)
```

## Enrutamiento

### Patrón de URLs

Base URL: `http://localhost/api/v1`

```
GET    /resource              → ResourceController@list()
GET    /resource/:id          → ResourceController@get(:id)
POST   /resource              → ResourceController@create()
PUT    /resource/:id          → ResourceController@update(:id)
DELETE /resource/:id          → ResourceController@delete(:id)
POST   /resource/:id/action   → ResourceController@action(:id)
GET    /resource/:id/action   → ResourceController@action(:id)
```

### Ejemplos de Routing

```
# Órdenes
GET    /api/v1/orders              → OrderController@list()
POST   /api/v1/orders              → OrderController@create()
GET    /api/v1/orders/123          → OrderController@get(123)
PUT    /api/v1/orders/123          → OrderController@update(123)
DELETE /api/v1/orders/123          → OrderController@delete(123)
POST   /api/v1/orders/123/close    → OrderController@close(123)
POST   /api/v1/orders/123/cancel   → OrderController@cancel(123)
POST   /api/v1/orders/123/products → OrderController@addProduct(123)
DELETE /api/v1/orders/123/products/456 → OrderController@removeProduct(123, 456)

# Mesas
GET    /api/v1/tables              → TableController@list()
POST   /api/v1/tables              → TableController@create()
GET    /api/v1/tables/5            → TableController@get(5)
PUT    /api/v1/tables/5            → TableController@update(5)
DELETE /api/v1/tables/5            → TableController@delete(5)
GET    /api/v1/tables/5/status     → TableController@checkStatus(5)
POST   /api/v1/tables/5/assign-order → TableController@assign(5)

# Productos
GET    /api/v1/products            → ProductController@list()
POST   /api/v1/products            → ProductController@create()
GET    /api/v1/products/12         → ProductController@get(12)
PUT    /api/v1/products/12         → ProductController@update(12)
DELETE /api/v1/products/12         → ProductController@delete(12)
GET    /api/v1/products/search     → ProductController@search()
GET    /api/v1/products/categories → ProductController@getCategories()

# Usuarios
POST   /api/v1/users/login         → UserController@login()
POST   /api/v1/users/logout        → UserController@logout()
GET    /api/v1/users               → UserController@list()
POST   /api/v1/users               → UserController@create()
GET    /api/v1/users/5             → UserController@get(5)
PUT    /api/v1/users/5             → UserController@update(5)
DELETE /api/v1/users/5             → UserController@delete(5)
POST   /api/v1/users/5/change-password → UserController@changePassword(5)
GET    /api/v1/users/5/permissions → UserController@getPermissions(5)
```

## Versionamiento

El router soporta múltiples versiones de API:

```
/api/v1/...  → API v1 (actual)
/api/v2/...  → API v2 (futuro)
```

Cada versión es independiente, permitiendo:
- Mantener backward compatibility
- Deprecar endpoints gradualmente
- Suportar clientes antiguos y nuevos simultáneamente

**Deprecación:** v1 se mantendrá al menos 2 años después del lanzamiento de v2.

## Mapeo de Recursos

| Recurso | Controller | Archivo |
|---------|-----------|---------|
| `orders` | OrderController | `src/Controllers/OrderController.php` |
| `tables` | TableController | `src/Controllers/TableController.php` |
| `products` | ProductController | `src/Controllers/ProductController.php` |
| `kitchen` | KitchenController | `src/Controllers/KitchenController.php` |
| `printer` | PrinterController | `src/Controllers/PrinterController.php` |
| `promotions` | PromotionController | `src/Controllers/PromotionController.php` |
| `reports` | ReportController | `src/Controllers/ReportController.php` |
| `users` | UserController | `src/Controllers/UserController.php` |
| `settings` | SettingsController | `src/Controllers/SettingsController.php` |

## Autenticación

Todos los endpoints requieren autenticación (excepto `POST /users/login`).

**Métodos soportados:**

1. **Session-based** (cookies)
   ```
   GET /api/v1/orders
   Cookie: PHPSESSID=abc123...
   ```

2. **JWT Bearer Token**
   ```
   GET /api/v1/orders
   Authorization: Bearer eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...
   ```

## Formato de Respuestas

### Éxito (200, 201)

```json
{
  "success": true,
  "data": { ... },
  "message": "Acción realizada",
  "timestamp": 1234567890
}
```

### Error (4xx, 5xx)

```json
{
  "success": false,
  "error": "Mensaje de error descriptivo",
  "validation_errors": {
    "field1": "Error en campo1",
    "field2": "Error en campo2"
  },
  "timestamp": 1234567890
}
```

## Códigos HTTP

| Código | Significado |
|--------|-------------|
| 200 | OK - Solicitud exitosa |
| 201 | Created - Recurso creado |
| 400 | Bad Request - Parámetros inválidos |
| 401 | Unauthorized - No autenticado |
| 403 | Forbidden - Permiso denegado |
| 404 | Not Found - Recurso no encontrado |
| 405 | Method Not Allowed - Método HTTP no permitido |
| 422 | Unprocessable Entity - Validación fallida |
| 500 | Internal Server Error - Error del servidor |

## CORS

Headers CORS se envían automáticamente. Configuración en `.env`:

```ini
CORS_ALLOWED_ORIGINS=localhost,127.0.0.1,example.com
```

## Logging

Las acciones de usuario se registran automáticamente en logs (si está habilitado):

```ini
# .env
LOG_USER_ACTIONS=true
LOG_LEVEL=info
```

Ubicación de logs: `storage/logs/`

## Desarrollo

### Crear un nuevo Controller

1. Crear archivo en `src/Controllers/NuevoController.php`:

```php
<?php
namespace Kalli\POS\Controllers;

class NuevoController extends BaseController {
    public function list() {
        $this->checkAuth();
        $this->success([...]);
    }
    
    public function get($id) {
        $this->checkAuth();
        $data = $this->queryOne("...", ['id' => $id]);
        $this->success($data);
    }
    
    public function create() {
        $this->checkAuth();
        $this->checkPermission('recurso', 'crear');
        // ... lógica
        $this->success([...], 'Creado', 201);
    }
}
?>
```

2. Registrar en mapeo (en `api/v1.php`):

```php
$resource_controller_map = [
    'nuevo' => 'NuevoController',  // Agregar aquí
    // ... otros
];
```

3. Listo! Las rutas se mapean automáticamente:
   - `GET /api/v1/nuevo` → `list()`
   - `POST /api/v1/nuevo` → `create()`
   - `GET /api/v1/nuevo/5` → `get(5)`
   - etc.

### Usar el Controller

```php
// Dentro de un controller
$this->checkAuth();                    // Verificar autenticación
$this->checkPermission('ordenes', 'crear');  // Verificar permisos
$this->checkAdmin();                   // Verificar admin

// Parámetros
$param = $this->post('key');
$param = $this->get('key');
$params = $this->getJSON();

// Validación
$data = $this->validate($_POST, [
    'name' => ['required', 'string'],
    'price' => ['required', 'integer', 'min:1']
]);

// Base de datos
$results = $this->query("SELECT * FROM ordenes WHERE id = :id", ['id' => 123]);
$one = $this->queryOne("SELECT * FROM ordenes WHERE id = :id", ['id' => 123]);

// Respuestas
$this->success($data, 'Mensaje', 200);
$this->error('Error!', 400);
$this->json(['key' => 'value'], 200);

// Logging
$this->log('action', 'resource', ['details' => 'aquí']);
```

## Testing

Ver `docs/API_ENDPOINTS.md` para ejemplos de requests/responses.

### Usando cURL

```bash
# GET
curl -H "Authorization: Bearer TOKEN" \
     http://localhost/api/v1/orders

# POST
curl -X POST \
     -H "Authorization: Bearer TOKEN" \
     -H "Content-Type: application/json" \
     -d '{"table_id": 5, "numero_personas": 2}' \
     http://localhost/api/v1/orders

# PUT
curl -X PUT \
     -H "Authorization: Bearer TOKEN" \
     -H "Content-Type: application/json" \
     -d '{"notes": "nuevas notas"}' \
     http://localhost/api/v1/orders/123

# DELETE
curl -X DELETE \
     -H "Authorization: Bearer TOKEN" \
     http://localhost/api/v1/orders/123
```

### Usando Postman

1. Descargar colección desde: `docs/postman-collection.json` (a crear)
2. Importar en Postman
3. Configurar environment (host, token)
4. Ejecutar requests

## Migración desde Controllers Legacy

Los controllers antiguos en `controllers/` siguen funcionando. Gradualmente migrar a nuevos controllers:

1. Nueva funcionalidad → directo a nuevo controller
2. Funcionalidad existente → duplicar en nuevo controller, mantener legacy para backward compatibility
3. Fase de deprecación → mantener legacy pero mostrar deprecation warning
4. Removalización → eliminar legacy (fase 5+)

Ejemplo wrapper legacy (en `controllers/nueva_orden.php`):

```php
<?php
// Wrapper de backward compatibility
// Redirige a nuevo API
require_once __DIR__ . '/../src/Controllers/OrderController.php';
$_POST['api_call'] = true;
$controller = new \Kalli\POS\Controllers\OrderController();
$controller->create();
?>
```

## Status del Proyecto

✅ **Completado:**
- Router v1 centralizado
- OrderController y TableController
- BaseController con métodos comunes
- Documentación de endpoints

⏳ **Próximo:**
- ProductController
- KitchenController
- Integrar con frontend
- Testing

---

**Versión:** 1.0
**Última actualización:** 2024
