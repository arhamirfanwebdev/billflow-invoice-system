-- ================================================================
-- Invoxa — schema_v2.sql  (Run AFTER schema.sql)
-- Migration: new tables + columns for advanced features
-- ================================================================

USE `invoiceflow`;

-- ── Add columns to invoices ──────────────────────────────────
ALTER TABLE `invoices`
  ADD COLUMN IF NOT EXISTS `stripe_session_id`     VARCHAR(200)  NULL DEFAULT NULL AFTER `public_token`,
  ADD COLUMN IF NOT EXISTS `stripe_payment_intent` VARCHAR(200)  NULL DEFAULT NULL AFTER `stripe_session_id`,
  ADD COLUMN IF NOT EXISTS `invoice_color`         VARCHAR(20)   NOT NULL DEFAULT '#4F46E5' AFTER `stripe_payment_intent`,
  ADD COLUMN IF NOT EXISTS `is_recurring`          TINYINT(1)    NOT NULL DEFAULT 0 AFTER `invoice_color`,
  ADD COLUMN IF NOT EXISTS `internal_notes`        TEXT          NULL DEFAULT NULL AFTER `is_recurring`,
  ADD COLUMN IF NOT EXISTS `paid_at`               DATETIME      NULL DEFAULT NULL AFTER `internal_notes`;

-- ── Add columns to user_settings ────────────────────────────
ALTER TABLE `user_settings`
  ADD COLUMN IF NOT EXISTS `paypal_me`       VARCHAR(100)  NOT NULL DEFAULT '' AFTER `payoneer_email`,
  ADD COLUMN IF NOT EXISTS `stripe_account`  VARCHAR(255)  NOT NULL DEFAULT '' AFTER `paypal_me`,
  ADD COLUMN IF NOT EXISTS `invoice_theme`   VARCHAR(20)   NOT NULL DEFAULT 'classic' AFTER `stripe_account`,
  ADD COLUMN IF NOT EXISTS `signature_path`  VARCHAR(500)  NULL DEFAULT NULL AFTER `invoice_theme`;

-- ── Add remember-me to users ─────────────────────────────────
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `remember_token`   VARCHAR(64)  NULL DEFAULT NULL AFTER `subscription_ends_at`,
  ADD COLUMN IF NOT EXISTS `remember_expires` DATETIME     NULL DEFAULT NULL AFTER `remember_token`;

-- ── New: activity_log ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `activity_log` (
  `id`          INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED   NOT NULL,
  `entity_type` VARCHAR(50)    NOT NULL DEFAULT '',
  `entity_id`   INT UNSIGNED   NULL DEFAULT NULL,
  `action`      VARCHAR(150)   NOT NULL,
  `details`     TEXT           NULL DEFAULT NULL,
  `ip_address`  VARCHAR(45)    NULL DEFAULT NULL,
  `created_at`  DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_activity_user_id` (`user_id`),
  KEY `idx_activity_entity`  (`entity_type`, `entity_id`),
  KEY `idx_activity_created` (`created_at`),
  CONSTRAINT `fk_activity_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── New: expenses ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `expenses` (
  `id`            INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `user_id`       INT UNSIGNED   NOT NULL,
  `client_id`     INT UNSIGNED   NULL DEFAULT NULL,
  `category`      VARCHAR(100)   NOT NULL DEFAULT 'General',
  `description`   TEXT           NOT NULL DEFAULT '',
  `amount`        DECIMAL(15,2)  NOT NULL DEFAULT 0.00,
  `currency`      VARCHAR(10)    NOT NULL DEFAULT 'USD',
  `expense_date`  DATE           NOT NULL,
  `receipt_path`  VARCHAR(500)   NULL DEFAULT NULL,
  `created_at`    DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_expenses_user_id`  (`user_id`),
  KEY `idx_expenses_date`     (`expense_date`),
  CONSTRAINT `fk_expenses_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_expenses_client`
    FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── New: invoice_views (track public link views) ──────────────
CREATE TABLE IF NOT EXISTS `invoice_views` (
  `id`          INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `invoice_id`  INT UNSIGNED   NOT NULL,
  `ip_address`  VARCHAR(45)    NULL DEFAULT NULL,
  `user_agent`  VARCHAR(500)   NULL DEFAULT NULL,
  `viewed_at`   DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_invoice_views_invoice_id` (`invoice_id`),
  CONSTRAINT `fk_invoice_views_invoice`
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── New: payment_requests (Stripe payment tracking) ───────────
CREATE TABLE IF NOT EXISTS `payment_requests` (
  `id`                  INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `invoice_id`          INT UNSIGNED   NOT NULL,
  `provider`            ENUM('stripe','paypal','manual') NOT NULL DEFAULT 'stripe',
  `session_id`          VARCHAR(255)   NULL DEFAULT NULL,
  `payment_intent_id`   VARCHAR(255)   NULL DEFAULT NULL,
  `amount`              DECIMAL(15,2)  NOT NULL,
  `currency`            VARCHAR(10)    NOT NULL DEFAULT 'USD',
  `status`              ENUM('pending','completed','failed','cancelled') NOT NULL DEFAULT 'pending',
  `paid_at`             DATETIME       NULL DEFAULT NULL,
  `created_at`          DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payment_requests_invoice_id` (`invoice_id`),
  KEY `idx_payment_requests_session_id` (`session_id`),
  CONSTRAINT `fk_payment_requests_invoice`
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── END MIGRATION ─────────────────────────────────────────────
