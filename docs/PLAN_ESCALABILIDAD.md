# Plan de Reorganización Escalable - POSSystemKalli

**Fecha:** 28 de Noviembre, 2025  
**Versión:** 2.0 - Reorganización Avanzada

## 🎯 Objetivo

Transformar la estructura actual de 54 controllers desorganizados y 10 archivos API fragmentados en una arquitectura moderna, escalable y fácil de entender.

---

## 📋 Problemas Actuales

### 1. Controllers Desorganizados (54 archivos)
- **Problema**: Archivos sueltos sin estructura clara
- **Impacto**: Difícil encontrar funcionalidad, duplicación de código
- **Solución**: Agrupar por dominio (Orders, Kitchen, Tables, etc.)

### 2. API Fragmentada (10 archivos en 3 carpetas)
- **Problema**: Rutas inconsistentes, archivos "api.php" duplicados
- **Impacto**: Confusión sobre qué endpoint hace qué
- **Solución**: Crear router centralizado con endpoints RESTful estándar

### 3. Config.php con Constantes
- **Problema**: Valores hardcodeados, JWT_SECRET_KEY visible
- **Impacto**: Inseguro, inflexible, difícil de cambiar
- **Solución**: Mover TODO a .env, usar env() en lugar de define()

### 4. Falta de Documentación de Endpoints
- **Problema**: No está claro qué endpoints existen
- **Impacto**: Developers repiten código, integración difícil
- **Solución**: Documentar todos los endpoints en OpenAPI/Swagger

---

## ✅ Nueva Estructura Propuesta

### Fase 1: Reorganización de Controllers (Corto Plazo)

```
controllers/
├── OrderController.php          # Crear, listar, actualizar órdenes
├── KitchenController.php        # Cocina, bar, desayunos
├── TableController.php          # Mesas, estado
├── ProductController.php        # Productos, categorías
├── PromotionController.php      # Descuentos, promociones
├── PrinterController.php        # Impresión térmica, tickets, PDF
├── ReportController.php         # Reportes
├── SettingsController.php       # Configuración del sistema
├── UserController.php           # Usuarios, sesiones
└── BaseController.php           # Clase base (métodos comunes)
```

**Beneficios:**
- ✓ 10 archivos en lugar de 54
- ✓ Lógica agrupada por dominio
- ✓ Fácil de encontrar funcionalidad
- ✓ Reutilización de código (BaseController)

### Fase 2: API Centralizada con Router (Mediano Plazo)

```
api/
├── index.php                    # Router centralizado
├── v1/
│   ├── OrdersApi.php           # GET /api/v1/orders
│   ├── TablesApi.php           # GET /api/v1/tables
│   ├── ProductsApi.php         # GET /api/v1/products
│   ├── PromotionsApi.php       # GET /api/v1/promotions
│   ├── KitchenApi.php          # GET /api/v1/kitchen
│   └── ReportsApi.php          # GET /api/v1/reports
└── docs/
    └── endpoints.md            # Documentación de endpoints
```

**Endpoints Estándar (REST):**
```
GET    /api/v1/orders              # Listar órdenes
GET    /api/v1/orders/{id}         # Detalle de orden
POST   /api/v1/orders              # Crear orden
PUT    /api/v1/orders/{id}         # Actualizar orden
DELETE /api/v1/orders/{id}         # Cancelar orden

GET    /api/v1/tables              # Estado de mesas
GET    /api/v1/tables/{id}         # Estado de mesa específica
PUT    /api/v1/tables/{id}/status  # Cambiar estado de mesa

GET    /api/v1/products            # Listar productos
GET    /api/v1/categories          # Listar categorías

GET    /api/v1/kitchen/pending     # Órdenes pendientes en cocina
PUT    /api/v1/kitchen/{id}/ready  # Marcar artículo listo

etc.
```

### Fase 3: Config.php → .env (Inmediato)

**Eliminar de config.php:**
```php
// ❌ ANTES - config.php
define('JWT_SECRET_KEY', env('JWT_SECRET_KEY', 'kalli_jaguar_pos_2025_secret_key_super_secure'));
define('APP_NAME', 'Kalli Jaguar POS');
define('DB_HOST', env('DB_HOST', $dbHostDefault));
```

**Usar en .env:**
```env
# ✅ DESPUÉS - .env.example
JWT_SECRET_KEY=cambiar_en_produccion_valor_seguro_aqui
APP_NAME=Kalli Jaguar POS
APP_SHORT_NAME=Kalli POS
APP_DEBUG=false
APP_ENV=production
APP_TIMEZONE=America/Mexico_City
APP_URL=http://localhost:8888

# Base de datos
DB_HOST=localhost
DB_PORT=3306
DB_NAME=kallijag_pos
DB_USER=root
DB_PASS=

# Sesiones
SESSION_TIMEOUT=28800
MAX_LOGIN_ATTEMPTS=5
LOGIN_LOCKOUT_TIME=900

# JWT
JWT_SECRET_KEY=your_secure_secret_key_here_min_32_chars
JWT_ALGORITHM=HS256
JWT_EXPIRATION_TIME=28800

# Logs
LOG_AUTH_ATTEMPTS=true
LOG_USER_ACTIONS=true

# CORS
CORS_ALLOWED_ORIGINS=http://localhost:8888,http://localhost,http://192.168.100.191:8888

# Otros
TIMEZONE=America/Mexico_City
```

**Uso en código:**
```php
// ✅ NUEVO - En cualquier archivo
$appName = env('APP_NAME');
$jwtSecret = env('JWT_SECRET_KEY');
$sessionTimeout = (int) env('SESSION_TIMEOUT', 28800);
```

---

## 🏗️ Estructura Escalonada

### AHORA (Semana 1)
```
1. Mover variables de config.php a .env.example
2. Actualizar config.php para usar env() en lugar de define()
3. Crear BaseController.php con métodos comunes
4. Crear documento de endpoints
```

### PRÓXIMA SEMANA (Semana 2)
```
5. Crear OrderController.php consolidando lógica de órdenes
6. Crear TableController.php consolidando lógica de mesas
7. Crear ProductController.php consolidando productos
8. Crear KitchenController.php consolidando cocina/bar
```

### PRÓXIMAS 2 SEMANAS (Semana 3-4)
```
9. Crear PrinterController.php consolidando impresión
10. Crear PromotionController.php consolidando promociones
11. Crear ReportController.php consolidando reportes
12. Crear SettingsController.php consolidando configuración
```

### PRÓXIMO MES (Semana 5+)
```
13. Crear API centralizada con router
14. Implementar versionado de API (/v1/, /v2/)
15. Crear documentación OpenAPI/Swagger
16. Testing e integración
```

---

## 🔄 Migración Sin Romper Código

### Estrategia: Compatibilidad hacia Atrás

```php
// PASO 1: Crear nuevo archivo de lógica
// controllers/OrderController.php
class OrderController {
    public static function create() { ... }
    public static function list() { ... }
}

// PASO 2: Que archivos antiguos usen el nuevo
// controllers/nueva_orden.php (antiguo)
<?php
require_once 'OrderController.php';
OrderController::create();
?>

// PASO 3: Cuando esté listo, remover archivos antiguos
```

**Ventajas:**
- ✓ Código nuevo funciona inmediatamente
- ✓ Código antiguo sigue funcionando
- ✓ Migración gradual sin presión
- ✓ Testing es fácil (solo probar método, no archivo)

---

## 📚 BaseController.php

Clase base que consolidará métodos comunes:

```php
<?php
namespace Kalli\POS\Controllers;

class BaseController {
    protected $pdo;
    protected $user;
    protected $response = ['success' => false];
    
    public function __construct() {
        require_once __DIR__ . '/../conexion.php';
        $this->pdo = conexion();
        $this->user = $this->getCurrentUser();
    }
    
    protected function getCurrentUser() {
        // Obtener usuario de sesión/JWT
    }
    
    protected function json($data, $statusCode = 200) {
        header('Content-Type: application/json');
        http_response_code($statusCode);
        echo json_encode($data);
        exit;
    }
    
    protected function success($data, $message = null) {
        $this->json([
            'success' => true,
            'message' => $message,
            'data' => $data
        ]);
    }
    
    protected function error($message, $statusCode = 400) {
        $this->json([
            'success' => false,
            'error' => $message
        ], $statusCode);
    }
    
    protected function checkAuth() {
        if (!$this->user) {
            $this->error('Not authenticated', 401);
        }
    }
    
    protected function checkPermission($resource, $action) {
        if (!hasPermission($resource, $action)) {
            $this->error('Permission denied', 403);
        }
    }
}
?>
```

**Uso:**
```php
class OrderController extends BaseController {
    public function create() {
        $this->checkAuth();
        $this->checkPermission('ordenes', 'crear');
        
        // Lógica de creación
        $this->success(['id' => 123], 'Orden creada');
    }
}
```

---

## 🌳 Árbol de Decisión para Developers

Cuando un developer necesita:

```
"Crear nueva funcionalidad de órdenes"
  ├─ Si es AJAX en views/ → Usar OrderController::method()
  ├─ Si es API REST → Usar /api/v1/orders endpoint
  ├─ Si es CRUD completo → Crear OrderController si no existe
  └─ Si es auxiliar → Agregar método a clase Service


"Encontrar funcionalidad existente"
  ├─ Si es de órdenes → Ver OrderController.php
  ├─ Si es de cocina → Ver KitchenController.php
  ├─ Si es de impresión → Ver PrinterController.php
  └─ Si es de API → Ver /api/v1/ y docs/endpoints.md


"Agregar nuevo endpoint API"
  ├─ Si sigue patrón → Agregar a clase Api correspondiente
  ├─ Si es nuevo dominio → Crear nueva clase Api
  └─ Registrar en docs/endpoints.md
```

---

## 📊 Comparación: Antes vs Después

### ANTES
```
Encontrar funcionalidad:        30 minutos (54 archivos)
Crear nueva feature:            2-3 horas
Duplicación de código:          ALTA
Documentar endpoints:           No existe
Testing:                        Difícil (archivos individuales)
Onboarding developer:           1-2 semanas
Escalabilidad:                  BAJA
```

### DESPUÉS
```
Encontrar funcionalidad:        5 minutos (10 archivos)
Crear nueva feature:            30-60 minutos
Duplicación de código:          BAJA (BaseController)
Documentar endpoints:           Automático
Testing:                        Fácil (métodos)
Onboarding developer:           2-3 días
Escalabilidad:                  ALTA
```

---

## 🔐 Mejoras de Seguridad

### Variables Sensibles en .env

```env
# ❌ NUNCA EN CÓDIGO
JWT_SECRET_KEY=default_value

# ✅ EN .env local (NO en git)
JWT_SECRET_KEY=sk_prod_8d9f2a1c3b5e7g9h2j4k6m8n0p2q4r6s
DATABASE_PASSWORD=P@ssw0rd!2025
API_KEY=ak_prod_xyz123abc456
```

### .gitignore Actualizado

```
.env              # ❌ Local (nunca en git)
.env.local        # ❌ Local
.env.*.local      # ❌ Local
!.env.example     # ✅ Siempre en git (plantilla)
```

---

## 📖 Documentación Requerida

### 1. docs/ARQUITECTURA.md
- Explicar estructura de controllers
- Explicar patrón BaseController
- Ejemplos de uso

### 2. docs/API_ENDPOINTS.md
- Lista de todos los endpoints
- Parámetros
- Respuestas
- Autenticación requerida

### 3. docs/NUEVA_FEATURE.md
- Paso a paso para crear nueva funcionalidad
- Dónde poner código
- Dónde poner tests

### 4. docs/CONFIGURACION.md
- Todas las variables de .env
- Qué hace cada una
- Valores recomendados

---

## 🚀 Implementación

### Paso 1: Preparar .env.example

```bash
# Copiar config.php a .env.example
cp .env.example .env.example.bak

# Editar .env.example con TODAS las variables
nano .env.example

# Verificar que tiene TODO
grep "^[A-Z]" .env.example | wc -l
```

### Paso 2: Actualizar config.php

```php
<?php
// NUEVO config.php - Solo usar env(), NO define()

// Función env() (ya existe)
function env($key, $default = null) {
    $value = getenv($key);
    return $value === false ? $default : $value;
}

// NO USAR define() - usar env() directamente en código
// Si necesitas variable global, pusar arrays o sesión
?>
```

### Paso 3: Crear BaseController.php

```bash
# Crear archivo
touch src/Controllers/BaseController.php

# Crear clase
# Ver código anterior
```

### Paso 4: Crear OrderController.php

```bash
# Crear archivo
touch src/Controllers/OrderController.php

# Mover lógica de:
# - controllers/nueva_orden.php
# - controllers/cerrar_orden.php
# - controllers/cancelar_producto.php
# - etc.
```

---

## ✅ Checklist de Implementación

### AHORA
- [ ] Mover variables de config.php a .env.example
- [ ] Actualizar config.php para usar env()
- [ ] Crear BaseController.php
- [ ] Crear documento de endpoints
- [ ] Crear documento de arquitectura
- [ ] Hacer commit

### PRÓXIMA SEMANA
- [ ] Crear OrderController.php
- [ ] Crear TableController.php
- [ ] Crear ProductController.php
- [ ] Crear KitchenController.php

### PRÓXIMAS 2 SEMANAS
- [ ] Crear PrinterController.php
- [ ] Crear PromotionController.php
- [ ] Crear ReportController.php
- [ ] Crear SettingsController.php

### PRÓXIMO MES
- [ ] Crear API centralizada con router
- [ ] Documentar endpoints en OpenAPI
- [ ] Testing completo
- [ ] Deprecar archivos antiguos

---

## 🎯 Resultado Final

```
Nueva estructura:                CLARA
Controllers:                     10 archivos (vs 54)
API:                             Router centralizado
Documentación:                   Completa
Escalabilidad:                   ✓ Excelente
Mantenibilidad:                  ✓ Excelente
Onboarding:                      ✓ Fácil
Seguridad:                       ✓ Mejorada
```

---

**Próximo Paso:** Comenzar con .env.example completo y config.php simplificado.

**Documento Creado:** 28 de Noviembre, 2025
