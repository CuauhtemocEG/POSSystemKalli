# Nuevas Vistas Integradas - v2

## 📌 Descripción

Se han creado 3 vistas mejoradas que integran los Services y Helpers de Etapa 2a:

1. **reportes_v2.php** - Reportes mejorados con análisis detallado
2. **ordenes_v2.php** - Gestión de órdenes con lista y filtros
3. **orden_detalle_v2.php** - Detalle de orden con edición inline

## 🌐 Acceso a las Vistas

### Desde el navegador:
```
http://localhost/index.php?page=reportes_v2
http://localhost/index.php?page=ordenes_v2
http://localhost/index.php?page=orden_detalle_v2&id=123
```

### Desde el menú:
Agregar a navbar.php:
```php
<li><a href="?page=reportes_v2">Reportes (v2)</a></li>
<li><a href="?page=ordenes_v2">Órdenes (v2)</a></li>
```

## 📊 Vista: reportes_v2.php

**Ubicación:** `views/reportes_v2.php`

**Características:**
- ✅ Reportes por período (hoy, semana, mes, comparativas)
- ✅ KPIs principales: total ventas, órdenes, promedio, mesas servidas
- ✅ Desglose de IVA (subtotal, impuesto, total)
- ✅ Comparativa con período anterior (variación %)
- ✅ Métodos de pago con breakdown
- ✅ Ventas por categoría
- ✅ Top 10 productos más vendidos
- ✅ Desempeño por mesa
- ✅ Botones de impresión y exportación CSV

**Período Disponibles:**
- `today` - Hoy
- `this_week` - Esta semana
- `this_month` - Este mes
- `last_week` - Semana pasada
- `last_month` - Mes pasado

**Ejemplo de uso:**
```
?page=reportes_v2&period=this_week
```

**Services utilizados:**
- `ReportService::getSalesReport()` - Resumen de ventas
- `ReportService::getTopProducts()` - Top productos
- `ReportService::getPaymentMethodReport()` - Métodos de pago
- `ReportService::getCategoryReport()` - Categorías
- `ReportService::getTablePerformanceReport()` - Mesas
- `ReportService::getComparisonReport()` - Comparativa

**Helpers utilizados:**
- `CalculationService::formatMoney()` - Formato de dinero
- `DateHelper::getPeriodRange()` - Rangos de período

**Pantalla:**
```
╔═══════════════════════════════════════════════════════╗
║ Reportes - Esta Semana                                ║
║ Período: 2024-01-15 00:00:00 a 2024-01-21 23:59:59   ║
║ [Hoy] [Semana] [Mes] [Semana Pasada] [Mes Pasado]     ║
║───────────────────────────────────────────────────────║
║ Total Ventas: $12,345.67 | Órdenes: 45 | Promedio: $274.35 ║
║───────────────────────────────────────────────────────║
║ Desglose: Subtotal $12,345.67 | IVA $1,977.31 | Total $14,322.98
║───────────────────────────────────────────────────────║
║ Métodos: Efectivo $8,000 | Débito $4,000 | Crédito $2,000
║───────────────────────────────────────────────────────║
║ Categorías: Comida $8,000 | Bebidas $4,000 | Postres $2,000
║───────────────────────────────────────────────────────║
║ Top Productos:
║  1. Pasta Alfredo       $8,500
║  2. Agua Mineral        $3,200
║  3. Cerveza Artesanal   $2,100
║───────────────────────────────────────────────────────║
║ [Imprimir] [Descargar CSV]                            ║
╚═══════════════════════════════════════════════════════╝
```

---

## 📋 Vista: ordenes_v2.php

**Ubicación:** `views/ordenes_v2.php`

**Características:**
- ✅ Lista de órdenes filtrable por estado
- ✅ Estadísticas rápidas (total, abiertas, cerradas, pagadas, canceladas)
- ✅ Paginación (20 órdenes por página)
- ✅ Acciones: ver detalle, editar, cancelar
- ✅ Modal para crear nueva orden
- ✅ Búsqueda de mesas disponibles

**Estados disponibles:**
- `abierta` - En progreso
- `cerrada` - Lista para pagar
- `pagada` - Pagada
- `cancelada` - Cancelada

**Ejemplo de uso:**
```
?page=ordenes_v2&estado=cerrada
?page=ordenes_v2&estado=abierta&page=2
```

**Services utilizados:**
- `OrderService` - Lógica de órdenes
- `CalculationService::formatMoney()` - Formato dinero

**Pantalla:**
```
╔═══════════════════════════════════════════════════════╗
║ Órdenes                                               ║
║ Hoy: 15/01/2024 | Ventas: $5,432.10                   ║
║───────────────────────────────────────────────────────║
║ [Abiertas: 3] [Cerradas: 7] [Pagadas: 15] [Canceladas: 1]
║ [+ Nueva Orden]                                       ║
║───────────────────────────────────────────────────────║
║ Tabla de órdenes:
║ Código    | Mesa | Personas | Items | Total    | Usuario | Hora
║───────────────────────────────────────────────────────
║ ORD-00123 | A1   | 2        | 3     | $345.67  | Juan    | 12:30
║ ORD-00124 | B2   | 4        | 5     | $567.89  | Maria   | 12:45
║───────────────────────────────────────────────────────║
║ [< 1 2 3 >]                                           ║
╚═══════════════════════════════════════════════════════╝
```

---

## 🎫 Vista: orden_detalle_v2.php

**Ubicación:** `views/orden_detalle_v2.php`

**Características:**
- ✅ Detalles completos de una orden
- ✅ Tabla de productos con estado (pendiente/listo)
- ✅ Resumen de pago en sidebar (sticky)
- ✅ Desglose: Subtotal, Descuento, IVA, Total
- ✅ Acciones dinámicas según estado (Cerrar, Pagar, Reabrir)
- ✅ Modal para agregar productos
- ✅ Notas de orden
- ✅ Información de usuario atendedor

**Estados y acciones:**

| Estado    | Acciones Disponibles |
|-----------|----------------------|
| Abierta   | Agregar Producto, Cerrar, Cancelar |
| Cerrada   | Procesar Pago, Reabrir, Imprimir |
| Pagada    | Imprimir Recibo |

**Ejemplo de uso:**
```
?page=orden_detalle_v2&id=123
?page=orden_detalle_v2&id=123&edit=true
```

**Services utilizados:**
- `OrderService` - Lógica de órdenes
- `CalculationService` - Cálculos y formato
- `PrinterService` - Impresión (simulada)

**Pantalla:**
```
╔═══════════════════════════════════════════════════════╗
║ Orden #00123 [ABIERTA]                                ║
║ Mesa: A1 | Personas: 2 | Creada: 15/01/2024 12:30:00  ║
║───────────────────────────────────────────────────────║
║ Productos:                                            ║
║ Pasta Alfredo        | 2 | $150 | $300  | [Listo]    ║
║ Agua Mineral         | 1 | $50  | $50   | [Pendiente]║
║───────────────────────────────────────────────────────║
║ RESUMEN DE PAGO (lado derecho):                       ║
║ Subtotal:        $350.00                              ║
║ Descuento:       -$0.00                               ║
║ IVA (16%):       $56.00                               ║
║ ────────────────────────────                          ║
║ TOTAL:           $406.00                              ║
║───────────────────────────────────────────────────────║
║ Acciones: [+ Agregar Producto] [✓ Cerrar] [✗ Cancelar]
╚═══════════════════════════════════════════════════════╝
```

---

## 🔗 Integración

### En navbar.php o menú:
```php
<?php if (hasPermission('reportes', 'ver')): ?>
<li><a href="?page=reportes_v2" class="<?php echo $page === 'reportes_v2' ? 'active' : ''; ?>">
    <i class="fas fa-chart-bar"></i> Reportes (v2)
</a></li>
<?php endif; ?>

<?php if (hasPermission('ordenes', 'ver')): ?>
<li><a href="?page=ordenes_v2" class="<?php echo $page === 'ordenes_v2' ? 'active' : ''; ?>">
    <i class="fas fa-receipt"></i> Órdenes (v2)
</a></li>
<?php endif; ?>
```

### Rutas API esperadas (Fase 2b):
```
GET  /api/v1/orders              - Listar órdenes
POST /api/v1/orders              - Crear orden
GET  /api/v1/orders/{id}         - Obtener orden
PUT  /api/v1/orders/{id}         - Actualizar orden
DELETE /api/v1/orders/{id}       - Cancelar orden
POST /api/v1/orders/{id}/close   - Cerrar orden
POST /api/v1/orders/{id}/pay     - Procesar pago
POST /api/v1/orders/{id}/items   - Agregar producto
DELETE /api/v1/orders/{id}/items/{item_id} - Remover producto

GET  /api/v1/reports/sales       - Reporte de ventas
GET  /api/v1/reports/top-products - Top productos
GET  /api/v1/reports/payment-methods - Métodos de pago
GET  /api/v1/reports/categories  - Por categoría
GET  /api/v1/reports/tables      - Por mesa
GET  /api/v1/reports/comparison  - Comparativa
```

---

## 🎨 Estilos

Todas las vistas usan Bootstrap 5 y colores consistentes:

```css
Colores por estado:
- Abierta: Primary (Azul)
- Cerrada: Info (Cyan)
- Pagada: Success (Verde)
- Cancelada: Danger (Rojo)

Cards: Sombra suave, borde redondeado, hover effect
Tablas: Hover en filas, badges para estados
```

---

## 🧪 Testing

### Verificar que funcionan:
1. Ir a `?page=reportes_v2`
   - Debe mostrar KPIs y tablas vacías (si no hay datos)
   
2. Ir a `?page=ordenes_v2`
   - Debe mostrar lista de órdenes
   - Botón "Nueva Orden" debe abrir modal
   
3. Ir a `?page=orden_detalle_v2&id=1`
   - Debe mostrar detalle de orden 1
   - Si ID no existe, debe mostrar error

---

## 📝 Notas Importantes

1. **Las vistas requieren PDO configurado** en index.php
2. **Los Services se cargan automáticamente** con `require_once`
3. **Sin API integrada, los botones mostrarán alertas** hasta que se complete Fase 2b
4. **El DataBase debe tener estructura de ordenes y productos**
5. **Las vistas respetan permisos de usuario**

---

## 🚀 Próximos Pasos

### Fase 2b (Integración de API):
Implementar endpoints REST en Controllers:
- OrderController
- ReportController
- ProductController

### Fase 2c (Testing):
- Verificar que las vistas muestren datos correctos
- Probar acciones (crear, cerrar, pagar órdenes)
- Validar cálculos y formatos

---

**Creado:** 2024-01-15  
**Versión:** 1.0  
**Estado:** Listos para integración con API
