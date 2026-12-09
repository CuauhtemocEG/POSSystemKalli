# 🔍 REPORTE DE DEPENDENCIAS - APIs Antiguas en Uso

**Fecha**: Diciembre 3, 2024  
**Estado**: CRÍTICO - APIs antiguas ESTÁN EN USO  
**Acción requerida**: Actualizar vistas antes de deprecar

---

## ⚠️ HALLAZGOS CRÍTICOS

### APIS HEREDADAS ACTUALMENTE EN USO

#### 1. `api/productController/api.php` - EN USAR
**Encontrado en**: 4 ubicaciones  
**Criticidad**: 🔴 CRÍTICA

**Ubicaciones:**
- `views/mesa.php:XXX` - Obtener producto y variantes
- `views/productos.php:XXX` - Listar productos, obtener variantes

**Funcionalidad utilizada:**
```javascript
// mesa.php
fetch('./api/productController/api.php?action=get_product&id=' + producto_id)
fetch('./api/productController/api.php?action=get_variedades&producto_id=' + producto.id)

// productos.php
fetch('./api/productController/api.php?action=get_products&limit=1000')
fetch(`./api/productController/api.php?action=get_variedades&producto_id=${productoId}`)
```

**Impacto de deprecación**: ❌ Sistema FALLARÁ sin estas llamadas  
**Urgencia**: INMEDIATA - Debe migrar ANTES de deprecar

---

#### 2. `api/promotionsController/api.php` - EN USO
**Encontrado en**: 5 ubicaciones  
**Criticidad**: 🔴 CRÍTICA

**Ubicaciones:**
- `views/promociones.php:XXX` - Listar, crear, actualizar, eliminar promociones

**Funcionalidad utilizada:**
```javascript
fetch('api/promotionsController/api.php?action=list')
fetch(`api/promotionsController/api.php?action=${action}`, { ... })
fetch(`api/promotionsController/api.php?action=get&id=${id}`)
fetch('api/promotionsController/api.php?action=toggle', { ... })
fetch('api/promotionsController/api.php?action=delete', { ... })
```

**Impacto de deprecación**: ❌ Vista de promociones NO FUNCIONARÁ  
**Urgencia**: INMEDIATA

---

#### 3. `api/promotionsController/categorias.php` - EN USO
**Encontrado en**: 1 ubicación  
**Criticidad**: 🔴 CRÍTICA

**Ubicaciones:**
- `views/promociones.php:XXX` - Obtener listado de categorías

**Funcionalidad utilizada:**
```javascript
fetch('api/promotionsController/categorias.php')
```

**Impacto de deprecación**: ❌ Selector de categorías en promociones fallará  
**Urgencia**: INMEDIATA

---

#### 4. `api/estado_mesas.php` - EN USO
**Encontrado en**: 1 ubicación  
**Criticidad**: 🟡 IMPORTANTE

**Ubicaciones:**
- `views/mesas.php:XXX` - Obtener estado de mesas en tiempo real

**Funcionalidad utilizada:**
```javascript
fetch('/POSSystemKalli/api/estado_mesas.php?_=' + Date.now(), { ... })
```

**Impacto de deprecación**: ⚠️ Dashboard de mesas se actualiza lentamente  
**Urgencia**: IMPORTANTE

---

## 📋 REFERENCIAS DE CÓDIGO

### views/mesa.php
```
Línea: fetch('./api/productController/api.php?action=get_product&id='...
Línea: fetch('./api/productController/api.php?action=get_variedades&producto_id='...
```

### views/productos.php
```
Línea: fetch('./api/productController/api.php?action=get_products&limit=1000'...
Línea: fetch(`./api/productController/api.php?action=get_variedades&producto_id=...
```

### views/promociones.php
```
Línea: fetch('api/promotionsController/api.php?action=list')
Línea: fetch('api/promotionsController/categorias.php')
Línea: fetch(`api/promotionsController/api.php?action=${action}'...
Línea: fetch(`api/promotionsController/api.php?action=get&id=${id}`)
Línea: fetch('api/promotionsController/api.php?action=toggle'...
Línea: fetch('api/promotionsController/api.php?action=delete'...
```

### views/mesas.php
```
Línea: fetch('/POSSystemKalli/api/estado_mesas.php?_=' + Date.now()...
```

---

## 🔄 PLAN DE MIGRACION

### OPCIÓN 1: Mantener APIs Heredadas (Corto Plazo - RECOMENDADO)
**Ventajas**:
- ✅ Cero cambios en vistas
- ✅ Implementación inmediata
- ✅ Bajo riesgo de errores

**Desventajas**:
- ❌ Mantener código duplicado
- ❌ Dos sistemas funcionando en paralelo

**Acción**:
1. Mantener `/api/productController/api.php` como está
2. Mantener `/api/promotionsController/api.php` y `categorias.php` como están
3. Mantener `/api/estado_mesas.php` como está
4. Documentar en `ARQUITECTURA.md` que son "legacy but maintained"
5. Planificar migración para v2.0

---

### OPCIÓN 2: Migrar a API v1 (Mediano Plazo - EXTENSO)
**Ventajas**:
- ✅ Código consolidado
- ✅ Una sola API v1
- ✅ Mejor mantenibilidad futura

**Desventajas**:
- ❌ Cambios en TODAS las vistas (3+ archivos)
- ❌ Riesgo de bugs en transición
- ❌ Tiempo de desarrollo: 2-3 horas

**Pasos**:
1. Verificar que ProductController manejé `get_products`, `get_product`, `get_variedades`
2. Verificar que PromotionController manejé `list`, `get`, `create`, `update`, `delete`, `toggle`, `categorias`
3. Crear rutas en `/api/v1.php` para estos endpoints
4. Actualizar TODAS las llamadas fetch en:
   - `views/mesa.php` - 2 cambios
   - `views/productos.php` - 2 cambios
   - `views/promociones.php` - 6 cambios
   - `views/mesas.php` - 1 cambio
5. Testing exhaustivo
6. Deprecar archivos antiguos

**Timeline**: 2-3 sesiones de desarrollo

---

### OPCIÓN 3: Crear Adaptadores (Híbrido - RECOMENDADO FUTURO)
**Idea**:
- Crear `/api/v1/legacy-adapters/` que redirigen las llamadas antiguas a nuevos endpoints
- Permitir transición gradual
- Deprecar archivos viejos cuando todos migren

---

## 🎯 RECOMENDACIÓN

**Inmediatamente**:
1. ✅ MANTENER todas las APIs antiguas activas
2. ✅ NO deprecar hasta completar migración
3. ✅ Documentar que están en uso activo

**En próxima sesión**:
1. Revisar si ProductController/PromotionController tienen los endpoints necesarios
2. Si NO: Agregar a los Controllers (si lo permite Assisted Permissions)
3. Si SÍ: Actualizar vistas para usar `/api/v1/` en lugar de APIs heredadas
4. Testing exhaustivo
5. Marcar como "deprecated" pero funcionales (warning en logs)

**En v2.0**:
1. Eliminar archivos heredados
2. Mantener solo v1 (consolidado)

---

## ✅ CHECKLIST ANTES DE DEPRECAR

- [ ] **NO** eliminar `api/productController/api.php` sin migración
- [ ] **NO** eliminar `api/promotionsController/api.php` sin migración
- [ ] **NO** eliminar `api/promotionsController/categorias.php` sin migración
- [ ] **NO** eliminar `api/estado_mesas.php` sin migración
- [ ] Verificar que v1 endpoints existen para estas operaciones
- [ ] Actualizar todas las vistas (mesa.php, productos.php, promociones.php, mesas.php)
- [ ] Realizar testing funcional en cada vista
- [ ] Documentar cambios en CHANGELOG.md
- [ ] Crear deprecation warnings en archivos antiguos

---

## 🚨 CONCLUSIÓN

**NO SE PUEDE DEPRECAR AÚN** - Las APIs antiguas están siendo usadas activamente por las vistas.

**Próximo paso**: Verificar si existe equivalencia en v1, o crear equivalencia antes de migrar vistas.

---

**Autor**: Copilot  
**Versión**: 1.0  
**Fecha de revisión**: Inmediata
