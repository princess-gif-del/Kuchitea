-- Ku Chí Tea Café Ordering and Sales Management System — database schema
-- No customer accounts: customers order as guests and follow an order with its tracking number (orders.track_code).
SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS identity_verifications;
DROP TABLE IF EXISTS order_item_addons;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS slides;
DROP TABLE IF EXISTS branch_product_off;
DROP TABLE IF EXISTS branch_products;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS branches;
SET FOREIGN_KEY_CHECKS=1;

CREATE TABLE branches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  address VARCHAR(200) NOT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  hours VARCHAR(60) DEFAULT '10:00 AM – 9:00 PM',
  lat DECIMAL(9,6) DEFAULT NULL,
  lng DECIMAL(9,6) DEFAULT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('staff','admin','owner') NOT NULL DEFAULT 'staff',
  branch_id INT DEFAULT NULL,
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login DATETIME DEFAULT NULL,
  face_data TEXT DEFAULT NULL,
  face_enrolled_at DATETIME DEFAULT NULL,
  id_verified TINYINT(1) NOT NULL DEFAULT 0,
  id_type VARCHAR(12) DEFAULT NULL,
  id_verified_at DATETIME DEFAULT NULL,
  id_verification_id INT DEFAULT NULL,
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(120) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (email, created_at)
) ENGINE=InnoDB;

CREATE TABLE categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL,
  is_drink TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category_id INT DEFAULT NULL,
  name VARCHAR(80) NOT NULL,
  description VARCHAR(200) DEFAULT NULL,
  price DECIMAL(8,2) NOT NULL,
  sizes VARCHAR(120) DEFAULT NULL,
  tone CHAR(7) NOT NULL DEFAULT '#8a5a3b',
  image VARCHAR(120) DEFAULT NULL,
  featured TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  branch_id INT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- A branch administrator's own settings for a SHARED menu item: own price and/or hidden at that branch only
CREATE TABLE branch_products (
  branch_id INT NOT NULL,
  product_id INT NOT NULL,
  price DECIMAL(8,2) DEFAULT NULL,
  hidden TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (branch_id, product_id),
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- A row here means the product is SOLD OUT at that branch (no row = available)
CREATE TABLE branch_product_off (
  branch_id INT NOT NULL,
  product_id INT NOT NULL,
  PRIMARY KEY (branch_id, product_id),
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE slides (
  id INT AUTO_INCREMENT PRIMARY KEY,
  badge VARCHAR(30) DEFAULT NULL,
  title VARCHAR(100) NOT NULL,
  subtitle VARCHAR(300) DEFAULT NULL,
  vision VARCHAR(300) DEFAULT NULL,
  cta_text VARCHAR(30) DEFAULT 'Order now',
  cta_link VARCHAR(120) DEFAULT '#branches',
  visual ENUM('logo','cup','card') NOT NULL DEFAULT 'cup',
  tone CHAR(7) NOT NULL DEFAULT '#8a5a3b',
  sort INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- paid_at (orders) = staff accepted the paid order, the queue starts here. started_at = crew started preparing.
-- track_code = the tracking number the customer uses to follow an order (e.g. K7M2-9QXH); customer_name is optional
CREATE TABLE orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_no VARCHAR(30) NOT NULL UNIQUE,
  track_code VARCHAR(12) NOT NULL UNIQUE,
  customer_name VARCHAR(60) DEFAULT NULL,
  branch_id INT NOT NULL,
  queue_no INT NOT NULL,
  status ENUM('pending','accepted','preparing','ready','completed','cancelled') NOT NULL DEFAULT 'pending',
  subtotal DECIMAL(9,2) NOT NULL,
  discount DECIMAL(9,2) NOT NULL DEFAULT 0,
  total DECIMAL(9,2) NOT NULL,
  notes VARCHAR(200) DEFAULT NULL,
  paid_at DATETIME DEFAULT NULL,
  started_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME DEFAULT NULL,
  FOREIGN KEY (branch_id) REFERENCES branches(id),
  INDEX (status, completed_at),
  INDEX (branch_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  product_id INT DEFAULT NULL,
  name VARCHAR(80) NOT NULL,
  options VARCHAR(80) DEFAULT NULL,
  price DECIMAL(8,2) NOT NULL,
  qty INT NOT NULL DEFAULT 1,
  is_drink TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE order_item_addons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_item_id INT NOT NULL,
  name VARCHAR(80) NOT NULL,
  price DECIMAL(8,2) NOT NULL,
  qty INT NOT NULL DEFAULT 1,
  FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE activity_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT DEFAULT NULL,
  user_name VARCHAR(80) NOT NULL,
  role VARCHAR(20) NOT NULL,
  action VARCHAR(40) NOT NULL,
  details VARCHAR(255) DEFAULT NULL,
  ip VARCHAR(45) DEFAULT NULL,
  branch_id INT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (created_at), INDEX (action), INDEX (branch_id, created_at)
) ENGINE=InnoDB;

-- Identity verification of staff, admin and owner (Valid ID + Face Recognition). Only masked data is stored, no photos.
CREATE TABLE identity_verifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  status ENUM('started','scan_failed','face_failed','verified','cancelled') NOT NULL DEFAULT 'started',
  stage VARCHAR(12) NOT NULL DEFAULT 'upload',
  id_type VARCHAR(12) NOT NULL,
  full_name VARCHAR(120) NULL,
  birth_date DATE NULL,
  age TINYINT UNSIGNED NULL,
  address VARCHAR(255) NULL,
  id_number_masked VARCHAR(32) NULL,
  id_number_hash CHAR(64) NULL,
  expiry_date DATE NULL,
  ocr_confidence DECIMAL(5,2) NULL,
  face_distance DECIMAL(6,4) NULL,
  face_match TINYINT(1) NOT NULL DEFAULT 0,
  scan_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  face_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  user_edited TINYINT(1) NOT NULL DEFAULT 0,
  fail_reason VARCHAR(160) NULL,
  consent_at DATETIME NOT NULL,
  ip VARCHAR(45) NULL,
  user_agent VARCHAR(200) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  INDEX idx_idv_status (status),
  INDEX idx_idv_created (created_at),
  INDEX idx_idv_hash (id_number_hash),
  INDEX idx_idv_user (user_id)
) ENGINE=InnoDB;
