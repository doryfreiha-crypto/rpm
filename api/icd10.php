<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$q        = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? '');

if (strlen($q) < 2) { jsonResponse([]); }

$like   = '%' . $q . '%';
$start  = $q . '%';
$catSQL = '';
$params = [$like];

if ($category !== '') {
    $catSQL   = ' AND category = ?';
    $params[] = $category;
}
$params[] = $start;

$results = DB::query(
    "SELECT code, description, category
     FROM icd10_codes
     WHERE description LIKE ? OR code LIKE ?{$catSQL}
     ORDER BY CASE WHEN code LIKE ? THEN 0 ELSE 1 END, CHAR_LENGTH(description), description
     LIMIT 15",
    array_merge([$like, $like], array_slice($params, 1, $category !== '' ? 1 : 0), [$start])
);

jsonResponse($results);
