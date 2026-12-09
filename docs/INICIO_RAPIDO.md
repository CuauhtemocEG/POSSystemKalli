# ⚡ GUÍA RÁPIDA - Próximos Pasos

**Para leer en 2 minutos**

---

## 🎯 LO MÁS IMPORTANTE

### ❌ NO HACER
- ~~Deprecar APIs heredadas~~ (aún están en uso)
- ~~Mover archivos alegremente~~ (hay dependencias)
- ~~Dejar .env sin configurar~~ (templates existen)

### ✅ HACER AHORA
1. **Leer**: `docs/REPORTE_DEPENDENCIAS_CRITICAS.md` (5 minutos)
2. **Decidir**: ¿Migrar APIs a v1 O mantener como están?
3. **Si migrar**: Seguir plan en `docs/PLAN_DE_ACCION.md`
4. **Si mantener**: Solo deprecar en documentación

---

## 📋 CHECKLIST DE HOY

- [ ] Leer reporte de dependencias críticas
- [ ] Crear .env: `cp .env.example .env`
- [ ] Verificar ProductController tiene endpoints necesarios
- [ ] Verificar PromotionController tiene endpoints necesarios
- [ ] Decidir ruta de migración (v1 OR mantener heredadas)

---

## 🚨 APIS EN USO ACTIVO (NO ELIMINAR)

```
❌ NO ELIMINAR:
├── api/productController/api.php ← Usado por mesa.php, productos.php
├── api/promotionsController/api.php ← Usado por promociones.php
├── api/promotionsController/categorias.php ← Usado por promociones.php
└── api/estado_mesas.php ← Usado por mesas.php

✅ PUEDE MANTENER COMO ESTÁ (legacy pero funcional)
```

---

## 📂 ARCHIVOS DOCUMENTACIÓN CREADOS

```
docs/
├── REORGANIZACION_DETALLADA.md ← Plan completo
├── PLAN_DE_ACCION.md ← Desglose de tareas
├── MAPEO_APIS.md ← Inventario APIs
├── REPORTE_DEPENDENCIAS_CRITICAS.md ← 🔥 LEER ESTO PRIMERO
└── SUMARIO_REORGANIZACION.md ← Resumen general
```

---

## ⏱️ TIMELINE RECOMENDADO

### Sesión 1 (esta):
- ✅ Auditoría completada
- ✅ Documentación creada
- ⏳ Decisión: ¿Migrar o no?

### Sesión 2 (próxima):
- ⏳ Migrar APIs a v1 (si se decide)
  O
  Mantener como legacy (si se decide)
- ⏳ Mejorar gráficos en reportes.php
- ⏳ Mejorar gráficos en ordenes.php

### Sesión 3:
- ⏳ Navbar plegable
- ⏳ Testing completo
- ⏳ Documentación final

---

## 💡 DECISIÓN RÁPIDA

**¿Migrar APIs heredadas a v1?**

| Opción | Pro | Contra | Tiempo |
|--------|-----|--------|--------|
| **Migrar a v1** | Código consolidado | Cambios en 4 vistas | 2-3h |
| **Mantener legacy** | Cero cambios | Código duplicado | 0h |

**Recomendación**: Migrar a v1 (mejor mantenibilidad)

---

## 🔧 SI DECIDES MIGRAR (Pasos rápidos)

1. Verificar endpoints en:
   - `src/Controllers/ProductController.php` ← ¿Tiene get_products, get_product, get_variedades?
   - `src/Controllers/PromotionController.php` ← ¿Tiene todos CRUD?

2. Si NO existen endpoints: Crearlos (si permiso lo permite)

3. Cambiar en 4 vistas:
   - `views/mesa.php` - 2 cambios fetch
   - `views/productos.php` - 2 cambios fetch
   - `views/promociones.php` - 6 cambios fetch
   - `views/mesas.php` - 1 cambio fetch

4. Testing y validación

---

## 📞 CONTACTOS

- **Soporte técnico**: Ver docs/ 
- **Problemas bloqueados**: Listar en PLAN_DE_ACCION.md
- **API reference**: Ver MAPEO_APIS.md

---

**Estado**: Listo para próxima sesión  
**Riesgo**: Bajo (bien documentado)  
**Urgencia**: Media (no es blocker)
