# Primeros Pasos - Configuración Local

Después de la reorganización del proyecto, sigue estos pasos para configurar tu entorno local.

## Paso 1: Crear archivo .env local

```bash
cd /Applications/MAMP/htdocs/POSSystemKalli

# Copiar archivo de ejemplo
cp .env.example .env

# Editar con tus valores locales
nano .env
# o usa tu editor favorito
```

## Paso 2: Configurar variables esenciales

Edita `.env` y asegúrate de llenar:

### Base de Datos

```env
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=kallijag_pos
DB_USER=root
DB_PASS=
DB_CHARSET=utf8mb4
```

**En MAMP:**
- Host: `localhost` o `127.0.0.1`
- Port: `3306` (default)
- User: `root`
- Pass: `root` (default en MAMP)

### Aplicación

```env
APP_ENV=development
APP_DEBUG=true
APP_URL=http://localhost:8888
```

### Otros valores (opcional inicialmente)

```env
THERMAL_PRINTER_ENABLED=false
MAIL_HOST=smtp.gmail.com
# ... resto de variables
```

## Paso 3: Crear base de datos

### Opción A: Usando MySQL desde línea de comandos

```bash
# Conectar a MySQL
mysql -h localhost -u root -p

# Crear base de datos
CREATE DATABASE kallijag_pos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

# Verificar
SHOW DATABASES;

# Salir
EXIT;
```

### Opción B: Usando phpMyAdmin (MAMP)

1. Abrir phpMyAdmin: `http://localhost/phpMyAdmin/`
2. Click en "Bases de datos"
3. Crear nueva BD: `kallijag_pos`
4. Charset: `utf8mb4_unicode_ci`

## Paso 4: Importar estructura de base de datos

```bash
# Si existe backup
mysql -h localhost -u root -p kallijag_pos < database/backups/kallijaguarposBU.sql

# Si no existe, deberás crear las tablas manualmente o usar un script de seed
```

## Paso 5: Verificar permisos de directorios

```bash
# Asegurar que storage/ sea escribible
chmod -R 755 /Applications/MAMP/htdocs/POSSystemKalli/storage/
chmod -R 777 /Applications/MAMP/htdocs/POSSystemKalli/storage/logs/
chmod -R 777 /Applications/MAMP/htdocs/POSSystemKalli/storage/cache/
chmod -R 755 /Applications/MAMP/htdocs/POSSystemKalli/public/uploads/
chmod -R 777 /Applications/MAMP/htdocs/POSSystemKalli/public/uploads/products/
```

## Paso 6: Verificar instalación de Composer

```bash
# Instalar dependencias si no están instaladas
cd /Applications/MAMP/htdocs/POSSystemKalli
composer install

# Actualizar si ya están
composer update
```

## Paso 7: Acceder a la aplicación

1. Abrir MAMP
2. Ir a `http://localhost:8888/POSSystemKalli/`
3. Deberías ver la página de login

**Credenciales de prueba:**
- Usuario: `admin` (o el que configuraste)
- Contraseña: (revisar con el equipo)

## Paso 8: Verificar logs en caso de error

```bash
# Ver últimos errores
tail -f /Applications/MAMP/htdocs/POSSystemKalli/storage/logs/*.log

# O acceder vía explorer
open /Applications/MAMP/htdocs/POSSystemKalli/storage/logs/
```

## Troubleshooting

### "Cannot connect to database"

1. Verificar que MySQL está corriendo en MAMP
2. Revisar credentials en `.env`
3. Verificar que la BD existe: `mysql -u root -p -e "SHOW DATABASES;"`

### "Headers already sent"

1. Revisar que no hay espacios en blanco antes de `<?php`
2. Ver logs en `storage/logs/`

### "Permission denied" al escribir en storage/

```bash
chmod -R 777 /Applications/MAMP/htdocs/POSSystemKalli/storage/
```

### "Class not found" / "Function not found"

1. Revisar que `vendor/autoload.php` existe
2. Ejecutar `composer dump-autoload`

### Assets no cargan (CSS/JS)

1. Verificar que la ruta en `.env` es correcta
2. Revisar que `public/assets/` existe
3. Ver en el navegador el error específico (F12 -> Console)

## Próximos Pasos

1. ✅ Leer `README.md` - Descripción general del proyecto
2. ✅ Leer `docs/REORGANIZACION.md` - Cambios realizados
3. ✅ Leer `docs/CONTROLLERS.md` - Qué hace cada controller
4. ✅ Leer `docs/MIGRACION.md` - Plan futuro

## Estructura de Carpetas (Recordatorio)

```
POSSystemKalli/
├── .env                 # ⭐ Tu configuración local (crear desde .env.example)
├── .env.example         # Plantilla de variables (NO EDITAR)
├── config/              # Configuración (duplicados para migración)
├── database/            # Scripts SQL y backups
│   └── backups/        # Backups de base de datos
├── docs/                # Documentación
├── public/              # Archivos públicos (URL /public/*)
│   ├── assets/         # CSS, JS, imágenes
│   └── uploads/        # Uploads de usuarios
├── storage/             # Datos de tiempo de ejecución
│   ├── logs/           # ⭐ Ver aquí si hay errores
│   ├── cache/          # Caché de aplicación
│   └── sessions/       # Sesiones de usuario
├── src/                 # Código fuente (en construcción)
├── tests/               # Pruebas (en construcción)
├── deprecated/          # Archivos deprecados (mantener por ahora)
├── controllers/         # Lógica de negocios
├── views/               # Plantillas HTML
├── js/                  # Scripts JavaScript
└── index.php            # 👈 Punto de entrada principal
```

## Comandos Útiles

```bash
# Ver estado de git
git status

# Ver variables de entorno cargadas (desde config.php)
php -r "require 'config.php'; echo env('APP_NAME') . PHP_EOL;"

# Verificar conexión a BD
php -r "require 'conexion.php'; $pdo = conexion(); echo 'OK';"

# Ver tamaño de proyecto
du -sh /Applications/MAMP/htdocs/POSSystemKalli

# Limpiar cache
rm -rf /Applications/MAMP/htdocs/POSSystemKalli/storage/cache/*
```

## Checklists Rápidos

### Al comenzar a trabajar
- [ ] MySQL está corriendo
- [ ] `.env` existe y está configurado
- [ ] `vendor/` existe
- [ ] `storage/logs/` y `storage/cache/` son escribibles
- [ ] Puedo acceder a `http://localhost:8888/POSSystemKalli/`

### Antes de hacer push
- [ ] `.env` NO está en staging (`git add .env` debe fallará porque está en .gitignore)
- [ ] Revisar que solo cambios intencionales están en `git status`
- [ ] No hay variables hardcodeadas en el código

### Deployment a producción
- [ ] Crear `.env` en servidor con valores de producción
- [ ] `APP_DEBUG=false` en producción
- [ ] `APP_ENV=production` en producción
- [ ] Logs están en carpeta con permisos limitados
- [ ] Database backup existe

---

**Documento creado:** 28 de Noviembre, 2025
**Versión:** 1.0
