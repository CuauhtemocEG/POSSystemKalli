# 📋 Plan Detallado de Reorganización - POSSystemKalli

**Fecha**: Diciembre 2024  
**Estado**: En progreso  
**Prioridad**: Alta

---

## 1. AUDITORÍA DE ESTRUCTURA ACTUAL

### 1.1 Duplication en `/api`

#### PROBLEMA IDENTIFICADO:
La carpeta `/api` contiene múltiples rutas y lógica duplicada:

```
api/
├── estado_mesas.php           ❌ Funcionalidad duplicada en TableController
├── index.php                  ✓ Router principal
├── orden_detalle.php          ❌ Duplicado con orden_detail en views
├── ordenes.php                ❌ Duplicado con ordenes en views
├── productController/
│   ├── api.php               ❌ Duplicado con ProductController
│   ├── crud.php              ❌ Duplicado con ProductController
│   └── csv.php               ⚠️ Funcionalidad específica (mantener en v2)
├── promotionsController/
│   ├── api.php               ❌ Duplicado con PromotionController
│   ├── calcular_orden.php    ⚠️ Crítico - integrar en OrderController
│   ├── categorias.php        ❌ Duplicado con ProductController
│   └── productos.php         ❌ Duplicado con ProductController
└── v1/                        ✓ Estructura correcta
    ├── auth.php              ✓
    ├── bar.php               ✓
    ├── breakfast.php         ✓
    ├── kitchen.php           ✓
    ├── orders.php            ✓
    ├── products.php          ✓
    ├── promotions.php        ✓
    ├── reports.php           ✓
    ├── settings.php          ✓
    ├── tables.php            ✓
    └── users.php             ✓
```

#### RECOMENDACIÓN:
- Deprecar: `api/estado_mesas.php`, `api/orden_detalle.php`, `api/ordenes.php`
- Deprecar: `api/productController/api.php`, `api/productController/crud.php`
- Deprecar: `api/promotionsController/api.php`, `api/promotionsController/categorias.php`, `api/promotionsController/productos.php`
- **Mantener**: `api/productController/csv.php` (funcionalidad específica)
- **Mantener**: `api/promotionsController/calcular_orden.php` (integrar en OrderController)
- **Usar**: `api/v1.php` como router central

---

### 1.2 Controllers Consolidados ✓

Los Controllers en `src/Controllers/` están bien organizados:

```
src/Controllers/
├── AuthController.php          ✓ Autenticación
├── BarController.php           ✓ Bar/Bebidas
├── BaseController.php          ✓ Base con métodos comunes
├── BreakfastController.php     ✓ Desayunos
├── KitchenController.php       ✓ Cocina
├── OrderController.php         ✓ Órdenes (CRÍTICO: agregar calcular_orden)
├── PrinterController.php       ✓ Impresoras térmicas
├── ProductController.php       ✓ Productos
├── PromotionController.php     ✓ Promociones
├── ReportController.php        ✓ Reportes
├── SettingsController.php      ✓ Configuración
├── TableController.php         ✓ Mesas
└── UserController.php          ✓ Usuarios
```

**STATUS**: ✅ CONSOLIDADO  
**ACCIÓN**: Ninguna necesaria

---

### 1.3 Views Consolidadas ✓

```
views/
├── analytics_helpers.php       ✓ Funciones de análisis (USAR en reportes)
├── autorizaciones.php          ✓ Dark theme, responsive
├── bar.php                     ✓ Dark theme, responsive
├── cocina.php                  ✓ Dark theme, responsive
├── configuracion.php           ✓ Dark theme, responsive
├── desayunos.php               ✓ Dark theme, responsive
├── error-403.php               ✓ Error page
├── header.php                  ✓ Common header
├── mesa.php                    ⚠️ GRANDE (194 KB) - revisar consolidación
├── mesas.php                   ✓ Dark theme, responsive
├── navbar.php                  ✓ Navbar con tema CSS variables
├── orden_detalle.php           ✓ Dark theme, responsive
├── ordenes.php                 ✓ Dark theme, SQL CORREGIDO ✅
├── productos.php               ✓ Dark theme, responsive
├── promociones.php             ✓ Dark theme, responsive
├── reportes.php                ✓ Dark theme, SQL CORREGIDO ✅
└── usuarios.php                ✓ Dark theme, responsive
```

**STATUS**: ✅ CONSOLIDADO  
**NOTAS**: 
- `mesa.php` es muy grande (194 KB) - considerar split
- `analytics_helpers.php` está disponible pero NO se usa en reportes.php

---

## 2. TAREAS PENDIENTES

### 2.1 Migración de API (CRÍTICA) 🔴

**Objetivo**: Eliminar duplicación y centralizar en `/api/v1.php`

#### Paso 1: Integrar `calcular_orden.php` en OrderController
```php
// Mover lógica de /api/promotionsController/calcular_orden.php
// a src/Controllers/OrderController.php::calculateOrder()
// Mapeo de ruta: POST /api/v1/orders/calculate
```

#### Paso 2: Deprecar archivos antiguos
```bash
# Mover a deprecated/api_legacy/
mv api/estado_mesas.php deprecated/api_legacy/
mv api/orden_detalle.php deprecated/api_legacy/
mv api/ordenes.php deprecated/api_legacy/
mv api/productController/{api.php,crud.php} deprecated/api_legacy/
mv api/promotionsController/{api.php,categorias.php,productos.php} deprecated/api_legacy/
```

#### Paso 3: Mantener funcionalidades específicas
```bash
# Crear nueva estructura
mkdir -p api/v2/utilities
cp api/productController/csv.php api/v2/utilities/export-products.php
cp api/promotionsController/calcular_orden.php api/v2/utilities/calculate-order.php (temporal)
```

**TIMELINE**: 1-2 horas  
**RIESGO**: Medio (pruebas exhaustivas necesarias)

---

### 2.2 Mejorar Gráficos en Reportes 📊

**Archivo**: `views/reportes.php`  
**Estado**: Parcialmente completo

#### Mejoras Requeridas:
1. ✅ Usar `analytics_helpers.php` para análisis
2. ❌ Agregar gráfica: Ventas por hora (Chart.js)
3. ❌ Agregar gráfica: Productos TOP 5 (Chart.js)
4. ❌ Agregar gráfica: Métodos de pago (Chart.js)
5. ❌ Agregar insights/recomendaciones
6. ✅ Comparison con semana pasada (implementar)

#### Librerías Requeridas:
```html
<!-- Chart.js para gráficos -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
```

**TIMELINE**: 2-3 horas  
**RIESGO**: Bajo (mejora visual)

---

### 2.3 Mejorar Gráficos en Órdenes 📈

**Archivo**: `views/ordenes.php`  
**Estado**: Básico

#### Mejoras Requeridas:
1. ✅ Estadísticas por hora (ya existe)
2. ❌ Gráfica: Órdenes por hora del día (Chart.js)
3. ❌ Gráfica: Distribución de estados (Pie/Donut)
4. ❌ KPI: Tiempo promedio de orden
5. ❌ Comparativa: Hoy vs Ayer

**TIMELINE**: 1-2 horas  
**RIESGO**: Bajo

---

### 2.4 Ajustes de UI - Navbar Plegable 🎨

**Archivo**: `views/navbar.php`  
**Requisito**: Navbar comprimible con logo visible

#### Cambios Requeridos:
1. Toggle button para contraer/expandir
2. Logo permanente en posición comprimida
3. Icónos solo cuando comprimido
4. Transiciones suaves
5. Persistencia en localStorage

**TIMELINE**: 1-2 horas  
**RIESGO**: Bajo

---

### 2.5 Validación de mesa.php (194 KB) ⚠️

**Archivo**: `views/mesa.php`  
**Estado**: Muy grande

#### Análisis Requerido:
1. ✅ Identificar secciones principales
2. ✅ Detectar código duplicado
3. ✅ Verificar si se usa en la aplicación
4. ⚠️ Considerar split en componentes

**Recomendación**: Revisar si se integra con mesas.php o si es legacy

**TIMELINE**: 1 hora (análisis)

---

## 3. ESTRUCTURA PROPUESTA POST-REORGANIZACIÓN

```
POSSystemKalli/
├── .env                        ✓ Variables locales (crear)
├── .env.example               ✓ Template (existe)
├── config/
│   └── Application.php        ✓ Función env() implementada
├── src/
│   └── Controllers/           ✓ 13 controllers consolidados
├── api/
│   ├── v1.php                 ✓ Router principal
│   ├── v1/                    ✓ 11 módulos
│   ├── v2/                    ➕ Nueva versión (futuro)
│   └── utilities/             ➕ Funciones específicas
├── views/                     ✓ 17 vistas consolidadas
├── deprecated/
│   ├── api_legacy/            ➕ APIs antiguas
│   ├── controllers_legacy/    ✓ Controllers viejos
│   └── views_old/             ✓ Vistas viejas
├── storage/
│   ├── logs/                  ✓ Logs de aplicación
│   ├── documents/             ✓ Documentos generados
│   └── sessions/              ✓ Sesiones
├── database/
│   └── backups/               ✓ Backups SQL
└── docs/
    ├── ARQUITECTURA.md        ✓ Documentación
    ├── STATUS.md              ✓ Estado del proyecto
    └── REORGANIZACION_DETALLADA.md ➕ Este documento
```

---

## 4. CHECKLIST DE TAREAS

### Fase 1: Consolidación de API
- [ ] Integrar calcular_orden.php en OrderController
- [ ] Crear deprecated/api_legacy/
- [ ] Mover archivos antiguos de API
- [ ] Verificar que v1.php usa todos los Controllers
- [ ] Pruebas de API endpoints

### Fase 2: Mejora de Reportes
- [ ] Integrar analytics_helpers en reportes.php
- [ ] Agregar gráfica de ventas por hora
- [ ] Agregar gráfica de TOP 5 productos
- [ ] Agregar gráfica de métodos de pago
- [ ] Agregar insights/recomendaciones
- [ ] Validar SQL queries

### Fase 3: Mejora de Órdenes
- [ ] Agregar gráfica de órdenes por hora
- [ ] Agregar gráfica de distribución de estados
- [ ] Agregar KPI de tiempo promedio
- [ ] Agregar comparativa Hoy vs Ayer
- [ ] Validar responsividad

### Fase 4: UI/UX
- [ ] Implementar navbar plegable
- [ ] Validar logo en modo comprimido
- [ ] Pruebas de responsive design
- [ ] Ajustes de accesibilidad

### Fase 5: Validación
- [ ] Revisar mesa.php (194 KB)
- [ ] Linting de PHP
- [ ] Pruebas funcionales
- [ ] Pruebas de rendimiento
- [ ] Documentar cambios

---

## 5. NOTAS TÉCNICAS

### SQL Queries Corregidas ✅
- `ordenes.php`: 6 referencias `created_at` → `creada_en`
- `reportes.php`: 6 referencias `created_at` → `creada_en`

### Dependencias
- **Chart.js**: Para gráficos (CDN)
- **Tailwind CSS**: Ya implementado
- **Bootstrap 5**: Mezclado con Tailwind (no cambiar)

### Restricciones de Permisos
- ❌ No se puede crear .env (protección de secretos)
- ❌ No se puede crear archivos CSS globales
- ✓ Se puede deprecar archivos
- ✓ Se puede crear archivos de utilidad

---

## 6. PRÓXIMOS PASOS INMEDIATOS

1. **Ahora**: Integrar calcular_orden.php en OrderController
2. **Luego**: Mover APIs antiguas a deprecated/
3. **Después**: Agregar gráficos a reportes.php
4. **Finalmente**: Implementar navbar plegable

---

**Autor**: Copilot  
**Última actualización**: Diciembre 2024
