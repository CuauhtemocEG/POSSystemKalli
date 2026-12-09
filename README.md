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
chmod 600 .env
```

Toda la configuración se lee del `.env` mediante `config/env.php` → `config.php`
(las variables definidas por el servidor, p. ej. `SetEnv` de Apache o Docker, tienen prioridad).

| Variable | Para qué sirve |
|---|---|
| `APP_URL` | URL pública sin barra final. Su ruta (`/POSSystemKalli`) se usa para redirecciones, PWA y service worker |
| `APP_ENV`, `APP_DEBUG` | Entorno y detalle de errores. En producción: `production` y `false` |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Conexión MySQL (MAMP usa el puerto `8889`) |
| `JWT_SECRET_KEY` | **Obligatorio** en producción, mínimo 32 caracteres (`openssl rand -base64 48`) |
| `CORS_ALLOWED_ORIGINS` | Orígenes permitidos, separados por coma (agregue la IP de las tablets de la red local) |
| `MAIL_*` | SMTP de respaldo si no está configurado en el módulo Configuración |
| `ASSET_VERSION` | Cámbielo en cada despliegue para forzar la recarga de CSS/JS |

Desde PHP use `env('CLAVE', $default)` o las constantes de `config.php`.
En JavaScript está disponible `window.APP_CONFIG` (solo valores públicos).

### 4. Crear base de datos

```bash
# Crear base de datos
mysql -u root -p
> CREATE DATABASE kallijaguarpos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
> EXIT;

# Importar estructura (si existe backup)
mysql -u root -p kallijaguarpos < database/backups/kallijaguarposBU.sql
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
├── index.php            # Router de pantallas (tabla $routes con permisos por rol)
├── login.php            # Pantalla de inicio de sesión
├── config.php           # Configuración central (lee .env)
├── conexion.php         # Conexión PDO
├── auth-check.php       # Sesión y permisos por rol
├── config/env.php       # Cargador de .env y helper env()
├── .env / .env.example  # Variables de entorno (.env no se versiona)
├── .htaccess            # Bloquea .env, respaldos SQL y carpetas internas
├── views/               # Pantallas (header.php / navbar.php / footer.php = layout)
├── controllers/         # Endpoints AJAX en uso por las vistas
├── api/                 # productController/, promotionsController/, estado_mesas.php
├── auth/                # Login, logout y verificación de token
├── includes/            # Clases de soporte (configuración, email, detalle de orden)
├── src/                 # Arquitectura nueva (Controllers/Services/Models, PSR-4 "POS\")
├── assets/css/          # tokens.css (paleta), navbar, components, mesas, comandera
├── assets/vendor/       # Librerías locales (Tailwind compilado, fuentes, iconos, SweetAlert2, Chart.js)
├── js/                  # auth, PWA, impresión térmica, sonidos
├── database/backups/    # Respaldos SQL (bloqueados para web)
├── docs/                # Documentación (docs/historial = notas de reorganizaciones previas)
└── deprecated/          # Código sin uso conservado como referencia (no se sirve por web)
```

### Tema visual

Los colores de toda la app (CSS propio **y** clases de Tailwind `gray`, `slate`, `blue`, etc.)
salen de `assets/css/tokens.css`. Para cambiar la paleta edite solo ese archivo.

## Funcionamiento sin internet

La app no carga nada de internet: todas las librerías del navegador están en `assets/vendor/`.

| Recurso | Ubicación |
|---|---|
| Tailwind CSS (compilado) | `assets/vendor/tailwind/tailwind.css` |
| Fuentes Montserrat, Inter y Space Grotesk | `assets/vendor/fonts/` |
| Bootstrap Icons | `assets/vendor/bootstrap-icons/` |
| SweetAlert2 | `assets/vendor/sweetalert2/` |
| Chart.js (Reportes) | `assets/vendor/chartjs/` |

Solo se necesita que el servidor local (MAMP/XAMPP) esté encendido y que las tabletas estén en la
misma red. Lo único que sigue requiriendo internet es el envío de correos (SMTP).

### Recompilar estilos después de agregar clases de Tailwind

Tailwind ya no se compila en el navegador. Si agregas clases nuevas en una vista o en un JS,
regenera el CSS (requiere Node.js solo en la máquina de desarrollo):

```bash
npm install          # solo la primera vez
npm run build:css    # o: npm run watch:css mientras desarrollas
```

La configuración está en `tailwind.config.js` (la paleta sale de `assets/css/tokens.css`).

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

La impresora se configura desde **Configuración → Impresión** dentro de la app (se guarda en la base de datos).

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

## Migraciones

Ver `docs/historial/` para las notas de reorganizaciones anteriores.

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

Versión actual: **1.1.0**
Última actualización: 3 de diciembre de 2026

---

**Nota:** Revisar `.env.example` para todas las variables de configuración disponibles.
