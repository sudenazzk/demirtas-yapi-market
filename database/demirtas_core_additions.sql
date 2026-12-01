-- Demirtas Yapı Market: core transaction tables
-- Run once after the existing database schema is available.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
  audit_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(80) NOT NULL,
  entity_id VARCHAR(80) NULL,
  old_value JSON NULL,
  new_value JSON NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_entity (entity_type, entity_id),
  INDEX idx_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_orders (
  order_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_no VARCHAR(40) NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  status ENUM('draft','pending_approval','approved','partially_shipped','shipped','cancelled') NOT NULL DEFAULT 'draft',
  order_date DATE NOT NULL,
  currency_code VARCHAR(3) NOT NULL DEFAULT 'TRY',
  subtotal DECIMAL(14,4) NOT NULL DEFAULT 0,
  discount_total DECIMAL(14,4) NOT NULL DEFAULT 0,
  vat_total DECIMAL(14,4) NOT NULL DEFAULT 0,
  grand_total DECIMAL(14,4) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_order_no (order_no),
  INDEX idx_order_account (account_id),
  INDEX idx_order_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_order_lines (
  line_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(14,4) NOT NULL,
  unit_price DECIMAL(14,4) NOT NULL,
  line_discount_percent DECIMAL(7,4) NOT NULL DEFAULT 0,
  vat_rate DECIMAL(7,4) NOT NULL,
  line_subtotal DECIMAL(14,4) NOT NULL,
  line_discount DECIMAL(14,4) NOT NULL,
  line_vat DECIMAL(14,4) NOT NULL,
  line_total DECIMAL(14,4) NOT NULL,
  shipped_quantity DECIMAL(14,4) NOT NULL DEFAULT 0,
  CONSTRAINT fk_order_lines_order FOREIGN KEY (order_id) REFERENCES sales_orders(order_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_invoices (
  invoice_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_no VARCHAR(40) NOT NULL,
  order_id BIGINT UNSIGNED NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  invoice_date DATE NOT NULL,
  due_date DATE NULL,
  currency_code VARCHAR(3) NOT NULL DEFAULT 'TRY',
  subtotal DECIMAL(14,4) NOT NULL DEFAULT 0,
  discount_total DECIMAL(14,4) NOT NULL DEFAULT 0,
  vat_total DECIMAL(14,4) NOT NULL DEFAULT 0,
  grand_total DECIMAL(14,4) NOT NULL DEFAULT 0,
  status ENUM('draft','issued','paid','partially_paid','cancelled') NOT NULL DEFAULT 'issued',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_invoice_no (invoice_no),
  INDEX idx_invoice_account (account_id),
  INDEX idx_invoice_due (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_invoice_lines (
  line_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(14,4) NOT NULL,
  unit_price DECIMAL(14,4) NOT NULL,
  line_discount_percent DECIMAL(7,4) NOT NULL DEFAULT 0,
  vat_rate DECIMAL(7,4) NOT NULL,
  line_subtotal DECIMAL(14,4) NOT NULL,
  line_discount DECIMAL(14,4) NOT NULL,
  line_vat DECIMAL(14,4) NOT NULL,
  line_total DECIMAL(14,4) NOT NULL,
  CONSTRAINT fk_invoice_lines_invoice FOREIGN KEY (invoice_id) REFERENCES sales_invoices(invoice_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payments (
  payment_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  invoice_id BIGINT UNSIGNED NULL,
  payment_method ENUM('cash','eft','credit_card','check') NOT NULL,
  amount DECIMAL(14,4) NOT NULL,
  currency_code VARCHAR(3) NOT NULL DEFAULT 'TRY',
  payment_date DATE NOT NULL,
  due_date DATE NULL,
  reference_no VARCHAR(80) NULL,
  status ENUM('received','pending','cleared','bounced','cancelled') NOT NULL DEFAULT 'received',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_payment_account (account_id),
  INDEX idx_payment_due (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
