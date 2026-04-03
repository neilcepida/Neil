-- ============================================================
--  SmartAttend SMS OTP Migration
--  Run this in phpMyAdmin on smart_attendance_v2
-- ============================================================

-- Add phone number to users table
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `phone` VARCHAR(20) NULL DEFAULT NULL AFTER `email`;

-- OTP table (reuse if already exists, or create)
CREATE TABLE IF NOT EXISTS `otp_codes` (
    `id`          INT(11)      NOT NULL AUTO_INCREMENT,
    `user_id`     INT(11)      NOT NULL,
    `email`       VARCHAR(100) NOT NULL,
    `otp_code`    VARCHAR(10)  NOT NULL,
    `expires_at`  DATETIME     NOT NULL,
    `used`        TINYINT(1)   NOT NULL DEFAULT 0,
    `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_user`    (`user_id`),
    INDEX `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Add 2FA columns to users if not yet there
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `two_fa_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS `is_locked`      TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `locked_until`   DATETIME   NULL DEFAULT NULL;
