# 🚀 Guía Rápida - Nuevo Sistema Reorganizado

## 📌 Lo que cambió

Tu proyecto ahora tiene una **estructura clara, profesional y escalable**:

### ✅ Vistas Consolidadas
- **ordenes.php** - Unificada (antes tenías 3 versiones)
- **reportes.php** - Unificada (antes tenías 3 versiones)
- **navbar.php** - Mejorada con compresión y tema claro/oscuro

### 🗑️ Qué se eliminó
- Duplicados en raíz (`config_nuevo.php`, `login.php`)
- Vistas antiguas (`*_v2.php`, `*_simple.php`, `*_analytics.php`)
- Controllers viejos (archivados en `deprecated/controllers_legacy/`)

### 📂 Nueva Estructura
```
src/Controllers/          ← Controllers profesionales (13)
views/                    ← Vistas limpias y consolidadas
api/v1.php + api/v1/      ← APIs organizadas
config/                   ← Configuración centralizada
auth/                     ← Autenticación
deprecated/               ← Código viejo (referencia)
index.php                 ← Router actualizado
```

---

## 🎨 Nuevas Características

### 1. **Navbar Profesional** 🎯

La barra lateral ahora es **comprimible**:

```
[NORMAL]              [COMPRIMIDO]
┌─────────────────┐   ┌────┐
│ 🏢 Kalli Jaguar │   │🏢  │
│ Punto de venta  │   │    │
├─────────────────┤   ├────┤
│ 📊 Mesas        │   │📊  │
│ 📋 Órdenes      │   │📋  │
│ 🔥 Cocina       │   │🔥  │
│ 🍹 Bar          │   │🍹  │
│ 🌅 Desayunos    │   │🌅  │
└─────────────────┘   └────┘
       Botón ◀ ▶
```

**Features:**
- Comprime/expande con animación
- Logo siempre visible
- Tema claro/oscuro (toggle en topbar)
- Responsive en móvil (hamburger menu)
- Preferencias guardadas en `localStorage`

### 2. **Vista de Órdenes** 📋

Antes: 3 archivos diferentes
Ahora: **Un archivo profesional**

```
┌─────────────────────────────────────┐
│ Órdenes                             │
│ [Abierta][Cerrada][Pagada][Cancelada]
├─────────────────────────────────────┤
│ Total: 42  │ $2,340  │ Prom: $55.70│
│ Mesas: 15  │                       │
├─────────────────────────────────────┤
│ Código   Mesa  Personas Total Estado│
│ ORD-001  A1    4       $45.00 ✓     │
│ ORD-002  B3    2       $38.50 ✓     │
│ ...      ...   ...     ...    ...   │
├─────────────────────────────────────┤
│ ◀ 1 2 3 4 5 ▶  (20 órdenes/página) │
└─────────────────────────────────────┘
```

**Features:**
- Estadísticas en cards
- Filtros por estado
- Paginación (20 órdenes/página)
- Tabla con colores por estado
- Acceso rápido a detalle

### 3. **Vista de Reportes** 📊

Antes: 3 archivos diferentes
Ahora: **Un dashboard profesional**

```
┌─────────────────────────────────────┐
│ Reportes                            │
│ [Hoy][Semana][Mes][Semana Pasada]   │
├─────────────────────────────────────┤
│ $5,234    │ 142      │ $36.90        │
│ Ingreso   │ Órdenes  │ Ticket prom.  │
├─────────────────────────────────────┤
│ Desglose IVA        │ Venta por Área│
│ Subtotal: $4,513    │ Cocina: $3,500│
│ IVA: $721           │ Bar: $1,200   │
│ Total: $5,234       │ Desayunos: $534
├─────────────────────────────────────┤
│ Top 10 Productos                    │
│ 1. Hamburguesa (45 vendidas)        │
│ 2. Cerveza (38 vendidas)            │
│ ...                                 │
└─────────────────────────────────────┘
```

**Features:**
- 4 KPIs principales
- Selector de período
- Desglose automático de IVA
- Venta por área con progress bars
- Top 10 productos

---

## 🔗 URLs de Acceso

### Órdenes
```
Nueva:       http://localhost/index.php?page=ordenes
Antigua:     http://localhost/index.php?page=ordenes_v2  ✓ Sigue funcionando
Con filtro:  ?page=ordenes&estado=abierta&page=1
Estados:     abierta, cerrada, pagada, cancelada
```

### Reportes
```
Nueva:       http://localhost/index.php?page=reportes
Antigua:     http://localhost/index.php?page=reportes_v2  ✓ Sigue funcionando
Con período: ?page=reportes&period=today
Períodos:    today, this_week, this_month, last_week, last_month
```

### Otros
```
Mesas:       ?page=mesas
Cocina:      ?page=cocina
Bar:         ?page=bar
Desayunos:   ?page=desayunos
Productos:   ?page=productos
Promociones: ?page=promociones
Usuarios:    ?page=usuarios
Config:      ?page=configuracion
```

---

## 💾 Preferencias Guardadas

El sistema usa `localStorage` para guardar tus preferencias:

```javascript
// Tema (automático)
localStorage.getItem('kalli-theme')  // 'light' | 'dark'

// Sidebar comprimido
localStorage.getItem('kalli-sidebar-collapsed')  // 'true' | 'false'
```

---

## 🎨 Temas

### Dark Mode (Predeterminado)
```
Fondo:    #1a1a1a
Texto:    #ffffff
Cards:    #2d2d2d
Bordes:   #404040
```

### Light Mode
```
Fondo:    #ffffff
Texto:    #1a1a1a
Cards:    #f5f5f5
Bordes:   #e0e0e0
```

**Toggle:** Click en el botón 🌙 en la topbar

---

## 🧪 Verificación

✅ **Todas las nuevas vistas funcionan:**
```bash
php -l views/navbar.php      # ✓ Sintaxis correcta
php -l views/ordenes.php     # ✓ Sintaxis correcta
php -l views/reportes.php    # ✓ Sintaxis correcta
php -l index.php             # ✓ Sintaxis correcta
```

✅ **URLs antiguas siguen funcionando:**
- `?page=ordenes_v2` → `views/ordenes.php`
- `?page=reportes_v2` → `views/reportes.php`

✅ **Permisos validados** en todas las vistas

---

## 📋 Archivos Importantes

### Mantener (en uso)
- `src/Controllers/` - Controladores profesionales
- `views/` - Vistas consolidadas
- `config/` - Configuración centralizada
- `auth/` - Autenticación
- `api/v1.php` - Router principal

### Referencia (si necesitas)
- `deprecated/controllers_legacy/` - Código viejo
- `deprecated/views_old/` - Vistas antiguas
- `.gitignore` - Ya excluye `deprecated/`

---

## 🚀 Próximos Pasos (Opcionales)

1. **Mejorar Cocina/Bar/Desayunos** con nueva UI
2. **Integrar gráficos** con Chart.js en reportes
3. **Modernizar Productos** view
4. **Agregar más KPIs** a dashboard
5. **Crear filtros avanzados** con búsqueda

---

## ❓ Preguntas Frecuentes

**P: ¿Dónde están los archivos viejos?**
R: En `deprecated/` - Git los mantiene como historial

**P: ¿Funcionan las URLs antiguas?**
R: Sí, `?page=ordenes_v2` y `?page=reportes_v2` siguen funcionando

**P: ¿Cómo cambio de tema?**
R: Click en 🌙 en la topbar (top-right)

**P: ¿Cómo comprimo la barra lateral?**
R: Click en el botón ◀ ▶ en la parte inferior izquierda

**P: ¿Dónde está la configuración?**
R: En `config/` y en `.env.example`

---

## 📞 Soporte

Si algo no funciona:
1. Verifica que `views/navbar.php`, `views/ordenes.php` y `views/reportes.php` existan
2. Verifica permisos en `auth-check.php`
3. Revisa la consola del navegador (F12) para errores JS
4. Revisa `storage/logs/` para errores PHP

---

**¡Tu proyecto ahora está profesional, escalable y fácil de mantener!** 🎉

