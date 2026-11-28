# Referencia Rápida de Reorganización

## 🎯 En 60 Segundos

```bash
# 1. Ir al proyecto
cd /Applications/MAMP/htdocs/POSSystemKalli

# 2. Crear archivo .env local
cp .env.example .env

# 3. Editar con tu configuración
nano .env
# (Cambiar: DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, APP_URL)

# 4. Listo. Ver git
git log --oneline -3
```

## 📂 Estructura Nueva

| Carpeta | Propósito | Lectura |
|---------|-----------|---------|
| `config/` | Archivos de configuración | Opcional |
| `database/backups/` | SQL backups | Consultar |
| `docs/` | Documentación (⭐ LEER) | 📖 Primeros pasos |
| `public/uploads/` | Uploads de usuarios | Referencia |
| `storage/logs/` | Logs de aplicación | Troubleshooting |
| `src/` | Código fuente futuro | Futuro |
| `tests/` | Pruebas | Futuro |
| `deprecated/` | Archivos sin uso | Consultar |

## 📚 Documentación (en docs/)

| Documento | Cuándo Leer |
|-----------|------------|
| `PRIMEROS_PASOS.md` | ⭐ Después de git clone |
| `RESUMEN_REORGANIZACION.md` | ⭐ Referencia rápida |
| `REORGANIZACION.md` | Cuando necesites detalles |
| `CONTROLLERS.md` | Para entender qué hace cada controller |
| `MIGRACION.md` | Plan futuro del equipo |

## ⚙️ Variables de .env Críticas

```env
# Base de datos (OBLIGATORIO)
DB_NAME=kallijag_pos
DB_USER=root
DB_PASS=

# Aplicación
APP_ENV=development
APP_DEBUG=true
APP_URL=http://localhost:8888

# Resto: opcional inicialmente
```

## 🚀 Verificar que Funciona

```bash
# 1. Base de datos existe
mysql -u root -p -e "SHOW DATABASES;" | grep kallijag_pos

# 2. Tablas existen
mysql -u root -p kallijag_pos -e "SHOW TABLES;" | head -5

# 3. Acceder a aplicación
# Navegar a: http://localhost:8888/POSSystemKalli/

# 4. Ver logs si hay error
tail -f storage/logs/*.log
```

## ❌ Errores Comunes

| Error | Solución |
|-------|----------|
| "Cannot connect to database" | Revisar credenciales en `.env` |
| "No such file or directory" | Crear `.env`: `cp .env.example .env` |
| "Permission denied" escribiendo | `chmod -R 777 storage/` |
| "Headers already sent" | Ver `storage/logs/` para línea exacta |

## 📋 Checklist Rápido

```
[ ] .env creado (cp .env.example .env)
[ ] Variables de BD configuradas en .env
[ ] BD existe (MySQL)
[ ] Puedo acceder a http://localhost:8888/POSSystemKalli/
[ ] No hay errores en storage/logs/
```

## 🔗 Enlaces Útiles (Locales)

```bash
# Ver documentación
cat README.md                          # Descripción general
cat docs/PRIMEROS_PASOS.md            # Setup detallado
cat docs/RESUMEN_REORGANIZACION.md    # Referencia rápida

# Ver git
git log --oneline -10                 # Últimos 10 commits
git diff main~1 --name-status         # Qué cambió en última reorganización
```

## 💡 Tips

1. **Si no hay BD:**
   ```bash
   mysql -u root -p -e "CREATE DATABASE kallijag_pos CHARACTER SET utf8mb4;"
   ```

2. **Si no hay tablas:**
   ```bash
   mysql -u root -p kallijag_pos < database/backups/kallijaguarposBU.sql
   ```

3. **Ver qué contiene .env.example:**
   ```bash
   grep "^[A-Z]" .env.example | head -20
   ```

4. **Limpiar caché:**
   ```bash
   rm -rf storage/cache/* storage/logs/*
   ```

## 📞 Contacto

- Referencia: `KalliJaguarInventory` (mismo patrón)
- Documentación: Ver `docs/`
- Contribuciones: Incluir variables de entorno en `.env.example`

---

**Creado:** 28 Nov 2025  
**Versión:** 1.0
