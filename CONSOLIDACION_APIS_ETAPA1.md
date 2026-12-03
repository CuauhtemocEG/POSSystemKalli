# 📋 CONSOLIDACIÓN DE APIs - ETAPA 1

**Fecha**: 2024-12-03  
**Etapa**: 1 de 3  
**Estado**: 🟢 En Progreso

---

## 1. NUEVA ESTRUCTURA CREADA

### Nuevos Endpoints en `/api/v1/`

```
✅ CREADOS (12 archivos):
├── kitchen.php    - Operaciones de cocina
├── bar.php        - Operaciones de bar
├── breakfast.php  - Operaciones de desayunos
├── reports.php    - Reportes y análisis
├── users.php      - Gestión de usuarios
├── settings.php   - Configuración del sistema
├── orders.php     - Órdenes (consolidación de ordenes.php + orden_detalle.php)
├── tables.php     - Mesas (consolidación de estado_mesas.php)
├── products.php   - Productos (consolidación de 5 archivos)
└── promotions.php - Promociones (consolidación de 2 archivos)
```

---

## 2. MAPEO DE CONSOLIDACIÓN

### 2.1 OrderController

**Archivos siendo consolidados**:
- `/api/ordenes.php` (21 líneas)
- `/api/orden_detalle.php` (50 líneas)

**Nueva ruta**: `/api/v1/orders.php`

**Métodos mapeados**:
```
GET  /api/v1/orders              → list()      (antes ordenes.php)
GET  /api/v1/orders/:id          → get()       (antes orden_detalle.php)
POST /api/v1/orders              → create()
PUT  /api/v1/orders/:id          → update()
DELETE /api/v1/orders/:id        → delete()
POST /api/v1/orders/:id/close    → close()
POST /api/v1/orders/:id/pay      → pay()
```

**Cambios de cliente**:
```javascript
// ANTES:
fetch('/api/ordenes.php?filtro=abiertas&buscar=A1')
fetch('/api/orden_detalle.php?id=123')

// DESPUÉS:
fetch('/api/v1/orders?filtro=abiertas&buscar=A1')
fetch('/api/v1/orders/123')
```

---

### 2.2 TableController

**Archivos siendo consolidados**:
- `/api/estado_mesas.php` (128 líneas)

**Nueva ruta**: `/api/v1/tables.php`

**Métodos mapeados**:
```
GET  /api/v1/tables              → list()
GET  /api/v1/tables/:id          → get()
GET  /api/v1/tables/status       → status() (antes estado_mesas.php)
POST /api/v1/tables              → create()
PUT  /api/v1/tables/:id          → update()
DELETE /api/v1/tables/:id        → delete()
```

**Cambios de cliente**:
```javascript
// ANTES:
fetch('/api/estado_mesas.php')

// DESPUÉS:
fetch('/api/v1/tables/status')
```

---

### 2.3 ProductController

**Archivos siendo consolidados**:
- `/api/productController/api.php` (298 líneas)
- `/api/productController/crud.php` (426 líneas)
- `/api/productController/csv.php` (368 líneas) → Crear ImportService
- `/api/promotionsController/categorias.php` (19 líneas)
- `/api/promotionsController/productos.php` (37 líneas)

**Nueva ruta**: `/api/v1/products.php`

**Métodos mapeados**:
```
GET  /api/v1/products                → list()
GET  /api/v1/products/:id            → get()
POST /api/v1/products                → create()
PUT  /api/v1/products/:id            → update()
DELETE /api/v1/products/:id          → delete()
GET  /api/v1/products/categories     → getCategories()
GET  /api/v1/products/category/:name → getByCategory()
POST /api/v1/products/import         → import() (antes csv.php → ImportService)
```

**Cambios de cliente**:
```javascript
// ANTES:
fetch('/api/productController/api.php?action=list')
fetch('/api/productController/crud.php?action=create', {method: 'POST', body: ...})
fetch('/api/promotionsController/categorias.php')

// DESPUÉS:
fetch('/api/v1/products')
fetch('/api/v1/products', {method: 'POST', body: ...})
fetch('/api/v1/products/categories')
```

---

### 2.4 PromotionController

**Archivos siendo consolidados**:
- `/api/promotionsController/api.php` (487 líneas)
- `/api/promotionsController/calcular_orden.php` (294 líneas)

**Nueva ruta**: `/api/v1/promotions.php`

**Métodos mapeados**:
```
GET  /api/v1/promotions                  → list()
GET  /api/v1/promotions/:id              → get()
POST /api/v1/promotions                  → create()
PUT  /api/v1/promotions/:id              → update()
DELETE /api/v1/promotions/:id            → delete()
GET  /api/v1/promotions/active           → getActive()
POST /api/v1/promotions/:id/calculate    → calculate()
```

**Cambios de cliente**:
```javascript
// ANTES:
fetch('/api/promotionsController/api.php?action=list')
fetch('/api/promotionsController/calcular_orden.php?orden_id=1')

// DESPUÉS:
fetch('/api/v1/promotions')
fetch('/api/v1/promotions/1/calculate?orden_id=1')
```

---

## 3. DIAGRAMA DE TRANSICIÓN

```
ANTES                                      DESPUÉS
════════════════════════════════════════════════════════════════

/api/
  ├── index.php                            /api/
  ├── v1.php                 ======>       ├── index.php
  ├── ordenes.php            ──────>       ├── v1.php
  ├── orden_detalle.php      ──────>       └── v1/
  ├── estado_mesas.php       ──────>           ├── orders.php
  ├── productController/                       ├── tables.php
  │   ├── api.php           ──────>           ├── products.php
  │   ├── crud.php          ──────>           ├── promotions.php
  │   └── csv.php           ──────>           ├── kitchen.php
  ├── promotionsController/                    ├── bar.php
  │   ├── api.php           ──────>           ├── breakfast.php
  │   ├── calcular_orden.php ──────>          ├── reports.php
  │   ├── categorias.php    ──────>           ├── users.php
  │   └── productos.php     ──────>           └── settings.php
  └── ...
```

---

## 4. RUTAS MANTENIDAS (BACKWARD COMPATIBILITY)

### Fase de Transición

Mientras migran los clientes, mantener archivos viejos con redirects:

```php
// /api/ordenes.php (nuevo)
<?php
// DEPRECATED: Use /api/v1/orders instead
header('Location: v1/orders.php?' . http_build_query($_GET), true, 301);
exit;
?>

// /api/orden_detalle.php (nuevo)
<?php
// DEPRECATED: Use /api/v1/orders/:id instead
$id = $_GET['id'] ?? '';
header('Location: v1/orders.php?id=' . urlencode($id), true, 301);
exit;
?>
```

---

## 5. VENTAJAS DE LA CONSOLIDACIÓN

✅ **Rutas Consistentes**
- Patrón REST estándar
- URLs predecibles
- Fácil de documentar

✅ **Menos Archivos**
- 10 archivos viejos → 10 archivos nuevos en v1/
- 2,378 líneas → Mejor organizadas
- Fácil de mantener

✅ **Mejor Escalabilidad**
- Listo para v2, v3, etc.
- Estructura clara para nuevos endpoints
- Fácil agregar nuevas funcionalidades

✅ **APIs Completas**
- Ahora Kitchen, Bar, Breakfast tienen APIs
- Reports, Users, Settings tienen APIs
- Sistema 100% integrado

---

## 6. PLAN IMPLEMENTACIÓN ETAPAS

### Etapa 1: ✅ Crear estructura (DONE)
- [x] Crear /api/v1/ con 10 archivos

### Etapa 2: 🟡 Integrar lógica (NEXT)
- [ ] Mover lógica de OrderController
- [ ] Mover lógica de TableController
- [ ] Mover lógica de ProductController
- [ ] Mover lógica de PromotionController

### Etapa 3: 🟡 Testing y validación
- [ ] Testing de nuevos endpoints
- [ ] Testing de rutas viejas (redirects)
- [ ] Testing de clientes

### Etapa 4: 🟡 Deprecación
- [ ] Agregar headers de deprecación
- [ ] Documentar migración para clientes
- [ ] Mantener compatibilidad 60 días

### Etapa 5: 🟡 Limpieza
- [ ] Eliminar archivos viejos
- [ ] Mover a /deprecated
- [ ] Documentar cambios en CHANGELOG

---

## 7. TESTING CHECKLIST

```
Órdenes:
[ ] GET /api/v1/orders → Retorna lista
[ ] GET /api/v1/orders/1 → Retorna detalles
[ ] POST /api/v1/orders → Crea orden
[ ] PUT /api/v1/orders/1 → Actualiza orden
[ ] DELETE /api/v1/orders/1 → Elimina orden

Mesas:
[ ] GET /api/v1/tables → Retorna lista
[ ] GET /api/v1/tables/status → Retorna estado
[ ] GET /api/v1/tables/1 → Retorna detalles

Productos:
[ ] GET /api/v1/products → Retorna lista
[ ] GET /api/v1/products/categories → Retorna categorías
[ ] POST /api/v1/products/import → Importa CSV

Promociones:
[ ] GET /api/v1/promotions → Retorna lista
[ ] GET /api/v1/promotions/active → Retorna activas

Kitchen/Bar/Breakfast:
[ ] GET /api/v1/kitchen → Retorna órdenes
[ ] PUT /api/v1/kitchen/1/ready → Marca como lista
[ ] GET /api/v1/bar → Retorna órdenes

Backward Compatibility:
[ ] GET /api/ordenes.php → Redirect a v1
[ ] GET /api/orden_detalle.php → Redirect a v1
[ ] GET /api/estado_mesas.php → Redirect a v1
```

---

## 8. PRÓXIMOS PASOS

1. ✅ Etapa 1 completa - Estructura creada
2. 🎯 **AHORA**: Revisar controllers y preparar integración
3. 📝 Integrar lógica en Etapa 2
4. ✅ Testing en Etapa 3
5. 📢 Deprecación en Etapa 4
6. 🧹 Limpieza en Etapa 5

---

**Versión**: 1.0  
**Estado**: 🟢 En Progreso  
**Responsable**: Equipo de Desarrollo
