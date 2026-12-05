-- Only for a database you ALREADY installed and want to keep (otherwise just run install.php?reset=1).
-- Run in phpMyAdmin > your database (see DB_NAME in config.php) > SQL. Adds what "one administrator per branch" needs.
ALTER TABLE products ADD COLUMN image VARCHAR(120) DEFAULT NULL;
ALTER TABLE products ADD COLUMN branch_id INT DEFAULT NULL, ADD FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE;
ALTER TABLE slides   ADD COLUMN vision VARCHAR(300) DEFAULT NULL, MODIFY subtitle VARCHAR(300) DEFAULT NULL;
ALTER TABLE activity_logs ADD COLUMN branch_id INT DEFAULT NULL, ADD INDEX (branch_id, created_at);
CREATE TABLE branch_products (
  branch_id INT NOT NULL, product_id INT NOT NULL, price DECIMAL(8,2) DEFAULT NULL, hidden TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (branch_id, product_id),
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;
-- Give every existing log line the branch of the person who did it
UPDATE activity_logs l JOIN users u ON u.id=l.user_id SET l.branch_id=u.branch_id WHERE l.branch_id IS NULL;
-- IMPORTANT: every admin account needs a branch, e.g.  UPDATE users SET branch_id=1 WHERE email='adminbauan@kuchitea.cafe';