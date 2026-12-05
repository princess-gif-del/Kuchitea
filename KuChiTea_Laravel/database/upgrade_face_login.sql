-- Identity verification + face recognition for staff / admin / owner accounts.
-- Run once in phpMyAdmin on an existing database. (The site also adds these columns automatically
-- the first time a staff/admin/owner signs in, so this file is optional.)
ALTER TABLE users
  ADD COLUMN face_data TEXT NULL,
  ADD COLUMN face_enrolled_at DATETIME NULL,
  ADD COLUMN id_verified TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN id_type VARCHAR(12) NULL,
  ADD COLUMN id_verified_at DATETIME NULL,
  ADD COLUMN id_verification_id INT NULL;

-- Only if the table identity_verifications already exists from the old customer version:
ALTER TABLE identity_verifications
  ADD COLUMN user_id INT NULL AFTER id,
  ADD INDEX idx_idv_user (user_id);

-- To make one person do the identity verification again (new ID, new face):
-- UPDATE users SET face_data=NULL, face_enrolled_at=NULL, id_verified=0, id_type=NULL, id_verified_at=NULL WHERE email='owner@kuchitea.test';
