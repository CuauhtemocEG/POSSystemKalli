# Plan Detallado de Consolidación de Archivos

## ANÁLISIS POR ACCIÓN

### 1. ÓRDENES (OrderController)

**Archivos a consolidar:**

| Archivo Legacy | Ruta | Función | Action en nuevo | Estatus |
|---|---|---|---|---|
| nueva_orden.php | /controllers | Crear nueva orden | `create()` | ✅ CONSOLIDAR |
| cerrar_orden.php | /controllers | Cerrar una orden | `close()` | ✅ CONSOLIDAR |
| agregar_producto.php | /controllers | Agregar producto a orden | `addProduct()` AJAX | ✅ CONSOLIDAR |
| actualizar_producto_orden.php | /controllers/newPos | Actualizar cantidad producto | `updateProduct()` AJAX | ✅ CONSOLIDAR |
| tabla_orden_ajax.php | /controllers | Listar items de orden | `getOrderItems()` AJAX | ✅ CONSOLIDAR |
| cancelar_orden.php | /controllers/newPos | Cancelar orden | `cancel()` | ✅ CONSOLIDAR |
| solicitar_cancelacion.php | /controllers/newPos | Solicitar autorización cancelación | `requestCancellation()` | ✅ CONSOLIDAR |
| autorizar_cancelacion.php | /controllers/newPos | Autorizar cancelación | `authorizeCancellation()` | ✅ CONSOLIDAR |
| orden_actual.php | /controllers/newPos | Obtener orden actual en POS | `getCurrent()` AJAX | ✅ CONSOLIDAR |
| division_cuentas.php | /controllers | Dividir cuenta entre clientes | `splitBill()` | ✅ CONSOLIDAR |
| ordenes.php | /api | Listar órdenes (legacy API) | `list()` | ✅ CONSOLIDAR |
| orden_detalle.php | /api | Obtener detalle orden (legacy API) | `get()` | ✅ CONSOLIDAR |
| ajax_ordenes_cerradas.php | /controllers | Listar órdenes cerradas | `listClosed()` AJAX | ✅ CONSOLIDAR |
| confirmar_productos.php | /controllers/newPos | Confirmar productos antes de cocina | `confirmProducts()` | ✅ CONSOLIDAR |
| expirar_codigos.php | /controllers/newPos | Expirar códigos de autorización | `expireAuthCodes()` | ✅ CONSOLIDAR |
| limpiar_pendientes_cancelacion.php | /controllers/newPos | Limpiar solicitudes pendientes | `cleanupCancellationRequests()` | ✅ CONSOLIDAR |

**Total:** 16 archivos → 1 `OrderController` ✅

---

### 2. MESAS (TableController)

**Archivos a consolidar:**

| Archivo Legacy | Ruta | Función | Action en nuevo | Estatus |
|---|---|---|---|---|
| crear_mesa.php | /controllers | Crear mesa | `create()` | ✅ CONSOLIDAR |
| cambiar_mesa.php | /controllers | Cambiar mesa de orden | `switchTable()` | ✅ CREADO |
| verificar_mesa_estado.php | /controllers | Verificar estado actual | `getStatus()` AJAX | ✅ CONSOLIDAR |
| verificar_mesa_simple.php | /controllers | Verificar mesa simple | `verify()` AJAX | ✅ CONSOLIDAR |
| estado_mesas.php | /api | Polling de estado mesas | `list()` AJAX | ✅ CONSOLIDAR |

**Total:** 5 archivos → 1 `TableController` ✅ (Mayormente creado)

---

### 3. PRODUCTOS (ProductController - TODO)

**Archivos a consolidar:**

| Archivo Legacy | Ruta | Función | Action en nuevo | Estatus |
|---|---|---|---|---|
| productos_crud.php | /controllers | CRUD de productos | `create/update/delete()` | ⏳ TODO |
| buscar_productos.php | /controllers | Búsqueda de productos | `search()` AJAX | ⏳ TODO |
| exportar_plantilla_productos.php | /controllers | Exportar plantilla (genérica) | `exportTemplate()` | ⏳ TODO |
| exportar_plantilla_productos_csv.php | /controllers | Exportar plantilla CSV | `exportCsv()` | ⏳ TODO |
| exportar_plantilla_productos_xls.php | /controllers | Exportar plantilla Excel | `exportExcel()` | ⏳ TODO |
| importar_productos_excel.php | /controllers | Importar desde Excel | `importExcel()` | ⏳ TODO |
| api.php | /api/productController | API de productos (legacy) | Eliminar (duplicado) | ⏳ TODO |
| crud.php | /api/productController | CRUD API (legacy) | Eliminar (duplicado) | ⏳ TODO |
| csv.php | /api/productController | CSV API (legacy) | Eliminar (duplicado) | ⏳ TODO |
| categorias.php | /controllers | Gestión categorías | `listCategories()` | ⏳ TODO |

**Total:** 10 archivos → 1 `ProductController` ⏳

---

### 4. COCINA (KitchenController - TODO)

**Archivos a consolidar:**

| Archivo Legacy | Ruta | Función | Action en nuevo | Estatus |
|---|---|---|---|---|
| cocina_ajax.php | /controllers | Listar comandas de cocina | `list()` AJAX | ⏳ TODO |
| marcar_preparado.php | /controllers | Marcar producto como preparado | `markPrepared()` AJAX | ⏳ TODO |
| marcar_todo_listo.php | /controllers | Marcar todos listos (impresión) | `markReady()` AJAX | ⏳ TODO |

**Total:** 3 archivos → 1 `KitchenController` ⏳

---

### 5. BAR (BarController - TODO)

**Archivos a consolidar:**

| Archivo Legacy | Ruta | Función | Action en nuevo | Estatus |
|---|---|---|---|---|
| bar_ajax.php | /controllers | Listar comandas de bar | `list()` AJAX | ⏳ TODO |

**Total:** 1 archivo → 1 `BarController` ⏳

---

### 6. DESAYUNOS (BreakfastController - TODO)

**Archivos a consolidar:**

| Archivo Legacy | Ruta | Función | Action en nuevo | Estatus |
|---|---|---|---|---|
| desayunos_ajax.php | /controllers | Listar comandas de desayunos | `list()` AJAX | ⏳ TODO |

**Total:** 1 archivo → 1 `BreakfastController` ⏳

---

### 7. IMPRESORAS (PrinterController - TODO)

**Archivos a consolidar:**

| Archivo Legacy | Ruta | Función | Action en nuevo | Estatus |
|---|---|---|---|---|
| detectar_impresoras.php | /controllers | Detectar impresoras disponibles | `detect()` | ⏳ TODO |
| impresion_automatica_termica.php | /controllers | Impresión automática térmica | (Service) | ⏳ TODO |
| impresion_ticket.php | /controllers | Imprimir ticket | `printTicket()` | ⏳ TODO |
| imprimir_termica.php | /controllers | Imprimir en térmica | `printThermal()` | ⏳ TODO |
| imprimir_ticket_orden.php | /controllers | Imprimir ticket de orden | `printOrderTicket()` | ⏳ TODO |
| exportar_order_pdf.php | /controllers | Exportar orden a PDF | `exportPdf()` | ⏳ TODO |

**Total:** 6 archivos → 1 `PrinterController` ⏳

---

### 8. PROMOCIONES (PromotionController - TODO)

**Archivos a consolidar:**

| Archivo Legacy | Ruta | Función | Action en nuevo | Estatus |
|---|---|---|---|---|
| api.php | /api/promotionsController | API promociones | `list/create/update/delete()` | ⏳ TODO |
| calcular_orden.php | /api/promotionsController | Calcular promociones en orden | `calculateDiscount()` | ⏳ TODO |
| categorias.php | /api/promotionsController | (Duplicado de ProductController) | Eliminar | ⏳ TODO |
| productos.php | /api/promotionsController | Productos con promoción | `getPromotionalProducts()` | ⏳ TODO |

**Total:** 4 archivos → 1 `PromotionController` ⏳

---

### 9. REPORTES (ReportController - TODO)

**Archivos a consolidar:**

| Archivo Legacy | Ruta | Función | Action en nuevo | Estatus |
|---|---|---|---|---|
| reporte_ordenes_del_dia.php | /controllers/reportes | Reporte de órdenes del día | `generateDailyOrders()` | ⏳ TODO |
| reporte_productos_vendidos.php | /controllers/reportes | Reporte de productos vendidos | `generateProductsSold()` | ⏳ TODO |
| reporte_analisis_ventas.php | /controllers/reportes | Análisis de ventas | `generateSalesAnalysis()` | ⏳ TODO |
| reporte_analisis_promociones.php | /controllers/reportes | Análisis de promociones | `generatePromotionsAnalysis()` | ⏳ TODO |
| utf8_fpdf.php | /controllers/reportes | Helper de FPDF | (Mover a /src/Utils) | ⏳ TODO |

**Total:** 5 archivos → 1 `ReportController` ⏳

---

### 10. USUARIOS (UserController - TODO)

**Archivos a consolidar:**

| Archivo Legacy | Ruta | Función | Action en nuevo | Estatus |
|---|---|---|---|---|
| (No existe CRUD) | - | Crear/editar/listar/eliminar usuarios | `create/update/list/delete()` | ⏳ TODO |
| listar_solicitudes.php | /controllers/newPos | Listar solicitudes autorización | `listAuthRequests()` AJAX | ⏳ TODO |
| obtener_solicitudes.php | /controllers/newPos | Obtener solicitudes autorización | `getAuthRequests()` AJAX | ⏳ TODO |
| actualizar_autorizaciones.php | /controllers/newPos | Actualizar estado autorización | `updateAuthorizations()` AJAX | ⏳ TODO |
| revocar_sesion.php | /controllers | Revocar sesión de usuario | `revokeSession()` | ⏳ TODO |

**Total:** 5 archivos → 1 `UserController` ⏳

---

### 11. CONFIGURACIÓN (SettingsController - TODO)

**Archivos a consolidar:**

| Archivo Legacy | Ruta | Función | Action en nuevo | Estatus |
|---|---|---|---|---|
| actualizar_configuracion.php | /controllers | Actualizar configuración | `update()` | ⏳ TODO |
| mantenimiento_sistema.php | /controllers | Mantenimiento del sistema | `maintenance()` | ⏳ TODO |
| probar_email.php | /controllers | Probar configuración email | `testEmail()` | ⏳ TODO |
| actualizar_es_personal.php | /controllers | Actualizar modo personal | `updatePersonalMode()` | ⏳ TODO |
| actualizar_mesa_promociones.php | /controllers | Actualizar mesa con promociones | `updateTablePromotions()` | ⏳ TODO |
| actualizar_descuento_porcentaje.php | /controllers | Actualizar descuento | `updateDiscount()` | ⏳ TODO |

**Total:** 6 archivos → 1 `SettingsController` ⏳

---

### RESUMEN DE CONSOLIDACIÓN

| Área | Archivos Legacy | Nuevo Controller | Estatus |
|---|---|---|---|
| Órdenes | 16 | OrderController | ✅ 70% |
| Mesas | 5 | TableController | ✅ 95% |
| Productos | 10 | ProductController | ⏳ 0% |
| Cocina | 3 | KitchenController | ⏳ 0% |
| Bar | 1 | BarController | ⏳ 0% |
| Desayunos | 1 | BreakfastController | ⏳ 0% |
| Impresoras | 6 | PrinterController | ⏳ 0% |
| Promociones | 4 | PromotionController | ⏳ 0% |
| Reportes | 5 | ReportController | ⏳ 0% |
| Usuarios | 5 | UserController | ⏳ 0% |
| Configuración | 6 | SettingsController | ⏳ 0% |
| **TOTAL** | **62 archivos** | **11 Controllers** | **⏳ 11%** |

---

## PRÓXIMAS ACCIONES (Prioridad)

### PRIORIDAD 1 (Uso inmediato):
1. ✅ OrderController (90% completado)
2. ✅ TableController (95% completado)
3. ⏳ **ProductController** (crítico para CRUD)
4. ⏳ **KitchenController** (crítico para operación)

### PRIORIDAD 2 (Semana 1):
5. ⏳ BarController
6. ⏳ BreakfastController
7. ⏳ PrinterController
8. ⏳ PromotionController

### PRIORIDAD 3 (Semana 2):
9. ⏳ ReportController
10. ⏳ UserController
11. ⏳ SettingsController
12. ⏳ AuthController

---

## PLAN DE MIGRACIÓN SEGURA

### Fase 1: Crear sin eliminar (actual)
```
/controllers/          → Mantener (legacy)
/api/                  → Mantener (legacy)
/src/Controllers/      → Nuevos controllers
```

### Fase 2: Validar con tests
```bash
# Crear tests unitarios para cada nuevo controller
composer test

# Verificar que endpoints legacy siguen funcionando
# Mientras internamente usan nuevos controllers
```

### Fase 3: Actualizar api/v1.php
```php
// Cambiar rutas para usar nuevos controllers
$resource_controller_map = [
    'orders' => 'OrderController',      // ✅ YA
    'tables' => 'TableController',      // ✅ YA
    'products' => 'ProductController',  // → Al crear
    // ... etc
];
```

### Fase 4: Mover a deprecated
```bash
# SOLO cuando el nuevo controller está 100% funcional
# y todos los tests pasan

mkdir -p deprecated/controllers_OLD
mv controllers/productos_crud.php deprecated/controllers_OLD/
# ... etc
```

### Fase 5: Monitoreo de 30 días
- Revisar logs de acceso
- Verificar que no hay requests a endpoints legacy
- Si hay tráfico a legacy: NO ELIMINAR YET

### Fase 6: Eliminación (después de 30 días sin tráfico)
```bash
rm -rf deprecated/controllers_OLD/*
# Mantener en git history por si acaso
```

---

**Versión:** 1.0  
**Fecha:** 2024-12-03  
**Estado:** ⏳ En desarrollo
