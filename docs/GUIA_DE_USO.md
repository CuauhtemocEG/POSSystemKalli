# GUÍA DE USO - Reorganización y Testing

## 🚀 Comenzar

### 1. Leer la Documentación

**Punto de inicio:**
```bash
# Ver resumen ejecutivo (10 min)
cat docs/RESUMEN_EJECUTIVO.md

# Para detalles de consolidación (20 min)
cat docs/CONSOLIDACION_ARCHIVOS.md

# Para plan completo (30 min)
cat docs/REORGANIZACION_ESCALABLE.md
```

### 2. Instalar Dependencias

```bash
cd /Applications/MAMP/htdocs/POSSystemKalli

# Instalar PHPUnit, Mockery y dependencias
composer install

# O si ya tienes instaladas:
composer update
```

### 3. Ver Estado Actual

```bash
# Ejecutar script de auditoría
bash scripts/audit_consolidation_status.sh

# Salida esperada: 27% Progress (3/11 controllers creados)
```

---

## 🧪 Ejecutar Tests

### Ver Tests Disponibles

```bash
# Tests unitarios existentes
ls -la tests/Unit/Controllers/

# Resultado:
# - OrderControllerTest.php
# - TableControllerTest.php
```

### Ejecutar Todos los Tests

```bash
# Opción 1: Usar composer script
composer test

# Opción 2: Ejecutar PHPUnit directamente
vendor/bin/phpunit

# Opción 3: Tests solo de controllers
vendor/bin/phpunit tests/Unit/Controllers/

# Opción 4: Tests solo de controllers con verbosidad
vendor/bin/phpunit tests/Unit/Controllers/ --verbose

# Opción 5: Generar reporte de cobertura
composer test-coverage

# Resultado: cobertura HTML en ./coverage/index.html
```

### Ejecutar Test Específico

```bash
# Test específico
vendor/bin/phpunit tests/Unit/Controllers/OrderControllerTest.php

# Test específico (método)
vendor/bin/phpunit --filter test_controller_instantiation

# Con salida detallada
vendor/bin/phpunit tests/Unit/Controllers/OrderControllerTest.php --verbose
```

---

## 📋 Próximos Pasos (Orden de Ejecución)

### PASO 1: Crear ProductController

**Duración:** 4-6 horas  
**Referencia:** docs/CONSOLIDACION_ARCHIVOS.md → Sección "3. PRODUCTOS"

**Archivos a consolidar:**
- controllers/productos_crud.php
- controllers/buscar_productos.php
- controllers/exportar_plantilla_*.php
- controllers/importar_productos_excel.php
- api/productController/*.php

**Métodos a implementar:**
```php
// CRUD
list()      // GET /api/v1/products
get($id)    // GET /api/v1/products/:id
create()    // POST /api/v1/products
update($id) // PUT /api/v1/products/:id
delete($id) // DELETE /api/v1/products/:id

// Búsqueda (AJAX)
search()    // GET /api/v1/products/search?q=...

// Importación/Exportación
importExcel()       // POST /api/v1/products/import
exportCsv()         // GET /api/v1/products/export/csv
exportExcel()       // GET /api/v1/products/export/excel
exportTemplate()    // GET /api/v1/products/export/template

// Categorías
listCategories()    // GET /api/v1/products/categories
```

**Pasos:**
1. Crear `src/Controllers/ProductController.php` que extienda `BaseController`
2. Implementar métodos anteriores
3. Crear `tests/Unit/Controllers/ProductControllerTest.php` con 20+ test cases
4. Ejecutar `composer test-unit` para validar
5. Actualizar `api/v1.php` para agregar ruta:
   ```php
   'products' => 'ProductController',
   ```
6. Mover `controllers/productos_crud.php` a `deprecated/controllers_OLD/`

---

### PASO 2: Crear KitchenController

**Duración:** 3-4 horas  
**Referencia:** docs/CONSOLIDACION_ARCHIVOS.md → Sección "4. COCINA"

**Archivos a consolidar:**
- controllers/cocina_ajax.php
- controllers/marcar_preparado.php
- controllers/marcar_todo_listo.php

**Métodos a implementar:**
```php
list()          // GET /api/v1/kitchen (AJAX)
markPrepared()  // POST /api/v1/kitchen/:id/mark-prepared (AJAX)
markReady()     // POST /api/v1/kitchen/:id/mark-ready (AJAX)
getCommands()   // GET /api/v1/kitchen (alias de list)
```

**Pasos:**
1. Crear `src/Controllers/KitchenController.php`
2. Implementar métodos
3. Crear tests
4. Validar con `composer test-unit`
5. Actualizar `api/v1.php`
6. Mover archivos legacy a `deprecated/`

---

### PASO 3: Crear Remaining Controllers

Seguir el mismo patrón para:
- BarController
- BreakfastController
- PrinterController
- PromotionController
- ReportController
- UserController
- SettingsController
- AuthController

Referencia: `docs/CONSOLIDACION_ARCHIVOS.md` para cada área

---

## 📝 Escribir Nuevos Tests

### Plantilla Básica

```php
<?php
namespace Tests\Unit\Controllers;

use Tests\TestCase;
use POS\Controllers\ProductController;

class ProductControllerTest extends TestCase
{
    private $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->controller = new ProductController();
    }

    /**
     * @test
     * Test description
     */
    public function test_method_exists()
    {
        $this->assertTrue(method_exists($this->controller, 'list'));
    }

    /**
     * @test
     * Test crear producto
     */
    public function test_create_product()
    {
        // Arrange
        $productData = $this->createTestProductData();
        
        // Act
        $result = $this->controller->create();
        
        // Assert
        $this->assertNotNull($result);
    }
}
?>
```

### Helpers Disponibles

```php
// En TestCase base (tests/TestCase.php)
$this->createTestOrderData()     // Datos de orden de prueba
$this->createTestTableData()     // Datos de mesa de prueba
$this->createTestProductData()   // Datos de producto de prueba
$this->createTestUserData()      // Datos de usuario de prueba

// Métodos de aserción
$this->assertValidJsonResponse($json)  // Validar respuesta JSON
```

---

## 🔍 Verificar Consolidación

### Script de Auditoría

```bash
# Ver estado actual de consolidación
bash scripts/audit_consolidation_status.sh

# Salida esperada:
# ✓ Controllers Creados: BaseController, OrderController, TableController
# ⏳ Controllers Faltantes: 8
# 📁 Archivos en /controllers: 55
# 📁 Archivos en /api: 10
# Progreso: 27%
```

### Verificar Cobertura de Tests

```bash
# Generar reporte de cobertura
vendor/bin/phpunit --coverage-html=coverage/

# Abrir en navegador
open coverage/index.html

# Objetivo: 80%+ de cobertura
```

---

## 🔧 Actualizar Variables de Entorno

Verificar que `.env` tenga todas las variables necesarias:

```bash
# Ver template
cat .env.example

# Crear .env si no existe
cp .env.example .env

# Editar con valores locales
nano .env  # o tu editor favorito
```

**Variables críticas:**
```
APP_ENV=development
APP_DEBUG=true
DB_HOST=localhost
DB_NAME=kallijag_pos
DB_USER=root
DB_PASS=
JWT_SECRET_KEY=cambiar_en_produccion_valor_seguro_aqui_min_32_chars
```

---

## 📊 Monitoreo de Progreso

### Checklist de Desarrollo

```
Fase 1 - Controllers Críticos (Semana 1-2)
├─ [ ] ProductController
├─ [ ] KitchenController
├─ [ ] Tests para ambos (20+ cada uno)
├─ [ ] Validar con composer test
└─ [ ] Mover legacy a deprecated/

Fase 2 - Controllers Secundarios (Semana 3-4)
├─ [ ] BarController
├─ [ ] BreakfastController
├─ [ ] PrinterController
├─ [ ] PromotionController
├─ [ ] Tests para todos
└─ [ ] Mover legacy a deprecated/

Fase 3 - Controllers Finales (Semana 5-6)
├─ [ ] ReportController
├─ [ ] UserController
├─ [ ] SettingsController
├─ [ ] AuthController
├─ [ ] Tests para todos
└─ [ ] Mover legacy a deprecated/

Fase 4 - Services & Models (Semana 7-8)
├─ [ ] OrderService
├─ [ ] PrintService
├─ [ ] ReportService
├─ [ ] Models (Order, Table, Product, etc.)
├─ [ ] Tests para todos
└─ [ ] Cobertura 80%+

Fase 5 - Migración (Semana 9-10)
├─ [ ] 30 días de observación
├─ [ ] Revisar logs de acceso
├─ [ ] Eliminar archivos legacy
└─ [ ] Documentación final
```

---

## 🆘 Solucionar Problemas

### Tests no corren

```bash
# Verificar composer.json
cat composer.json

# Reinstalar dependencias
rm composer.lock
composer install

# Verificar PHPUnit
vendor/bin/phpunit --version
```

### Bootstrap no encuentra archivos

```bash
# Verificar ruta del proyecto
echo $PROJECT_ROOT

# Verificar archivos de config
ls -la config/
ls -la conexion.php

# En tests/bootstrap.php, verificar rutas:
define('PROJECT_ROOT', dirname(__DIR__));
```

### Acceso denegado en /deprecated/

```bash
# Dar permisos
chmod -R 755 deprecated/

# Si falta mkdir:
mkdir -p deprecated/controllers_OLD
mkdir -p deprecated/api_OLD
```

---

## 📚 Referencias Rápidas

### Comandos Útiles

```bash
# Comprobar sintaxis PHP
php -l src/Controllers/ProductController.php

# Ver errores de DB
tail -f storage/logs/*.log

# Revisar logs de acceso Apache
tail -f /Applications/MAMP/logs/apache_access.log

# Encontrar referencias a archivo legacy
grep -r "productos_crud" . --include="*.js" --include="*.php"

# Contar líneas de código
find src/ -name "*.php" | xargs wc -l | tail -1
```

### Rutas Importantes

```
PROJECT_ROOT: /Applications/MAMP/htdocs/POSSystemKalli/

src/Controllers/           - Nuevos controllers
src/Services/              - Servicios (reutilizable)
src/Models/                - Modelos de datos

controllers/               - Legacy (a migrar)
api/                       - Legacy (a migrar)

tests/                     - Tests (crear aquí)
docs/                      - Documentación

deprecated/                - Legacy movidos (después)
.env                       - Variables de entorno
phpunit.xml               - Config de tests
composer.json             - Dependencias
```

### URLs Principales

```
API:                http://localhost:8888/api/v1/
Login:              http://localhost:8888/login.php
App:                http://localhost:8888/
Test Coverage:      ./coverage/index.html (local)
```

---

## ✅ Validación Final

Antes de considerar un controller "completado":

```bash
# 1. Tests pasan
composer test

# 2. No hay errores de sintaxis
php -l src/Controllers/NuevoController.php

# 3. API responde
curl http://localhost:8888/api/v1/resource

# 4. Documentación actualizada
cat docs/API_ENDPOINTS.md | grep -i "resource"

# 5. Archivo legacy movido
ls -la deprecated/controllers_OLD/archivo_original.php
```

---

## 🎓 Conclusión

Tienes una estructura completa lista. Los pasos son:

1. **Instalar:** `composer install`
2. **Verificar:** `bash scripts/audit_consolidation_status.sh`
3. **Crear:** ProductController y KitchenController
4. **Testear:** `composer test`
5. **Repetir:** Para cada controller (8 más)
6. **Monitorear:** 30 días antes de eliminar legacy
7. **Celebrar:** Sistema 100% profesional 🎉

**Tiempo total:** 4-5 semanas  
**Resultado:** Código escalable, testeable y profesional

¿Listo para comenzar? 🚀

---

**Documento:** GUIA_DE_USO.md  
**Fecha:** 2024-12-03  
**Estado:** ✅ Completado
