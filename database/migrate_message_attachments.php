<?php
/**
 * Migration: add attachment columns to messages table.
 * Run once:  php database/migrate_message_attachments.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

$existing = DB::query("SHOW COLUMNS FROM messages", []);
$cols     = array_column($existing, 'Field');

$toAdd = [];
if (!in_array('attachment_url',  $cols)) $toAdd[] = "ADD COLUMN attachment_url  VARCHAR(500)  NULL AFTER body";
if (!in_array('attachment_type', $cols)) $toAdd[] = "ADD COLUMN attachment_type VARCHAR(20)   NULL AFTER attachment_url";
if (!in_array('attachment_name', $cols)) $toAdd[] = "ADD COLUMN attachment_name VARCHAR(255)  NULL AFTER attachment_type";

if ($toAdd) {
    DB::execute("ALTER TABLE messages " . implode(', ', $toAdd), []);
    echo "✅ Added attachment columns to messages.\n";
} else {
    echo "ℹ️  Attachment columns already exist — nothing to do.\n";
}
