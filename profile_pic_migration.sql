-- ============================================================
--  SmartAttend Profile Picture Migration
--  Run in phpMyAdmin on smart_attendance_v2
-- ============================================================

ALTER TABLE `users`
    ADD COLUMN IF NOT EXISTS `profile_pic` VARCHAR(255) NULL DEFAULT NULL AFTER `name`;
