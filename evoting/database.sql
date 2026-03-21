-- ============================================
--  E-VOTING SYSTEM  |  Full Database Schema
-- ============================================

CREATE DATABASE IF NOT EXISTS `voting` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `voting`;

-- ─── USERS ───────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
  `id`              INT AUTO_INCREMENT PRIMARY KEY,
  `name`            VARCHAR(100)  NOT NULL,
  `mobile`          VARCHAR(15)   NOT NULL UNIQUE,
  `password`        VARCHAR(255)  NOT NULL,
  `address`         TEXT,
  `photo`           VARCHAR(255)  DEFAULT 'default.png',
  `role`            TINYINT(1)    NOT NULL COMMENT '1=Voter, 2=Group/Admin',
  `status`          TINYINT(1)    DEFAULT 0 COMMENT '0=Pending, 1=Approved, 2=Rejected',
  `has_voted`       TINYINT(1)    DEFAULT 0,
  `webauthn_id`     VARCHAR(255)  DEFAULT NULL COMMENT 'WebAuthn credential ID (base64)',
  `webauthn_pubkey` TEXT          DEFAULT NULL COMMENT 'COSE public key',
  `webauthn_count`  INT           DEFAULT 0    COMMENT 'Sign counter for replay protection',
  `created_at`      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP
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

-- ─── WEBAUTHN CHALLENGES (temp store) ─────────
CREATE TABLE IF NOT EXISTS `webauthn_challenges` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `user_id`    INT          NOT NULL,
  `challenge`  VARCHAR(512) NOT NULL,
  `type`       ENUM('register','authenticate') NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_user_challenge` (`user_id`, `type`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─── SEED: Sample Election ─────────────────────
INSERT INTO `elections` (`title`, `description`, `start_time`, `end_time`, `status`)
VALUES (
  'Student Council Election 2025',
  'Annual election for student council representatives.',
  NOW(),
  DATE_ADD(NOW(), INTERVAL 7 DAY),
  1
);
