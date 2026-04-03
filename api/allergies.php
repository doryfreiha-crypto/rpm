<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$q        = trim($_GET['q']        ?? '');
$category = trim($_GET['category'] ?? '');

if (strlen($q) < 2) { jsonResponse([]); }

$like   = '%' . $q . '%';
$start  = $q . '%';
$catSQL = '';
$params = [$like];

if (in_array($category, ['drug', 'food', 'environmental'], true)) {
    $catSQL   = ' AND category = ?';
    $params[] = $category;
}
$params[] = $start;

$results = DB::query(
    "SELECT id, name, category
     FROM allergies
     WHERE name LIKE ?{$catSQL}
     ORDER BY CASE WHEN name LIKE ? THEN 0 ELSE 1 END, CHAR_LENGTH(name), name
     LIMIT 15",
    $params
);

jsonResponse($results);
