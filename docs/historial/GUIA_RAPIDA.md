# GUÍA RÁPIDA - Para el Siguiente Programador

## ¿Qué se reorganizó?

Se consolidaron 54 archivos dispersos en `controllers/` en una arquitectura organizada por dominio:

**Antes:** 54 archivos individuales sin relación clara
**Después:** 9 controllers organizados por dominio (Orders, Tables, Products, Kitchen, etc.)

## Documentación Principal

Leer en este orden:
1. **docs/STATUS.md** ← Comienza aquí (10 min)
   - Estado actual del proyecto
   - Fases completadas vs próximas
   - Métricas de mejora

2. **docs/ARQUITECTURA.md** ← Luego esto (15 min)
   - Estructura de directorios
   - Cómo funciona BaseController
   - Patrones y convenciones

3. **docs/API_ENDPOINTS.md** ← Cuando necesites endpoints (5 min)
   - Especificación de cada endpoint
   - Request/response examples
   - Códigos de error

4. **docs/API_ROUTER.md** ← Para crear nuevos controllers (10 min)
   - Cómo funciona el router
   - Cómo crear un nuevo controller
   - Ejemplos de testing

## Archivos Claves

```
src/Controllers/
├── BaseController.php          # Lee esto para entender la base
├── OrderController.php         # Ejemplo de controller bien hecho
└── TableController.php         # Otro ejemplo

api/
├── index.php                   # Entry point
└── v1.php                      # Router central

config.php                       # Cargar variables desde .env
.env.example                     # Template de variables de entorno
```

## Crear un Nuevo Controller (Pasos Rápidos)

1. **Copiar estructura:**
   ```bash
   cp src/Controllers/OrderController.php src/Controllers/MiController.php
   ```

2. **Cambiar namespace y nombre:**
   ```php
   namespace Kalli\POS\Controllers;
   
   class MiController extends BaseController {
       public function list() { ... }
       public function get($id) { ... }
   }
   ```

3. **Registrar en router:**
   ```php
   // api/v1.php, línea ~65
   $resource_controller_map = [
       'mi_recurso' => 'MiController',  // Agregar aquí
       // ... otros
   ];
   ```

4. **¡Listo!** Las rutas se mapean automáticamente:
   - `GET /api/v1/mi_recurso` → `list()`
   - `POST /api/v1/mi_recurso` → `create()`
   - `GET /api/v1/mi_recurso/5` → `get(5)`
   - etc.

## Usar BaseController Methods

```php
// Dentro de un controller
class MiController extends BaseController {
    public function create() {
        // Verificar autenticación
        $this->checkAuth();
        
        // Verificar permisos
        $this->checkPermission('mi_recurso', 'crear');
        
        // Validar datos
        $data = $this->validate($_POST, [
            'name' => ['required', 'string'],
            'price' => ['required', 'integer', 'min:1']
        ]);
        
        // Query a BD
        $results = $this->query("SELECT * FROM productos WHERE id = :id", ['id' => 1]);
        $one = $this->queryOne("SELECT * FROM productos WHERE id = :id", ['id' => 1]);
        
        // Logging
        $this->log('create', 'mi_recurso', ['data' => $data]);
        
        // Respuesta
        $this->success(['id' => 123], 'Creado', 201);
    }
}
```

## Testing del API

```bash
# GET sin autenticación (fallará con 401)
curl http://localhost/api/v1/orders

# GET con token (reemplazar TOKEN)
curl -H "Authorization: Bearer TOKEN" \
     http://localhost/api/v1/orders

# POST
curl -X POST \
     -H "Authorization: Bearer TOKEN" \
     -H "Content-Type: application/json" \
     -d '{"table_id": 5, "numero_personas": 2}' \
     http://localhost/api/v1/orders

# Ver docs/API_ENDPOINTS.md para más ejemplos
```

## Estado Actual del Proyecto

### Completado (100%):
- ✅ BaseController - Base reutilizable
- ✅ OrderController - Gestión de órdenes
- ✅ TableController - Gestión de mesas
- ✅ API Router - Mapeo automático HTTP→método
- ✅ Documentación - 5 documentos completos

### Próximo (TODO):
- ⏳ ProductController
- ⏳ KitchenController
- ⏳ PrinterController
- ⏳ PromotionController
- ⏳ ReportController
- ⏳ UserController
- ⏳ SettingsController

Ver **docs/STATUS.md** para detalles completos.

## Convenciones Importantes

### Nombres de Archivos/Clases:
- Controllers: `PascalCase` → `OrderController`
- Métodos: `camelCase` → `addProduct()`
- Variables: `snake_case` → `orden_id`

### URLs de API:
- Recursos: `kebab-case` → `/api/v1/orders`, `/api/v1/kitchen/orders`
- IDs: numéricos → `/api/v1/orders/123`
- Acciones: `kebab-case` → `/api/v1/orders/123/close`, `/api/v1/users/5/change-password`

### Respuestas JSON:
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
  "validation_errors": {
    "field1": "Error en campo1"
  },
  "timestamp": 1234567890
}
```

## Troubleshooting

**¿Controller no encontrado?**
- Verificar que está registrado en `$resource_controller_map` (api/v1.php:65)
- Verificar que el archivo existe en `src/Controllers/MiController.php`
- Verificar namespace: debe ser `namespace Kalli\POS\Controllers;`

**¿Método no encontrado?**
- Verificar nombre del método (debe ser camelCase)
- Verificar que hereda de BaseController
- Verificar que el método es público (public)

**¿401 Unauthorized?**
- El endpoint requiere autenticación (es normal)
- Pasar header: `Authorization: Bearer TOKEN`
- Ver docs/API_ENDPOINTS.md para endpoints públicos

**¿500 Internal Error?**
- Verificar que APP_DEBUG=true en .env para ver detalle
- Ver error en logs/ (si existe)
- Verificar que config.php carga correctamente

## Convenciones Git

Commits deben incluir:
```
feat: descripción corta
colab: Copilot <223556219+Copilot@users.noreply.github.com>
```

Ejemplo:
```
git commit -m "feat: Create ProductController

Consolidate product management from 5+ files:
- productos_crud.php
- buscar_productos.php
- categorias.php

ProductController provides:
- GET /api/v1/products - List all products
- POST /api/v1/products - Create product
- GET /api/v1/products/:id - Get product
- PUT /api/v1/products/:id - Update product
- DELETE /api/v1/products/:id - Delete product
- GET /api/v1/products/search - Search products
- GET /api/v1/products/categories - List categories

Co-authored-by: Copilot <223556219+Copilot@users.noreply.github.com>"
```

## Checklist para Nuevo Controller

- [ ] Lee docs/ARQUITECTURA.md
- [ ] Mira OrderController como ejemplo
- [ ] Crea el archivo en src/Controllers/MiController.php
- [ ] Extiende BaseController
- [ ] Implementa métodos necesarios (list, get, create, update, delete)
- [ ] Registra en resource_controller_map (api/v1.php)
- [ ] Testea endpoints con curl
- [ ] Escribe documentación de los endpoints
- [ ] Haz commit con descripción clara

## Recursos Útiles

- **Validación:** Ver `BaseController::validate()` para reglas disponibles
- **Sanitización:** Ver `BaseController::sanitize()` para tipos
- **Logging:** Ver `BaseController::log()` para auditoria
- **BD:** Ver `BaseController::query()` para SQL helpers
- **Autenticación:** Ver `BaseController::checkAuth()` y `checkPermission()`

## Contacto / Preguntas

Revisar primero:
1. docs/STATUS.md - Estado actual
2. docs/ARQUITECTURA.md - Arquitectura
3. docs/API_ROUTER.md - Routing
4. Código fuente: OrderController es el mejor ejemplo

---

**Última actualización:** 2024
**Versión:** 1.0

¡Feliz codificación! La arquitectura está lista para escalar. 🚀
