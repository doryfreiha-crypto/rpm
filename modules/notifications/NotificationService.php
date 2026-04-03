<?php
// modules/notifications/NotificationService.php

/**
 * NotificationService — email (SMTP) + SMS (Twilio) delivery.
 *
 * Configuration is read from constants defined in config/app.php:
 *   MAIL_HOST, MAIL_PORT, MAIL_USER, MAIL_PASS, MAIL_FROM, MAIL_FROM_NAME, MAIL_ENCRYPTION
 *   TWILIO_SID, TWILIO_TOKEN, TWILIO_FROM
 */
class NotificationService {

    // ── Email ──────────────────────────────────────────────────────────────

    /**
     * Send an email via SMTP (STARTTLS on port 587, or SSL on 465).
     * Falls back to PHP mail() if MAIL_USER is not configured.
     *
     * @return bool|string  true on success, error string on failure
     */
    public static function sendEmail(
        string $to,
        string $subject,
        string $bodyHtml,
        string $bodyText = ''
    ): bool|string {
        if (!$bodyText) {
            $bodyText = strip_tags(str_replace(['<br>', '<br/>', '<br />', '<p>', '</p>'], "\n", $bodyHtml));
        }

        // Read live settings from DB (admin-configurable), falling back to constants
        if (!SettingsService::mailConfigured()) {
            error_log("[NotificationService] Email skipped (SMTP not configured). To: {$to} | Subject: {$subject}");
            return 'Email not configured — set SMTP credentials in Admin → Settings.';
        }

        try {
            return self::smtpSend($to, $subject, $bodyHtml, $bodyText);
        } catch (Throwable $e) {
            error_log('[NotificationService] Email error: ' . $e->getMessage());
            return $e->getMessage();
        }
    }

    /**
     * Full SMTP send using PHP sockets.
     * Supports STARTTLS (port 587) and implicit TLS (port 465).
     */
    private static function smtpSend(
        string $to,
        string $subject,
        string $bodyHtml,
        string $bodyText
    ): bool|string {
        $host    = SettingsService::mailHost();
        $port    = SettingsService::mailPort();
        $enc     = SettingsService::mailEncryption(); // 'tls' | 'ssl' | 'none'
        $timeout = 15;

        // ── Open socket ───────────────────────────────────────────────────
        $sslOpts = ['ssl' => [
            'verify_peer'       => false, // allow self-signed / local test certs
            'verify_peer_name'  => false,
        ]];
        $ctx = stream_context_create($enc === 'ssl' ? $sslOpts : []);
        $dsn = ($enc === 'ssl' ? 'ssl' : 'tcp') . "://{$host}:{$port}";

        $socket = @stream_socket_client($dsn, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$socket) {
            throw new RuntimeException("Cannot connect to {$host}:{$port} — {$errstr} (errno {$errno})");
        }
        stream_set_timeout($socket, $timeout);

        // ── Read a full (possibly multi-line) SMTP response ────────────────
        // SMTP multi-line format: "250-text" (continues) vs "250 text" (final line)
        $readResp = function() use ($socket): array {
            $code = 0;
            $text = '';
            while (!feof($socket)) {
                $line = fgets($socket, 4096);
                if ($line === false) break;
                $line = rtrim($line, "\r\n");
                if (strlen($line) >= 3) {
                    $code = (int)substr($line, 0, 3);
                    $text .= ltrim(substr($line, 4)) . ' ';
                }
                // Space after code = last line; dash = more lines follow
                if (strlen($line) < 4 || $line[3] === ' ') break;
            }
            return [$code, rtrim($text)];
        };

        // Send a command and read the full response
        $cmd = function(string $command) use ($socket, $readResp): array {
            fwrite($socket, $command . "\r\n");
            return $readResp();
        };

        // Assert response code matches expectation, throw with full server message on failure
        $expect = function(array $resp, int $expected, string $step) {
            if ($resp[0] !== $expected) {
                throw new RuntimeException(
                    "SMTP error at {$step}: server replied {$resp[0]} — {$resp[1]}"
                );
            }
        };

        // ── Greeting ──────────────────────────────────────────────────────
        [$code, $text] = $readResp();
        if ($code !== 220) {
            throw new RuntimeException("SMTP greeting error {$code}: {$text}");
        }

        $myHost = gethostname() ?: 'localhost';

        // ── EHLO ──────────────────────────────────────────────────────────
        $expect($cmd("EHLO {$myHost}"), 250, 'EHLO');

        // ── STARTTLS upgrade (port 587) ───────────────────────────────────
        if ($enc === 'tls') {
            $expect($cmd('STARTTLS'), 220, 'STARTTLS');

            // Enable TLS on the socket
            if (!stream_socket_enable_crypto($socket, true,
                STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('TLS handshake failed. Check your SMTP host and port.');
            }

            // Re-introduce after TLS upgrade
            $expect($cmd("EHLO {$myHost}"), 250, 'EHLO after TLS');
        }

        // ── AUTH LOGIN ────────────────────────────────────────────────────
        $expect($cmd('AUTH LOGIN'),                                334, 'AUTH LOGIN');
        $expect($cmd(base64_encode(SettingsService::mailUser())),  334, 'AUTH username');
        $authResp = $cmd(base64_encode(SettingsService::mailPass()));
        if ($authResp[0] !== 235) {
            throw new RuntimeException(
                "SMTP authentication failed — {$authResp[1]}. " .
                "Check your username/password. For Gmail use an App Password, not your account password."
            );
        }

        // ── Envelope ──────────────────────────────────────────────────────
        $expect($cmd('MAIL FROM:<' . SettingsService::mailFrom() . '>'), 250, 'MAIL FROM');
        $expect($cmd("RCPT TO:<{$to}>"),                                  250, 'RCPT TO');
        $expect($cmd('DATA'),                                             354, 'DATA');

        // ── Build MIME body ───────────────────────────────────────────────
        $boundary = '----=_Part_' . md5(uniqid('', true));
        $date     = date('r');
        $fromName = self::mimeEncode(SettingsService::mailFromName());
        $subjectE = self::mimeEncode($subject);

        $body = "Date: {$date}\r\n"
              . "From: {$fromName} <" . SettingsService::mailFrom() . ">\r\n"
              . "To: {$to}\r\n"
              . "Subject: {$subjectE}\r\n"
              . "MIME-Version: 1.0\r\n"
              . "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n"
              . "\r\n"
              . "--{$boundary}\r\n"
              . "Content-Type: text/plain; charset=UTF-8\r\n"
              . "Content-Transfer-Encoding: quoted-printable\r\n"
              . "\r\n"
              . self::qpEncode($bodyText) . "\r\n"
              . "--{$boundary}\r\n"
              . "Content-Type: text/html; charset=UTF-8\r\n"
              . "Content-Transfer-Encoding: quoted-printable\r\n"
              . "\r\n"
              . self::qpEncode($bodyHtml) . "\r\n"
              . "--{$boundary}--\r\n"
              . "\r\n.\r\n"; // DATA end-of-message marker

        fwrite($socket, $body);

        // Read the server's acceptance response
        $dataResp = $readResp();
        $cmd('QUIT');
        fclose($socket);

        if ($dataResp[0] !== 250) {
            throw new RuntimeException("SMTP message rejected — {$dataResp[1]}");
        }

        return true;
    }

    // ── SMS (Twilio) ───────────────────────────────────────────────────────

    /**
     * Send an SMS via the Twilio REST API.
     *
     * @return bool|string  true on success, error string on failure
     */
    public static function sendSms(string $phone, string $message): bool|string {
        if (!SettingsService::smsConfigured()) {
            return 'SMS not configured — set Twilio credentials in Admin → Settings.';
        }

        // Sanitise phone: ensure E.164 format
        $phone = preg_replace('/[^+\d]/', '', $phone);
        if (!$phone) return 'Invalid phone number';
        if ($phone[0] !== '+') $phone = '+' . $phone;

        $sid  = SettingsService::twilioSid();
        $url  = 'https://api.twilio.com/2010-04-01/Accounts/' . $sid . '/Messages.json';
        $data = http_build_query([
            'From' => SettingsService::twilioFrom(),
            'To'   => $phone,
            'Body' => $message,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $data,
            CURLOPT_USERPWD        => $sid . ':' . SettingsService::twilioToken(),
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) return 'cURL error: ' . $curlErr;

        $decoded = json_decode($response, true);
        if ($httpCode >= 400) {
            $msg = $decoded['message'] ?? $response;
            error_log('[NotificationService] Twilio error: ' . $msg);
            return 'SMS error: ' . $msg;
        }

        return true;
    }

    // ── In-app notifications (notifications table) ────────────────────────

    /**
     * Create an in-app notification row and optionally send a browser Web Push.
     *
     * @param int    $userId  Target user ID
     * @param string $type    e.g. 'alert', 'message', 'appointment', 'questionnaire'
     * @param string $title   Short title (shown in bell dropdown)
     * @param string $body    Longer description (optional)
     * @param string $link    Relative URL to navigate to on click (optional)
     * @param bool   $push    Whether to also send a browser Web Push via OneSignal
     */
    public static function createInApp(
        int    $userId,
        string $type,
        string $title,
        string $body  = '',
        string $link  = '',
        bool   $push  = true
    ): void {
        DB::execute(
            'INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)',
            [$userId, $type, $title, $body ?: null, $link ?: null]
        );

        if ($push && SettingsService::pushConfigured()) {
            self::sendPush($userId, $title, $body, $link);
        }
    }

    /**
     * Send a browser Web Push notification via OneSignal REST API.
     * Targets a user by their RPM user ID set as the OneSignal external_user_id.
     *
     * @return true|string  true on success, error string on failure
     */
    public static function sendPush(
        int    $userId,
        string $title,
        string $body = '',
        string $link = ''
    ): true|string {
        if (!SettingsService::pushConfigured()) {
            return 'OneSignal not configured.';
        }

        $appId   = SettingsService::onesignalAppId();
        $apiKey  = SettingsService::onesignalApiKey();
        $baseUrl = defined('APP_URL') ? APP_URL : '';

        $payload = [
            'app_id'                   => $appId,
            'include_aliases'          => ['external_id' => [strval($userId)]],
            'target_channel'           => 'push',
            'headings'                 => ['en' => $title],
            'contents'                 => ['en' => $body ?: $title],
        ];
        if ($link) {
            $payload['url'] = (str_starts_with($link, 'http') ? '' : $baseUrl) . $link;
        }

        // OneSignal REST API v1 — Authorization header uses "Key" (not "Basic")
        $ch = curl_init('https://onesignal.com/api/v1/notifications');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Key ' . $apiKey,
            ],
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            error_log('[NotificationService] OneSignal cURL error: ' . $curlErr);
            return 'Push cURL error: ' . $curlErr;
        }

        $decoded = json_decode($response, true);
        if ($httpCode >= 400) {
            $errors = $decoded['errors'] ?? [];
            $msg    = is_array($errors) ? implode('; ', $errors) : ($decoded['error'] ?? $response);
            error_log('[NotificationService] OneSignal error (HTTP ' . $httpCode . '): ' . $msg);
            return 'Push error: ' . $msg;
        }

        // HTTP 200 but 0 recipients means the browser is not subscribed yet
        if (isset($decoded['recipients']) && $decoded['recipients'] === 0) {
            $hint = 'No subscribed browser found for this user. '
                  . 'Open the app via the HTTPS ngrok URL, allow the notification prompt, then try again.';
            error_log('[NotificationService] OneSignal sent but 0 recipients (user ' . $userId . ')');
            return $hint;
        }

        return true;
    }

    /**
     * Fetch unread (or recent) in-app notifications for a user.
     *
     * @param int  $userId
     * @param int  $limit    Max rows to return
     * @param bool $unreadOnly  When false, returns latest regardless of read status
     */
    public static function getInApp(int $userId, int $limit = 20, bool $unreadOnly = false): array {
        $where = $unreadOnly ? 'AND is_read = 0' : '';
        return DB::query(
            "SELECT * FROM notifications
             WHERE user_id = ? {$where}
             ORDER BY created_at DESC
             LIMIT ?",
            [$userId, $limit]
        );
    }

    /** Count unread in-app notifications for a user. */
    public static function unreadCount(int $userId): int {
        $row = DB::queryOne(
            'SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND is_read = 0',
            [$userId]
        );
        return (int)($row['n'] ?? 0);
    }

    /** Mark one or all notifications as read for a user. */
    public static function markRead(int $userId, ?int $notificationId = null): void {
        if ($notificationId) {
            DB::execute(
                'UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?',
                [$notificationId, $userId]
            );
        } else {
            DB::execute(
                'UPDATE notifications SET is_read=1 WHERE user_id=?',
                [$userId]
            );
        }
    }

    // ── Channel dispatcher ─────────────────────────────────────────────────

    /**
     * Send a notification via multiple channels.
     *
     * @param string   $toEmail  Recipient email address
     * @param string   $toPhone  Recipient phone (E.164 or local, may be empty)
     * @param string   $subject  Email subject / SMS prefix
     * @param string   $bodyHtml HTML email body
     * @param string   $bodySms  Short SMS text (max ~160 chars recommended)
     * @param string[] $channels Any combination of 'email', 'sms'
     *
     * @return array<string,bool|string>  Channel => true|error
     */
    public static function dispatch(
        string $toEmail,
        string $toPhone,
        string $subject,
        string $bodyHtml,
        string $bodySms,
        array  $channels = ['email']
    ): array {
        $results = [];

        if (in_array('email', $channels, true) && $toEmail) {
            $results['email'] = self::sendEmail($toEmail, $subject, $bodyHtml);
        }

        if (in_array('sms', $channels, true) && $toPhone) {
            $results['sms'] = self::sendSms($toPhone, $bodySms);
        }

        return $results;
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /** Quoted-printable encode for SMTP body */
    private static function qpEncode(string $str): string {
        return rtrim(chunk_split(quoted_printable_encode($str), 76, "\r\n"));
    }

    /** RFC 2047 encode a header value */
    private static function mimeEncode(string $str): string {
        if (!preg_match('/[^\x20-\x7E]/', $str)) return $str;
        return '=?UTF-8?B?' . base64_encode($str) . '?=';
    }

    // ── HTML email template ────────────────────────────────────────────────

    /**
     * Wrap content in a clean, branded HTML email template.
     */
    public static function htmlTemplate(string $title, string $content): string {
        $appName = APP_NAME;
        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>{$title}</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Inter,Helvetica,Arial,sans-serif">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:32px 0">
    <tr><td align="center">
      <table width="600" cellpadding="0" cellspacing="0"
             style="background:#ffffff;border-radius:12px;overflow:hidden;
                    box-shadow:0 4px 24px rgba(0,0,0,.08)">

        <!-- Header -->
        <tr>
          <td style="background:#0ea5e9;padding:28px 40px;text-align:center">
            <span style="color:#fff;font-size:22px;font-weight:700;letter-spacing:.02em">
              &#128202; {$appName}
            </span>
          </td>
        </tr>

        <!-- Body -->
        <tr>
          <td style="padding:36px 40px;color:#1e293b;font-size:15px;line-height:1.7">
            {$content}
          </td>
        </tr>

        <!-- Footer -->
        <tr>
          <td style="background:#f8fafc;padding:20px 40px;text-align:center;
                     color:#94a3b8;font-size:12px;border-top:1px solid #e2e8f0">
            This is a secure, automated message from {$appName}.<br>
            Please do not reply to this email.
          </td>
        </tr>

      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
    }
}
