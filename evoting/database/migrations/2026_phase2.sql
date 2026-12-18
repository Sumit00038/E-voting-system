-- ============================================
--  PHASE 2 MIGRATION (run once on an existing database)
--  Back up your database first:
--    mysqldump -u USER -p voting > voting_backup.sql
-- ============================================

USE `voting`;

-- 1. Users: add email (for password reset) and auth_version (to sign out sessions)
ALTER TABLE `users`
  ADD COLUMN `email` VARCHAR(190) DEFAULT NULL AFTER `mobile`,
  ADD COLUMN `auth_version` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `status`,
  ADD UNIQUE KEY `uq_users_email` (`email`);

-- Existing users have no email yet and cannot use password reset until an admin sets it:
--   UPDATE users SET email = 'user@example.com' WHERE mobile = '9876543210';

-- 2. WebAuthn credentials (new table, stores records from web-auth/webauthn-lib)
CREATE TABLE IF NOT EXISTS `webauthn_credentials` (
  `id`            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`       INT          NOT NULL,
  `credential_id` VARCHAR(512) NOT NULL,
  `data`          JSON         NOT NULL COMMENT 'Credential record serialized by web-auth/webauthn-lib',
  `label`         VARCHAR(100) DEFAULT 'Fingerprint',
  `created_at`    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  `last_used_at`  DATETIME     DEFAULT NULL,
  `revoked_at`    DATETIME     DEFAULT NULL,
  UNIQUE KEY `uq_credential_id` (`credential_id`),
  KEY `idx_wc_user_active` (`user_id`, `revoked_at`),
  CONSTRAINT `fk_wc_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. Login attempts (rate limiting / brute-force protection)
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id`           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `identifier`   VARCHAR(64)  NOT NULL,
  `ip_address`   VARCHAR(45)  NOT NULL,
  `attempted_at` DATETIME     NOT NULL,
  KEY `idx_login_identifier_time` (`identifier`, `attempted_at`),
  KEY `idx_login_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB;

-- 4. Generic fixed-window rate limits
CREATE TABLE IF NOT EXISTS `rate_limits` (
  `bucket`       VARCHAR(100) NOT NULL PRIMARY KEY,
  `attempts`     INT UNSIGNED NOT NULL DEFAULT 0,
  `window_start` DATETIME     NOT NULL
) ENGINE=InnoDB;

-- 5. Password resets (hashed single-use tokens)
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id`           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`      INT          NOT NULL,
  `token_hash`   CHAR(64)     NOT NULL,
  `expires_at`   DATETIME     NOT NULL,
  `used_at`      DATETIME     DEFAULT NULL,
  `requested_ip` VARCHAR(45)  DEFAULT NULL,
  `created_at`   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_reset_token_hash` (`token_hash`),
  KEY `idx_reset_user` (`user_id`),
  CONSTRAINT `fk_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6. Old custom WebAuthn data is no longer used.
--    Users must register their fingerprint again after this migration.
DROP TABLE IF EXISTS `webauthn_challenges`;
ALTER TABLE `users`
  DROP COLUMN `webauthn_id`,
  DROP COLUMN `webauthn_pubkey`,
  DROP COLUMN `webauthn_count`;
