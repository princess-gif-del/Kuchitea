-- Only for a database you ALREADY installed and want to keep (otherwise just run install.php?reset=1).
-- Run in phpMyAdmin > your database (see DB_NAME in config.php) > SQL.
-- Switches the system to "no customer accounts": orders get a tracking number instead.
-- The old columns (orders.user_id, reward_discount, used_free_drink, users.stickers ...) are left
-- in place on purpose; the new code ignores them, so nothing can break. Run the statements in this order.

-- 1) New columns on orders
ALTER TABLE orders
  ADD COLUMN track_code VARCHAR(12) DEFAULT NULL AFTER order_no,
  ADD COLUMN customer_name VARCHAR(60) DEFAULT NULL AFTER track_code;

-- 2) Keep the name of the customer on their old orders
UPDATE orders o JOIN users u ON u.id = o.user_id SET o.customer_name = LEFT(u.name, 60);

-- 3) Give every existing order a tracking number (letters/digits, format XXXX-XXXX)
UPDATE orders
SET track_code = CONCAT(
  UPPER(SUBSTRING(MD5(CONCAT(id, '-a-', RAND())), 1, 4)), '-',
  UPPER(SUBSTRING(MD5(CONCAT(id, '-b-', RAND())), 1, 4))
)
WHERE track_code IS NULL;

ALTER TABLE orders MODIFY track_code VARCHAR(12) NOT NULL, ADD UNIQUE KEY uq_orders_track_code (track_code);

-- 4) Remove the customer accounts and the email-code tables (orders.user_id is set to NULL automatically)
DELETE FROM users WHERE role = 'customer';
DROP TABLE IF EXISTS email_verifications;
DROP TABLE IF EXISTS mail_outbox;

-- 5) Replace the sticker "Rewards" slide on the home page
UPDATE slides
SET badge = 'Promo', title = 'Collect stickers, get a free drink.',
    subtitle = 'Ask the cashier for a sticker card. Once it is full, you get one free drink. No account needed.',
    cta_text = 'Order now', cta_link = '#branches', visual = 'cup'
WHERE visual = 'stickers';
