-- Run once on an existing database (phpMyAdmin > kuchi_tea > SQL) to use the shorter slide text.
UPDATE slides SET subtitle='Ask the cashier for a sticker card. Fill it up, get one free drink.'
 WHERE title='Collect stickers, get a free drink.';
