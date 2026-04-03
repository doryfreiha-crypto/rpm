-- ============================================================
--  Add custom_data column to care_enrollment_items
--  Stores type-specific settings for practitioner-added items
-- ============================================================
USE rpm_db;

ALTER TABLE care_enrollment_items
    ADD COLUMN IF NOT EXISTS custom_data JSON DEFAULT NULL
        COMMENT 'Type-specific fields for manually-added care plan items (task priority, channels, etc.)';
