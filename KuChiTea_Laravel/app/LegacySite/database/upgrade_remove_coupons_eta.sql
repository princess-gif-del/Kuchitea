-- Only for a database you ALREADY installed and want to keep (otherwise just run install.php?reset=1).
-- Run in phpMyAdmin > your database (see DB_NAME in config.php) > SQL.
-- Removes coupons and the estimated waiting time, and replaces the Promo slide on the home page with the sticker card.
-- Old orders keep their discount amounts so past sales reports stay correct; the new code simply ignores them.

-- 1) Coupons are gone
DROP TABLE IF EXISTS coupons;
ALTER TABLE orders DROP COLUMN coupon_code;

-- 2) Prep time was only used for the estimated waiting time
ALTER TABLE products DROP COLUMN prep_min;

-- 3) Home page promo slide -> sticker card
UPDATE slides
SET title = 'Collect stickers, get a free drink.',
    subtitle = 'Ask the cashier for a sticker card. Once it is full, you get one free drink. No account needed.'
WHERE badge = 'Promo';
