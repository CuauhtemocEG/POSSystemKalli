# 🚀 Acceso a Nuevas Vistas v2

## 📌 URLs Rápidas

Accede directamente desde la barra de direcciones:

```
Reportes Mejorados:
http://localhost/index.php?page=reportes_v2

Órdenes Mejoradas:
http://localhost/index.php?page=ordenes_v2

Detalle de Orden (ejemplo, ID=1):
http://localhost/index.php?page=orden_detalle_v2&id=1
```

## 🎯 Funcionalidades

### 1. Reportes (reportes_v2)

**URL:** `?page=reportes_v2`

**Pantalla Principal:**
```
┌─────────────────────────────────────────────┐
│ 📊 Reportes de Ventas                       │
│ ═════════════════════════════════════════   │
│ [Hoy] [Semana] [Mes] [Semana Pasada]        │
│                                              │
│ 💰 Total Ventas: $12,345.67                 │
│ 📦 Órdenes: 45                              │
│ 📊 Promedio: $274.35                        │
│ 🪑 Mesas Servidas: 12                       │
│                                              │
│ Desglose:                                   │
│ ├─ Subtotal: $12,345.67                     │
│ ├─ IVA (16%): $1,977.31                     │
│ └─ Total: $14,322.98                        │
│                                              │
│ 📈 Métodos de Pago:                         │
│ ├─ Efectivo: $8,000.00 (66.6%)              │
│ ├─ Débito: $4,000.00 (28.9%)                │
│ └─ Crédito: $1,322.98 (4.5%)                │
│                                              │
│ 🏆 Top 10 Productos:                        │
│ ├─ 1. Pasta Alfredo: $8,500                 │
│ ├─ 2. Agua Mineral: $3,200                  │
│ └─ ...                                      │
│                                              │
│ [Imprimir] [Descargar CSV]                  │
└─────────────────────────────────────────────┘
```

**Parámetros de Período:**
```
?page=reportes_v2&period=today          → Hoy
?page=reportes_v2&period=this_week      → Esta semana
?page=reportes_v2&period=this_month     → Este mes
?page=reportes_v2&period=last_week      → Semana pasada
?page=reportes_v2&period=last_month     → Mes pasado
```

**Datos Mostrados:**
- ✅ KPIs principales (ventas, órdenes, promedio, mesas)
- ✅ Desglose de IVA (subtotal, impuesto, total)
- ✅ Comparativa con período anterior (%)
- ✅ Métodos de pago (Efectivo, Débito, Crédito)
- ✅ Ventas por categoría
- ✅ Top 10 productos más vendidos
- ✅ Desempeño por mesa
- ✅ Botones: Imprimir, Descargar CSV

---

### 2. Órdenes (ordenes_v2)

**URL:** `?page=ordenes_v2`

**Pantalla Principal:**
```
┌─────────────────────────────────────────────────────┐
│ 📋 Órdenes del Sistema                              │
│ ═════════════════════════════════════════════════   │
│ 15/01/2024 | Ventas Hoy: $5,432.10                  │
│                                                      │
│ [Abiertas: 3] [Cerradas: 7] [Pagadas: 15]           │
│ [Canceladas: 1]                                     │
│                                                      │
│ [+ Nueva Orden] [Buscar...]                         │
│                                                      │
│ Código    │ Mesa │ Personas │ Items │ Total      │   │
│─────────────────────────────────────────────────    │
│ ORD-00123 │ A1   │    2     │  3    │ $345.67    │   │
│ ORD-00124 │ B2   │    4     │  5    │ $567.89    │   │
│ ORD-00125 │ C1   │    6     │  7    │ $890.12    │   │
│                                                      │
│ [Opciones: 👁️ Ver | ✏️ Editar | ✗ Cancelar]        │
│                                                      │
│ [< Página 1 de 5 >]                                │
└─────────────────────────────────────────────────────┘
```

**Filtros Disponibles:**
```
?page=ordenes_v2                      → Todas las órdenes
?page=ordenes_v2&estado=abierta       → Solo abiertas
?page=ordenes_v2&estado=cerrada       → Solo cerradas
?page=ordenes_v2&estado=pagada        → Solo pagadas
?page=ordenes_v2&estado=cancelada     → Solo canceladas
?page=ordenes_v2&estado=abierta&page=2 → Página 2
```

**Acciones Disponibles:**
- 👁️ **Ver Detalle** → Abre orden_detalle_v2.php
- ✏️ **Editar** → Abre modal de edición
- ✗ **Cancelar** → Cancela la orden
- 📄 **Nueva Orden** → Abre modal para crear

**Estadísticas Rápidas:**
- Total de órdenes del día
- Órdenes abiertas
- Órdenes cerradas
- Órdenes pagadas
- Órdenes canceladas

---

### 3. Detalle de Orden (orden_detalle_v2)

**URL:** `?page=orden_detalle_v2&id=123`

**Pantalla Principal:**
```
┌────────────────────────────────────────────────────────┐
│ 📌 Orden #ORD-00123 [🔵 ABIERTA]                       │
│ ════════════════════════════════════════════════════   │
│ Mesa: A1 | Personas: 2 | Creada: 15/01/2024 12:30:00  │
│ Atendida por: Juan Pérez                              │
│                                                        │
│ ┌─────────────────────────────┐  ┌──────────────────┐ │
│ │ Productos:                  │  │ 💰 RESUMEN PAGO  │ │
│ ├─────────────────────────────┤  ├──────────────────┤ │
│ │ Pasta Alfredo               │  │ Subtotal:        │ │
│ │ Cantidad: 2                 │  │   $350.00        │ │
│ │ $150 × 2 = $300             │  │                  │ │
│ │ Estado: ✅ Listo            │  │ Descuento:       │ │
│ │ [🗑️ Remover]                │  │   -$0.00         │ │
│ │                              │  │                  │ │
│ │ Agua Mineral                │  │ IVA (16%):       │ │
│ │ Cantidad: 1                 │  │   $56.00         │ │
│ │ $50 × 1 = $50               │  │                  │ │
│ │ Estado: ⏳ Pendiente        │  │ ════════════════ │ │
│ │ [🗑️ Remover]                │  │ TOTAL:           │ │
│ │                              │  │   $406.00        │ │
│ │ [+ Agregar Producto]        │  └──────────────────┘ │
│ └─────────────────────────────┘                        │
│                                                        │
│ 📝 Notas de Orden:                                    │
│ [Sin alacachofas, extra salsa]                        │
│                                                        │
│ [✓ Cerrar] [💳 Pagar] [↩️ Reabrir] [✗ Cancelar]       │
└────────────────────────────────────────────────────────┘
```

**Estados y Acciones:**

| Estado | Acciones |
|--------|----------|
| 🔵 ABIERTA | Agregar Productos, Cerrar, Cancelar |
| 🔷 CERRADA | Procesar Pago, Reabrir, Imprimir |
| 🟢 PAGADA | Imprimir Recibo |
| 🔴 CANCELADA | Solo lectura |

**Parámetros:**
```
?page=orden_detalle_v2&id=123          → Ver orden 123
?page=orden_detalle_v2&id=123&edit=1   → Modo edición
?page=orden_detalle_v2&id=123&print=1  → Preparar impresión
```

**Funcionalidades:**
- ✅ Ver productos de la orden
- ✅ Agregar/remover productos
- ✅ Cambiar cantidad
- ✅ Aplicar descuentos
- ✅ Procesar pago (Efectivo, Débito, Crédito)
- ✅ Cambiar estado (Cerrar, Pagar, Reabrir)
- ✅ Imprimir recibo/orden
- ✅ Ver historial de cambios

---

## 🔐 Permisos Requeridos

| Rol | Reportes | Órdenes | Detalle |
|-----|----------|---------|---------|
| Administrador | ✅ | ✅ | ✅ |
| Cajero | ✅ | ✅ | ✅ |
| Mesero | ❌ | ✅ | ✅ |
| Cocinero | ❌ | ❌ | ❌ |
| Bartender | ❌ | ❌ | ❌ |
| Antojitos | ❌ | ❌ | ❌ |

**Nota:** Debes estar autenticado con la sesión correcta para acceder.

---

## 🔧 Integración con API

Las vistas esperan los siguientes endpoints (Fase 2b):

### Órdenes API
```
GET  /api/v1/orders              → Lista de órdenes
POST /api/v1/orders              → Crear orden
GET  /api/v1/orders/{id}         → Obtener orden
PUT  /api/v1/orders/{id}         → Actualizar orden
DELETE /api/v1/orders/{id}       → Cancelar orden
POST /api/v1/orders/{id}/close   → Cerrar orden
POST /api/v1/orders/{id}/pay     → Procesar pago
POST /api/v1/orders/{id}/items   → Agregar producto
DELETE /api/v1/orders/{id}/items/{item_id} → Remover
```

### Reportes API
```
GET  /api/v1/reports/sales       → Reporte de ventas
GET  /api/v1/reports/top-products → Top 10 productos
GET  /api/v1/reports/payment-methods → Métodos de pago
GET  /api/v1/reports/categories  → Por categoría
GET  /api/v1/reports/tables      → Por mesa
GET  /api/v1/reports/comparison  → Comparativa período
```

---

## 🎨 Características Técnicas

### Estilos
- ✅ Bootstrap 5 responsive
- ✅ Colores por estado (Primary, Info, Success, Danger)
- ✅ Iconos Font Awesome
- ✅ Hover effects en tablas
- ✅ Badges para estados

### JavaScript
- ✅ Fetch API para POST/PUT/DELETE
- ✅ Modals con Bootstrap
- ✅ Paginación manual
- ✅ Validación de formularios
- ✅ Alertas de error/éxito

### Formato de Dinero
```
Símbolo: $ (Pesos Mexicanos)
Formato: 1,234.56
Separador de miles: coma (,)
Decimales: 2 dígitos
Ejemplo: $12,345.67
```

---

## 🧪 Testing

Para verificar que todo funciona:

1. **Ir a Reportes:**
   ```
   http://localhost/index.php?page=reportes_v2
   ```
   - Debe mostrar KPIs (aunque estén en 0)
   - Debe mostrar tablas vacías (si no hay datos)
   - Botones de período deben cambiar datos

2. **Ir a Órdenes:**
   ```
   http://localhost/index.php?page=ordenes_v2
   ```
   - Debe mostrar lista (aunque esté vacía)
   - Botón "Nueva Orden" debe abrir modal
   - Filtros deben funcionar

3. **Ir a Detalle:**
   ```
   http://localhost/index.php?page=orden_detalle_v2&id=1
   ```
   - Si existe orden 1, mostrar detalles
   - Si no existe, mostrar error 404

---

## ⚠️ Notas Importantes

1. **Las vistas respetan permisos de usuario** configurados en `config/AuthCheck.php`
2. **Sin API implementada**, los botones mostrarán alertas de error
3. **Las vistas requieren sesión activa** (login realizado)
4. **El DataBase debe tener estructura** de ordenes, productos, etc.
5. **Consultar documentación de Fase 2b** para integración de API

---

## 📚 Documentación Relacionada

- [NUEVAS_VISTAS_v2.md](./NUEVAS_VISTAS_v2.md) - Detalles técnicos
- [QUICK_REFERENCE.md](./QUICK_REFERENCE.md) - Services y Helpers
- [ARQUITECTURA.md](./ARQUITECTURA.md) - Estructura del proyecto
- [STATUS.md](./STATUS.md) - Estado general

---

**Última actualización:** 2024-01-15  
**Versión:** 1.0
