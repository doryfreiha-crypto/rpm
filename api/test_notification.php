<?php
// api/test_notification.php — Admin-only endpoint to test email / SMS / video delivery
ob_start(); // Buffer any stray PHP warnings so they don't corrupt the JSON response
require_once __DIR__ . '/../includes/bootstrap.php';

// Always respond with JSON
header('Content-Type: application/json; charset=utf-8');

// Capture any buffered output (PHP notices/warnings) before sending JSON
function jsonExit(array $payload): never {
    $stray = trim(ob_get_clean());
    if ($stray && !$payload['ok']) {
        $payload['debug'] = $stray;
    }
    echo json_encode($payload);
    exit;
}

// Auth checks — return JSON instead of redirecting
if (!isLoggedIn()) {
    jsonExit(['ok' => false, 'message' => 'Session expired. Please refresh the page and log in again.']);
}
$user = currentUser();
if ($user['role'] !== 'admin') {
    http_response_code(403);
    jsonExit(['ok' => false, 'message' => 'Admin access required.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    jsonExit(['ok' => false, 'message' => 'Method not allowed.']);
}

// Parse body — supports both form-encoded and JSON requests
$isJson   = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
$jsonBody = [];
if ($isJson) {
    $raw      = file_get_contents('php://input');
    $jsonBody = json_decode($raw, true) ?? [];
}

// CSRF check — accept token from POST field or X-CSRF-Token header
$token = $isJson
    ? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')
    : ($_POST[CSRF_TOKEN_KEY] ?? '');
if (!$token || !hash_equals(csrfToken(), $token)) {
    http_response_code(403);
    jsonExit(['ok' => false, 'message' => 'Security token mismatch. Please reload the page and try again.']);
}

try {
    $channel = $isJson ? ($jsonBody['channel'] ?? '') : ($_POST['channel'] ?? '');

    if ($channel === 'email') {
        $to = trim($_POST['to'] ?? '');
        if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            jsonExit(['ok' => false, 'message' => 'Please enter a valid email address.']);
        }

        if (!SettingsService::mailConfigured()) {
            jsonExit([
                'ok'      => false,
                'message' => 'SMTP is not configured. Set the host and username in the Email settings tab first.',
            ]);
        }

        $html = NotificationService::htmlTemplate(
            'SMTP Connection Test',
            '<p>This is a test email sent from your <strong>RPM Platform</strong> settings page.</p>
             <p style="color:#059669;font-weight:700">✅ Your SMTP configuration is working correctly.</p>
             <p style="font-size:13px;color:#64748b">
               Sent: ' . date('l, d M Y \a\t H:i:s T') . '<br>
               Host: ' . htmlspecialchars(SettingsService::mailHost()) . ':' . SettingsService::mailPort() . '
             </p>'
        );

        $result = NotificationService::sendEmail($to, 'RPM Platform — SMTP Test', $html);

        if ($result === true) {
            jsonExit(['ok' => true, 'message' => "Email accepted by <strong>" . htmlspecialchars(SettingsService::mailHost()) . "</strong> and queued for delivery to <strong>{$to}</strong>. Check your inbox (and spam folder) — delivery usually takes under a minute."]);
        } else {
            jsonExit(['ok' => false, 'message' => htmlspecialchars((string)$result)]);
        }
    }

    if ($channel === 'sms') {
        $to = trim($_POST['to'] ?? '');
        if (!$to) {
            jsonExit(['ok' => false, 'message' => 'Please enter a phone number.']);
        }

        if (!SettingsService::smsConfigured()) {
            jsonExit([
                'ok'      => false,
                'message' => 'Twilio is not configured. Set your Account SID, Auth Token, and From Number first.',
            ]);
        }

        $result = NotificationService::sendSms(
            $to,
            'RPM Platform — SMS test. Twilio is configured correctly. Sent: ' . date('d M Y H:i')
        );

        if ($result === true) {
            jsonExit(['ok' => true, 'message' => "SMS sent to <strong>{$to}</strong>. Check your phone."]);
        } else {
            jsonExit(['ok' => false, 'message' => 'Twilio error: ' . htmlspecialchars((string)$result)]);
        }
    }

    if ($channel === 'daily_test') {
        if (!SettingsService::dailyConfigured()) {
            jsonExit([
                'ok'      => false,
                'message' => 'Daily.co is not configured. Enter your API key and domain in the Video settings tab first.',
            ]);
        }
        $result = DailyService::testConnection();
        if ($result === true) {
            jsonExit([
                'ok'      => true,
                'message' => 'Successfully authenticated with the Daily.co API. Your API key and domain are correct.',
            ]);
        } else {
            jsonExit([
                'ok'      => false,
                'message' => 'Daily.co API error: ' . htmlspecialchars((string)$result),
            ]);
        }
    }

    if ($channel === 'push_test') {
        if (!SettingsService::pushConfigured()) {
            jsonExit([
                'ok'      => false,
                'message' => 'OneSignal is not configured. Enter App ID and REST API Key in the Push settings tab first.',
            ]);
        }

        // Before sending, verify the user actually has a push subscription in OneSignal
        $appId  = SettingsService::onesignalAppId();
        $apiKey = SettingsService::onesignalApiKey();
        $extId  = (string)(int)$user['id'];

        $ch = curl_init("https://onesignal.com/api/v1/apps/{$appId}/users/by/external_id/{$extId}");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ["Authorization: Key {$apiKey}"],
            CURLOPT_TIMEOUT        => 8,
        ]);
        $checkResp = json_decode(curl_exec($ch), true);
        $checkCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($checkCode === 404 || empty($checkResp['subscriptions'])) {
            jsonExit([
                'ok'      => false,
                'message' => "No push subscription found for your account (external_id={$extId}). "
                           . "Steps to fix: (1) Open the app in Chrome via the ngrok HTTPS URL, "
                           . "(2) allow the notification prompt, (3) check the browser console for "
                           . "[OneSignal] lines, (4) try again.",
            ]);
        }

        // Count only active push subscriptions
        $activeSubs = array_filter($checkResp['subscriptions'] ?? [], fn($s) =>
            ($s['type'] ?? '') === 'ChromePush' || str_contains($s['type'] ?? '', 'Push')
        );
        if (empty($activeSubs)) {
            jsonExit([
                'ok'      => false,
                'message' => "Your account is registered in OneSignal but has no active Push subscription "
                           . "(found: " . implode(', ', array_column($checkResp['subscriptions'], 'type')) . "). "
                           . "Allow browser notifications on the ngrok HTTPS URL and reload.",
            ]);
        }

        $result = NotificationService::sendPush(
            (int)$user['id'],
            'RPM Platform — Push Test',
            'Your browser push notifications are working correctly.',
            '/public/notifications.php'
        );
        if ($result === true) {
            jsonExit(['ok' => true, 'message' => 'Test push sent to ' . count($activeSubs) . ' subscription(s). Check your browser — it should arrive within seconds.']);
        } else {
            jsonExit(['ok' => false, 'message' => 'OneSignal error: ' . htmlspecialchars((string)$result)]);
        }
    }

    jsonExit(['ok' => false, 'message' => 'Unknown channel.']);

} catch (Throwable $e) {
    error_log('[test_notification] ' . $e->getMessage());
    jsonExit(['ok' => false, 'message' => 'Server error: ' . htmlspecialchars($e->getMessage())]);
}
