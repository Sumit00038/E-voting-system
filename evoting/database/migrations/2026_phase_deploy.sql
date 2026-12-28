-- Admin second factor: encrypted TOTP secret and hashed one-time recovery codes.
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
