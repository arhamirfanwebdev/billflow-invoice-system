-- ============================================================
-- InvoiceFlow — Database Schema
-- MySQL 8.x
-- Run: mysql -u root -p invoiceflow < schema.sql
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET time_zone = '+00:00';

-- ── Database ────────────────────────────────────────────────
CREATE DATABASE IF NOT EXISTS `invoiceflow`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE `invoiceflow`;

-- ── 1. users ────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
  `id`                    INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `name`                  VARCHAR(150)    NOT NULL,
  `email`                 VARCHAR(255)    NOT NULL,
  `password`              VARCHAR(255)    NOT NULL,
  `plan`                  ENUM('free','pro','business') NOT NULL DEFAULT 'free',
  `ls_customer_id`        VARCHAR(100)    NULL DEFAULT NULL,
  `ls_subscription_id`    VARCHAR(100)    NULL DEFAULT NULL,
  `subscription_status`   VARCHAR(50)     NULL DEFAULT NULL,
  `subscription_ends_at`  DATETIME        NULL DEFAULT NULL,
  `created_at`            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_ls_subscription_id` (`ls_subscription_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 2. user_settings ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `user_settings` (
  `id`                    INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `user_id`               INT UNSIGNED    NOT NULL,
  `company_name`          VARCHAR(200)    NOT NULL DEFAULT '',
  `company_email`         VARCHAR(255)    NOT NULL DEFAULT '',
  `company_phone`         VARCHAR(50)     NOT NULL DEFAULT '',
  `company_address`       TEXT            NOT NULL DEFAULT '',
  `company_city`          VARCHAR(100)    NOT NULL DEFAULT '',
  `company_country`       VARCHAR(100)    NOT NULL DEFAULT '',
  `logo_path`             VARCHAR(500)    NULL DEFAULT NULL,
  `default_currency`      VARCHAR(10)     NOT NULL DEFAULT 'USD',
  `default_tax_rate`      DECIMAL(5,2)    NOT NULL DEFAULT 0.00,
  `default_payment_terms` TINYINT UNSIGNED NOT NULL DEFAULT 30,
  `invoice_prefix`        VARCHAR(20)     NOT NULL DEFAULT 'INV',
  `invoice_next_number`   INT UNSIGNED    NOT NULL DEFAULT 1001,
  `bank_name`             VARCHAR(150)    NOT NULL DEFAULT '',
  `bank_account`          VARCHAR(200)    NOT NULL DEFAULT '',
  `bank_iban`             VARCHAR(100)    NOT NULL DEFAULT '',
  `payoneer_email`        VARCHAR(255)    NOT NULL DEFAULT '',
  `footer_notes`          TEXT            NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_settings_user_id` (`user_id`),
  CONSTRAINT `fk_user_settings_user_id`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 3. clients ──────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `clients` (
  `id`         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED  NOT NULL,
  `name`       VARCHAR(150)  NOT NULL,
  `company`    VARCHAR(200)  NOT NULL DEFAULT '',
  `email`      VARCHAR(255)  NOT NULL DEFAULT '',
  `phone`      VARCHAR(50)   NOT NULL DEFAULT '',
  `address`    TEXT          NOT NULL DEFAULT '',
  `city`       VARCHAR(100)  NOT NULL DEFAULT '',
  `country`    VARCHAR(100)  NOT NULL DEFAULT '',
  `created_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_clients_user_id` (`user_id`),
  CONSTRAINT `fk_clients_user_id`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 4. invoices ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `invoices` (
  `id`              INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `user_id`         INT UNSIGNED    NOT NULL,
  `client_id`       INT UNSIGNED    NOT NULL,
  `invoice_number`  VARCHAR(50)     NOT NULL,
  `status`          ENUM('draft','sent','paid','overdue','cancelled') NOT NULL DEFAULT 'draft',
  `invoice_date`    DATE            NOT NULL,
  `due_date`        DATE            NOT NULL,
  `currency`        VARCHAR(10)     NOT NULL DEFAULT 'USD',
  `subtotal`        DECIMAL(15,2)   NOT NULL DEFAULT 0.00,
  `tax_rate`        DECIMAL(5,2)    NOT NULL DEFAULT 0.00,
  `tax_amount`      DECIMAL(15,2)   NOT NULL DEFAULT 0.00,
  `discount_type`   ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  `discount_value`  DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
  `discount_amount` DECIMAL(15,2)   NOT NULL DEFAULT 0.00,
  `total`           DECIMAL(15,2)   NOT NULL DEFAULT 0.00,
  `notes`           TEXT            NULL DEFAULT NULL,
  `payment_terms`   VARCHAR(100)    NOT NULL DEFAULT '30',
  `public_token`    VARCHAR(64)     NULL DEFAULT NULL,
  `created_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_invoices_public_token` (`public_token`),
  KEY `idx_invoices_user_id` (`user_id`),
  KEY `idx_invoices_client_id` (`client_id`),
  KEY `idx_invoices_status` (`status`),
  KEY `idx_invoices_due_date` (`due_date`),
  CONSTRAINT `fk_invoices_user_id`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_invoices_client_id`
    FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 5. invoice_items ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `invoice_items` (
  `id`          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `invoice_id`  INT UNSIGNED    NOT NULL,
  `description` TEXT            NOT NULL,
  `quantity`    DECIMAL(10,2)   NOT NULL DEFAULT 1.00,
  `unit_price`  DECIMAL(15,2)   NOT NULL DEFAULT 0.00,
  `total`       DECIMAL(15,2)   NOT NULL DEFAULT 0.00,
  `sort_order`  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_invoice_items_invoice_id` (`invoice_id`),
  CONSTRAINT `fk_invoice_items_invoice_id`
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 6. payments ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `payments` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `invoice_id`   INT UNSIGNED  NOT NULL,
  `amount`       DECIMAL(15,2) NOT NULL,
  `payment_date` DATE          NOT NULL,
  `method`       VARCHAR(100)  NOT NULL DEFAULT '',
  `reference`    VARCHAR(255)  NOT NULL DEFAULT '',
  `notes`        TEXT          NULL DEFAULT NULL,
  `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payments_invoice_id` (`invoice_id`),
  CONSTRAINT `fk_payments_invoice_id`
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── TRIGGER: auto-create user_settings on new user ──────────
DROP TRIGGER IF EXISTS `trg_after_user_insert`;

DELIMITER $$
CREATE TRIGGER `trg_after_user_insert`
AFTER INSERT ON `users`
FOR EACH ROW
BEGIN
  INSERT INTO `user_settings` (`user_id`) VALUES (NEW.`id`);
END$$
DELIMITER ;

SET FOREIGN_KEY_CHECKS = 1;

-- ── END OF SCHEMA ────────────────────────────────────────────
