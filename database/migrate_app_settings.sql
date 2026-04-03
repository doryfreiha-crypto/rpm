-- App-wide key-value settings (editable by admins from the UI)
CREATE TABLE IF NOT EXISTS app_settings (
    `key`        VARCHAR(100)  NOT NULL PRIMARY KEY,
    `value`      TEXT          DEFAULT NULL,
    `updated_at` DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `updated_by` INT           DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed default rows so the UI always has rows to display
INSERT IGNORE INTO app_settings (`key`, `value`) VALUES
    ('mail_host',       ''),
    ('mail_port',       '587'),
    ('mail_encryption', 'tls'),
    ('mail_user',       ''),
    ('mail_pass',       ''),
    ('mail_from',       'no-reply@rpm.local'),
    ('mail_from_name',  'RPM Platform'),
    ('twilio_sid',      ''),
    ('twilio_token',    ''),
    ('twilio_from',     '');
