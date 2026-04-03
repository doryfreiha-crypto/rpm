-- ============================================================
--  Remote Patient Monitoring — MySQL Schema
-- ============================================================

CREATE DATABASE IF NOT EXISTS rpm_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE rpm_db;

-- ──────────────────────────────────────────────────────────
-- USERS  (doctors, patients, admins)
-- ──────────────────────────────────────────────────────────
CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role          ENUM('admin','doctor','patient') NOT NULL,
    full_name     VARCHAR(120) NOT NULL,
    email         VARCHAR(180) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    phone         VARCHAR(30),
    avatar        VARCHAR(255),
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ──────────────────────────────────────────────────────────
-- DOCTOR PROFILES
-- ──────────────────────────────────────────────────────────
CREATE TABLE doctor_profiles (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id        INT UNSIGNED NOT NULL UNIQUE,
    specialty      VARCHAR(100),
    license_number VARCHAR(80),
    hospital       VARCHAR(150),
    bio            TEXT,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ──────────────────────────────────────────────────────────
-- PATIENT PROFILES
-- ──────────────────────────────────────────────────────────
CREATE TABLE patient_profiles (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NOT NULL UNIQUE,
    date_of_birth    DATE,
    gender           ENUM('male','female','other'),
    blood_type       ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-'),
    height_cm        DECIMAL(5,1),
    weight_kg        DECIMAL(5,1),
    allergies        TEXT,
    conditions       SET('diabetes','hypertension','post_surgery','elderly_care','other'),
    emergency_name   VARCHAR(120),
    emergency_phone  VARCHAR(30),
    assigned_doctor  INT UNSIGNED,
    FOREIGN KEY (user_id)           REFERENCES users(id)  ON DELETE CASCADE,
    FOREIGN KEY (assigned_doctor)   REFERENCES users(id)  ON DELETE SET NULL
);

-- ──────────────────────────────────────────────────────────
-- VITAL SIGNS
-- ──────────────────────────────────────────────────────────
CREATE TABLE vitals (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id       INT UNSIGNED NOT NULL,
    recorded_by      INT UNSIGNED,             -- NULL = device / patient self
    heart_rate       SMALLINT UNSIGNED,         -- bpm
    systolic_bp      SMALLINT UNSIGNED,         -- mmHg
    diastolic_bp     SMALLINT UNSIGNED,         -- mmHg
    spo2             DECIMAL(4,1),              -- %
    temperature      DECIMAL(4,1),              -- °C
    blood_glucose    DECIMAL(5,1),              -- mg/dL
    weight_kg        DECIMAL(5,1),
    notes            TEXT,
    source           ENUM('manual','device','app') DEFAULT 'manual',
    recorded_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_patient_time (patient_id, recorded_at),
    FOREIGN KEY (patient_id)  REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
);

-- ──────────────────────────────────────────────────────────
-- ALERT THRESHOLDS  (per-patient overrides)
-- ──────────────────────────────────────────────────────────
CREATE TABLE alert_thresholds (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id      INT UNSIGNED NOT NULL UNIQUE,
    hr_min          SMALLINT UNSIGNED DEFAULT 50,
    hr_max          SMALLINT UNSIGNED DEFAULT 120,
    systolic_min    SMALLINT UNSIGNED DEFAULT 90,
    systolic_max    SMALLINT UNSIGNED DEFAULT 160,
    diastolic_min   SMALLINT UNSIGNED DEFAULT 60,
    diastolic_max   SMALLINT UNSIGNED DEFAULT 100,
    spo2_min        DECIMAL(4,1)      DEFAULT 92.0,
    temp_min        DECIMAL(4,1)      DEFAULT 35.5,
    temp_max        DECIMAL(4,1)      DEFAULT 38.5,
    glucose_min     DECIMAL(5,1)      DEFAULT 70.0,
    glucose_max     DECIMAL(5,1)      DEFAULT 180.0,
    FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ──────────────────────────────────────────────────────────
-- ALERTS
-- ──────────────────────────────────────────────────────────
CREATE TABLE alerts (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id   INT UNSIGNED NOT NULL,
    vital_id     BIGINT UNSIGNED,
    type         ENUM('critical','warning','info') NOT NULL DEFAULT 'warning',
    metric       VARCHAR(50) NOT NULL,          -- e.g. 'heart_rate', 'spo2'
    value        DECIMAL(7,2) NOT NULL,
    threshold    DECIMAL(7,2) NOT NULL,
    message      VARCHAR(255) NOT NULL,
    is_read      TINYINT(1) DEFAULT 0,
    acknowledged_by  INT UNSIGNED,
    acknowledged_at  TIMESTAMP NULL,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_patient_unread (patient_id, is_read),
    FOREIGN KEY (patient_id)       REFERENCES users(id)   ON DELETE CASCADE,
    FOREIGN KEY (vital_id)         REFERENCES vitals(id)  ON DELETE SET NULL,
    FOREIGN KEY (acknowledged_by)  REFERENCES users(id)   ON DELETE SET NULL
);

-- ──────────────────────────────────────────────────────────
-- APPOINTMENTS
-- ──────────────────────────────────────────────────────────
CREATE TABLE appointments (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id   INT UNSIGNED NOT NULL,
    doctor_id    INT UNSIGNED NOT NULL,
    title        VARCHAR(150) NOT NULL,
    description  TEXT,
    type         ENUM('in_person','video','phone') DEFAULT 'in_person',
    status       ENUM('pending','confirmed','cancelled','completed') DEFAULT 'pending',
    scheduled_at DATETIME NOT NULL,
    duration_min SMALLINT UNSIGNED DEFAULT 30,
    notes        TEXT,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_doctor_date   (doctor_id,  scheduled_at),
    INDEX idx_patient_date  (patient_id, scheduled_at),
    FOREIGN KEY (patient_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (doctor_id)  REFERENCES users(id) ON DELETE CASCADE
);

-- ──────────────────────────────────────────────────────────
-- MESSAGES
-- ──────────────────────────────────────────────────────────
CREATE TABLE messages (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sender_id   INT UNSIGNED NOT NULL,
    receiver_id INT UNSIGNED NOT NULL,
    subject     VARCHAR(200),
    body        TEXT NOT NULL,
    is_read     TINYINT(1) DEFAULT 0,
    parent_id   BIGINT UNSIGNED,               -- for threading
    sent_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_receiver_unread (receiver_id, is_read),
    FOREIGN KEY (sender_id)   REFERENCES users(id)    ON DELETE CASCADE,
    FOREIGN KEY (receiver_id) REFERENCES users(id)    ON DELETE CASCADE,
    FOREIGN KEY (parent_id)   REFERENCES messages(id) ON DELETE SET NULL
);

-- ──────────────────────────────────────────────────────────
-- NOTIFICATIONS  (in-app)
-- ──────────────────────────────────────────────────────────
CREATE TABLE notifications (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    type       VARCHAR(60) NOT NULL,            -- 'alert','message','appointment'
    title      VARCHAR(200) NOT NULL,
    body       TEXT,
    link       VARCHAR(255),
    is_read    TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_unread (user_id, is_read),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ──────────────────────────────────────────────────────────
-- AUDIT LOG
-- ──────────────────────────────────────────────────────────
CREATE TABLE audit_log (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED,
    action     VARCHAR(100) NOT NULL,
    entity     VARCHAR(60),
    entity_id  BIGINT UNSIGNED,
    ip_address VARCHAR(45),
    detail     JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_action (user_id, action),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- ──────────────────────────────────────────────────────────
-- SEED — demo admin user  (password: Admin@123)
-- ──────────────────────────────────────────────────────────
INSERT INTO users (role, full_name, email, password_hash) VALUES
('admin', 'System Admin', 'admin@rpm.local',
 '$2y$12$YourHashHere');   -- replace with bcrypt of Admin@123
