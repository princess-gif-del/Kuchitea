-- Run once on an existing database (phpMyAdmin > kuchi_tea > SQL) to use the sticker card picture on slide 3.
ALTER TABLE slides MODIFY visual ENUM('logo','cup','card') NOT NULL DEFAULT 'cup';
UPDATE slides SET visual='card', cta_text='' WHERE title='Collect stickers, get a free drink.';
