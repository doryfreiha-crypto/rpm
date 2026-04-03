-- ============================================================
--  Task & Notification Engine — migration
--  Run once:  mysql -u root rpm_db < migrate_tasks.sql
-- ============================================================

USE rpm_db;

-- ──────────────────────────────────────────────────────────
-- TASKS  (to-do items for staff or patients)
-- ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS tasks (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    -- Content
    title        VARCHAR(255) NOT NULL,
    description  TEXT,
    category     VARCHAR(50)  NOT NULL DEFAULT 'general',
    -- general | medication | follow_up | lab | appointment | vitals | education | other

    -- Assignment
    assigned_to  INT UNSIGNED NOT NULL,          -- must be a users.id
    assigned_by  INT UNSIGNED NOT NULL,
    patient_id   INT UNSIGNED DEFAULT NULL,       -- optional patient context

    -- Scheduling
    due_at       DATETIME DEFAULT NULL,

    -- Properties
    priority     ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
    status       ENUM('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',

    -- Completion
    completed_at DATETIME DEFAULT NULL,
    completed_by INT UNSIGNED DEFAULT NULL,
    notes        TEXT,

    created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_assignee_status (assigned_to, status),
    INDEX idx_patient         (patient_id),
    INDEX idx_due             (due_at, status),

    FOREIGN KEY (assigned_to)  REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_by)  REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (patient_id)   REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (completed_by) REFERENCES users(id) ON DELETE SET NULL
);

-- ──────────────────────────────────────────────────────────
-- NOTIFICATION SCHEDULES  (timed / recurring outbound messages)
-- ──────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS notification_schedules (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    -- Content
    title               VARCHAR(255) NOT NULL,
    message             TEXT         NOT NULL,

    -- Targeting
    recipient_id        INT UNSIGNED NOT NULL,    -- who receives it
    patient_id          INT UNSIGNED DEFAULT NULL, -- optional patient context
    created_by          INT UNSIGNED NOT NULL,

    -- Delivery channels — JSON array e.g. ["message","email","sms"]
    channels            JSON         NOT NULL,

    -- First / next send time
    scheduled_at        DATETIME     NOT NULL,

    -- Recurrence
    recurrence          ENUM('none','daily','weekly','monthly','custom') NOT NULL DEFAULT 'none',
    recurrence_interval SMALLINT UNSIGNED DEFAULT 1,
    recurrence_unit     ENUM('day','week','month') DEFAULT 'day',
    recurrence_end      DATE DEFAULT NULL,        -- inclusive end date for recurrence

    -- State
    status              ENUM('active','paused','completed','cancelled') NOT NULL DEFAULT 'active',
    last_sent_at        DATETIME DEFAULT NULL,
    send_count          INT UNSIGNED DEFAULT 0,

    created_at          DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_recipient (recipient_id),
    INDEX idx_schedule  (status, scheduled_at),

    FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by)   REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (patient_id)   REFERENCES users(id) ON DELETE SET NULL
);
