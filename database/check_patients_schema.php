<?php
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';
$cols = DB::query("SHOW COLUMNS FROM patient_profiles", []);
foreach ($cols as $c) echo $c['Field'] . ' — ' . $c['Type'] . "\n";
foreach ($cols as $c) echo $c['Field'] . ' — ' . $c['Type'] . "\n";
