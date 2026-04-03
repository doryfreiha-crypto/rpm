<?php
/**
 * Migration: device_types, devices, patient_devices tables
 * Run once: php database/migrate_devices.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

// ── device_types ─────────────────────────────────────────────────────────
DB::execute("
CREATE TABLE IF NOT EXISTS device_types (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100)  NOT NULL,
    manufacturer    VARCHAR(100)  NULL,
    model           VARCHAR(100)  NULL,
    category        ENUM('bp_monitor','pulse_oximeter','glucometer','scale',
                         'thermometer','ecg','spirometer','other')
                    NOT NULL DEFAULT 'other',
    vital_mappings  VARCHAR(200)  NULL
                    COMMENT 'Comma-sep vital field names this device produces',
    description     TEXT          NULL,
    is_active       TINYINT(1)    NOT NULL DEFAULT 1,
    created_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", []);
echo "device_types OK\n";

// ── devices ───────────────────────────────────────────────────────────────
DB::execute("
CREATE TABLE IF NOT EXISTS devices (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    device_type_id   INT UNSIGNED NOT NULL,
    serial_number    VARCHAR(100) NULL,
    mac_address      VARCHAR(50)  NULL COMMENT 'For BT/WiFi devices',
    firmware_version VARCHAR(50)  NULL,
    status           ENUM('available','assigned','maintenance','retired')
                     NOT NULL DEFAULT 'available',
    notes            TEXT         NULL,
    purchased_at     DATE         NULL,
    warranty_until   DATE         NULL,
    created_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_device_type FOREIGN KEY (device_type_id)
        REFERENCES device_types(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", []);
echo "devices OK\n";

// ── patient_devices ───────────────────────────────────────────────────────
DB::execute("
CREATE TABLE IF NOT EXISTS patient_devices (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id  INT UNSIGNED NOT NULL,
    device_id   INT UNSIGNED NOT NULL,
    assigned_by INT UNSIGNED NOT NULL,
    assigned_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    returned_at TIMESTAMP    NULL,
    notes       TEXT         NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pd_patient FOREIGN KEY (patient_id)  REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_pd_device  FOREIGN KEY (device_id)   REFERENCES devices(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pd_staff   FOREIGN KEY (assigned_by) REFERENCES users(id)   ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", []);
echo "patient_devices OK\n";

// ── Seed predefined device types ──────────────────────────────────────────
$existing = DB::queryOne("SELECT COUNT(*) AS n FROM device_types", []);
if ((int)($existing['n'] ?? 0) === 0) {
    $seeds = [
        ['Blood Pressure Monitor', null, null, 'bp_monitor',     'systolic,diastolic,heart_rate',
         'Measures systolic/diastolic blood pressure and pulse rate.'],
        ['Pulse Oximeter',         null, null, 'pulse_oximeter', 'spo2,heart_rate',
         'Measures blood oxygen saturation (SpO2) and heart rate.'],
        ['Glucometer',             null, null, 'glucometer',     'glucose',
         'Measures blood glucose levels.'],
        ['Smart Scale',            null, null, 'scale',          'weight_kg',
         'Measures body weight; may also compute BMI.'],
        ['Digital Thermometer',    null, null, 'thermometer',    'temperature',
         'Measures body temperature.'],
        ['ECG Monitor',            null, null, 'ecg',            'heart_rate',
         'Records electrocardiogram and heart rate.'],
        ['Spirometer',             null, null, 'spirometer',     '',
         'Measures lung function (FEV1, FVC).'],
    ];
    foreach ($seeds as [$name, $mfr, $model, $cat, $vitals, $desc]) {
        DB::execute(
            'INSERT INTO device_types (name,manufacturer,model,category,vital_mappings,description)
             VALUES (?,?,?,?,?,?)',
            [$name, $mfr, $model, $cat, $vitals, $desc]
        );
    }
    echo "Seeded " . count($seeds) . " predefined device types.\n";
} else {
    echo "device_types already seeded — skipping.\n";
}

echo "Done.\n";
