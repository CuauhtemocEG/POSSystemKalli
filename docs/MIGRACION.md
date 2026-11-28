# Guía de Migración y Mejoras Futuras

## Estado Actual

La reorganización del proyecto ha creado una estructura estándar siguiendo el modelo de KalliJaguarInventory, manteniendo compatibilidad hacia atrás.

## Cambios Realizados

✅ Estructura de directorios estándar creada
✅ `.env` y `.env.example` implementados
✅ `.gitignore` configurado
✅ Documentación inicial creada
✅ Análisis de controllers completado

## Fase 1: Migración de Configuración (Corto Plazo)

### 1.1 Implementar carga de .env en index.php y login.php

**Archivo:** `index.php`, `login.php`

Cambiar de:
```php
require_once 'config.php';
```

A:
```php
require_once __DIR__ . '/config.php';
```

**Estado del archivo config.php:**
✅ Ya carga variables desde `.env` si existe

### 1.2 Usar variables de entorno en lugar de constantes hardcodeadas

**Buscar en:** `views/`, `controllers/`, `includes/`

Cambiar de:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'kallijag_pos');
```

A:
```php
define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_NAME', env('DB_NAME', 'kallijag_pos'));
```

**Función ya existe:** `env()` en `config.php`

## Fase 2: Limpiar Controllers Deprecados (Mediano Plazo)

### 2.1 Verificar referencias en JavaScript

```bash
cd /Applications/MAMP/htdocs/POSSystemKalli
grep -r "agregar_producto\|cancelar_producto\|productos_crud" js/ --include="*.js"
grep -r "fetch\|\.post\|\.ajax" js/ --include="*.js" | grep controller
```

### 2.2 Consolidar controllers antiguos vs newPos

**Controllers duplicados encontrados:**
- Agregar producto: `agregar_producto.php` vs `newPos/agregar_producto_orden.php`
- Cancelar producto: `cancelar_producto.php` vs `newPos/autorizar_cancelacion.php`
- Cancelar orden: `cerrar_orden.php` vs `newPos/cancelar_orden.php`
- Gestión de órdenes: `tabla_orden_ajax.php` vs nuevos controllers

**Acción:** Revisar, consolidar, deprecar los antiguos

### 2.3 Mover controllers deprecados a deprecated/

Una vez verificado que no se usan:

```bash
cd /Applications/MAMP/htdocs/POSSystemKalli

# Revisar lista en docs/CONTROLLERS.md
mv controllers/agregar_producto.php deprecated/
mv controllers/cancelar_producto.php deprecated/
# ... etc
```

## Fase 3: Reorganizar Código Fuente (Mediano Plazo)

### 3.1 Crear estructura PSR-4

**Objetivo:** Usar namespaces y autoload de Composer

**Estructura propuesta:**
```
src/
├── Controllers/
│   ├── OrderController.php
│   ├── KitchenController.php
│   └── ...
├── Models/
│   ├── Order.php
│   ├── Product.php
│   └── ...
├── Services/
│   ├── PrinterService.php
│   ├── OrderService.php
│   └── ...
└── Support/
    └── ...
```

### 3.2 Actualizar composer.json

```json
{
    "autoload": {
        "psr-4": {
            "Kalli\\POS\\": "src/"
        }
    }
}
```

Luego:
```bash
composer dump-autoload
```

### 3.3 Migrar gradualmente

1. Crear nuevas clases en `src/`
2. Usar namespaces
3. Mantener controllers antiguos funcionando
4. Ir reemplazando referencia por referencia

## Fase 4: Mejorar Autenticación y Permisos

### 4.1 Revisar auth-check.php

```bash
wc -l /Applications/MAMP/htdocs/POSSystemKalli/auth-check.php
# Resultado: 150+ líneas
```

Considerar:
- Crear clase `Auth` en `src/Support/Auth.php`
- Usar sesiones seguras
- Implementar CSRF tokens
- Usar prepared statements en todas partes

### 4.2 Revisar auth/

```bash
ls -la /Applications/MAMP/htdocs/POSSystemKalli/auth/
```

Documentar qué contiene y si se puede consolidar.

## Fase 5: Sistema de Impresión (Mediano Plazo)

### 5.1 Consolidar imprimir_termica.php

Archivo muy grande (75KB). Revisar:
```bash
wc -l /Applications/MAMP/htdocs/POSSystemKalli/controllers/imprimir_termica.php
# Resultado: ~2,500 líneas
```

**Acciones:**
1. Crear clase `PrinterService`
2. Separar lógica de Windows/Linux/Mac
3. Crear tests para cada plataforma
4. Mantener compatibilidad hacia atrás

### 5.2 Crear abstracción de impresoras

```php
// src/Services/Printer/PrinterInterface.php
interface PrinterInterface {
    public function print(string $content): bool;
    public function detect(): array;
}

// src/Services/Printer/ThermalPrinter.php
class ThermalPrinter implements PrinterInterface { ... }

// src/Services/Printer/PDFPrinter.php
class PDFPrinter implements PrinterInterface { ... }
```

## Fase 6: Testing y Calidad (Largo Plazo)

### 6.1 Crear suite de pruebas

**Crear:**
- `tests/Unit/OrderTest.php`
- `tests/Unit/PrinterTest.php`
- `tests/Feature/CreateOrderTest.php`

### 6.2 Usar un framework de testing

Opciones:
- PHPUnit (recomendado)
- Pest PHP

### 6.3 Configurar CI/CD

`.github/workflows/tests.yml` para ejecutar tests automáticamente.

## Fase 7: Documentación de API

### 7.1 Crear especificación OpenAPI/Swagger

**Archivo:** `docs/api.openapi.yaml` o `docs/api.yml`

Documentar todos los endpoints en `api/`.

### 7.2 Usar herramienta de documentación

- Swagger UI
- ReDoc
- Postman

## Checklist de Implementación

### Corto Plazo (Esta Semana)
- [ ] Crear `.env` local desde `.env.example`
- [ ] Probar que la aplicación funciona con `.env`
- [ ] Documentar cualquier variable faltante
- [ ] Revisar permisos de directorios `storage/`

### Mediano Plazo (Este Mes)
- [ ] Verificar referencias de controllers deprecados en JS
- [ ] Mover controllers realmente sin uso a `deprecated/`
- [ ] Crear clase base para controllers
- [ ] Iniciar migración a PSR-4

### Largo Plazo (Este Trimestre)
- [ ] Implementar testing
- [ ] Crear documentación de API
- [ ] Refactorizar imprimir_termica.php
- [ ] Consolidar sistema de autenticación

## Comandos Útiles

```bash
# Buscar controllers no referenciados
grep -r "\.php" views/ js/ --include="*.php" --include="*.js" | \
  grep -oE "controllers/[a-z_]+\.php" | sort -u

# Encontrar lineas de código por archivo
find controllers/ -name "*.php" -exec wc -l {} + | sort -n

# Buscar uso de define()
grep -r "define\(" controllers/ includes/ --include="*.php" | head -20

# Listar todos los archivos en deprecated
find deprecated/ -type f

# Ver tamaño de carpetas
du -sh controllers/* | sort -hr
```

## Notas Importantes

1. **Compatibilidad hacia atrás**: Los archivos originales en raíz se mantienen. Las copias en `config/` son opcionales por ahora.

2. **Variables de entorno**: Las variables en `.env` pueden estar vacías. Se usarán valores por defecto si no están definidas.

3. **Permisos de directorios**: Asegurar que `storage/` sea escribible:
   ```bash
   chmod -R 755 storage/
   chmod -R 777 storage/logs/ storage/cache/
   ```

4. **Base de datos**: El archivo `database/backups/kallijaguarposBU.sql` es un backup antiguo. Crear un nuevo backup regularmente.

5. **Assets**: La carpeta `public/assets/` debe ser accesible públicamente en el servidor web.

## Referencias

- [KalliJaguarInventory](https://github.com/CuauhtemocEG/KalliJaguarInventory) - Proyecto referencia
- [PSR-4 Autoloading](https://www.php-fig.org/psr/psr-4/)
- [PHP Conventions](https://www.php-fig.org/)

---

**Documento creado:** 28 de Noviembre, 2025
**Última actualización:** 28 de Noviembre, 2025
**Versión:** 1.0
