-- Optional: the system adds this column by itself the first time it is needed.
ALTER TABLE branches ADD COLUMN qr_token VARCHAR(32) DEFAULT NULL;
