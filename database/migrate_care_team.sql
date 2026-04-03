-- Migration: patient care team
-- Run once: php database/run_migration.php migrate_care_team.sql

CREATE TABLE IF NOT EXISTS patient_care_team (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id    INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    role_in_team  VARCHAR(80)  NOT NULL DEFAULT '',   -- e.g. "Primary Physician", "Attending Nurse"
    is_primary    TINYINT(1)   NOT NULL DEFAULT 0,    -- 1 = primary clinician for this patient
    assigned_by   INT UNSIGNED NULL,
    assigned_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notes         TEXT         NULL,

    UNIQUE  KEY uq_patient_user (patient_id, user_id),
    INDEX   idx_patient         (patient_id),
    INDEX   idx_user            (user_id),

    FOREIGN KEY (patient_id)  REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
