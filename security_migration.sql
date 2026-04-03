-- ============================================================
--  SmartAttend Security Tables Migration
--  Run this in phpMyAdmin on smart_attendance_v2 database
-- ============================================================

-- 1. Login attempt tracking (brute force + lockout)
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id`         INT(11)      NOT NULL AUTO_INCREMENT,
    `email`      VARCHAR(100) NOT NULL,
    `ip_address` VARCHAR(45)  NOT NULL,
    `attempted_at` TIMESTAMP  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `success`    TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    INDEX `idx_email`      (`email`),
    INDEX `idx_ip`         (`ip_address`),
    INDEX `idx_attempted`  (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. Account lockout table
CREATE TABLE IF NOT EXISTS `account_lockouts` (
    `id`          INT(11)      NOT NULL AUTO_INCREMENT,
    `email`       VARCHAR(100) NOT NULL,
    `ip_address`  VARCHAR(45)  NOT NULL,
    `locked_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `unlock_at`   TIMESTAMP    NOT NULL,
    `reason`      VARCHAR(255) DEFAULT 'Too many failed login attempts',
    PRIMARY KEY (`id`),
    INDEX `idx_email`  (`email`),
    INDEX `idx_unlock` (`unlock_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. Detailed security event log (IP + device info)
CREATE TABLE IF NOT EXISTS `security_logs` (
    `id`          INT(11)       NOT NULL AUTO_INCREMENT,
    `user_id`     INT(11)       DEFAULT NULL,
    `email`       VARCHAR(100)  DEFAULT NULL,
    `event`       ENUM(
                    'login_success',
                    'login_failed',
                    'account_locked',
                    'session_expired',
                    'csrf_violation',
                    'unauthorized_access',
                    'logout',
                    'password_changed'
                  ) NOT NULL,
    `ip_address`  VARCHAR(45)   NOT NULL,
    `user_agent`  VARCHAR(512)  DEFAULT NULL,
    `details`     TEXT          DEFAULT NULL,
    `created_at`  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_user`    (`user_id`),
    INDEX `idx_event`   (`event`),
    INDEX `idx_ip`      (`ip_address`),
    INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 4. Add last_activity column to track session timeout (if not exists)
ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `is_locked`   TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `locked_until` TIMESTAMP   NULL DEFAULT NULL;
