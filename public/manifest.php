<?php
/**
 * Web app manifest with absolute URLs so icons/start_url work when the app
 * lives in a subdirectory (e.g. /rpm/public/) and after APP_URL auto-detection.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=300');

echo json_encode([
    'name'             => APP_NAME,
    'short_name'       => 'MegesHealth RPM',
    'description'      => 'Remote Patient Monitoring platform',
    'start_url'        => APP_URL . '/public/dashboard.php',
    'scope'            => APP_URL . '/public/',
    'display'          => 'standalone',
    'background_color' => '#0a2833',
    'theme_color'      => '#0cbdd6',
    'icons'            => [
        [
            'src'   => APP_URL . '/public/images/logo.png',
            'sizes' => '512x512',
            'type'  => 'image/png',
        ],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
