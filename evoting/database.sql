-- ============================================
--  E-VOTING SYSTEM  |  Full Database Schema
--  Fresh install. For existing databases use database/migrations/2026_phase2.sql
-- ============================================

CREATE DATABASE IF NOT EXISTS `voting` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `voting`;

-- ─── USERS ───────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
  `id`              INT AUTO_INCREMENT PRIMARY KEY,
  `name`            VARCHAR(100)  NOT NULL,
  `mobile`          VARCHAR(15)   NOT NULL UNIQUE,
  `email`           VARCHAR(190)  NOT NULL,
  `password`        VARCHAR(255)  NOT NULL,
  `address`         TEXT,
  `photo`           VARCHAR(255)  DEFAULT 'default.png',
  `role`            TINYINT(1)    NOT NULL COMMENT '1=Voter, 2=Group/Admin',
  `status`          TINYINT(1)    DEFAULT 0 COMMENT '0=Pending, 1=Approved, 2=Rejected',
  `auth_version`    INT UNSIGNED  NOT NULL DEFAULT 0 COMMENT 'Bumped to sign out all sessions',
  `created_at`      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB;

-- ─── WEBAUTHN CREDENTIALS (one row per registered fingerprint/passkey) ──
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

-- ─── ADMIN SECOND FACTOR ───────────────────
CREATE TABLE IF NOT EXISTS `admin_mfa` (
  `user_id`        INT          NOT NULL PRIMARY KEY,
  `secret_enc`     VARCHAR(255) NOT NULL COMMENT 'TOTP secret encrypted with APP_KEY (AES-256-GCM)',
  `last_totp_step` BIGINT       DEFAULT NULL COMMENT 'Last accepted time step; blocks replay',
  `enabled_at`     TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_admin_mfa_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `admin_recovery_codes` (
  `id`         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`    INT          NOT NULL,
  `code_hash`  VARCHAR(255) NOT NULL,
  `used_at`    DATETIME     DEFAULT NULL,
  `created_at` TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_admin_recovery_user` (`user_id`, `used_at`),
  CONSTRAINT `fk_admin_recovery_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─── GROUPS (Election Groups / Parties) ──────
CREATE TABLE IF NOT EXISTS `groups` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `name`        VARCHAR(100) NOT NULL,
  `symbol`      VARCHAR(255) DEFAULT NULL COMMENT 'Party symbol image',
  `description` TEXT,
  `admin_id`    INT          NOT NULL COMMENT 'FK → users.id (role=2)',
  `created_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`admin_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─── ELECTIONS ────────────────────────────────
CREATE TABLE IF NOT EXISTS `elections` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `title`       VARCHAR(200) NOT NULL,
  `description` TEXT,
  `start_time`  DATETIME     NOT NULL,
  `end_time`    DATETIME     NOT NULL,
  `status`      TINYINT(1)   DEFAULT 0 COMMENT '0=Upcoming, 1=Active, 2=Closed',
  `created_at`  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ─── CANDIDATES ───────────────────────────────
CREATE TABLE IF NOT EXISTS `candidates` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `name`        VARCHAR(100) NOT NULL,
  `photo`       VARCHAR(255) DEFAULT 'default.png',
  `group_id`    INT          DEFAULT NULL,
  `election_id` INT          NOT NULL,
  `manifesto`   TEXT,
  `vote_count`  INT          DEFAULT 0,
  FOREIGN KEY (`group_id`)    REFERENCES `groups`(`id`)    ON DELETE SET NULL,
  FOREIGN KEY (`election_id`) REFERENCES `elections`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─── VOTES ────────────────────────────────────
-- NOTE: This table links voter and candidate in one row. Ballot secrecy requires
-- the Phase 5 architecture change; do not claim ballots are secret yet.
CREATE TABLE IF NOT EXISTS `votes` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `voter_id`     INT      NOT NULL,
  `candidate_id` INT      NOT NULL,
  `election_id`  INT      NOT NULL,
  `voted_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_vote` (`voter_id`, `election_id`),
  FOREIGN KEY (`voter_id`)     REFERENCES `users`(`id`)      ON DELETE CASCADE,
  FOREIGN KEY (`candidate_id`) REFERENCES `candidates`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`election_id`)  REFERENCES `elections`(`id`)  ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─── LOGIN ATTEMPTS (brute-force protection) ──
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id`           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `identifier`   VARCHAR(64)  NOT NULL COMMENT 'Mobile number used',
  `ip_address`   VARCHAR(45)  NOT NULL,
  `attempted_at` DATETIME     NOT NULL,
  KEY `idx_login_identifier_time` (`identifier`, `attempted_at`),
  KEY `idx_login_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB;

-- ─── RATE LIMITS (fixed window counters) ──────
CREATE TABLE IF NOT EXISTS `rate_limits` (
  `bucket`       VARCHAR(100) NOT NULL PRIMARY KEY,
  `attempts`     INT UNSIGNED NOT NULL DEFAULT 0,
  `window_start` DATETIME     NOT NULL
) ENGINE=InnoDB;

-- ─── PASSWORD RESETS (only a hash of the token is stored) ──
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

-- ─── SEED: Sample Election ─────────────────────
INSERT INTO `elections` (`title`, `description`, `start_time`, `end_time`, `status`)
VALUES (
  'Student Council Election 2025',
  'Annual election for student council representatives.',
  DATE_SUB(NOW(), INTERVAL 30 DAY),
  DATE_ADD(NOW(), INTERVAL 7 DAY),
  1
);
