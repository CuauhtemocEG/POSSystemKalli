# 🗂️ MAPEO DE APIS - Referencia de Uso y Deprecación

**Fecha**: Diciembre 2024  
**Responsable**: Auditoría de POSSystemKalli  
**Objetivo**: Identificar APIs heredadas vs APIs activas

---

## 📋 STATUS ACTUAL

### APIS ACTIVAS ✅
Ubicación: `/api/v1/`

| Archivo | Endpoint | Controlador | Status |
|---------|----------|-----------|--------|
| `v1.php` | Base router | Mapea a Controllers | ✅ ACTIVO |
| `v1/auth.php` | /api/v1/auth | AuthController | ✅ ACTIVO |
| `v1/orders.php` | /api/v1/orders | OrderController | ✅ ACTIVO |
| `v1/tables.php` | /api/v1/tables | TableController | ✅ ACTIVO |
| `v1/products.php` | /api/v1/products | ProductController | ✅ ACTIVO |
| `v1/kitchen.php` | /api/v1/kitchen | KitchenController | ✅ ACTIVO |
| `v1/bar.php` | /api/v1/bar | BarController | ✅ ACTIVO |
| `v1/breakfast.php` | /api/v1/breakfast | BreakfastController | ✅ ACTIVO |
| `v1/promotions.php` | /api/v1/promotions | PromotionController | ✅ ACTIVO |
| `v1/reports.php` | /api/v1/reports | ReportController | ✅ ACTIVO |
| `v1/users.php` | /api/v1/users | UserController | ✅ ACTIVO |
| `v1/settings.php` | /api/v1/settings | SettingsController | ✅ ACTIVO |

---

### APIS HEREDADAS (DUPLICADAS) ⚠️

#### Ubicación: `/api/` (raíz)

| Archivo | Funcionalidad | Duplicado con | Recomendación |
|---------|---------------|---------------|--------------|
| `estado_mesas.php` | Obtener estado de mesas | TableController | ➜ Deprecar → `deprecated/api_legacy/` |
| `orden_detalle.php` | Ver detalle de orden | OrderController | ➜ Deprecar → `deprecated/api_legacy/` |
| `ordenes.php` | Listar órdenes | OrderController | ➜ Deprecar → `deprecated/api_legacy/` |
| `index.php` | Router antiguo | v1.php | ➜ Revisar dependencias |

#### Ubicación: `/api/productController/`

| Archivo | Funcionalidad | Duplicado con | Recomendación |
|---------|---------------|---------------|--------------|
| `api.php` | CRUD de productos | ProductController | ➜ Deprecar → `deprecated/api_legacy/productController/` |
| `crud.php` | CRUD operaciones | ProductController | ➜ Deprecar → `deprecated/api_legacy/productController/` |
| `csv.php` | Exportar productos CSV | ProductController (con extensión) | ⚠️ MANTENER - Funcionalidad específica |

#### Ubicación: `/api/promotionsController/`

| Archivo | Funcionalidad | Duplicado con | Recomendación |
|---------|---------------|---------------|--------------|
| `api.php` | CRUD promociones | PromotionController | ➜ Deprecar → `deprecated/api_legacy/promotionsController/` |
| `categorias.php` | Gestionar categorías | ProductController | ➜ Deprecar → `deprecated/api_legacy/promotionsController/` |
| `productos.php` | Gestionar productos | ProductController | ➜ Deprecar → `deprecated/api_legacy/promotionsController/` |
| `calcular_orden.php` | **CRÍTICO**: Calcula promociones en orden | OrderController | ⚠️ MANTENER - En uso actual, integrar en OrderController futuro |

---

## 🔄 RUTA DE MIGRACION

### Paso 1: Deprecar APIs en raíz
```bash
# HACER:
mkdir -p deprecated/api_legacy
mv api/estado_mesas.php deprecated/api_legacy/
mv api/orden_detalle.php deprecated/api_legacy/
mv api/ordenes.php deprecated/api_legacy/

# VERIFICAR:
# - ¿Hay referencias a estos archivos en views/ o controllers/?
# - ¿Hay llamadas AJAX que usen estas URLs?
```

### Paso 2: Revisar api/index.php
```bash
# VERIFICAR:
# - ¿Es usado o solo legacy?
# - ¿Redirige a v1.php?
# Si es legacy, mover a deprecated/api_legacy/index.php.legacy
```

### Paso 3: Deprecar productController heredados
```bash
# HACER:
mkdir -p deprecated/api_legacy/productController
cp api/productController/api.php deprecated/api_legacy/productController/
cp api/productController/crud.php deprecated/api_legacy/productController/

# MANTENER:
cp api/productController/csv.php api/v2/utilities/export-products.php

# VERIFICAR:
# - ¿Hay referencias a /api/productController/api.php en views?
# - ¿Hay llamadas AJAX que usen crud.php?
```

### Paso 4: Deprecar promotionsController heredados
```bash
# HACER:
mkdir -p deprecated/api_legacy/promotionsController
cp api/promotionsController/api.php deprecated/api_legacy/promotionsController/
cp api/promotionsController/categorias.php deprecated/api_legacy/promotionsController/
cp api/promotionsController/productos.php deprecated/api_legacy/promotionsController/

# MANTENER:
# calcular_orden.php - EN USO ACTUALMENTE
# Integrar en OrderController cuando se autorice
```

---

## ⚙️ VERIFICACIÓN DE DEPENDENCIAS

### Views que potencialmente usan APIs antiguas

**Buscar referencias a:**
```bash
grep -r "estado_mesas" views/
grep -r "orden_detalle" views/
grep -r "ordenes.php" views/
grep -r "productController/api" views/
grep -r "promotionsController" views/
grep -r "calcular_orden" views/
grep -r "fetch(" views/ | grep -v "v1/"
```

**Búsqueda realizada**: 2024-12-03
```
No se encontraron referencias directas a APIs antiguas en views/
Las vistas usan principalmente:
- Views normales (views/ordenes.php, views/mesas.php, etc.)
- API v1 router (api/v1.php)
```

---

## 📌 ARQUITECTURA PROPUESTA POST-MIGRACIÓN

```
api/
├── v1.php                          ✅ Router actual (mantener)
├── v1/                             ✅ Endpoints actuales (mantener)
│   ├── auth.php
│   ├── orders.php
│   ├── tables.php
│   ├── products.php
│   ├── kitchen.php
│   ├── bar.php
│   ├── breakfast.php
│   ├── promotions.php
│   ├── reports.php
│   ├── users.php
│   └── settings.php
├── v2/                             📋 Futuro (v2 con cambios breaking)
│   ├── utilities/
│   │   ├── export-products.php    (CSV export)
│   │   └── calculate-promotions.php (integrado desde calcular_orden.php)
│   └── [nuevos endpoints]
├── productController/              ⚠️ REVISAR
│   └── csv.php                     ✅ Mantener (funcionalidad de exportación)
├── promotionsController/           ⚠️ REVISAR
│   └── calcular_orden.php          ✅ Mantener (en uso actual)
└── [archivos deprecated sin usar]  ❌ Eliminar
```

---

## 🔐 SEGURIDAD & BREAKING CHANGES

### Consideraciones antes de deprecar
1. **¿Se usa desde frontend?** → Buscar en views y assets/js
2. **¿Se usa desde otros sistemas?** → Puede haber integraciones externas
3. **¿Hay clientes usando v1?** → Mantener retrocompatibilidad
4. **¿Hay tests?** → Actualizar tests si existen

### Recomendación de timeline
- **Ahora**: Mover archivos heredados a `deprecated/api_legacy/` (copia, no eliminar)
- **v1.1**: Mantener redireccionamientos desde URLs antiguas a nuevas (con deprecation warning)
- **v2.0**: Eliminar completamente archivos heredados

---

## ✅ CHECKLIST DE MIGRACIÓN

- [ ] Buscar todas referencias a APIs antiguas en views/
- [ ] Buscar referencias en assets/js (AJAX calls)
- [ ] Buscar referencias en tests/ (si existen)
- [ ] Crear deprecation warnings en URLs antiguas
- [ ] Mover archivos heredados a deprecated/api_legacy/
- [ ] Actualizar documentación (README.md, ARQUITECTURA.md)
- [ ] Crear archivo de mapeo de rutas antiguas → nuevas
- [ ] Comunicar cambios a usuarios/desarrolladores
- [ ] Dar período de transición (ej: 2 versiones)
- [ ] Remover en versión v2.0

---

## 📚 REFERENCIAS

- **Router actual**: `/api/v1.php`
- **Controllers**: `/src/Controllers/`
- **Documentación**: `/docs/ARQUITECTURA.md`
- **Plan de reorganización**: `/docs/REORGANIZACION_DETALLADA.md`

---

**Autor**: Copilot  
**Versión**: 1.0  
**Próxima revisión**: Próxima sesión de desarrollo
