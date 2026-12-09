# POSSystemKalli - Restructured & Modernized POS System

**Estado:** 🟢 Fase 2 Completada - 11/11 Controllers Implementados

## 📋 Descripción General

POSSystemKalli es un **Sistema de Punto de Venta (POS) profesional** diseñado para restaurantes, bares y cafeterías. Ha sido completamente reorganizado y modernizado con una arquitectura **domain-driven**, escalable y mantenible.

### Características Principales
- ✅ **Gestión de Órdenes** - Crear, modificar, cerrar órdenes con estados
- ✅ **Control de Mesas** - Seguimiento en tiempo real de mesas disponibles/ocupadas
- ✅ **Gestión de Productos** - Catálogo con categorías, búsqueda, importación/exportación
- ✅ **Comanderas Especializadas** - Cocina, Bar, Desayunos con prioridades
- ✅ **Sistema de Reportes** - Ventas por día, producto, mesero
- ✅ **Gestión de Usuarios** - Control de roles y permisos
- ✅ **Configuración Centralizada** - Variables desde .env
- ✅ **API RESTful Versionada** - /api/v1 con routing automático

## 🏗️ Arquitectura

### Estructura de Carpetas
```
POSSystemKalli/
├── api/                          # Entrada de API
│   ├── index.php                # Versioning dispatcher
│   └── v1.php                   # Router v1 RESTful
├── src/
│   ├── Controllers/              # 11 Controllers domain-driven
│   │   ├── BaseController.php   # Clase base
│   │   ├── OrderController.php
│   │   ├── TableController.php
│   │   ├── ProductController.php
│   │   ├── KitchenController.php
│   │   ├── BarController.php
│   │   ├── BreakfastController.php
│   │   ├── PrinterController.php
│   │   ├── PromotionController.php
│   │   ├── ReportController.php
│   │   ├── UserController.php
│   │   ├── SettingsController.php
│   │   └── AuthController.php
│   ├── Models/                   # Data models
│   │   ├── Order.php
│   │   ├── Table.php
│   │   ├── Product.php
│   │   └── User.php
│   └── Services/                 # Business logic
│       ├── OrderService.php
│       ├── TableService.php
│       └── ProductService.php
├── views/                        # Frontend views
├── public/                       # Statics (CSS, JS, images)
├── deprecated/                   # Legacy files (after migration)
├── docs/                         # Documentación completa
├── tests/                        # PHPUnit test suite
├── scripts/                      # Utility scripts
├── .env.example                  # Configuration template
├── composer.json                 # PHP dependencies
└── README.md                     # Este archivo
```

## 🚀 Quick Start

### 1. Configuración Local

```bash
# Clonar repositorio
git clone https://github.com/CuauhtemocEG/POSSystemKalli.git
cd POSSystemKalli

# Copiar archivo de configuración
cp .env.example .env

# Editar .env con valores locales
nano .env
```

### 2. Instalar Dependencias

```bash
# Instalar composer packages (PHPUnit, Mockery, etc.)
composer install

# Verificar que las carpetas tienen permisos correctos
chmod 755 storage/logs database/backups public/uploads
```

### 3. Base de Datos

```bash
# Restaurar DB desde backup
mysql -u root -p kallijaguarpos < database/backups/latest.sql

# O crear desde cero con migrations (TODO)
php scripts/setup_database.php
```

### 4. Acceso a la Aplicación

```
Local:  http://localhost:8888
API v1: http://localhost:8888/api/v1
```

## 📡 API Endpoints

### Autenticación
```
POST   /api/v1/auth/login          # Iniciar sesión
POST   /api/v1/auth/logout         # Cerrar sesión
GET    /api/v1/auth/validate       # Validar token
POST   /api/v1/auth/change-password # Cambiar contraseña
GET    /api/v1/auth/permissions    # Obtener permisos
```

### Órdenes
```
GET    /api/v1/orders              # Listar órdenes
GET    /api/v1/orders/:id          # Obtener orden
POST   /api/v1/orders              # Crear orden
PUT    /api/v1/orders/:id          # Actualizar orden
DELETE /api/v1/orders/:id          # Cancelar orden
POST   /api/v1/orders/:id/close    # Cerrar orden
POST   /api/v1/orders/:id/add-product      # Agregar producto
POST   /api/v1/orders/:id/remove-product   # Remover producto
POST   /api/v1/orders/:id/switch-table    # Cambiar mesa
```

### Mesas
```
GET    /api/v1/tables              # Listar mesas
GET    /api/v1/tables/:id          # Obtener mesa
POST   /api/v1/tables              # Crear mesa
PUT    /api/v1/tables/:id          # Actualizar mesa
DELETE /api/v1/tables/:id          # Eliminar mesa
```

### Productos
```
GET    /api/v1/products            # Listar productos
GET    /api/v1/products/:id        # Obtener producto
POST   /api/v1/products            # Crear producto
PUT    /api/v1/products/:id        # Actualizar producto
DELETE /api/v1/products/:id        # Eliminar producto
GET    /api/v1/products/search     # Buscar productos
GET    /api/v1/products/categories # Listar categorías
```

### Comanderas Especializadas
```
GET    /api/v1/kitchen             # Órdenes de cocina
POST   /api/v1/kitchen/:id/mark-prepared  # Marcar preparado
POST   /api/v1/kitchen/:id/mark-ready     # Marcar listo

GET    /api/v1/bar                 # Órdenes de bar
POST   /api/v1/bar/:id/mark-prepared
POST   /api/v1/bar/:id/mark-ready

GET    /api/v1/breakfast           # Órdenes de desayuno
POST   /api/v1/breakfast/:id/mark-prepared
POST   /api/v1/breakfast/:id/mark-ready
```

### Reportes
```
GET    /api/v1/reports/sales-by-date    # Ventas por fecha
GET    /api/v1/reports/sales-by-product # Ventas por producto
GET    /api/v1/reports/sales-by-waiter  # Ventas por mesero
GET    /api/v1/reports/daily-stats      # Estadísticas del día
```

### Configuración
```
GET    /api/v1/settings            # Obtener todas las configuraciones
GET    /api/v1/settings/:key       # Obtener una configuración
PUT    /api/v1/settings            # Actualizar configuración
```

Documentación completa: [docs/API_ENDPOINTS.md](docs/API_ENDPOINTS.md)

## 🔐 Autenticación & Permisos

### Sistema de Tokens
```php
// Token se obtiene en login
POST /api/v1/auth/login
{
  "email": "mesero@example.com",
  "password": "password123"
}

// Response incluye token
{
  "success": true,
  "data": {
    "token": "abc123...",
    "user": { "id": 1, "nombre": "Juan", "rol": "mesero" }
  }
}

// Usar token en headers
Authorization: Bearer abc123...
```

### Roles y Permisos
```
admin          - Acceso total a todas las áreas
gerente        - Gestión de órdenes, usuarios, reportes
mesero         - Ver mesas, crear órdenes, procesar pagos
cocinero       - Ver comandas de cocina
bartender      - Ver comandas de bar
```

Cada usuario tiene permisos granulares por módulo (ver, crear, editar, eliminar).

## 📊 Modelos de Datos

### Order
```php
{
  id,                 // INT PK
  numero_orden,       // VARCHAR - ORD-YYYYMMDD-KALL###
  mesa_id,            // INT FK → mesas
  mesero_id,          // INT FK → usuarios
  total,              // DECIMAL
  subtotal,           // DECIMAL
  impuesto,           // DECIMAL
  descuento,          // DECIMAL
  estado,             // abierta, cerrada, cancelada
  prioridad,          // normal, alta, urgente
  created_at,
  updated_at,
  closed_at
}
```

### Table
```php
{
  id,                 // INT PK
  nombre,             // VARCHAR - A1, A2, etc.
  numero,             // INT
  capacidad,          // INT
  estado,             // disponible, cerrada
  ubicacion,          // VARCHAR
  created_at,
  updated_at
}
```

### Product
```php
{
  id,                 // INT PK
  nombre,             // VARCHAR
  descripcion,        // TEXT
  precio,             // DECIMAL
  categoria_id,       // INT FK → categorias
  activo,             // TINYINT
  created_at,
  updated_at
}
```

## 🧪 Testing

```bash
# Instalar PHPUnit
composer install

# Ejecutar todos los tests
composer test

# Ejecutar tests de un grupo
vendor/bin/phpunit tests/Unit/Controllers/

# Con cobertura
vendor/bin/phpunit --coverage-html coverage/

# Tests específicos
vendor/bin/phpunit tests/Unit/Controllers/OrderControllerTest.php
```

## 📚 Documentación

- [docs/ARQUITECTURA.md](docs/ARQUITECTURA.md) - Descripción de arquitectura
- [docs/API_ENDPOINTS.md](docs/API_ENDPOINTS.md) - Especificación de endpoints
- [docs/TESTING.md](docs/TESTING.md) - Guía de testing con PHPUnit
- [docs/CONSOLIDACION_ARCHIVOS.md](docs/CONSOLIDACION_ARCHIVOS.md) - Mapeo de archivos legacy
- [docs/REORGANIZACION_ESCALABLE.md](docs/REORGANIZACION_ESCALABLE.md) - Plan de reorganización
- [docs/STATUS.md](docs/STATUS.md) - Estado del proyecto

## 🛠️ Desarrollo

### Crear Nuevo Controller

```php
<?php
namespace Kalli\POS\Controllers;

class MyController extends BaseController {
    
    public function list() {
        $this->checkAuth(['modulo' => 'ver']);
        try {
            // Lógica
            return $this->respond(['data' => $data]);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
    
    public function create() {
        $this->checkAuth(['modulo' => 'crear']);
        try {
            $data = $this->getJsonInput();
            $this->validate($data, ['field1', 'field2']);
            
            // Guardar a BD
            $this->log("crear", "modulo", $id, "Creado");
            
            return $this->respond(['data' => ['id' => $id]], 201);
        } catch (\Exception $e) {
            return $this->respondError("Error", 500, $e->getMessage());
        }
    }
}
```

### Registrar en Router
```php
// En api/v1.php
$resource_controller_map = [
    'my-resource' => 'MyController',
    // ... otros
];
```

### Escribir Tests
```php
<?php
namespace Tests\Unit\Controllers;

use Tests\TestCase;

class MyControllerTest extends TestCase {
    
    public function test_list_returns_data() {
        // Arrange
        $this->createTestOrderData();
        
        // Act
        $response = $this->controller->list();
        
        // Assert
        $this->assertValidJsonResponse($response);
    }
}
```

## 🔄 Migration desde Sistema Legacy

Después de validar completamente la nueva arquitectura:

```bash
# 1. Crear backup
bash scripts/migrate_legacy_files.sh

# 2. Verificar que todo funciona
# - Probar todas las vistas
# - Verificar endpoints API
# - Revisar logs

# 3. Después de 30 días de observación
rm -rf deprecated/
```

## 📋 Checklist de Implementación

- [x] 11 Controllers domain-driven creados
- [x] 4 Models base implementados
- [x] 3 Services con lógica de negocio
- [x] API v1 Router completamente funcional
- [x] Autenticación y autorización
- [x] Logging y auditoría
- [x] .env configuración centralizada
- [x] PHPUnit framework setup
- [x] Documentación completa
- [ ] Migration de archivos legacy
- [ ] Tests exhaustivos (30+ casos)
- [ ] Validación en producción

## 🤝 Contribuir

1. Crear rama: `git checkout -b feature/my-feature`
2. Hacer cambios siguiendo los patrones del proyecto
3. Escribir tests: `composer test`
4. Commit: `git commit -am 'Add feature'`
5. Push: `git push origin feature/my-feature`
6. Crear Pull Request

## 📝 Licencia

Privada - POSSystemKalli © 2024

## 🆘 Soporte

Para problemas, revisar:
1. [docs/STATUS.md](docs/STATUS.md) - Estado actual
2. [docs/TESTING.md](docs/TESTING.md) - Guía de testing
3. Logs: `storage/logs/`

---

**Última actualización:** Diciembre 2024
**Versión:** 2.0 (Restructured)
**Fase:** 2/5 Completada
