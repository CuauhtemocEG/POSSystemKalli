# Kalli POS SaaS — Arquitectura y operación

Rama: `sales`. Con `SAAS_ENABLED=false` (valor por defecto) la app funciona exactamente como antes.

## 1. Arquitectura

```
                    ┌──────────────── BD de control: kalli_saas (NUEVA) ────────────────┐
                    │ plans · tenants · owners · subscriptions · payments · billing_events│
                    │ api_keys · api_request_logs · platform_admins · audit_log           │
                    └───────────────▲───────────────────────▲─────────────────────────────┘
                                    │                       │
  Landing / registro / cuenta ──────┤                       │
  /saas/*  (sesión kalli_portal)    │                       │
                                    │                       │
  Panel de la plataforma ───────────┘                       │
  /saas/admin/* (sesión kalli_admin)                        │
                                                            │
  POS de cada restaurante ── config.php resuelve el tenant ─┘── DB_NAME = kalli_t_{codigo}
  (subdominio o cookie firmada)          │
                                         └──► BD propia del restaurante (mesas, órdenes, usuarios…)
  API /api/* ── API Gateway ── llave de API → tenant → su BD
```

**Una BD por restaurante** (database-per-tenant): el aislamiento no depende de acordarse de
filtrar por `tenant_id` en cientos de consultas existentes. `config/saas.php` identifica el
restaurante **antes** de definir `DB_NAME`; el resto del código no cambió.

Cómo se identifica el restaurante, en orden:
1. `TENANT_FORCE_SLUG` (scripts CLI)
2. Llave de API (`X-Api-Key` o `Authorization: Bearer kp_live_…`), solo en `/api/*`
3. Subdominio `codigo.SAAS_BASE_DOMAIN`
4. Cookie firmada `kalli_tenant` (la fija `/saas/acceso.php`; útil en local o sin subdominios)

Garantías:
- Si la BD de control no responde, **nunca** se usa otra BD: el POS responde 503 (`DB_NAME` queda vacío).
- La sesión del POS guarda `tenant_slug`; `auth-check.php` la invalida si llega con otro restaurante.
- Los JWT se firman con una llave derivada por restaurante (`hash_hmac(slug, JWT_SECRET_KEY)`).
- Sin suscripción vigente, las pantallas redirigen a `/saas/suspendido.php` y la API responde **402**.
- Las imágenes de productos se guardan en `assets/img/t/{codigo}/` y solo se borran las propias.

## 2. Estados de suscripción

| Estado (`TenantAccess`) | Acceso | Cuándo |
|---|---|---|
| `trial` | ✔ | prueba vigente (`SAAS_TRIAL_DAYS`, 14) |
| `active` | ✔ | periodo pagado vigente, o cancelado pero aún dentro del periodo |
| `grace` | ✔ | pago vencido/fallido, dentro de `SAAS_GRACE_DAYS` (3) |
| `trial_ended` / `expired` / `canceled` | ✘ | fuera de prueba o periodo + gracia |
| `suspended` | ✘ | suspendido por un administrador |

El acceso se evalúa en cada petición (con caché de 30 s por restaurante en `storage/cache/tenants`,
que se invalida al cambiar la suscripción). `scripts/saas_cron.php` solo mantiene los estados al
día para reportes y limpia logs.

## 3. API Gateway

Todo `/api/*` entra por `api/index.php` → `src/Gateway/Gateway.php` (vía `api/.htaccess`).
Los endpoints antiguos que existen como archivo (`api/mesas_resumen.php`, etc.) se siguen sirviendo
directo, y `api/v1.php` ya no es accesible sin pasar por el gateway.

Pipeline por petición:

| # | Etapa | Detalle |
|---|---|---|
| 1 | Trazabilidad | `X-Request-Id` (se respeta el del cliente si es válido), `X-Response-Time`, `Server-Timing` |
| 2 | Cabeceras | nosniff, `X-Frame-Options: DENY`, CSP `default-src 'none'`, `no-store`, HSTS en HTTPS, sin `X-Powered-By` |
| 3 | CORS | solo `CORS_ALLOWED_ORIGINS`; preflight 204; orígenes ajenos 403 |
| 4 | Validación | métodos permitidos (405), ruta sana (400), cuerpo ≤ `GATEWAY_MAX_BODY_KB` (413), JSON válido (400) |
| 5 | Autenticación | llave de API (SHA-256 en BD, nunca en claro) o sesión del POS |
| 6 | Restaurante | la llave fija el tenant; si hay subdominio debe coincidir (403 `tenant_mismatch`) |
| 7 | Suscripción | sin suscripción vigente → 402 |
| 8 | Rate limit | por llave (límite del plan o de la llave), sesión o IP; `X-RateLimit-*`, 429 + `Retry-After`; 20 credenciales inválidas en 5 min por IP → 429 |
| 9 | Autorización | alcances `read`, `write`, `*`, `recurso:verbo`; `users`, `settings`, `auth` exigen alcance explícito |
| 10 | Anti-CSRF | con sesión, las peticiones que modifican datos deben ser JSON o llevar `X-Requested-With` |
| 11 | Errores | `application/problem+json` (RFC 9457) con `code` y `request_id`; nunca trazas internas |
| 12 | Bitácora | una línea JSON por petición en `storage/logs/gateway-AAAA-MM-DD.log` + tabla `api_request_logs`; también si hubo `exit` o error fatal |

Ejemplo de error:

```json
{"type":"about:blank","title":"Too Many Requests","status":429,"code":"rate_limited",
 "detail":"Límite de peticiones excedido (120 por minuto).","request_id":"01a262d5…",
 "timestamp":"2026-12-10T20:01:21-06:00","success":false,"error":"Límite de peticiones excedido…"}
```

Códigos: `authentication_required`, `invalid_api_key`, `revoked_api_key`, `expired_api_key`,
`ip_not_allowed`, `tenant_mismatch`, `subscription_inactive`, `insufficient_scope`, `rate_limited`,
`too_many_auth_failures`, `csrf_protection`, `invalid_json`, `payload_too_large`,
`method_not_allowed`, `invalid_path`, `unsupported_version`, `internal_error`, `service_unavailable`.

Endpoints propios: `GET /api/v1/health` (público) y `GET /api/v1/me` (quién llama, restaurante, plan, límite).

**Seguir un error:** el cliente reporta el `request_id` → Panel admin → API Gateway → buscar por
Request ID, o `grep <request_id> storage/logs/gateway-*.log` y el log de PHP (los errores 500 se
registran con el mismo id).

## 4. Instalación local (MAMP)

```bash
# 1. BD de control, administrador y restaurante de demostración
php scripts/saas_install.php --admin-email=tu@correo.com --admin-name="Tu Nombre" --demo

# 2. (Opcional) Registrar tu restaurante actual (kallijaguarpos) como cliente con acceso permanente
php scripts/saas_install.php --import-legacy=kalli-jaguar --legacy-name="Kalli Jaguar" --legacy-email=tu@correo.com

# 3. Activar en .env
SAAS_ENABLED=true
```

Luego:
- Landing: `http://localhost:8888/POSSystemKalli/saas/`
- Panel admin: `http://localhost:8888/POSSystemKalli/saas/admin/`
- POS de un restaurante: `/saas/acceso.php?r=codigo` (fija la cookie) → `login.php`

> Al activar `SAAS_ENABLED=true` el POS **exige** un restaurante. Si no registras el actual
> (paso 2), `http://localhost:8888/POSSystemKalli/` te enviará a escribir un código.

## 5. Producción

1. **DNS y SSL comodín:** `*.kallipos.mx` → servidor; certificado wildcard (Let's Encrypt con DNS-01).
2. **Apache:** `ServerAlias *.kallipos.mx`, `AllowOverride All`, `mod_rewrite` activo.
3. **.env:** `APP_ENV=production`, `APP_DEBUG=false`, `SAAS_ENABLED=true`, `SAAS_BASE_DOMAIN=kallipos.mx`,
   `SAAS_PORTAL_URL=https://kallipos.mx/saas` (o la URL del portal), `SAAS_SECRET` y `JWT_SECRET_KEY`
   aleatorios (`openssl rand -base64 48`), `SAAS_ADMIN_ALLOWED_IPS` con las IPs de tu equipo,
   `TRUSTED_PROXIES` si hay balanceador o Cloudflare.
4. **MySQL:** un usuario de la app con permisos solo sobre `kalli_saas` y `kalli_t_%`, y uno de
   aprovisionamiento con `CREATE` (`SAAS_PROVISION_DB_USER`).
5. **Stripe:** `BILLING_DRIVER=stripe`, `STRIPE_SECRET_KEY=sk_live_…`. Webhook en
   `https://…/saas/webhooks/stripe.php` con los eventos `checkout.session.completed`, `invoice.paid`,
   `invoice.payment_failed`, `customer.subscription.updated`, `customer.subscription.deleted`;
   copiar el secreto a `STRIPE_WEBHOOK_SECRET`. Activar el Customer Portal en Stripe (cancelar, cambiar tarjeta).
   El modo `sandbox` se bloquea solo con `APP_ENV=production`.
6. **Cron cada hora:** `0 * * * * php /ruta/scripts/saas_cron.php >> storage/logs/saas_cron.log 2>&1`
7. **Respaldos diarios** de `kalli_saas` y de cada `kalli_t_*` (p. ej. `mysqldump` por BD a almacenamiento externo).
8. **Cambios de esquema:** `php scripts/saas_migrate.php database/migrations/archivo.sql` aplica la
   migración a todas las BD de restaurantes (registra cada una en `schema_migrations`), y actualiza
   `database/saas/tenant_schema.sql` para los restaurantes nuevos.

Escalar: el rate limiter usa archivos con `flock` (un servidor). Con varios servidores web,
cambiarlo por Redis (misma interfaz `hit()`), mover las sesiones a Redis y enviar
`storage/logs/gateway-*.log` a un agregador (Loki, Datadog, CloudWatch).

## 6. Archivos

| Ruta | Qué es |
|---|---|
| `config/saas.php` | Constantes SaaS/Gateway y resolución del restaurante |
| `src/Saas/` | `TenantResolver`, `TenantAccess`, `TenantRepository`, `Provisioner`, `SubscriptionService`, `Metrics`, `Audit`, `Web`, `ControlDb`, `Http` |
| `src/Saas/Billing/` | `PaymentGateway`, `StripeGateway` (Checkout, Portal, webhooks), `SandboxGateway` |
| `src/Gateway/` | `Gateway`, `ApiKeyService`, `RateLimiter`, `RequestContext`, `GatewayLogger`, `HttpError` |
| `saas/` | Landing, registro, entrar, cuenta, acceso al POS, suspendido, checkout de prueba, webhook |
| `saas/admin/` | Resumen (MRR, conversión, bajas), clientes, ficha de cliente, pagos, bitácora de la API |
| `database/saas/` | `control_schema.sql`, `tenant_schema.sql` (estructura sin datos), `tenant_seed.sql` |
| `scripts/` | `saas_install.php`, `saas_cron.php`, `saas_migrate.php` |
| `tests/Unit/Saas/SaasCoreTest.php` | Reglas de acceso, fechas, slugs, alcances, IPs/CIDR, rate limit, redacción de logs |

## 7. Pendientes conocidos

- **Controladores de la API v1** (`src/Controllers/*`): no compilaban antes de este cambio (la firma
  `get($id)` choca con `BaseController::get()`), así que `/api/v1/tables`, `/orders`, `/products`
  responden 500 (con request_id). El gateway, la autenticación y `/health` y `/me` funcionan; falta
  rehacer esos controladores.
- **Correos automáticos** (bienvenida, fin de prueba, pago fallido, recuperar contraseña del portal).
- **Logo del ticket por restaurante:** `Configuración → Ticket` lista las imágenes de `assets/img`
  (incluye los logos de Kalli Jaguar). Falta poder subir el logo propio a `assets/img/t/{codigo}/`.
- **Límite de usuarios por plan:** existe `plans.max_users`, pero no se aplica todavía.
- **Términos, aviso de privacidad y verificación de correo** en el registro.
- **2FA** para el panel de administración (hoy: contraseña + límite de intentos + lista de IPs).
