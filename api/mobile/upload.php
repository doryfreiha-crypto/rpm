<?php
/**
 * Mobile file upload endpoint.
 *
 * POST (multipart/form-data)
 *   file     – the file to upload
 *   context  – optional: 'message' (default)
 *
 * Returns: { ok: true, url: "https://…/public/uploads/messages/xxx.jpg",
 *             type: "image"|"audio", name: "original-name.jpg" }
 *
 * Allowed types:
 *   Images : image/jpeg, image/png, image/gif, image/webp
 *   Audio  : audio/mpeg, audio/mp4, audio/m4a, audio/wav, audio/webm, audio/ogg, audio/aac
 */
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
ob_start();

define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../../includes/bootstrap.php';

ob_clean();
header('Content-Type: application/json; charset=utf-8');
mobileCors();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { ob_end_clean(); http_response_code(204); exit; }

set_error_handler(function($errno, $errstr) {
    ob_clean();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => "PHP error: $errstr"]);
    exit;
});

try {

requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required.']);
    exit;
}

if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    $errCode = $_FILES['file']['error'] ?? -1;
    $errMsg  = match((int)$errCode) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File is too large.',
        UPLOAD_ERR_PARTIAL   => 'Upload was incomplete.',
        UPLOAD_ERR_NO_FILE   => 'No file was uploaded.',
        default              => 'Upload error (code ' . $errCode . ').',
    };
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $errMsg]);
    exit;
}

$file     = $_FILES['file'];
$origName = basename($file['name']);
$mime     = mime_content_type($file['tmp_name']);
$size     = $file['size'];

// ── Type validation ───────────────────────────────────────────────────────────
$imageTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$audioTypes = ['audio/mpeg', 'audio/mp4', 'audio/m4a', 'audio/x-m4a',
               'audio/wav', 'audio/wave', 'audio/x-wav',
               'audio/webm', 'audio/ogg', 'audio/aac',
               'video/webm',  // MediaRecorder sometimes reports this for audio-only webm
              ];

if (in_array($mime, $imageTypes)) {
    $attachmentType = 'image';
    $maxBytes       = 10 * 1024 * 1024; // 10 MB
    $ext            = match($mime) {
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
        default      => 'bin',
    };
} elseif (in_array($mime, $audioTypes)) {
    $attachmentType = 'audio';
    $maxBytes       = 25 * 1024 * 1024; // 25 MB
    $ext            = match($mime) {
        'audio/mpeg'            => 'mp3',
        'audio/mp4', 'audio/m4a', 'audio/x-m4a' => 'm4a',
        'audio/wav', 'audio/wave', 'audio/x-wav' => 'wav',
        'audio/webm', 'video/webm'               => 'webm',
        'audio/ogg'             => 'ogg',
        'audio/aac'             => 'aac',
        default                 => 'audio',
    };
} else {
    http_response_code(415);
    echo json_encode(['ok' => false, 'error' => "File type '{$mime}' is not allowed. Only images and audio files are accepted."]);
    exit;
}

if ($size > $maxBytes) {
    http_response_code(413);
    $mb = round($maxBytes / 1024 / 1024);
    echo json_encode(['ok' => false, 'error' => "File exceeds the {$mb} MB limit."]);
    exit;
}

// ── Save file ─────────────────────────────────────────────────────────────────
$uploadDir = __DIR__ . '/../../public/uploads/messages/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$filename = bin2hex(random_bytes(16)) . '.' . $ext;
$dest     = $uploadDir . $filename;

if (!move_uploaded_file($file['tmp_name'], $dest)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not save the file. Check server permissions.']);
    exit;
}

// ── Build URL ─────────────────────────────────────────────────────────────────
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host     = $_SERVER['HTTP_HOST'];
$url      = $protocol . '://' . $host . '/rpm/public/uploads/messages/' . $filename;

ob_clean();
echo json_encode([
    'ok'   => true,
    'url'  => $url,
    'type' => $attachmentType,
    'name' => $origName,
]);

} catch (Throwable $e) {
    ob_clean();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
