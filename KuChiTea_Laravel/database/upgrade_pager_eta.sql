-- Only for a database you ALREADY installed (otherwise run install.php?reset=1).
-- Adds: paid_at/started_at on orders (the queue starts when the cashier records the payment).
ALTER TABLE orders
  ADD COLUMN paid_at DATETIME DEFAULT NULL AFTER notes,
  ADD COLUMN started_at DATETIME DEFAULT NULL AFTER paid_at;

-- Orders that were already accepted before this upgrade count as paid
UPDATE orders SET paid_at = created_at WHERE status IN ('accepted','preparing','ready','completed') AND paid_at IS NULL;
