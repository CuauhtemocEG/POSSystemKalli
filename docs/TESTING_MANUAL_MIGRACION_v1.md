# 🧪 TESTING MANUAL - Validación de Migración APIs v1

**Fecha**: 3 de Diciembre, 2024  
**Propósito**: Verificar que todas las vistas funcionen con APIs v1

---

## 📋 CHECKLIST DE TESTING

### 1️⃣ MESA.PHP (Punto de Venta)

**URL**: `http://localhost/POSSystemKalli/views/mesa.php`

**Pruebas**:
- [ ] Página carga sin errores en consola
- [ ] Al seleccionar un producto, hace fetch a `/api/v1/products/:id`
- [ ] Respuesta contiene `data.tiene_variedades` y otros datos
- [ ] Si producto tiene variedades, modal se abre
- [ ] Fetch a `/api/v1/products/varieties?producto_id=X` trae variedades
- [ ] Al agregar producto, aparece en tabla

**Errores esperados**: Ninguno (si APIs v1 están funcionando)

**Logs de consola**: Buscar "✓" en lugar de "✗"

---

### 2️⃣ PRODUCTOS.PHP (Gestión de Productos)

**URL**: `http://localhost/POSSystemKalli/views/productos.php`

**Pruebas**:
- [ ] Página carga sin errores
- [ ] Fetch a `/api/v1/products?limit=1000` trae todos los productos
- [ ] Tabla se llena con productos
- [ ] Crear nuevo producto: POST a `/api/v1/products`
- [ ] Editar producto: actualiza correctamente
- [ ] Eliminar producto: DELETE a `/api/v1/products/:id`
- [ ] Cargar variedades: Fetch a `/api/v1/products/varieties?producto_id=X`

**Errores esperados**: Ninguno

**Validaciones**:
- El campo "data" en respuesta JSON
- Status code 200/201 para success
- Status code 400 para errores

---

### 3️⃣ MESAS.PHP (Distribución de Mesas)

**URL**: `http://localhost/POSSystemKalli/views/mesas.php`

**Pruebas**:
- [ ] Página carga sin errores
- [ ] Fetch a `/api/v1/tables` retorna lista de mesas
- [ ] Estadísticas se actualizan correctamente
- [ ] Estado de mesas se refresca cada 5 segundos
- [ ] No hay errores 404 en consola

**Errores esperados**: Ninguno

**Verificación**:
- Abrir DevTools → Network → filtrar `/api/v1/tables`
- Debe ver requests cada 5 segundos
- Respuestas deben ser status 200

---

### 4️⃣ PROMOCIONES.PHP (Gestión de Promociones)

**URL**: `http://localhost/POSSystemKalli/views/promociones.php`

**Pruebas**:
- [ ] Página carga sin errores
- [ ] Fetch a `/api/v1/promotions` lista promociones
- [ ] Fetch a `/api/v1/products` lista productos
- [ ] Fetch a `/api/v1/products/categories` lista categorías
- [ ] Crear promoción: POST a `/api/v1/promotions`
- [ ] Editar promoción: GET `/api/v1/promotions/:id`, luego PUT
- [ ] ⚠️ Toggle promoción: Puede fallar (bloqueado por permisos, completar después)
- [ ] ⚠️ Eliminar promoción: Puede fallar (bloqueado por permisos, completar después)

**Errores conocidos**: 
- Toggle y Delete pueden fallar (serán completados en próxima sesión)
- Workaround: Usar UI existente o hacer peticiones manuales

---

## 🔧 CÓMO TESTING MANUAL

### Paso 1: Abrir DevTools
```
Chrome/Firefox: F12 → Tab "Network"
```

### Paso 2: Filtrar requests a API
```
En Network, buscar "/api/v1/"
```

### Paso 3: Verificar requests
- **Method**: GET, POST, PUT, DELETE (según acción)
- **Status**: 200, 201 (success), 400, 500 (error)
- **Response**: 
  ```json
  {
    "success": true,
    "data": { ... },
    "timestamp": 1234567890
  }
  ```

### Paso 4: Verificar Console
- No debe haber errores rojos
- Logs deben mostrar "success: true"

---

## 🚨 TROUBLESHOOTING

### Error: "Cannot GET /api/v1/products"
**Causa**: ProductController.php no existe o no está cargado  
**Solución**: Verificar `src/Controllers/ProductController.php` existe

### Error: "Method list not allowed"
**Causa**: ProductController no tiene método `list()`  
**Solución**: Verificar método público en controller

### Error: "Response is not JSON"
**Causa**: Controller retorna HTML en lugar de JSON  
**Solución**: Verificar que `header('Content-Type: application/json')` está set

### Error: "403 Unauthorized"
**Causa**: Auth-check falló  
**Solución**: Verificar sesión está activa, `auth-check.php` está configurado

### Error: "CORS error"
**Causa**: Headers CORS no están configurados  
**Solución**: Verificar `api/v1.php` tiene headers CORS correctos

---

## ✅ VALIDACIÓN EXITOSA

Si todos estos tests pasan, la migración fue exitosa:

```
✅ mesa.php: Productos cargan desde /api/v1/products
✅ mesa.php: Variedades cargan desde /api/v1/products/varieties
✅ productos.php: Lista desde /api/v1/products
✅ productos.php: CRUD funciona con /api/v1/products
✅ mesas.php: Estado se obtiene desde /api/v1/tables
✅ promociones.php: Lista desde /api/v1/promotions
✅ promociones.php: Categorías desde /api/v1/products/categories
✅ No hay errores 404 en consola
✅ No hay errores 500 en consola
✅ Respuestas usan formato v1 (success, data, timestamp)
```

---

## 📊 MATRIZ DE VALIDACIÓN

| Vista | Endpoint | Método | Esperado | Estado |
|-------|----------|--------|----------|--------|
| mesa.php | /api/v1/products/:id | GET | 200 | ⏳ TEST |
| mesa.php | /api/v1/products/varieties | GET | 200 | ⏳ TEST |
| productos.php | /api/v1/products | GET | 200 | ⏳ TEST |
| productos.php | /api/v1/products | POST | 201 | ⏳ TEST |
| productos.php | /api/v1/products/:id | PUT | 200 | ⏳ TEST |
| productos.php | /api/v1/products/:id | DELETE | 200 | ⏳ TEST |
| mesas.php | /api/v1/tables | GET | 200 | ⏳ TEST |
| promociones.php | /api/v1/promotions | GET | 200 | ⏳ TEST |
| promociones.php | /api/v1/promotions | POST | 201 | ⏳ TEST |
| promociones.php | /api/v1/promotions/:id | GET | 200 | ⏳ TEST |
| promociones.php | /api/v1/promotions/:id | PUT | 200 | ⏳ TEST |
| promociones.php | /api/v1/promotions/:id | DELETE | 200 | ⚠️ BLOQUEADO |
| promociones.php | /api/v1/promotions/:id/toggle | POST | 200 | ⚠️ BLOQUEADO |

---

## 🎯 RECOMENDACIONES

1. **Testing**: Ejecutar este checklist después de que se complete la migración
2. **Logs**: Monitorear logs del servidor (`storage/logs/`) para errores
3. **Database**: Verificar que DB está conectada y contiene datos
4. **Sessions**: Asegurar que sesión de usuario está activa (login primero)
5. **Console**: Revisar DevTools Console para mensajes de error

---

## 📝 NOTAS

- Tests 1-11: Deberían pasar sin problemas
- Tests 12-13: Pueden fallar (serán completados en próxima sesión)
- Si algún test falla, revisar console para error message exacto
- Si es error 404, verificar ruta exacta en controller
- Si es error 500, revisar logs del servidor

---

**Documento de Testing**: `/docs/TESTING_MANUAL_MIGRACION_v1.md`  
**Estado**: Listo para testing  
**Próxima acción**: Ejecutar tests y reportar resultados

---

*Manual de Testing generado automáticamente*  
*Responsable: Copilot*  
*Fecha: 3 de Diciembre, 2024*
