-- ============================================================
--  Care Protocol Engine — migration
-- ============================================================
USE rpm_db;

-- ── Protocol templates (admin-configured) ─────────────────────────────────
CREATE TABLE IF NOT EXISTS care_protocols (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(255) NOT NULL,
    description   TEXT,
    condition     VARCHAR(100) NOT NULL DEFAULT '*',
    -- matches patient_profiles.conditions values, or '*' for all
    -- e.g. 'hypertension', 'diabetes', 'post_surgery', 'elderly_care', '*'
    duration_days INT UNSIGNED DEFAULT NULL,  -- NULL = open-ended
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    created_by    INT UNSIGNED,
    created_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

-- ── Individual steps within a protocol ────────────────────────────────────
CREATE TABLE IF NOT EXISTS care_protocol_steps (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    protocol_id     INT UNSIGNED NOT NULL,
    step_order      SMALLINT UNSIGNED NOT NULL DEFAULT 0,

    -- What this step creates
    type            ENUM('task','notification','visit','questionnaire') NOT NULL,
    title           VARCHAR(255) NOT NULL,
    content         TEXT,           -- description/body

    -- Timing: days after enrollment start_date
    trigger_day     INT NOT NULL DEFAULT 0,

    -- Optional recurrence
    recurrence      ENUM('none','daily','weekly','monthly') NOT NULL DEFAULT 'none',
    recurrence_interval SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    recurrence_end_day  INT DEFAULT NULL, -- relative to start_date; NULL = protocol end

    -- Task fields
    category        VARCHAR(50)  NOT NULL DEFAULT 'general',
    priority        ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
    assign_to_role  ENUM('patient','doctor','nurse','ma') NOT NULL DEFAULT 'patient',

    -- Notification fields
    channels        JSON DEFAULT NULL,  -- ["message","email","sms"]

    -- Visit fields
    visit_type      ENUM('in_person','video','phone') NOT NULL DEFAULT 'in_person',
    duration_min    SMALLINT UNSIGNED NOT NULL DEFAULT 30,

    -- Questionnaire fields
    questionnaire_id INT UNSIGNED DEFAULT NULL,
    -- references questionnaire_protocols.id

    created_at      DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (protocol_id) REFERENCES care_protocols(id) ON DELETE CASCADE
);

-- ── Patient enrollment in a care protocol ─────────────────────────────────
CREATE TABLE IF NOT EXISTS care_enrollments (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id   INT UNSIGNED NOT NULL,
    protocol_id  INT UNSIGNED NOT NULL,
    enrolled_by  INT UNSIGNED NOT NULL,
    start_date   DATE NOT NULL,     -- day 0 anchor for all step offsets

    status       ENUM('active','paused','completed','cancelled') NOT NULL DEFAULT 'active',
    paused_at    DATETIME DEFAULT NULL,
    completed_at DATETIME DEFAULT NULL,
    notes        TEXT,

    created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_patient  (patient_id),
    INDEX idx_protocol (protocol_id),

    FOREIGN KEY (patient_id)  REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (protocol_id) REFERENCES care_protocols(id),
    FOREIGN KEY (enrolled_by) REFERENCES users(id)
);

-- ── Every item generated from an enrollment ───────────────────────────────
CREATE TABLE IF NOT EXISTS care_enrollment_items (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    enrollment_id       INT UNSIGNED NOT NULL,
    step_id             INT UNSIGNED DEFAULT NULL, -- NULL if added manually

    item_type           ENUM('task','notification','visit','questionnaire') NOT NULL,
    item_id             INT UNSIGNED DEFAULT NULL, -- FK into tasks/notification_schedules/appointments

    title               VARCHAR(255) NOT NULL,
    scheduled_for       DATETIME NOT NULL,

    status              ENUM('pending','generated','skipped','cancelled') NOT NULL DEFAULT 'pending',
    generated_at        DATETIME DEFAULT NULL,

    -- Practitioner override
    overridden_by       INT UNSIGNED DEFAULT NULL,
    override_notes      TEXT,

    created_at          DATETIME DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_enrollment (enrollment_id),
    INDEX idx_scheduled  (status, scheduled_for),

    FOREIGN KEY (enrollment_id) REFERENCES care_enrollments(id) ON DELETE CASCADE,
    FOREIGN KEY (step_id)       REFERENCES care_protocol_steps(id) ON DELETE SET NULL,
    FOREIGN KEY (overridden_by) REFERENCES users(id) ON DELETE SET NULL
);

-- ── Seed: 3 ready-to-use example protocols ────────────────────────────────
-- Hypertension Remote Monitoring — 30 days
INSERT INTO care_protocols (name, description, condition, duration_days, is_active, created_by)
SELECT 'Hypertension Remote Monitoring',
       'Standard 30-day RPM protocol for hypertensive patients. Daily BP monitoring, weekly check-ins, medication adherence reminders.',
       'hypertension', 30, 1, id
FROM users WHERE role='admin' LIMIT 1;

SET @htn = LAST_INSERT_ID();

INSERT INTO care_protocol_steps
    (protocol_id, step_order, type, title, content, trigger_day,
     recurrence, recurrence_interval, recurrence_end_day,
     category, priority, assign_to_role, channels, visit_type, duration_min)
VALUES
(@htn, 1, 'task', 'Welcome call — baseline assessment', 'Call patient to explain RPM program, confirm device setup, and record baseline vitals.', 0, 'none', 1, NULL, 'follow_up', 'high', 'doctor', NULL, 'in_person', 30),
(@htn, 2, 'notification', 'Welcome to RPM', 'Welcome! Your remote monitoring program has started. Please log your blood pressure each morning before taking any medication. Your care team will review your readings daily.', 0, 'none', 1, NULL, 'general', 'normal', 'patient', '["message","email"]', 'in_person', 30),
(@htn, 3, 'notification', 'Daily BP reminder', 'Good morning! Please log your blood pressure and weight now.', 1, 'daily', 1, 30, 'general', 'normal', 'patient', '["message"]', 'in_person', 30),
(@htn, 4, 'task', 'Week 1 — Review BP readings', 'Review 7-day BP trend, check medication compliance, adjust thresholds if needed.', 7, 'none', 1, NULL, 'vitals', 'high', 'doctor', NULL, 'in_person', 30),
(@htn, 5, 'visit', 'Week 2 — Teleconsult check-in', 'Brief video review of BP control and medication tolerability.', 14, 'none', 1, NULL, 'general', 'normal', 'doctor', NULL, 'video', 20),
(@htn, 6, 'task', 'Review medication adherence', 'Check whether patient has been consistent with antihypertensive medication. Message patient if compliance is low.', 21, 'none', 1, NULL, 'medication', 'normal', 'nurse', NULL, 'in_person', 30),
(@htn, 7, 'visit', 'Day 30 — End-of-protocol review', 'Final review: BP trend, medication plan, decision to continue RPM or discharge.', 30, 'none', 1, NULL, 'general', 'normal', 'doctor', NULL, 'video', 30);

-- Diabetes Remote Monitoring — 90 days
INSERT INTO care_protocols (name, description, condition, duration_days, is_active, created_by)
SELECT 'Diabetes Remote Monitoring',
       '90-day RPM protocol for diabetic patients. Glucose monitoring, weight tracking, dietary education, quarterly lab reminders.',
       'diabetes', 90, 1, id
FROM users WHERE role='admin' LIMIT 1;

SET @dm = LAST_INSERT_ID();

INSERT INTO care_protocol_steps
    (protocol_id, step_order, type, title, content, trigger_day,
     recurrence, recurrence_interval, recurrence_end_day,
     category, priority, assign_to_role, channels, visit_type, duration_min)
VALUES
(@dm, 1, 'task', 'Enrolment — baseline HbA1c and weight', 'Record baseline weight, review last HbA1c result, and confirm glucose monitoring device is set up.', 0, 'none', 1, NULL, 'lab', 'high', 'doctor', NULL, 'in_person', 30),
(@dm, 2, 'notification', 'Welcome to Diabetes RPM', 'Welcome to your diabetes remote monitoring program. Please log your fasting blood glucose every morning and your weight twice a week.', 0, 'none', 1, NULL, 'general', 'normal', 'patient', '["message","email"]', 'in_person', 30),
(@dm, 3, 'notification', 'Morning glucose reminder', 'Good morning! Please log your fasting blood glucose reading now.', 1, 'daily', 1, 90, 'general', 'normal', 'patient', '["message"]', 'in_person', 30),
(@dm, 4, 'notification', 'Twice-weekly weight reminder', 'Please log your weight today. Consistent tracking helps your care team monitor your progress.', 1, 'weekly', 1, 90, 'general', 'normal', 'patient', '["message"]', 'in_person', 30),
(@dm, 5, 'visit', 'Week 2 — Initial review', 'Review glucose logs, discuss dietary adherence, adjust targets if needed.', 14, 'none', 1, NULL, 'general', 'normal', 'doctor', NULL, 'video', 30),
(@dm, 6, 'task', 'Monthly glucose trend review', 'Review 30-day glucose trend. Flag poor control. Consider medication adjustment.', 30, 'monthly', 1, 90, 'vitals', 'high', 'doctor', NULL, 'in_person', 30),
(@dm, 7, 'visit', 'Monthly teleconsult', 'Review glucose control, HbA1c trajectory, foot exam reminder, retinal screening update.', 30, 'monthly', 1, 90, 'general', 'normal', 'doctor', NULL, 'video', 30),
(@dm, 8, 'task', 'Lab order — repeat HbA1c', 'Order or review repeat HbA1c at 90-day mark. Share result with patient.', 84, 'none', 1, NULL, 'lab', 'high', 'doctor', NULL, 'in_person', 30),
(@dm, 9, 'notification', 'HbA1c reminder for patient', 'Your 90-day diabetes check is coming up. Please arrange your blood test as discussed with your doctor.', 84, 'none', 1, NULL, 'general', 'normal', 'patient', '["message","email"]', 'in_person', 30);

-- Post-Surgery Recovery — 60 days
INSERT INTO care_protocols (name, description, condition, duration_days, is_active, created_by)
SELECT 'Post-Surgery Recovery',
       '60-day RPM protocol for post-operative patients. Wound monitoring, pain/fever tracking, progressive activity milestones.',
       'post_surgery', 60, 1, id
FROM users WHERE role='admin' LIMIT 1;

SET @ps = LAST_INSERT_ID();

INSERT INTO care_protocol_steps
    (protocol_id, step_order, type, title, content, trigger_day,
     recurrence, recurrence_interval, recurrence_end_day,
     category, priority, assign_to_role, channels, visit_type, duration_min)
VALUES
(@ps, 1, 'notification', 'Post-surgery welcome', 'Welcome home after your procedure. Your care team will monitor your recovery remotely. Please log your temperature and pain level each day.', 0, 'none', 1, NULL, 'general', 'high', 'patient', '["message","email","sms"]', 'in_person', 30),
(@ps, 2, 'task', 'Day 1 — Post-op phone check', 'Call patient within 24h of discharge. Assess pain control, nausea, bleeding, and fever. Confirm medication understanding.', 1, 'none', 1, NULL, 'follow_up', 'urgent', 'nurse', NULL, 'in_person', 30),
(@ps, 3, 'notification', 'Daily vitals reminder', 'Please log your temperature and pain score today. Also note any wound concerns (redness, swelling, discharge).', 1, 'daily', 1, 14, 'general', 'high', 'patient', '["message"]', 'in_person', 30),
(@ps, 4, 'visit', 'Day 3 — Wound check teleconsult', 'Video review of wound site. Assess infection signs, pain trajectory, mobility.', 3, 'none', 1, NULL, 'general', 'high', 'doctor', NULL, 'video', 20),
(@ps, 5, 'task', 'Day 7 — One-week post-op assessment', 'Formal wound assessment at 1 week. Review vitals trend. Check analgesia weaning.', 7, 'none', 1, NULL, 'follow_up', 'high', 'doctor', NULL, 'in_person', 30),
(@ps, 6, 'visit', 'Week 2 — In-person wound review', 'Suture/staple removal check. Mobility assessment. Activity escalation guidance.', 14, 'none', 1, NULL, 'general', 'normal', 'doctor', NULL, 'in_person', 30),
(@ps, 7, 'notification', 'Weekly check-in reminder', 'Weekly reminder: please log your vitals and note any concerns for your care team.', 7, 'weekly', 1, 60, 'general', 'normal', 'patient', '["message"]', 'in_person', 30),
(@ps, 8, 'task', 'Day 30 — Functional recovery review', 'Review activity level, return-to-work timeline, ongoing pain/medication needs.', 30, 'none', 1, NULL, 'follow_up', 'normal', 'doctor', NULL, 'in_person', 30),
(@ps, 9, 'visit', 'Day 60 — Final clearance', 'End-of-protocol review. Discharge from RPM or extend. Final documentation.', 60, 'none', 1, NULL, 'general', 'normal', 'doctor', NULL, 'in_person', 30);
