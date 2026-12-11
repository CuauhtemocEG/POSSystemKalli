-- ============================================================
-- Kalli POS SaaS — Base de datos de control (plano de control)
--
-- Vive en una BD NUEVA e independiente (SAAS_DB_NAME, por defecto
-- "kalli_saas"). Aquí están los clientes (restaurantes), planes,
-- suscripciones, pagos, llaves de API y la bitácora del API Gateway.
--
-- La operación de cada restaurante (mesas, órdenes, productos…)
-- vive en su propia BD, creada desde database/saas/tenant_schema.sql.
--
-- Instalación:  php scripts/saas_install.php
-- ============================================================

SET NAMES utf8mb4;

-- Planes comerciales (mismo producto, distinto periodo de cobro)
CREATE TABLE IF NOT EXISTS plans (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code                    VARCHAR(30)  NOT NULL,
  name                    VARCHAR(80)  NOT NULL,
  description             VARCHAR(255) NULL,
  interval_months         TINYINT UNSIGNED NOT NULL,
  price_cents             INT UNSIGNED NOT NULL,
  currency                CHAR(3)      NOT NULL DEFAULT 'MXN',
  api_rate_limit_per_min  INT UNSIGNED NOT NULL DEFAULT 120,
  max_users               INT UNSIGNED NULL,
  active                  TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order              TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at              TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_plans_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Restaurantes (tenants). status es el estado administrativo;
-- el acceso por pago lo decide la suscripción vigente.
CREATE TABLE IF NOT EXISTS tenants (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid           CHAR(36)     NOT NULL,
  slug           VARCHAR(40)  NOT NULL,
  business_name  VARCHAR(120) NOT NULL,
  db_name        VARCHAR(64)  NOT NULL,
  status         ENUM('provisioning','active','suspended','deleted') NOT NULL DEFAULT 'provisioning',
  suspended_reason VARCHAR(255) NULL,
  timezone       VARCHAR(64)  NOT NULL DEFAULT 'America/Mexico_City',
  signup_ip      VARCHAR(45)  NULL,
  signup_source  VARCHAR(60)  NULL,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tenants_uuid (uuid),
  UNIQUE KEY uq_tenants_slug (slug),
  UNIQUE KEY uq_tenants_db (db_name),
  KEY idx_tenants_status (status),
  KEY idx_tenants_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dueños: la cuenta que paga y administra la suscripción en el portal.
-- (Los meseros, cocineros, etc. viven en la BD del restaurante.)
CREATE TABLE IF NOT EXISTS owners (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id      INT UNSIGNED NOT NULL,
  name           VARCHAR(120) NOT NULL,
  email          VARCHAR(190) NOT NULL,
  phone          VARCHAR(30)  NULL,
  password_hash  VARCHAR(255) NOT NULL,
  last_login_at  TIMESTAMP    NULL,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_owners_email (email),
  KEY idx_owners_tenant (tenant_id),
  CONSTRAINT fk_owners_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Suscripciones: la fila más reciente de cada tenant es la vigente.
CREATE TABLE IF NOT EXISTS subscriptions (
  id                        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id                 INT UNSIGNED NOT NULL,
  plan_id                   INT UNSIGNED NULL,
  status                    ENUM('trialing','active','past_due','canceled','expired') NOT NULL,
  trial_ends_at             DATETIME NULL,
  current_period_start      DATETIME NULL,
  current_period_end        DATETIME NULL,
  cancel_at_period_end      TINYINT(1) NOT NULL DEFAULT 0,
  provider                  ENUM('stripe','sandbox','manual') NULL,
  provider_customer_id      VARCHAR(100) NULL,
  provider_subscription_id  VARCHAR(100) NULL,
  canceled_at               DATETIME NULL,
  created_at                TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at                TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_subs_tenant (tenant_id, id),
  KEY idx_subs_status (status),
  KEY idx_subs_provider_sub (provider_subscription_id),
  CONSTRAINT fk_subs_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
  CONSTRAINT fk_subs_plan   FOREIGN KEY (plan_id)   REFERENCES plans (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id        INT UNSIGNED NOT NULL,
  subscription_id  INT UNSIGNED NULL,
  plan_id          INT UNSIGNED NULL,
  amount_cents     INT UNSIGNED NOT NULL,
  currency         CHAR(3)      NOT NULL DEFAULT 'MXN',
  status           ENUM('pending','paid','failed','refunded') NOT NULL,
  provider         ENUM('stripe','sandbox','manual') NOT NULL,
  provider_ref     VARCHAR(120) NULL,
  period_start     DATETIME NULL,
  period_end       DATETIME NULL,
  notes            VARCHAR(255) NULL,
  paid_at          DATETIME NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payments_ref (provider, provider_ref),
  KEY idx_payments_tenant (tenant_id, created_at),
  KEY idx_payments_paid (status, paid_at),
  CONSTRAINT fk_payments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Eventos del proveedor de pagos (idempotencia de webhooks)
CREATE TABLE IF NOT EXISTS billing_events (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider      VARCHAR(20)  NOT NULL,
  event_id      VARCHAR(120) NOT NULL,
  type          VARCHAR(80)  NOT NULL,
  tenant_id     INT UNSIGNED NULL,
  payload       JSON NULL,
  processed_at  DATETIME NULL,
  error         VARCHAR(255) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_billing_event (provider, event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Llaves de API (solo se guarda el SHA-256; la llave completa se muestra una vez)
CREATE TABLE IF NOT EXISTS api_keys (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id           INT UNSIGNED NOT NULL,
  name                VARCHAR(80)  NOT NULL,
  prefix              VARCHAR(20)  NOT NULL,
  key_hash            CHAR(64)     NOT NULL,
  scopes              JSON NOT NULL,
  rate_limit_per_min  INT UNSIGNED NULL,
  allowed_ips         VARCHAR(500) NULL,
  last_used_at        DATETIME NULL,
  last_used_ip        VARCHAR(45) NULL,
  expires_at          DATETIME NULL,
  revoked_at          DATETIME NULL,
  created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_api_keys_hash (key_hash),
  KEY idx_api_keys_prefix (prefix),
  KEY idx_api_keys_tenant (tenant_id),
  CONSTRAINT fk_api_keys_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bitácora del API Gateway (una fila por petición)
CREATE TABLE IF NOT EXISTS api_request_logs (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id   VARCHAR(64)  NOT NULL,
  tenant_id    INT UNSIGNED NULL,
  api_key_id   INT UNSIGNED NULL,
  auth_type    VARCHAR(12)  NULL,
  method       VARCHAR(8)   NOT NULL,
  path         VARCHAR(255) NOT NULL,
  query        VARCHAR(500) NULL,
  status       SMALLINT UNSIGNED NOT NULL,
  duration_ms  INT UNSIGNED NOT NULL,
  bytes_out    INT UNSIGNED NOT NULL DEFAULT 0,
  ip           VARCHAR(45)  NULL,
  user_agent   VARCHAR(255) NULL,
  error_code   VARCHAR(60)  NULL,
  created_at   DATETIME(3)  NOT NULL,
  PRIMARY KEY (id),
  KEY idx_logs_created (created_at),
  KEY idx_logs_tenant (tenant_id, created_at),
  KEY idx_logs_status (status, created_at),
  KEY idx_logs_request (request_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Administradores de la plataforma (tu equipo)
CREATE TABLE IF NOT EXISTS platform_admins (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(120) NOT NULL,
  email          VARCHAR(190) NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  active         TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at  DATETIME NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Auditoría de acciones (altas, pagos, cambios manuales del admin…)
CREATE TABLE IF NOT EXISTS audit_log (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_type  ENUM('admin','owner','system','webhook') NOT NULL,
  actor_id    INT UNSIGNED NULL,
  tenant_id   INT UNSIGNED NULL,
  action      VARCHAR(80) NOT NULL,
  details     JSON NULL,
  ip          VARCHAR(45) NULL,
  request_id  VARCHAR(64) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_tenant (tenant_id, created_at),
  KEY idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Planes iniciales (precios en centavos, IVA incluido)
INSERT INTO plans (code, name, description, interval_months, price_cents, currency, api_rate_limit_per_min, max_users, sort_order) VALUES
  ('mensual',    'Mensual',    'Pago mes a mes, cancela cuando quieras',     1,  79900, 'MXN', 120, NULL, 1),
  ('trimestral', 'Trimestral', '10% de descuento: $719 al mes',              3, 215700, 'MXN', 180, NULL, 2),
  ('anual',      'Anual',      '20% de descuento: $639 al mes',             12, 766800, 'MXN', 300, NULL, 3)
ON DUPLICATE KEY UPDATE code = code;
