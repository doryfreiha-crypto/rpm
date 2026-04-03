<?php
/**
 * Migration: provider_availability and provider_availability_exceptions tables
 * Run once: php database/migrate_availability.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

// ── provider_availability (weekly recurring schedule) ────────────────────────
DB::execute("
CREATE TABLE IF NOT EXISTS provider_availability (
    id           INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED  NOT NULL,
    day_of_week  TINYINT(1)    NOT NULL COMMENT '0=Sun 1=Mon … 6=Sat',
    start_time   TIME          NOT NULL DEFAULT '08:00:00',
    end_time     TIME          NOT NULL DEFAULT '17:00:00',
    is_available TINYINT(1)    NOT NULL DEFAULT 1,
    created_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_day (user_id, day_of_week),
    CONSTRAINT fk_pa_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", []);
echo "provider_availability OK\n";

// ── provider_availability_exceptions (date-specific overrides) ───────────────
DB::execute("
CREATE TABLE IF NOT EXISTS provider_availability_exceptions (
    id             INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    user_id        INT UNSIGNED  NOT NULL,
    exception_date DATE          NOT NULL,
    is_available   TINYINT(1)    NOT NULL DEFAULT 0
                   COMMENT '0=blocked/absent 1=extra available',
    start_time     TIME          NULL COMMENT 'Override start (only when is_available=1)',
    end_time       TIME          NULL COMMENT 'Override end   (only when is_available=1)',
    reason         VARCHAR(150)  NULL,
    created_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_date (user_id, exception_date),
    CONSTRAINT fk_pae_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", []);
echo "provider_availability_exceptions OK\n";

echo "Done.\n";
