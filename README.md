# Kalli POS System

Sistema de Punto de Venta (POS) profesional para restaurantes, cafeterías y negocios de comida rápida.

## Requisitos

- PHP 7.4+
- MySQL 5.7+
- Composer
- Navegador moderno (Chrome, Firefox, Safari, Edge)

## Instalación

### 1. Clonar el repositorio

```bash
git clone https://github.com/CuauhtemocEG/POSSystemKalli.git
cd POSSystemKalli
```

### 2. Instalar dependencias

```bash
composer install
```

### 3. Configurar variables de entorno

```bash
cp .env.example .env
# Editar .env con tus valores
nano .env
```

**Variables principales a configurar:**
- `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` - Conexión a base de datos
- `APP_URL` - URL de la aplicación
- `APP_ENV` - Entorno (development, production, staging)
- `THERMAL_PRINTER_PATH` - Ruta de impresora térmica (si aplica)

### 4. Crear base de datos

```bash
# Crear base de datos
mysql -u root -p
> CREATE DATABASE kallijag_pos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
> EXIT;

# Importar estructura (si existe backup)
mysql -u root -p kallijag_pos < database/backups/kallijaguarposBU.sql
```

### 5. Acceder a la aplicación

Abrir en el navegador:
```
http://localhost:8888/POSSystemKalli/
```

**Credenciales de prueba:** (revisar con el equipo de desarrollo)

## Estructura del Proyecto

```
POSSystemKalli/
├── config/              # Archivos de configuración
├── database/            # Scripts SQL y backups
├── docs/                # Documentación
├── public/              # Archivos públicos (assets, uploads)
├── storage/             # Datos de tiempo de ejecución (logs, cache)
├── src/                 # Código fuente
├── tests/               # Pruebas
├── views/               # Plantillas HTML/PHP
├── controllers/         # Lógica de negocio
├── js/                  # Scripts JavaScript
├── assets/              # CSS, imágenes, fuentes
├── api/                 # Endpoints API
├── auth/                # Sistema de autenticación
├── fpdf/                # Librería PDF
└── deprecated/          # Archivos deprecados
```

## Características Principales

### 🍽️ Gestión de Mesas
- Sistema de mesas configurable
- Estados de mesas (libre, ocupada, etc.)
- División de cuentas
- Combinación de mesas

### 📋 Gestión de Órdenes
- Creación y edición de órdenes
- Seguimiento de estado
- Generación de tickets
- Exportación a PDF

### 👨‍🍳 Cocina & Bar
- Pantalla de cocina
- Pantalla de bar
- Pantalla de desayunos
- Notificaciones de órdenes

### 📊 Reportes
- Análisis de ventas
- Análisis de promociones
- Órdenes del día
- Productos vendidos

### 👥 Gestión de Usuarios
- Control de acceso basado en roles
- Permisos granulares
- Auditoría de acciones

### 🖨️ Impresión Térmica
- Soporte para impresoras térmicas
- Generación automática de tickets
- Configuración por módulo

## Configuración de Impresoras Térmicas

En `.env`:

```env
# Windows
THERMAL_PRINTER_PATH=LPT1
# o
THERMAL_PRINTER_PATH=PRN

# Linux
THERMAL_PRINTER_PATH=/dev/lp0
# o
THERMAL_PRINTER_PATH=/dev/usb/lp0

# macOS
THERMAL_PRINTER_PATH=/dev/null
```

Habilitar:
```env
THERMAL_PRINTER_ENABLED=true
THERMAL_PRINT_RETRIES=3
THERMAL_PRINT_WAIT_MS=1000
```

## Desarrollo

### Crear una nueva feature

```bash
git checkout -b feature/nombre-feature
# Realizar cambios
git add .
git commit -m "Descripción de cambios"
git push origin feature/nombre-feature
```

### Runs tests (si están configurados)

```bash
composer test
```

### Linter/Format code

```bash
composer lint
```

## Migraciones

Ver `docs/REORGANIZACION.md` para información sobre los cambios recientes en la estructura del proyecto.

## Troubleshooting

### "SQLSTATE[HY000]: General error: 2006 MySQL server has gone away"
- Aumentar `max_connections` en MySQL
- Revisar timeout de sesión

### "Call to undefined function" en includes
- Verificar que los archivos se incluyan con `require_once`
- Revisar namespaces si se usan clases

### Problemas de impresión térmica
- Revisar permisos de acceso al puerto
- En Windows: verificar que no hay otra aplicación usando el puerto
- En Linux: agregar usuario a grupo `lp`

## Contribuir

1. Fork el repositorio
2. Crear una rama para tu feature
3. Enviar pull request con descripción clara

## Licencia

Propietaria - Kalli Jaguar

## Soporte

Para soporte, contactar al equipo de desarrollo: Kalli Development Team

## Versión

Versión actual: **1.0.0**
Última actualización: 28 de Noviembre, 2025

---

**Nota:** Revisar `.env.example` para todas las variables de configuración disponibles.
