# Plan de Reorganización Escalable - POSSystemKalli

## Objetivo
Consolidar 54+ archivos dispersos en una estructura profesional, escalable y fácil de mantener.

---

## 1. ESTRUCTURA OBJETIVO

```
POSSystemKalli/
├── api/
│   ├── index.php                 (Versioner: detecta v1/v2)
│   ├── v1.php                    (Router v1 → src/Controllers)
│   └── v2.php                    (Future: Router v2)
│
├── src/
│   ├── Controllers/
│   │   ├── BaseController.php    ✅ EXISTE
│   │   ├── OrderController.php   ✅ EXISTE (nuevas órdenes, cerrar, etc.)
│   │   ├── TableController.php   ✅ EXISTE (mesas, cambiar mesa)
│   │   │
│   │   ├── ProductController.php (TODO: crud, búsqueda, categorías)
│   │   ├── KitchenController.php (TODO: cocina, marcar preparado/listo)
│   │   ├── BarController.php     (TODO: bar, marcar preparado/listo)
│   │   ├── BreakfastController.php (TODO: desayunos, marcar preparado/listo)
│   │   │
│   │   ├── PrinterController.php (TODO: impresoras, impresión térmica, PDF)
│   │   ├── PromotionController.php (TODO: promociones, cálculos)
│   │   ├── ReportController.php  (TODO: reportes, análisis)
│   │   │
│   │   ├── UserController.php    (TODO: usuarios, roles, permisos)
│   │   ├── SettingsController.php (TODO: configuración del sistema)
│   │   └── AuthController.php    (TODO: login, logout, sesiones)
│   │
│   ├── Models/                   (Clases de datos)
│   │   ├── Order.php
│   │   ├── Table.php
│   │   ├── Product.php
│   │   ├── Promotion.php
│   │   ├── User.php
│   │   └── ...
│   │
│   ├── Services/                 (Lógica de negocio reutilizable)
│   │   ├── OrderService.php      (Crear, cerrar, cambiar mesa)
│   │   ├── PrintService.php      (Impresión térmica, PDF)
│   │   ├── ReportService.php     (Generación de reportes)
│   │   ├── ExportService.php     (CSV, Excel, PDF)
│   │   ├── AuthService.php       (Autenticación, sesiones)
│   │   └── ...
│   │
│   ├── Traits/                   (Comportamientos reutilizables)
│   │   ├── Loggable.php          (Auditoría)
│   │   ├── Validatable.php       (Validación)
│   │   └── ...
│   │
│   └── Helpers/                  (Funciones auxiliares)
│       ├── DateHelper.php
│       ├── CurrencyHelper.php
│       └── ...
│
├── config/
│   ├── Application.php           ✅ EXISTE
│   ├── Database.php              ✅ EXISTE
│   └── AuthCheck.php             ✅ EXISTE
│
├── views/                        (UI - sin cambios)
│   ├── navbar.php
│   ├── mesas.php
│   ├── cocina.php
│   ├── bar.php
│   ├── desayunos.php
│   ├── productos.php
│   ├── ...
│
├── tests/
│   ├── Unit/
│   │   ├── Controllers/
│   │   │   ├── OrderControllerTest.php
│   │   │   ├── TableControllerTest.php
│   │   │   ├── ProductControllerTest.php
│   │   │   ├── ...
│   │   │
│   │   ├── Services/
│   │   │   ├── OrderServiceTest.php
│   │   │   ├── PrintServiceTest.php
│   │   │   ├── ...
│   │   │
│   │   └── Models/
│   │       ├── OrderTest.php
│   │       ├── TableTest.php
│   │       └── ...
│   │
│   ├── Integration/
│   │   ├── OrderFlowTest.php     (Nueva orden → Cocina → Cierre)
│   │   ├── MesaFlowTest.php      (Crear → Cambiar → Cerrar)
│   │   └── ...
│   │
│   └── Feature/
│       ├── MesasFeatureTest.php
│       ├── CocinaFeatureTest.php
│       └── ...
│
├── deprecated/                   (Archivos legacy - candidatos a eliminar)
│   ├── controllers_OLD/
│   │   ├── nueva_orden.php
│   │   ├── cerrar_orden.php
│   │   ├── productos_crud.php
│   │   └── [51 más archivos]
│   │
│   └── api_OLD/
│       ├── estado_mesas.php
│       ├── orden_detalle.php
│       └── productController/
│
├── .env                          (Variables de entorno - local)
├── .env.example                  ✅ EXISTE
│
└── docs/
    ├── ARQUITECTURA.md           ✅ EXISTE
    ├── API_ENDPOINTS.md          ✅ EXISTE
    ├── API_ROUTER.md             ✅ EXISTE
    ├── REORGANIZACION_ESCALABLE.md (ESTE ARCHIVO)
    └── TESTING.md                (Documentación de tests)
```

---

## 2. ESTRATEGIA DE CONSOLIDACIÓN

### Fase 1: Crear Controllers Faltantes ⚠️ (EN PROGRESO)
- [ ] ProductController.php - CRUD, búsqueda, categorías, importación/exportación
- [ ] KitchenController.php - Cocina, marcar preparado/listo, impresión
- [ ] BarController.php - Bar, marcar preparado/listo
- [ ] BreakfastController.php - Desayunos, marcar preparado/listo
- [ ] PrinterController.php - Impresoras, impresión térmica, PDF
- [ ] PromotionController.php - Promociones, cálculos, análisis
- [ ] ReportController.php - Reportes, estadísticas, análisis
- [ ] UserController.php - Usuarios, roles, permisos, autorizaciones
- [ ] SettingsController.php - Configuración, actualización de parámetros
- [ ] AuthController.php - Login, logout, sesiones, cambio de contraseña

### Fase 2: Crear Services (Lógica Reutilizable)
- [ ] OrderService.php - Crear orden, cerrar orden, cambiar mesa, cancelar
- [ ] PrintService.php - Impresión térmica, PDF, cola de impresión
- [ ] ReportService.php - Análisis de ventas, promociones, productos
- [ ] ExportService.php - CSV, Excel, PDF (productos, órdenes, reportes)
- [ ] AuthService.php - Login, logout, permisos, roles
- [ ] ValidationService.php - Validar datos de entrada
- [ ] NotificationService.php - Emails, SMS, notificaciones

### Fase 3: Crear Models (Objetos de Datos)
- [ ] Order.php - Representación de orden
- [ ] Table.php - Representación de mesa
- [ ] Product.php - Representación de producto
- [ ] Promotion.php - Representación de promoción
- [ ] User.php - Representación de usuario
- [ ] Report.php - Representación de reporte

### Fase 4: Crear Tests Completos
- [ ] Unit tests para cada Controller
- [ ] Unit tests para cada Service
- [ ] Integration tests para flujos completos
- [ ] Feature tests desde la UI

### Fase 5: Mover Legacy → Deprecated
- [ ] Mover /controllers/* → /deprecated/controllers_OLD/
- [ ] Mover /api/productController → /deprecated/productController_OLD/
- [ ] Mover /api/promotionsController → /deprecated/promotionsController_OLD/
- [ ] Mover archivos legacy en /api → /deprecated/api_OLD/

---

## 3. MAPEO DE ARCHIVOS LEGACY → CONTROLLERS NUEVOS

### OrderController (Ya existe)
**Nuevas órdenes:**
- `/controllers/nueva_orden.php` → `OrderController@create()`
- `/controllers/agregar_producto.php` → `OrderController@addProduct()` / AJAX
- `/controllers/actualizar_producto_orden.php` → `OrderController@updateProduct()` / AJAX
- `/controllers/tabla_orden_ajax.php` → `OrderController@getOrderItems()` / AJAX

**Cerrar/cancelar órdenes:**
- `/controllers/cerrar_orden.php` → `OrderController@close()`
- `/controllers/newPos/cancelar_orden.php` → `OrderController@cancel()`
- `/controllers/newPos/solicitar_cancelacion.php` → `OrderController@requestCancellation()`
- `/controllers/newPos/autorizar_cancelacion.php` → `OrderController@authorizeCancellation()`

**Cambiar mesa:**
- `/controllers/cambiar_mesa.php` → `TableController@switchTable()` ✅ YA EXISTE
- `/controllers/verificar_mesa_*.php` → `TableController@verify()` / AJAX

**División de cuentas:**
- `/controllers/division_cuentas.php` → `OrderController@splitBill()`

**Estado/consultas:**
- `/api/ordenes.php` → `OrderController@list()`
- `/api/orden_detalle.php` → `OrderController@get()`
- `/controllers/newPos/orden_actual.php` → `OrderController@getCurrent()` / AJAX

---

### ProductController (TODO)
**CRUD básico:**
- `/controllers/productos_crud.php` → `ProductController@store/update/destroy()`
- `/controllers/buscar_productos.php` → `ProductController@search()` / AJAX

**Categorías:**
- `/controllers/categorias.php` → `ProductController@listCategories()`
- `/api/promotionsController/categorias.php` → (duplicado, eliminar)

**Importación/Exportación:**
- `/controllers/exportar_plantilla_productos.php` → `ProductController@exportTemplate()`
- `/controllers/exportar_plantilla_productos_csv.php` → `ProductController@exportCsv()`
- `/controllers/exportar_plantilla_productos_xls.php` → `ProductController@exportExcel()`
- `/controllers/importar_productos_excel.php` → `ProductController@importExcel()`

**Estado:**
- `/api/productController/api.php` → (duplicado, eliminar)
- `/api/productController/crud.php` → (duplicado, eliminar)
- `/api/productController/csv.php` → (duplicado, eliminar)

---

### KitchenController (TODO)
**Marcar estados:**
- `/controllers/marcar_preparado.php` → `KitchenController@markPrepared()` / AJAX
- `/controllers/marcar_todo_listo.php` → `KitchenController@markReady()` / AJAX

**Vista de cocina:**
- `/controllers/cocina_ajax.php` → `KitchenController@getCommands()` / AJAX

**Impresión:**
- `/controllers/impresion_automatica_termica.php` → PrintService
- `/controllers/imprimir_termica.php` → PrintService

---

### BarController (TODO)
**Marcar estados:**
- `/controllers/bar_ajax.php` → `BarController@getCommands()` / AJAX

---

### BreakfastController (TODO)
**Marcar estados:**
- `/controllers/desayunos_ajax.php` → `BreakfastController@getCommands()` / AJAX

---

### PrinterController (TODO)
**Gestión de impresoras:**
- `/controllers/detectar_impresoras.php` → `PrinterController@detect()`

**Impresión de órdenes:**
- `/controllers/impresion_ticket.php` → `PrinterController@printTicket()`
- `/controllers/imprimir_ticket_orden.php` → `PrinterController@printOrderTicket()`
- `/controllers/exportar_order_pdf.php` → `PrinterController@exportPdf()`

---

### PromotionController (TODO)
**CRUD:**
- `/api/promotionsController/api.php` → `PromotionController@list/create/update/delete()`
- `/api/promotionsController/productos.php` → `PromotionController@getProducts()`

**Cálculos:**
- `/api/promotionsController/calcular_orden.php` → `PromotionController@calculateDiscount()`

---

### ReportController (TODO)
**Generación de reportes:**
- `/controllers/reportes/reporte_*.php` → `ReportController@generate*()`
  - `reporte_ordenes_del_dia.php` → `generateDailyOrders()`
  - `reporte_productos_vendidos.php` → `generateProductsSold()`
  - `reporte_analisis_ventas.php` → `generateSalesAnalysis()`
  - `reporte_analisis_promociones.php` → `generatePromotionsAnalysis()`

---

### UserController (TODO)
**Gestión de usuarios:**
- Crear, actualizar, listar, eliminar

**Autorizaciones:**
- `/controllers/newPos/listar_solicitudes.php` → `UserController@listAuthRequests()` / AJAX
- `/controllers/newPos/obtener_solicitudes.php` → `UserController@getAuthRequests()` / AJAX
- `/controllers/newPos/actualizar_autorizaciones.php` → `UserController@updateAuthorizations()` / AJAX

**Cambio de contraseña:**
- Nueva acción

---

### SettingsController (TODO)
**Configuración del sistema:**
- `/controllers/actualizar_configuracion.php` → `SettingsController@update()`
- `/controllers/mantenimiento_sistema.php` → `SettingsController@maintenance()`
- `/controllers/probar_email.php` → `SettingsController@testEmail()`

**Estados generales:**
- `/controllers/actualizar_es_personal.php` → (revisar si es needed)
- `/controllers/actualizar_mesa_promociones.php` → (revisar si es needed)
- `/controllers/actualizar_descuento_porcentaje.php` → (revisar si es needed)

---

### Legacy/No clasificado
- `/controllers/ajax_ordenes_cerradas.php` → OrderController@listClosed()
- `/controllers/nueva_orden.php` → OrderController@create()
- `/controllers/crear_mesa.php` → TableController@create()
- `/controllers/revocar_sesion.php` → AuthController@revoke()

---

## 4. RUTAS API (api/v1.php)

Todas las rutas actuales se mantendrán, pero servidas desde los Controllers:

```php
$resource_controller_map = [
    'orders' => 'OrderController',      ✅ YA IMPLEMENTADO
    'tables' => 'TableController',      ✅ YA IMPLEMENTADO
    'products' => 'ProductController',  (TODO)
    'kitchen' => 'KitchenController',   (TODO)
    'bar' => 'BarController',           (TODO)
    'breakfast' => 'BreakfastController', (TODO)
    'printer' => 'PrinterController',   (TODO)
    'promotions' => 'PromotionController', (TODO)
    'reports' => 'ReportController',    (TODO)
    'users' => 'UserController',        (TODO)
    'settings' => 'SettingsController', (TODO)
    'auth' => 'AuthController',         (TODO)
];
```

### Ejemplos de endpoints v1:

```
# Órdenes
GET    /api/v1/orders              → OrderController@list()
GET    /api/v1/orders/:id          → OrderController@get(:id)
POST   /api/v1/orders              → OrderController@create()
PUT    /api/v1/orders/:id          → OrderController@update(:id)
DELETE /api/v1/orders/:id          → OrderController@delete(:id)
POST   /api/v1/orders/:id/close    → OrderController@close(:id)
POST   /api/v1/orders/:id/cancel   → OrderController@cancel(:id)
POST   /api/v1/orders/:id/split    → OrderController@split(:id)

# Mesas
GET    /api/v1/tables              → TableController@list()
GET    /api/v1/tables/:id          → TableController@get(:id)
POST   /api/v1/tables              → TableController@create()
PUT    /api/v1/tables/:id          → TableController@update(:id)
DELETE /api/v1/tables/:id          → TableController@delete(:id)
POST   /api/v1/tables/:id/switch   → TableController@switch(:id)

# Productos
GET    /api/v1/products            → ProductController@list()
GET    /api/v1/products/:id        → ProductController@get(:id)
POST   /api/v1/products            → ProductController@create()
PUT    /api/v1/products/:id        → ProductController@update(:id)
DELETE /api/v1/products/:id        → ProductController@delete(:id)
POST   /api/v1/products/import     → ProductController@import()
GET    /api/v1/products/export/csv → ProductController@exportCsv()

# Cocina
GET    /api/v1/kitchen             → KitchenController@list()
POST   /api/v1/kitchen/:id/mark-prepared → KitchenController@markPrepared(:id)
POST   /api/v1/kitchen/:id/mark-ready    → KitchenController@markReady(:id)

# ... (más resources)
```

---

## 5. ESTRATEGIA DE MIGRACIÓN

### Paso 1: NO ELIMINAR archivos legacy inmediatamente
- Mantener `/controllers/` y `/api/` como están
- Crear nuevos Controllers en `/src/Controllers/`
- Durante transición, ambos coexisten

### Paso 2: Crear Controllers nuevo por nuevo
- Implementar cada controller con tests
- Validar que funcione

### Paso 3: Actualizar `api/v1.php` para usar nuevos Controllers
- Cambiar rutas a nuevos controllers
- Verificar que siga funcionando

### Paso 4: Mover legacy a deprecated (SOLO cuando confirmado)
```bash
mkdir -p deprecated/controllers_OLD
mkdir -p deprecated/api_OLD

mv controllers/* deprecated/controllers_OLD/ 2>/dev/null
mv api/productController deprecated/api_OLD/
mv api/promotionsController deprecated/api_OLD/
mv api/estado_mesas.php deprecated/api_OLD/
mv api/orden_detalle.php deprecated/api_OLD/
mv api/ordenes.php deprecated/api_OLD/
```

### Paso 5: Actualizar vistas para usar nuevas rutas
- Cambiar AJAX calls en JS a nuevas rutas
- Cambiar form actions

### Paso 6: Eliminar deprecated (DESPUÉS de período de observación)
- 30 días mínimo
- Revisar logs de acceso
- Eliminar si no hay tráfico

---

## 6. ESTRUCTURA .env (Variables Centralizadas)

La mayoría de variables ya existen en `.env.example`, pero estas se deben VALIDAR:

```bash
# MÓDULOS FUNCIONALES
MESAS_ENABLED=true
COCINA_ENABLED=true
BAR_ENABLED=true
DESAYUNOS_ENABLED=true
PRODUCTOS_ENABLED=true
PROMOCIONES_ENABLED=true
REPORTES_ENABLED=true
USUARIOS_ENABLED=true

# IMPRESORAS
THERMAL_PRINTER_ENABLED=false
THERMAL_PRINTER_PATH=/dev/null
COCINA_AUTO_PRINT=true
BAR_AUTO_PRINT=true
DESAYUNOS_AUTO_PRINT=true

# CONFIGURACIÓN DE ÓRDENES
ORDER_AUTO_CLOSE_PRINT=true
ORDER_AUTO_CONFIRM=false

# CONFIGURACIÓN DE REPORTES
REPORTES_FECHA_FORMATO=d/m/Y
REPORTES_INCLUIR_PROMOCIONES=true
REPORTES_INCLUIR_USUARIOS=true
```

---

## 7. TESTING FRAMEWORK

### Usar PHPUnit (ya en composer.json):

```bash
# Instalar dependencias
composer install

# Ejecutar todos los tests
composer test

# Tests específicos
vendor/bin/phpunit tests/Unit/Controllers/OrderControllerTest.php
vendor/bin/phpunit tests/Integration/

# Coverage
vendor/bin/phpunit --coverage-html=coverage/
```

### Estructura de tests:

```php
// tests/Unit/Controllers/OrderControllerTest.php
<?php

namespace Tests\Unit\Controllers;

use PHPUnit\Framework\TestCase;
use Kalli\POS\Controllers\OrderController;

class OrderControllerTest extends TestCase
{
    private $controller;
    
    protected function setUp(): void
    {
        $this->controller = new OrderController();
    }
    
    public function test_can_create_order()
    {
        // Test creation logic
    }
    
    public function test_can_close_order()
    {
        // Test close logic
    }
    
    public function test_cannot_close_empty_order()
    {
        // Test validation
    }
}
?>
```

---

## 8. TIMELINE ESTIMADO

| Fase | Componente | Horas | Estado |
|------|-----------|-------|--------|
| 1 | ProductController | 4 | ⏳ TODO |
| 1 | KitchenController | 3 | ⏳ TODO |
| 1 | BarController | 2 | ⏳ TODO |
| 1 | BreakfastController | 2 | ⏳ TODO |
| 1 | PrinterController | 4 | ⏳ TODO |
| 1 | PromotionController | 3 | ⏳ TODO |
| 1 | ReportController | 4 | ⏳ TODO |
| 1 | UserController | 4 | ⏳ TODO |
| 1 | SettingsController | 2 | ⏳ TODO |
| 1 | AuthController | 2 | ⏳ TODO |
| **Total Fase 1** | **Controllers** | **30** | ⏳ |
| 2 | Services (5 services) | 8 | ⏳ TODO |
| 3 | Models (6 models) | 4 | ⏳ TODO |
| 4 | Unit Tests (10 controllers) | 15 | ⏳ TODO |
| 4 | Integration Tests | 8 | ⏳ TODO |
| 5 | Mover legacy | 2 | ⏳ TODO |
| **TOTAL** | | **67 horas** | ⏳ |

---

## 9. CHECKLIST FINAL

- [ ] Todos los Controllers creados
- [ ] Todos los Services creados
- [ ] Todos los Models creados
- [ ] 100% de tests pasando
- [ ] api/v1.php actualizado
- [ ] Vistas actualizadas (AJAX calls)
- [ ] .env.example completado
- [ ] Documentación actualizada
- [ ] 30 días de observación completados
- [ ] Legacy movido a deprecated/
- [ ] Búsqueda de código legacy finalizada (grep)
- [ ] No hay referencias rotas

---

## 10. PRÓXIMOS PASOS INMEDIATOS

1. **Crear ProductController.php** - Consolidar CRUD de productos
2. **Crear Tests base** - Estructura de tests para seguir
3. **Actualizar api/v1.php** - Enrutar nuevos controllers
4. **Documentar API endpoints** - Actualizar docs/API_ENDPOINTS.md
5. **Crear script de auditoría** - Verificar uso de endpoints legacy

---

**Versión:** 1.0  
**Fecha:** 2024-12-03  
**Estado:** ⏳ En desarrollo
