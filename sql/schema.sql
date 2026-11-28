-- =============================================================
-- Whoow Sabaw Glitch's Cafeteria — Ordering & POS System
-- MySQL 8 / MariaDB 10.6+ schema
-- =============================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS audit_logs, rate_limits, login_attempts, payments,
  order_item_components, order_items, orders, cart_item_components, cart_items,
  inventory, products, meal_components, menu_categories, student_profiles,
  users, roles, system_settings;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------- Roles (student / staff / manager) ----------
CREATE TABLE roles (
  code        VARCHAR(20)  PRIMARY KEY,
  label       VARCHAR(60)  NOT NULL,
  description VARCHAR(255) NULL
) ENGINE=InnoDB;

-- ---------- Users ----------
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_code     VARCHAR(20)  NOT NULL,
  email         VARCHAR(190) NOT NULL,
  full_name     VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NULL,            -- staff/manager only
  google_sub    VARCHAR(64)  NULL,            -- students only (Google account id)
  avatar_url    VARCHAR(500) NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at DATETIME     NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_google_sub (google_sub),
  KEY idx_users_role (role_code),
  CONSTRAINT fk_users_role FOREIGN KEY (role_code) REFERENCES roles(code)
) ENGINE=InnoDB;

-- ---------- Student profiles ----------
CREATE TABLE student_profiles (
  user_id        INT UNSIGNED PRIMARY KEY,
  student_number VARCHAR(20) NULL,             -- NULL only after retention purge
  registered_at  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  anonymized_at  DATETIME    NULL,
  UNIQUE KEY uq_student_number (student_number),
  CONSTRAINT fk_sp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Menu categories (MEALS / SNACKS / DRINKS only) ----------
CREATE TABLE menu_categories (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug        VARCHAR(30)  NOT NULL,
  name        VARCHAR(60)  NOT NULL,
  description VARCHAR(255) NULL,
  sort_order  INT          NOT NULL DEFAULT 0,
  is_active   TINYINT(1)   NOT NULL DEFAULT 1,
  UNIQUE KEY uq_cat_slug (slug)
) ENGINE=InnoDB;

-- ---------- Products ----------
CREATE TABLE products (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id      INT UNSIGNED  NOT NULL,
  name             VARCHAR(120)  NOT NULL,
  description      VARCHAR(500)  NULL,
  price            DECIMAL(10,2) NOT NULL,
  image_path       VARCHAR(255)  NULL,
  is_meal          TINYINT(1)    NOT NULL DEFAULT 0,   -- requires 2 ulam selections
  is_standard_meal TINYINT(1)    NOT NULL DEFAULT 0,   -- price locked to standard meal price
  is_available     TINYINT(1)    NOT NULL DEFAULT 1,
  is_featured      TINYINT(1)    NOT NULL DEFAULT 0,
  is_archived      TINYINT(1)    NOT NULL DEFAULT 0,   -- soft delete keeps order history intact
  sort_order       INT           NOT NULL DEFAULT 0,
  created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_products_cat (category_id, is_archived, is_available),
  CONSTRAINT fk_products_cat FOREIGN KEY (category_id) REFERENCES menu_categories(id),
  CONSTRAINT chk_price CHECK (price >= 0)
) ENGINE=InnoDB;

-- ---------- Inventory (NULL stock = not tracked / unlimited) ----------
CREATE TABLE inventory (
  product_id  INT UNSIGNED PRIMARY KEY,
  stock_qty   INT NULL,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_inv_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT chk_stock CHECK (stock_qty IS NULL OR stock_qty >= 0)
) ENGINE=InnoDB;

-- ---------- Meal components (ulam of the day) ----------
CREATE TABLE meal_components (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(120) NOT NULL,
  description  VARCHAR(255) NULL,
  image_path   VARCHAR(255) NULL,
  stock_qty    INT          NULL,               -- servings left; NULL = not tracked
  is_available TINYINT(1)   NOT NULL DEFAULT 1,
  is_archived  TINYINT(1)   NOT NULL DEFAULT 0,
  sort_order   INT          NOT NULL DEFAULT 0,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_comp_stock CHECK (stock_qty IS NULL OR stock_qty >= 0)
) ENGINE=InnoDB;

-- ---------- Server-side cart ----------
CREATE TABLE cart_items (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  product_id  INT UNSIGNED NOT NULL,
  qty         INT          NOT NULL DEFAULT 1,
  combo_key   VARCHAR(40)  NOT NULL DEFAULT '',  -- sorted ulam ids for meals, '' otherwise
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cart_line (user_id, product_id, combo_key),
  CONSTRAINT fk_cart_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_cart_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT chk_cart_qty CHECK (qty > 0)
) ENGINE=InnoDB;

CREATE TABLE cart_item_components (
  cart_item_id INT UNSIGNED NOT NULL,
  component_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (cart_item_id, component_id),
  CONSTRAINT fk_cic_item FOREIGN KEY (cart_item_id) REFERENCES cart_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_cic_comp FOREIGN KEY (component_id) REFERENCES meal_components(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Orders ----------
CREATE TABLE orders (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_code       VARCHAR(8)    NOT NULL,         -- e.g. A123 (unique per day)
  order_date       DATE          NOT NULL,
  user_id          INT UNSIGNED  NULL,             -- NULL after retention purge
  customer_name    VARCHAR(150)  NOT NULL,         -- snapshot at time of order
  student_number   VARCHAR(20)   NULL,             -- snapshot (nulled by retention purge)
  status           ENUM('NEW','READY','CLAIMED','CANCELLED','EXPIRED') NOT NULL DEFAULT 'NEW',
  total_amount     DECIMAL(10,2) NOT NULL,
  notes            VARCHAR(255)  NULL,
  idempotency_key  CHAR(36)      NOT NULL,         -- blocks duplicate submissions
  active_user_id   INT UNSIGNED  NULL,             -- = user_id while NEW/READY; enforces 1 active order
  expires_at       DATETIME      NOT NULL,
  ready_at         DATETIME      NULL,
  claimed_at       DATETIME      NULL,
  cancelled_at     DATETIME      NULL,
  expired_at       DATETIME      NULL,
  cancelled_by     INT UNSIGNED  NULL,
  cancel_source    ENUM('student','staff','manager') NULL,
  cancel_reason    VARCHAR(255)  NULL,
  handled_by       INT UNSIGNED  NULL,             -- staff who claimed
  stock_restored   TINYINT(1)    NOT NULL DEFAULT 0,
  created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_order_code_day (order_code, order_date),
  UNIQUE KEY uq_idempotency (idempotency_key),
  UNIQUE KEY uq_one_active_order (active_user_id),
  KEY idx_orders_status_exp (status, expires_at),
  KEY idx_orders_user (user_id, created_at),
  KEY idx_orders_created (created_at),
  CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_active_user FOREIGN KEY (active_user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_handled_by FOREIGN KEY (handled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Order lines keep a snapshot of product name + price (historical pricing)
CREATE TABLE order_items (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id     INT UNSIGNED  NOT NULL,
  product_id   INT UNSIGNED  NULL,
  product_name VARCHAR(120)  NOT NULL,
  category     VARCHAR(60)   NOT NULL,
  unit_price   DECIMAL(10,2) NOT NULL,
  qty          INT           NOT NULL,
  line_total   DECIMAL(10,2) NOT NULL,
  is_meal      TINYINT(1)    NOT NULL DEFAULT 0,
  KEY idx_oi_order (order_id),
  KEY idx_oi_product (product_id),
  CONSTRAINT fk_oi_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_oi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
  CONSTRAINT chk_oi_qty CHECK (qty > 0)
) ENGINE=InnoDB;

-- Selected ulam for every meal line (name snapshot kept)
CREATE TABLE order_item_components (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_item_id  INT UNSIGNED NOT NULL,
  component_id   INT UNSIGNED NULL,
  component_name VARCHAR(120) NOT NULL,
  KEY idx_oic_item (order_item_id),
  CONSTRAINT fk_oic_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_oic_comp FOREIGN KEY (component_id) REFERENCES meal_components(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Payments (cash at the counter only) ----------
CREATE TABLE payments (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id    INT UNSIGNED  NOT NULL,
  amount      DECIMAL(10,2) NOT NULL,
  method      ENUM('CASH_AT_COUNTER') NOT NULL DEFAULT 'CASH_AT_COUNTER',
  received_by INT UNSIGNED  NULL,
  received_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_payment_order (order_id),
  CONSTRAINT fk_pay_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_pay_staff FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Security support ----------
CREATE TABLE login_attempts (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email        VARCHAR(190) NOT NULL,
  ip_address   VARCHAR(45)  NOT NULL,
  success      TINYINT(1)   NOT NULL DEFAULT 0,
  attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_la_email (email, attempted_at),
  KEY idx_la_ip (ip_address, attempted_at)
) ENGINE=InnoDB;

CREATE TABLE rate_limits (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bucket     VARCHAR(120) NOT NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rl_bucket (bucket, created_at)
) ENGINE=InnoDB;

-- Audit trail (no FK on entity so entries survive deletions)
CREATE TABLE audit_logs (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NULL,
  user_email  VARCHAR(190) NULL,
  role_code   VARCHAR(20)  NULL,
  action      VARCHAR(60)  NOT NULL,
  entity_type VARCHAR(40)  NULL,
  entity_id   VARCHAR(40)  NULL,
  details     TEXT         NULL,   -- JSON
  ip_address  VARCHAR(45)  NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_action (action, created_at),
  KEY idx_audit_entity (entity_type, entity_id)
) ENGINE=InnoDB;

-- ---------- System settings (key/value) ----------
CREATE TABLE system_settings (
  setting_key   VARCHAR(80)  PRIMARY KEY,
  setting_value TEXT         NOT NULL,
  updated_by    INT UNSIGNED NULL,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
