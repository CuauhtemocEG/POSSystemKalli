# Documentación de Controllers

Este documento cataloga todos los controllers del sistema POS Kalli.

## Controllers Principales

### Gestión de Mesas

| Controller | Función | Estado | Notas |
|-----------|---------|--------|-------|
| `crear_mesa.php` | Crear nueva mesa | Activo | Usado en gestión de mesas |
| `verificar_mesa_simple.php` | Verificar estado simple | ⚠️ Deprecado | Buscar referencias |
| `verificar_mesa_estado.php` | Verificar estado detallado | ⚠️ Deprecado | Buscar referencias |

### Gestión de Órdenes

| Controller | Función | Estado | Notas |
|-----------|---------|--------|-------|
| `nueva_orden.php` | Crear nueva orden | Activo | Creada orden vacía |
| `cerrar_orden.php` | Cierre y cobro de orden | Activo | Genera salida de caja |
| `cancelar_orden.php` | Cancelar orden completa | Activo | Requiere autorización |
| `cancelar_producto.php` | Cancelar producto de orden | ⚠️ Deprecado | Buscar referencias |
| `agregar_producto.php` | Agregar producto a orden | ⚠️ Deprecado | Buscar referencias |
| `tabla_orden_ajax.php` | AJAX para tabla de orden | ⚠️ Deprecado | Reemplazado por newPos |

### Pantallas de Cocina/Bar/Desayunos

| Controller | Función | Estado | Notas |
|-----------|---------|--------|-------|
| `cocina_ajax.php` | AJAX para cocina | Activo | Marcar preparado, etc. |
| `bar_ajax.php` | AJAX para bar | Activo | Marcar preparado, etc. |
| `desayunos_ajax.php` | AJAX para desayunos | Activo | Marcar preparado, etc. |
| `marcar_preparado.php` | Marcar artículo preparado | Activo | Usado en cocina |
| `marcar_todo_listo.php` | Marcar orden lista | Activo | Cocina |

### Impresión

| Controller | Función | Estado | Notas |
|-----------|---------|--------|-------|
| `imprimir_termica.php` | Imprimir en térmica | Activo | Sistema principal de impresión |
| `impresion_automatica_termica.php` | Impresión automática | ⚠️ Deprecado | Reemplazado por imprimir_termica |
| `impresion_ticket.php` | Generar ticket | ⚠️ Deprecado | Buscar referencias |
| `imprimir_ticket_orden.php` | Imprimir ticket de orden | ⚠️ Deprecado | Buscar referencias |
| `detectar_impresoras.php` | Detectar impresoras disponibles | Activo | Mantenimiento |
| `exportar_order_pdf.php` | Exportar orden a PDF | Activo | Recibo |

### Descuentos y Promociones

| Controller | Función | Estado | Notas |
|-----------|---------|--------|-------|
| `actualizar_descuento_porcentaje.php` | Aplicar descuento % | Activo | Orden |
| `actualizar_mesa_promociones.php` | Aplicar promociones | Activo | Orden |
| `actualizar_es_personal.php` | Marcar orden como personal | Activo | Orden |

### División de Cuentas

| Controller | Función | Estado | Notas |
|-----------|---------|--------|-------|
| `division_cuentas.php` | División de cuentas | Activo | División por persona |

### Configuración del Sistema

| Controller | Función | Estado | Notas |
|-----------|---------|--------|-------|
| `actualizar_configuracion.php` | Actualizar config | Activo | Ajustes del sistema |
| `mantenimiento_sistema.php` | Mantenimiento | ⚠️ Deprecado | Revisar |
| `ajax_ordenes_cerradas.php` | Órdenes cerradas AJAX | Activo | Dashboard |

### Productos

| Controller | Función | Estado | Notas |
|-----------|---------|--------|-------|
| `categorias.php` | Listar categorías | Activo | Usado en mesa.php |
| `buscar_productos.php` | Buscar productos | Activo | AJAX |
| `productos_crud.php` | CRUD productos | ⚠️ Deprecado | Reemplazado por newPos |
| `agregar_producto.php` | Agregar producto | ⚠️ Deprecado | Reemplazado por newPos |
| `cancelar_producto.php` | Cancelar producto | ⚠️ Deprecado | Reemplazado por newPos |

### Importación/Exportación

| Controller | Función | Estado | Notas |
|-----------|---------|--------|-------|
| `importar_productos_excel.php` | Importar desde Excel | ⚠️ Deprecado | Buscar referencias |
| `exportar_plantilla_productos.php` | Exportar plantilla | ⚠️ Deprecado | Buscar referencias |
| `exportar_plantilla_productos_csv.php` | Exportar CSV | ⚠️ Deprecado | Buscar referencias |
| `exportar_plantilla_productos_xls.php` | Exportar XLS | ⚠️ Deprecado | Buscar referencias |

### Sesiones y Autenticación

| Controller | Función | Estado | Notas |
|-----------|---------|--------|-------|
| `revocar_sesion.php` | Revocar sesión de usuario | ⚠️ Deprecado | Buscar referencias |

### Reportes

| Controller | Función | Estado | Notas |
|-----------|---------|--------|-------|
| `reportes/reporte_ordenes_del_dia.php` | Órdenes del día | Activo | Reporte principal |
| `reportes/reporte_analisis_ventas.php` | Análisis de ventas | Activo | Análisis |
| `reportes/reporte_analisis_promociones.php` | Análisis de promociones | Activo | Análisis |
| `reportes/reporte_productos_vendidos.php` | Productos vendidos | Activo | Reporte |
| `reportes/utf8_fpdf.php` | Utilidad FPDF UTF-8 | Activo | Reporte |

## Controllers NewPos

Nuevos controllers para POS mejorado en `controllers/newPos/`:

| Controller | Función |
|-----------|---------|
| `actualizar_autorizaciones.php` | Actualizar estado de autorizaciones |
| `actualizar_producto_orden.php` | Actualizar producto en orden |
| `agregar_producto_orden.php` | Agregar producto a orden |
| `autorizar_cancelacion.php` | Autorizar cancelación de producto |
| `cancelar_orden.php` | Cancelar orden completa |
| `confirmar_productos.php` | Confirmar productos de orden |
| `expirar_codigos.php` | Expirar códigos de autorización |
| `limpiar_pendientes_cancelacion.php` | Limpiar solicitudes pendientes |
| `listar_solicitudes.php` | Listar solicitudes de cancelación |
| `obtener_solicitudes.php` | Obtener solicitudes AJAX |
| `orden_actual.php` | Obtener orden actual |
| `solicitar_cancelacion.php` | Solicitar cancelación de producto |

## Controllers de API

En `controllers/api/` y `api/`:

| Controller | Función |
|-----------|---------|
| `orders/ordenes_list.php` | Listar órdenes |
| `orders/imprimir_ticket.php` | Imprimir ticket |

## Estado de Deprecación

- **Activo**: En uso, mantener y mejorar
- **⚠️ Deprecado**: Potencialmente en desuso, revisar antes de eliminar
- **❌ Deprecado**: No usar, eliminar en próxima versión

## Próximos Pasos

1. **Verificar referencias AJAX**
   - Revisar archivos JS en `/js/` para encontrar llamadas a controllers deprecados
   - Buscar en HTML por `fetch()`, `$.ajax()`, etc.

2. **Consolidar funcionalidad**
   - Algunos controllers parecen duplicados (antiguo vs newPos)
   - Fusionar en próximas versiones

3. **Renombrar y reorganizar**
   - Usar nomenclatura consistente
   - Considerar mover a carpeta `src/Controllers/` con namespaces

## Referencias Rápidas

### Órdenes
- Crear: `nueva_orden.php`
- Agregar producto: `controllers/newPos/agregar_producto_orden.php` (nuevo) o `agregar_producto.php` (antiguo)
- Cierre/Cobro: `cerrar_orden.php`
- Cancelar: `cancelar_orden.php` (order) o `newPos/cancelar_orden.php` (nuevas versiones)

### Impresión
- Térmica: `imprimir_termica.php` (principal)
- PDF: `exportar_order_pdf.php`

### Cocina/Bar
- Marcar listo: `marcar_preparado.php`, `cocina_ajax.php`, `bar_ajax.php`
- Marcar todo listo: `marcar_todo_listo.php`

### División Cuentas
- Dividir cuenta: `division_cuentas.php`

---

**Última actualización:** 28 de Noviembre, 2025
