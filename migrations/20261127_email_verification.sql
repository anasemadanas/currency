-- Apply once to an existing database before deploying registration code.
-- Adds verification state without removing or changing existing users/conversions.
ALTER TABLE users
    ADD COLUMN email_verified_at DATETIME NULL DEFAULT NULL,
    ADD COLUMN verification_token_hash CHAR(64) NULL DEFAULT NULL,
    ADD COLUMN verification_expires DATETIME NULL DEFAULT NULL,
    ADD INDEX idx_email_verification_token_hash (verification_token_hash);

-- Existing accounts (including administrators) predate verification and remain usable.
UPDATE users
SET email_verified_at = created_at
WHERE email_verified_at IS NULL;
