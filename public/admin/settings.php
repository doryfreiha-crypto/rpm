<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$admin = currentUser();

$activeTab = $_GET['tab'] ?? 'email';
$tabs = ['email' => '📧 Email (SMTP)', 'sms' => '📱 SMS (Twilio)', 'video' => '🎥 Video (Daily.co)', 'push' => '🔔 Push (OneSignal)', 'retention' => '🗃️ Retention'];

// ── POST handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    // ── Save email settings ───────────────────────────────────────────────
    if ($action === 'save_email') {
        $data = [
            'mail_host'       => trim($_POST['mail_host']       ?? ''),
            'mail_port'       => trim($_POST['mail_port']       ?? '587'),
            'mail_encryption' => $_POST['mail_encryption']      ?? 'tls',
            'mail_user'       => trim($_POST['mail_user']       ?? ''),
            'mail_from'       => trim($_POST['mail_from']       ?? ''),
            'mail_from_name'  => trim($_POST['mail_from_name']  ?? ''),
        ];
        // Only update password if a new one was provided
        $newPass = trim($_POST['mail_pass'] ?? '');
        if ($newPass !== '') $data['mail_pass'] = $newPass;

        SettingsService::setMany($data, (int)$admin['id']);
        auditLog('update_settings', 'app_settings', 0);
        flash('success', 'Email settings saved.');
        redirect('/public/admin/settings.php?tab=email');
    }

    // test_email and test_sms are now handled via AJAX (api/test_notification.php)

    // ── Save SMS settings ─────────────────────────────────────────────────
    if ($action === 'save_sms') {
        $from = trim($_POST['twilio_from'] ?? '');
        // Normalise: strip non-digit/+ chars then ensure leading +
        $from = preg_replace('/[^\d+]/', '', $from);
        if ($from !== '' && $from[0] !== '+') $from = '+' . $from;
        $data = [
            'twilio_from' => $from,
        ];
        $sid   = trim($_POST['twilio_sid']   ?? '');
        $token = trim($_POST['twilio_token'] ?? '');
        // Only persist if the value looks like a real credential (not a mask placeholder)
        if ($sid   !== '' && !str_contains($sid, '•')) $data['twilio_sid']   = $sid;
        if ($token !== '' && !str_contains($token, '•')) $data['twilio_token'] = $token;

        SettingsService::setMany($data, (int)$admin['id']);
        auditLog('update_settings', 'app_settings', 0);
        flash('success', 'SMS settings saved.');
        redirect('/public/admin/settings.php?tab=sms');
    }

    // test_sms is handled via AJAX (api/test_notification.php)

    // ── Save Video / Daily.co settings ───────────────────────────────────
    if ($action === 'save_video') {
        $domain = trim($_POST['daily_domain'] ?? '');
        // Strip protocol and trailing .daily.co if user pasted the full URL
        $domain = preg_replace('#^https?://|\.daily\.co.*$#', '', $domain);
        $data   = ['daily_domain' => $domain];
        $apiKey = trim($_POST['daily_api_key'] ?? '');
        if ($apiKey !== '') $data['daily_api_key'] = $apiKey;

        SettingsService::setMany($data, (int)$admin['id']);
        auditLog('update_settings', 'app_settings', 0);
        flash('success', 'Video settings saved.');
        redirect('/public/admin/settings.php?tab=video');

    } elseif ($action === 'save_push') {
        $appId  = trim($_POST['onesignal_app_id']  ?? '');
        $apiKey = trim($_POST['onesignal_api_key']  ?? '');
        $data   = ['onesignal_app_id' => $appId];
        if ($apiKey !== '' && !str_contains($apiKey, '•')) {
            $data['onesignal_api_key'] = $apiKey;
        }
        SettingsService::setMany($data, (int)$admin['id']);
        auditLog('update_settings', 'app_settings', 0);
        flash('success', 'Push settings saved.');
        redirect('/public/admin/settings.php?tab=push');

    } elseif ($action === 'save_retention') {
        $days = max(365, (int)($_POST['data_retention_days'] ?? 2555));
        RetentionService::setRetentionDays($days, (int)$admin['id']);
        flash('success', 'Retention policy updated.');
        redirect('/public/admin/settings.php?tab=retention');

    } elseif ($action === 'run_retention') {
        $stats = RetentionService::purgeExpiredData(null, (int)$admin['id']);
        flash('success', 'Purge complete — ' . $stats['total_purged'] . ' record(s) removed.');
        redirect('/public/admin/settings.php?tab=retention');
    }
}

// ── Load current values ───────────────────────────────────────────────────
$s = SettingsService::all();

$pageTitle  = 'Platform Settings';
$activePage = 'settings';
// Call csrfToken() now to ensure the token is generated and stored in $_SESSION
// before we embed it in the meta tag (used by the AJAX test buttons).
$extraHead  = '<meta name="csrf-token" content="' . htmlspecialchars(csrfToken()) . '">';
include __DIR__ . '/../../includes/layout_header.php';
?>

<style>
.settings-card {
  background: var(--clr-surface);
  border: 1px solid var(--clr-border);
  border-radius: var(--radius);
  padding: 1.5rem 1.75rem;
  margin-bottom: 1.25rem;
  max-width: 720px;
}
.settings-card h3 {
  margin: 0 0 1.1rem;
  font-size: .95rem;
  font-weight: 700;
  color: var(--clr-text);
  display: flex;
  align-items: center;
  gap: .45rem;
}
.field-group {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: .75rem 1rem;
}
.field-group.single { grid-template-columns: 1fr; }
@media(max-width: 600px) { .field-group { grid-template-columns: 1fr; } }

.status-badge {
  display: inline-flex;
  align-items: center;
  gap: .35rem;
  padding: .25rem .75rem;
  border-radius: 9999px;
  font-size: .78rem;
  font-weight: 700;
}
.badge-ok  { background: #dcfce7; color: #15803d; }
.badge-off { background: #f1f5f9; color: #64748b; }

.test-bar {
  display: flex;
  align-items: flex-end;
  gap: .5rem;
  background: #f8fafc;
  border: 1px solid var(--clr-border);
  border-radius: var(--radius);
  padding: .875rem 1rem;
  margin-top: .25rem;
}
.test-bar input { flex: 1; min-width: 0; }
.help-text { font-size: .75rem; color: var(--clr-muted); margin-top: .2rem; }
.section-divider {
  border: none;
  border-top: 1px solid var(--clr-border);
  margin: 1.25rem 0;
}
.provider-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(175px,1fr));
  gap: .5rem;
  margin-bottom: 1rem;
}
.provider-btn {
  border: 1px solid var(--clr-border);
  border-radius: var(--radius);
  padding: .6rem .875rem;
  cursor: pointer;
  background: var(--clr-surface);
  text-align: left;
  transition: border-color .15s, background .15s;
  font-size: .82rem;
}
.provider-btn:hover { border-color: var(--clr-primary); background: #f0f9ff; }
.provider-btn strong { display: block; font-size: .85rem; margin-bottom: .1rem; }
.provider-btn span   { color: var(--clr-muted); font-size: .75rem; }
</style>

<!-- Page header -->
<div style="margin-bottom:1.5rem;display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
  <div>
    <h2 style="margin:0;font-size:1.15rem;font-weight:700">⚙️ Platform Settings</h2>
    <p class="text-muted" style="margin:.2rem 0 0;font-size:.83rem">
      Configure email, SMS, and notification channels.
    </p>
  </div>
</div>

<!-- Tabs -->
<div style="display:flex;gap:0;border-bottom:2px solid var(--clr-border);margin-bottom:1.5rem">
  <?php foreach ($tabs as $key => $label): ?>
  <a href="?tab=<?= $key ?>"
     style="padding:.55rem 1.25rem;font-size:.87rem;font-weight:<?= $activeTab===$key?'700':'500' ?>;
            color:<?= $activeTab===$key?'var(--clr-primary)':'var(--clr-muted)' ?>;
            border-bottom:<?= $activeTab===$key?'2px solid var(--clr-primary)':'2px solid transparent' ?>;
            margin-bottom:-2px;text-decoration:none;white-space:nowrap">
    <?= $label ?>
  </a>
  <?php endforeach; ?>
</div>

<?php /* ══════════════════════════════ EMAIL TAB ══════════════════════════════ */ ?>
<?php if ($activeTab === 'email'): ?>

<?php
$mailOk   = SettingsService::mailConfigured();
$mailHost = SettingsService::mailHost();
$mailUser = SettingsService::mailUser();
?>

<!-- Status banner -->
<div class="settings-card" style="padding:1rem 1.25rem;display:flex;align-items:center;
     justify-content:space-between;gap:1rem;flex-wrap:wrap">
  <div>
    <div style="font-weight:700;font-size:.95rem">SMTP Status</div>
    <div class="text-muted" style="font-size:.8rem;margin-top:.15rem">
      <?= $mailOk
          ? "Connected via <strong>" . e($mailHost) . "</strong> as <strong>" . e($mailUser) . "</strong>"
          : "Not configured — fill in the SMTP settings below to enable email delivery." ?>
    </div>
  </div>
  <span class="status-badge <?= $mailOk ? 'badge-ok' : 'badge-off' ?>">
    <?= $mailOk ? '✅ Active' : '⚪ Inactive' ?>
  </span>
</div>

<!-- Quick-fill provider presets -->
<div class="settings-card">
  <h3>⚡ Quick-fill Provider Presets</h3>
  <div class="provider-grid">
    <button type="button" class="provider-btn"
            onclick="fillProvider('smtp.gmail.com','587','tls')">
      <strong>Gmail</strong>
      <span>smtp.gmail.com:587 TLS</span>
    </button>
    <button type="button" class="provider-btn"
            onclick="fillProvider('smtp.mailtrap.io','587','tls')">
      <strong>Mailtrap</strong>
      <span>smtp.mailtrap.io:587 TLS — dev/testing</span>
    </button>
    <button type="button" class="provider-btn"
            onclick="fillProvider('smtp-relay.brevo.com','587','tls')">
      <strong>Brevo (Sendinblue)</strong>
      <span>smtp-relay.brevo.com:587 TLS</span>
    </button>
    <button type="button" class="provider-btn"
            onclick="fillProvider('smtp.sendgrid.net','587','tls')">
      <strong>SendGrid</strong>
      <span>smtp.sendgrid.net:587 TLS</span>
    </button>
    <button type="button" class="provider-btn"
            onclick="fillProvider('smtp.office365.com','587','tls')">
      <strong>Office 365</strong>
      <span>smtp.office365.com:587 TLS</span>
    </button>
    <button type="button" class="provider-btn"
            onclick="fillProvider('email-smtp.us-east-1.amazonaws.com','587','tls')">
      <strong>Amazon SES</strong>
      <span>email-smtp (us-east-1):587 TLS</span>
    </button>
  </div>
  <p class="help-text">Clicking a preset fills the host, port, and encryption fields. You still need to enter your username and password.</p>
</div>

<!-- SMTP form -->
<form method="POST">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="save_email">

  <div class="settings-card">
    <h3>🔌 Server Connection</h3>
    <div class="field-group">
      <div>
        <label>SMTP Host
          <input type="text" id="f-host" name="mail_host"
                 value="<?= e(SettingsService::mailHost()) ?>"
                 placeholder="smtp.gmail.com" autocomplete="off">
        </label>
        <p class="help-text">Hostname of your SMTP server</p>
      </div>
      <div>
        <label>Port
          <input type="number" id="f-port" name="mail_port"
                 value="<?= e(SettingsService::mailPort()) ?>"
                 min="1" max="65535" style="max-width:120px">
        </label>
        <p class="help-text">Usually 587 (STARTTLS) or 465 (SSL)</p>
      </div>
      <div>
        <label>Encryption
          <select id="f-enc" name="mail_encryption">
            <?php foreach (['tls'=>'STARTTLS (port 587)','ssl'=>'SSL / TLS (port 465)','none'=>'None'] as $v=>$l): ?>
            <option value="<?= $v ?>" <?= SettingsService::mailEncryption()===$v?'selected':'' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
    </div>
  </div>

  <div class="settings-card">
    <h3>🔑 Authentication</h3>
    <div class="field-group">
      <div>
        <label>SMTP Username / Email
          <input type="text" name="mail_user"
                 value="<?= e(SettingsService::mailUser()) ?>"
                 placeholder="you@example.com" autocomplete="off">
        </label>
        <p class="help-text">The email address or username used to log into SMTP</p>
      </div>
      <div>
        <label>SMTP Password / App Password
          <input type="password" name="mail_pass"
                 value="" placeholder="Leave blank to keep current"
                 autocomplete="new-password">
        </label>
        <p class="help-text">
          <?= SettingsService::mailPass() ? '🔒 Password saved — leave blank to keep it unchanged.' : 'Enter your SMTP password or App Password.' ?>
        </p>
      </div>
    </div>
  </div>

  <div class="settings-card">
    <h3>✉️ Sender Identity</h3>
    <div class="field-group">
      <div>
        <label>From Address
          <input type="email" name="mail_from"
                 value="<?= e(SettingsService::mailFrom()) ?>"
                 placeholder="no-reply@yoursite.com">
        </label>
        <p class="help-text">Must be authorised by your SMTP provider</p>
      </div>
      <div>
        <label>From Name
          <input type="text" name="mail_from_name"
                 value="<?= e(SettingsService::mailFromName()) ?>"
                 placeholder="RPM Platform">
        </label>
        <p class="help-text">Display name recipients will see</p>
      </div>
    </div>
  </div>

  <div style="max-width:720px;display:flex;gap:.5rem">
    <button type="submit" class="btn btn-primary">💾 Save Email Settings</button>
  </div>
</form>

<!-- Test email -->
<div class="settings-card" style="margin-top:1.25rem" id="email-test-card">
  <h3>🧪 Send a Test Email</h3>
  <?php if ($mailOk): ?>
  <div style="display:flex;align-items:flex-end;gap:.5rem;flex-wrap:wrap">
    <div style="flex:1;min-width:200px">
      <label style="margin:0">Recipient
        <input type="email" id="test-email-to"
               value="<?= e($admin['email'] ?? '') ?>"
               placeholder="you@example.com">
      </label>
    </div>
    <button type="button" class="btn btn-secondary" style="white-space:nowrap"
            onclick="sendTest('email')" id="test-email-btn">
      📤 Send Test Email
    </button>
  </div>
  <div id="test-email-result" style="display:none;margin-top:.875rem;padding:.75rem 1rem;
       border-radius:var(--radius);font-size:.87rem;font-weight:500"></div>
  <p class="help-text" style="margin-top:.5rem">
    Sends a real email using the SMTP settings above. The result appears here instantly.
  </p>
  <?php else: ?>
  <div style="background:#f8fafc;border:1px solid var(--clr-border);border-radius:var(--radius);
              padding:.75rem 1rem;font-size:.85rem;color:var(--clr-muted)">
    💡 Save valid SMTP credentials first (host + username), then the test button will appear.
  </div>
  <?php endif; ?>
</div>

<!-- Gmail tips -->
<div class="settings-card" style="background:#f0f9ff;border-color:#bae6fd;margin-top:1.25rem">
  <h3 style="color:#0369a1">💡 Gmail setup tips</h3>
  <ul style="margin:.25rem 0 0;padding-left:1.25rem;font-size:.83rem;line-height:1.8;color:#0c4a6e">
    <li>Enable <strong>2-Step Verification</strong> on your Google account.</li>
    <li>Go to <strong>Google Account → Security → App Passwords</strong> and generate one for "Mail".</li>
    <li>Use that 16-character App Password as the SMTP password here (not your Google account password).</li>
    <li>Username = your full Gmail address (e.g. <code>you@gmail.com</code>).</li>
  </ul>
</div>

<?php endif; /* email tab */ ?>

<?php /* ══════════════════════════════ SMS TAB ══════════════════════════════ */ ?>
<?php if ($activeTab === 'sms'): ?>

<?php $smsOk = SettingsService::smsConfigured(); ?>

<!-- Status banner -->
<div class="settings-card" style="padding:1rem 1.25rem;display:flex;align-items:center;
     justify-content:space-between;gap:1rem;flex-wrap:wrap">
  <div>
    <div style="font-weight:700;font-size:.95rem">Twilio SMS Status</div>
    <div class="text-muted" style="font-size:.8rem;margin-top:.15rem">
      <?= $smsOk
          ? "Configured — sending from <strong>" . e(SettingsService::twilioFrom()) . "</strong>"
          : "Not configured — add your Twilio credentials below to enable SMS delivery." ?>
    </div>
  </div>
  <span class="status-badge <?= $smsOk ? 'badge-ok' : 'badge-off' ?>">
    <?= $smsOk ? '✅ Active' : '⚪ Inactive' ?>
  </span>
</div>

<!-- Twilio form -->
<form method="POST">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="save_sms">

  <div class="settings-card">
    <h3>📞 Twilio Credentials</h3>
    <div class="field-group single">
      <div>
        <label>Account SID
          <input type="text" name="twilio_sid"
                 value=""
                 placeholder="<?= $smsOk ? '••••••••••••••••••••••••••••••• ' . substr(SettingsService::twilioSid(), -4) . '  (leave blank to keep)' : 'ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx' ?>"
                 autocomplete="off">
        </label>
        <p class="help-text">
          Found in your <a href="https://console.twilio.com/" target="_blank" style="color:var(--clr-primary)">Twilio Console</a> dashboard.
          <?= $smsOk ? '🔒 SID saved — leave blank to keep current, or enter a new one to replace.' : '' ?>
        </p>
      </div>
      <div>
        <label>Auth Token
          <input type="password" name="twilio_token"
                 value="" placeholder="Leave blank to keep current"
                 autocomplete="new-password">
        </label>
        <p class="help-text">
          <?= $smsOk ? '🔒 Token saved — leave blank to keep it unchanged.' : 'Your Twilio Auth Token from the console dashboard.' ?>
        </p>
      </div>
      <div>
        <label>From Number (E.164 format)
          <input type="text" name="twilio_from"
                 value="<?= e(SettingsService::twilioFrom()) ?>"
                 placeholder="+15551234567">
        </label>
        <p class="help-text">The Twilio phone number (or Messaging Service SID) to send from. Must start with +.</p>
      </div>
    </div>
  </div>

  <div style="max-width:720px;display:flex;gap:.5rem">
    <button type="submit" class="btn btn-primary">💾 Save SMS Settings</button>
  </div>
</form>

<!-- Test SMS -->
<div class="settings-card" style="margin-top:1.25rem" id="sms-test-card">
  <h3>🧪 Send a Test SMS</h3>
  <?php if ($smsOk): ?>
  <div style="display:flex;align-items:flex-end;gap:.5rem;flex-wrap:wrap">
    <div style="flex:1;min-width:200px">
      <label style="margin:0">Phone Number
        <input type="tel" id="test-sms-to" placeholder="+15551234567">
      </label>
    </div>
    <button type="button" class="btn btn-secondary" style="white-space:nowrap"
            onclick="sendTest('sms')" id="test-sms-btn">
      📤 Send Test SMS
    </button>
  </div>
  <div id="test-sms-result" style="display:none;margin-top:.875rem;padding:.75rem 1rem;
       border-radius:var(--radius);font-size:.87rem;font-weight:500"></div>
  <p class="help-text" style="margin-top:.5rem">
    Sends a real SMS using your Twilio credentials. The result appears here instantly.
  </p>
  <?php else: ?>
  <div style="background:#f8fafc;border:1px solid var(--clr-border);border-radius:var(--radius);
              padding:.75rem 1rem;font-size:.85rem;color:var(--clr-muted)">
    💡 Save valid Twilio credentials first (SID + token + from number), then the test button will appear.
  </div>
  <?php endif; ?>
</div>

<!-- Twilio tips -->
<div class="settings-card" style="background:#fdf4ff;border-color:#e9d5ff;margin-top:1.25rem">
  <h3 style="color:#7e22ce">💡 Twilio setup tips</h3>
  <ul style="margin:.25rem 0 0;padding-left:1.25rem;font-size:.83rem;line-height:1.8;color:#581c87">
    <li>Sign up for a free account at <a href="https://www.twilio.com/" target="_blank" style="color:#7e22ce">twilio.com</a> (free trial includes test credits).</li>
    <li>Get a phone number in the Twilio Console and use it as the "From Number".</li>
    <li>Your <strong>Account SID</strong> and <strong>Auth Token</strong> are on the main Console dashboard.</li>
    <li>During trial, you can only send to verified numbers. Upgrade your account for unrestricted sending.</li>
  </ul>
</div>

<?php endif; /* sms tab */ ?>

<?php if ($activeTab === 'video'):
  $videoOk = SettingsService::dailyConfigured();
?>

<!-- ══════════════════════════════════════════════════════════════════════
     VIDEO (Daily.co) TAB
     ══════════════════════════════════════════════════════════════════════ -->

<!-- Status badge -->
<div class="settings-card" style="padding:1rem 1.25rem;display:flex;align-items:center;gap:.75rem;margin-bottom:1rem">
  <?php if ($videoOk): ?>
    <span style="background:#dcfce7;color:#15803d;font-size:.8rem;font-weight:700;padding:.25rem .75rem;border-radius:9999px">✅ Connected</span>
    <span style="font-size:.85rem;color:var(--clr-muted)">Daily.co is configured and ready.</span>
  <?php else: ?>
    <span style="background:#fef3c7;color:#92400e;font-size:.8rem;font-weight:700;padding:.25rem .75rem;border-radius:9999px">⚙️ Not configured</span>
    <span style="font-size:.85rem;color:var(--clr-muted)">Enter your Daily.co API key and domain to enable video consultations.</span>
  <?php endif; ?>
</div>

<!-- Configuration form -->
<form method="POST">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="save_video">

  <div class="settings-card">
    <h3>🔑 API Credentials</h3>

    <div class="form-row">
      <label>API Key
        <input type="password" name="daily_api_key"
               placeholder="<?= $videoOk ? '(leave blank to keep current)' : 'dXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX' ?>"
               autocomplete="off">
      </label>
      <span class="help-text">
        Found in <a href="https://dashboard.daily.co/developers" target="_blank" rel="noopener">Daily.co Dashboard → Developers</a>.
        Leave blank to keep the current key.
      </span>
    </div>

    <div class="form-row">
      <label>Domain <span style="font-size:.75rem;color:var(--clr-muted)">(subdomain only)</span>
        <div style="display:flex;align-items:center;gap:.5rem">
          <input type="text" name="daily_domain"
                 value="<?= e(SettingsService::dailyDomain()) ?>"
                 placeholder="myapp"
                 style="flex:1">
          <span style="white-space:nowrap;font-size:.9rem;color:var(--clr-muted)">.daily.co</span>
        </div>
      </label>
      <span class="help-text">
        Enter only the subdomain part (e.g. <code>myapp</code> for <code>myapp.daily.co</code>).
        You can also paste the full URL — it will be stripped automatically.
      </span>
    </div>

    <button type="submit" class="btn btn-primary">💾 Save Video Settings</button>
  </div>
</form>

<!-- Test connection -->
<div class="settings-card" id="video-test-card">
  <h3>🧪 Test Connection</h3>
  <?php if ($videoOk): ?>
  <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
    <button type="button" class="btn btn-secondary" onclick="testDailyConnection()" id="test-video-btn">
      🔗 Test API Connection
    </button>
    <span style="font-size:.82rem;color:var(--clr-muted)">Verifies your API key is valid by calling the Daily.co API.</span>
  </div>
  <div id="test-video-result" style="display:none;margin-top:.875rem;padding:.75rem 1rem;
       border-radius:var(--radius);font-size:.87rem;font-weight:500"></div>
  <?php else: ?>
  <div style="background:#f8fafc;border:1px solid var(--clr-border);border-radius:var(--radius);
              padding:.75rem 1rem;font-size:.85rem;color:var(--clr-muted)">
    💡 Save your API key and domain first, then test the connection.
  </div>
  <?php endif; ?>
</div>

<!-- Setup tips -->
<div class="settings-card" style="background:#f0f9ff;border-color:#bae6fd">
  <h3 style="color:#0c4a6e">💡 Daily.co setup guide</h3>
  <ol style="margin:.25rem 0 0;padding-left:1.4rem;font-size:.83rem;line-height:1.9;color:#0369a1">
    <li>
      Sign up for a <strong>free account</strong> at
      <a href="https://www.daily.co/" target="_blank" rel="noopener" style="color:#0369a1">daily.co</a>
      — includes 2,000 participant-minutes/month free.
    </li>
    <li>
      In the <a href="https://dashboard.daily.co/" target="_blank" rel="noopener" style="color:#0369a1">Daily Dashboard</a>,
      go to <strong>Developers → API keys</strong> and create a new key.
    </li>
    <li>
      Your <strong>domain</strong> is shown on the Dashboard home page (e.g. <code>yourapp.daily.co</code> → enter <code>yourapp</code>).
    </li>
    <li>Rooms are created as <strong>private</strong> — only authenticated participants can join.</li>
    <li>Each participant receives a unique, time-limited meeting token — no login required.</li>
    <li>Rooms auto-expire after the scheduled session ends (+ 30 min grace period).</li>
    <li>For HIPAA compliance, <a href="https://www.daily.co/hipaa" target="_blank" rel="noopener" style="color:#0369a1">sign a BAA with Daily.co</a>
        (available on paid plans).</li>
  </ol>
</div>

<?php endif; /* video tab */ ?>

<?php if ($activeTab === 'push'): ?>
<?php $pushOk = SettingsService::pushConfigured(); ?>

<div class="settings-header">
  <div>
    <h2>🔔 Browser Push Notifications</h2>
    <p class="settings-desc">
      Deliver real-time browser push notifications (even when the tab is not active) via
      <a href="https://onesignal.com/" target="_blank" style="color:var(--clr-primary)">OneSignal</a>.
      Free tier supports unlimited web subscribers.
    </p>
  </div>
  <div>
    <span class="status-badge <?= $pushOk ? 'badge-ok' : 'badge-off' ?>">
      <?= $pushOk ? '✅ Active' : '⚪ Inactive' ?>
    </span>
  </div>
</div>

<?php if ($pushOk): ?>
<div class="alert alert-success" style="margin-bottom:1rem">
  OneSignal is configured. The browser push prompt will appear automatically for logged-in users.
</div>
<?php endif; ?>

<form method="POST">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="save_push">

  <div class="settings-card">
    <h3>📋 OneSignal Credentials</h3>
    <div class="field-group single">
      <div>
        <label>App ID
          <input type="text" name="onesignal_app_id"
                 value="<?= e(SettingsService::onesignalAppId()) ?>"
                 placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
                 autocomplete="off">
        </label>
        <p class="help-text">
          Found in your <a href="https://app.onesignal.com/" target="_blank"
                           style="color:var(--clr-primary)">OneSignal Dashboard</a>
          under Settings → Keys & IDs.
        </p>
      </div>
      <div>
        <label>REST API Key
          <input type="password" name="onesignal_api_key"
                 value="" placeholder="<?= $pushOk ? '••••••••  (leave blank to keep)' : 'Enter REST API Key' ?>"
                 autocomplete="new-password">
        </label>
        <p class="help-text">
          <?= $pushOk ? '🔒 Key saved — leave blank to keep current.' : 'The REST API Key from OneSignal → Settings → Keys & IDs.' ?>
        </p>
      </div>
    </div>
  </div>

  <div style="max-width:720px;display:flex;gap:.5rem;margin-top:1rem">
    <button type="submit" class="btn btn-primary">💾 Save Push Settings</button>
    <?php if ($pushOk): ?>
    <button type="button" class="btn btn-secondary" onclick="testPush()">📤 Send Test Push to Me</button>
    <?php endif; ?>
  </div>
</form>

<div id="push-test-result" style="display:none;margin-top:.875rem;max-width:720px;
     padding:.75rem 1rem;border-radius:.4rem;font-size:.875rem"></div>

<div class="settings-card" style="margin-top:1.5rem">
  <h3>🚀 OneSignal Setup Guide</h3>
  <ol style="font-size:.875rem;line-height:1.8;padding-left:1.2rem;color:var(--clr-text)">
    <li>Create a free account at <a href="https://onesignal.com/" target="_blank"
        style="color:var(--clr-primary)">onesignal.com</a>.</li>
    <li>Create a new App → select <strong>Web</strong> as the platform.</li>
    <li>Choose <strong>Custom Code</strong> as the integration type.</li>
    <li>Enter your site URL (must be <strong>HTTPS</strong> in production; use
        <a href="https://ngrok.com/" target="_blank" style="color:var(--clr-primary)">ngrok</a>
        for local testing).</li>
    <li>Copy the <strong>App ID</strong> and <strong>REST API Key</strong> from
        Settings → Keys & IDs into the fields above.</li>
    <li>Upload <code>OneSignalSDKWorker.js</code> to the root of your web server
        (already created at <code>/public/OneSignalSDKWorker.js</code>).</li>
    <li>After saving, reload any page — OneSignal will prompt users to allow notifications.</li>
  </ol>
  <div style="margin-top:.75rem;padding:.65rem .9rem;background:#fef3c7;border-radius:.4rem;
              font-size:.82rem;color:#92400e">
    ⚠️ <strong>HTTPS required:</strong> Browser push notifications only work over HTTPS.
    For local development use ngrok (<code>ngrok http 80</code>) to get a temporary HTTPS URL.
  </div>
</div>

<?php endif; /* push tab */ ?>

<?php if ($activeTab === 'retention'):
  $retentionDays = RetentionService::getRetentionDays();
  $runLog        = RetentionService::getRunLog(10);
?>
<div class="card" style="margin-bottom:1rem">
  <div class="card-title">🗃️ Data Retention Policy</div>
  <p style="font-size:.82rem;color:var(--clr-muted);margin-bottom:.85rem;line-height:1.6">
    HIPAA requires health information to be retained for at least <strong>6 years</strong> from creation.
    Records beyond the configured period are purged (audit logs, login attempts, password reset tokens).
    Clinical patient records are preserved regardless of this setting.
  </p>
  <form method="POST" style="display:flex;align-items:flex-end;gap:1rem;flex-wrap:wrap">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save_retention">
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.3rem">
        Retention Period (days) — minimum 365
      </label>
      <input type="number" name="data_retention_days" value="<?= $retentionDays ?>"
             min="365" step="1" style="width:160px">
      <div style="font-size:.73rem;color:var(--clr-muted);margin-top:.2rem">
        Current: <?= $retentionDays ?> days (<?= round($retentionDays/365, 1) ?> years)
      </div>
    </div>
    <button class="btn btn-primary btn-sm">💾 Save Policy</button>
  </form>
</div>

<div class="card" style="margin-bottom:1rem">
  <div class="card-title">🚿 Run Purge Now</div>
  <p style="font-size:.82rem;color:var(--clr-muted);margin-bottom:.85rem">
    Manually trigger a purge run using the current retention policy (<?= $retentionDays ?> days).
    This is safe to run at any time.
  </p>
  <form method="POST" onsubmit="return confirm('Run data purge for records older than <?= $retentionDays ?> days?')">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="run_retention">
    <button class="btn btn-secondary btn-sm">🗑 Run Purge Now</button>
  </form>
</div>

<?php if ($runLog): ?>
<div class="card" style="padding:0;overflow:hidden">
  <div style="padding:.75rem 1rem;font-weight:700;font-size:.88rem;border-bottom:1px solid var(--clr-border)">
    Recent Purge Runs
  </div>
  <table style="width:100%;border-collapse:collapse;font-size:.82rem">
    <thead>
      <tr style="background:#f8fafc">
        <th style="padding:.5rem .85rem;text-align:left">Date</th>
        <th style="padding:.5rem .85rem;text-align:left">Policy (days)</th>
        <th style="padding:.5rem .85rem;text-align:right">Records Purged</th>
        <th style="padding:.5rem .85rem;text-align:left">Run By</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($runLog as $run): ?>
    <tr style="border-top:1px solid var(--clr-border)">
      <td style="padding:.5rem .85rem"><?= date('d M Y H:i', strtotime($run['run_at'])) ?></td>
      <td style="padding:.5rem .85rem"><?= $run['policy_days'] ?> days</td>
      <td style="padding:.5rem .85rem;text-align:right;font-weight:600">
        <?= number_format($run['records_purged']) ?>
      </td>
      <td style="padding:.5rem .85rem;color:var(--clr-muted)">
        <?= $run['run_by_name'] ?? 'Scheduled' ?>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<?php endif; /* retention tab */ ?>

<script>
/* ── Provider preset fill ─────────────────────────────────────── */
function fillProvider(host, port, enc) {
  var fh = document.getElementById('f-host');
  var fp = document.getElementById('f-port');
  var fe = document.getElementById('f-enc');
  if (fh) fh.value = host;
  if (fp) fp.value = port;
  if (fe) fe.value = enc;
  if (fh) { fh.scrollIntoView({ behavior: 'smooth', block: 'center' }); fh.focus(); }
}

/* ── AJAX test sender ─────────────────────────────────────────── */
function sendTest(channel) {
  var toEl  = document.getElementById('test-' + channel + '-to');
  var btn   = document.getElementById('test-' + channel + '-btn');
  var res   = document.getElementById('test-' + channel + '-result');
  if (!toEl || !btn || !res) return;

  var to = toEl.value.trim();
  if (!to) { toEl.focus(); toEl.style.outline = '2px solid #ef4444'; return; }
  toEl.style.outline = '';

  // Loading state
  btn.disabled = true;
  btn.textContent = '⏳ Sending…';
  res.style.display = 'none';

  var csrfToken = document.querySelector('meta[name="csrf-token"]') ?
                  document.querySelector('meta[name="csrf-token"]').content :
                  '<?= $_SESSION[CSRF_TOKEN_KEY] ?? '' ?>';

  var form = new FormData();
  form.append('channel', channel);
  form.append('to', to);
  form.append(<?= json_encode(CSRF_TOKEN_KEY) ?>, csrfToken);

  fetch('<?= APP_PATH ?>/api/test_notification.php', {
    method: 'POST',
    body: form,
    credentials: 'same-origin',
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  })
  .then(function(r) { return r.json(); })
  .then(function(data) {
    res.style.display = 'block';
    if (data.ok) {
      res.style.background = '#dcfce7';
      res.style.border     = '1px solid #86efac';
      res.style.color      = '#15803d';
      res.innerHTML = '✅ ' + data.message;
    } else {
      res.style.background = '#fef2f2';
      res.style.border     = '1px solid #fca5a5';
      res.style.color      = '#991b1b';
      res.innerHTML = '❌ ' + data.message;
    }
  })
  .catch(function(err) {
    res.style.display    = 'block';
    res.style.background = '#fef2f2';
    res.style.border     = '1px solid #fca5a5';
    res.style.color      = '#991b1b';
    res.innerHTML = '❌ Network error: ' + err.message;
  })
  .finally(function() {
    btn.disabled = false;
    btn.textContent = channel === 'email' ? '📤 Send Test Email' : '📤 Send Test SMS';
    res.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  });
}

/* ── Daily.co connection test ─────────────────────────────────── */
function testDailyConnection() {
  var btn = document.getElementById('test-video-btn');
  var res = document.getElementById('test-video-result');
  if (!btn || !res) return;

  btn.disabled = true;
  btn.textContent = '⏳ Testing…';
  res.style.display = 'none';

  var csrfToken = document.querySelector('meta[name="csrf-token"]')
                ? document.querySelector('meta[name="csrf-token"]').content : '';

  fetch('<?= APP_PATH ?>/api/test_notification.php', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-Token': csrfToken
    },
    body: JSON.stringify({ channel: 'daily_test' })
  })
  .then(function(r) { return r.json(); })
  .then(function(data) {
    res.style.display = 'block';
    if (data.ok) {
      res.style.background = '#f0fdf4';
      res.style.border     = '1px solid #86efac';
      res.style.color      = '#15803d';
      res.innerHTML = '✅ ' + (data.message || 'Connection successful!');
    } else {
      res.style.background = '#fef2f2';
      res.style.border     = '1px solid #fca5a5';
      res.style.color      = '#991b1b';
      res.innerHTML = '❌ ' + (data.message || 'Connection failed.');
    }
  })
  .catch(function(err) {
    res.style.display    = 'block';
    res.style.background = '#fef2f2';
    res.style.border     = '1px solid #fca5a5';
    res.style.color      = '#991b1b';
    res.innerHTML = '❌ Network error: ' + err.message;
  })
  .finally(function() {
    btn.disabled = false;
    btn.textContent = '🔗 Test API Connection';
    res.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  });
}

function testPush() {
  var res = document.getElementById('push-test-result');
  if (!res) return;
  res.style.display = 'block';
  res.style.background = '#f0f9ff';
  res.style.border = '1px solid #bae6fd';
  res.style.color = '#0369a1';
  res.innerHTML = '⏳ Sending test push notification to your browser…';

  // Use the notifications API to send a push to the current user
  var csrf = document.querySelector('meta[name="csrf-token"]')
           ? document.querySelector('meta[name="csrf-token"]').content : '';
  fetch('<?= APP_PATH ?>/api/test_notification.php', {
    method: 'POST',
    headers: {'Content-Type':'application/json','X-CSRF-Token': csrf},
    body: JSON.stringify({channel: 'push_test'})
  })
  .then(r => r.json())
  .then(data => {
    if (data.ok) {
      res.style.background = '#f0fdf4'; res.style.border = '1px solid #86efac'; res.style.color = '#15803d';
      res.innerHTML = '✅ ' + (data.message || 'Test push sent!');
    } else {
      res.style.background = '#fef2f2'; res.style.border = '1px solid #fca5a5'; res.style.color = '#991b1b';
      res.innerHTML = '❌ ' + (data.message || 'Failed.');
    }
  })
  .catch(err => {
    res.style.background = '#fef2f2'; res.style.border = '1px solid #fca5a5'; res.style.color = '#991b1b';
    res.innerHTML = '❌ Network error: ' + err.message;
  });
}
</script>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
