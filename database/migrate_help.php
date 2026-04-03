<?php
/**
 * Migration: help_articles table
 * Creates the help center content store and seeds starter articles for every role.
 * Run once: php database/migrate_help.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

DB::execute("
CREATE TABLE IF NOT EXISTS help_articles (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role        VARCHAR(20)  NULL         COMMENT 'NULL = visible to all roles',
    type        ENUM('guide','faq')       NOT NULL DEFAULT 'guide',
    category    VARCHAR(100)              NOT NULL DEFAULT 'General',
    title       VARCHAR(255)              NOT NULL COMMENT 'Guide: section heading | FAQ: question',
    content     TEXT                      NOT NULL COMMENT 'Guide: HTML body     | FAQ: answer text',
    sort_order  SMALLINT UNSIGNED         NOT NULL DEFAULT 0,
    published   TINYINT(1)               NOT NULL DEFAULT 1,
    created_at  TIMESTAMP                NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP                NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_role_type (role, type),
    INDEX idx_published (published)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", []);
echo "help_articles table OK\n";

$existing = DB::queryOne("SELECT COUNT(*) AS n FROM help_articles", []);
if ((int)($existing['n'] ?? 0) > 0) {
    echo "Already seeded — skipping.\n";
    echo "Done.\n";
    exit;
}

$seeds = [
    // ── Global (all roles) ───────────────────────────────────────────────────
    [null, 'guide', 'Getting Started', 'Signing In', '<p>Navigate to the application URL and enter your email address and password. First-time users will be asked to acknowledge the Privacy &amp; Security Notice before accessing the system.</p><p>If you have forgotten your password, click <strong>Forgot your password?</strong> on the login page and follow the email instructions.</p>', 1],
    [null, 'guide', 'Getting Started', 'Changing Your Password', '<p>Go to the user menu in the sidebar and click <strong>Change Password</strong>. Passwords must be at least 12 characters and include uppercase, lowercase, a number, and a symbol. Passwords expire every 90 days.</p>', 2],
    [null, 'guide', 'Getting Started', 'Session Timeout', '<p>For security, your session will show an inactivity warning after 14 minutes and automatically log you out after 15 minutes of no activity. Save your work regularly.</p>', 3],
    [null, 'faq',   'Account',         'I forgot my password — what do I do?', 'Click <strong>Forgot your password?</strong> on the login page. Enter your email address and you will receive a reset link. The link expires after 1 hour.', 1],
    [null, 'faq',   'Account',         'Why was I logged out automatically?', 'The system enforces a 15-minute inactivity timeout to protect patient data. Simply log in again to continue.', 2],
    [null, 'faq',   'Account',         'How do I enable browser notifications?', 'Open the application via its HTTPS URL. A notification permission prompt will appear after a few seconds — click <strong>Allow</strong>. You can also manage permissions via the browser lock icon in the address bar.', 3],

    // ── Admin ────────────────────────────────────────────────────────────────
    ['admin', 'guide', 'User Management',    'Adding & Managing Users', '<p>Go to <strong>Administration → Users</strong>. Click <strong>+ Add User</strong> to create a new account. Assign a role, enter the user\'s email address, and set a temporary password. The user will be prompted to change it on first login.</p><p>To edit an existing user, click <strong>Edit</strong> next to their name. To manage a clinical staff member\'s availability, click the <strong>Availability</strong> button.</p>', 1],
    ['admin', 'guide', 'User Management',    'Roles Overview', '<ul><li><strong>Admin</strong> — full system access, settings, compliance, user management</li><li><strong>Physician / APP</strong> — clinical care, alerts, teleconsult, tasks</li><li><strong>Nurse / MA</strong> — patient monitoring, vitals review, messaging</li><li><strong>Patient</strong> — self-service: vitals, questionnaires, messages, appointments</li></ul>', 2],
    ['admin', 'guide', 'Compliance',          'HIPAA Compliance Checklist', '<p>Go to <strong>Compliance &amp; Security → Compliance</strong> to view the real-time HIPAA checklist. The dashboard highlights controls that need attention. Review the <strong>Security Incidents</strong> tab to log and track any breaches and their 60-day HHS notification deadlines.</p>', 3],
    ['admin', 'guide', 'Compliance',          'Business Associate Agreements', '<p>Go to <strong>Compliance &amp; Security → BAA Tracking</strong> to manage agreements with third-party vendors that process ePHI (e.g. Twilio, Daily.co). Keep BAA status and expiry dates up to date to remain HIPAA-compliant.</p>', 4],
    ['admin', 'guide', 'System',              'Settings Overview', '<p>Go to <strong>System → Settings</strong> to configure SMTP email, SMS (Twilio), video (Daily.co), push notifications (OneSignal), and data retention policy. Each tab has a <strong>Test</strong> button to verify the configuration without sending to real users.</p>', 5],
    ['admin', 'guide', 'Audit & Security',    'Reviewing the Audit Log', '<p>Go to <strong>Compliance &amp; Security → Audit Log</strong>. Filter by user, action type, or date range. Click <strong>Verify Integrity</strong> to re-compute all row hashes and detect any tampering with log records.</p>', 6],
    ['admin', 'faq',   'Administration',      'How do I reset a user\'s password?', 'Go to <strong>Administration → Users</strong>, click <strong>Edit</strong> next to the user, enter a new temporary password, and save. Inform the user — they will be prompted to change it at next login.', 1],
    ['admin', 'faq',   'Administration',      'How do I configure push notifications?', 'Go to <strong>Settings → Push</strong>, enter your OneSignal App ID and REST API Key, and click Save. The application must be accessed over HTTPS for push to work. Use the <strong>Send Test Push</strong> button to verify.', 2],
    ['admin', 'faq',   'Compliance',          'What happens when a data retention purge runs?', 'Audit log entries older than the configured retention period (default 7 years) are permanently deleted. A log entry is created each time a purge runs. You can view the purge history in <strong>Settings → Retention</strong>.', 3],

    // ── Doctor / APP ─────────────────────────────────────────────────────────
    ['doctor', 'guide', 'Patients',     'Viewing a Patient Profile', '<p>Go to <strong>Patients</strong> and click a patient\'s name. The profile dashboard shows recent alerts, vitals trends, demographics, active conditions, medications, and documents — in priority order with the most clinically relevant information at the top.</p>', 1],
    ['doctor', 'guide', 'Patients',     'Reviewing Alerts', '<p>Go to <strong>Alerts</strong> to see all open patient alerts ordered by severity. Click an alert to view context including the triggering vital reading. Acknowledge alerts once reviewed to clear them from the active queue.</p>', 2],
    ['doctor', 'guide', 'Teleconsult',  'Starting a Video Consultation', '<p>Go to <strong>Teleconsult</strong> and select the patient. Click <strong>Start Session</strong> to launch the Daily.co video room. Share the guest link with the patient — they can join from any browser without installing software.</p>', 3],
    ['doctor', 'guide', 'Tasks',        'Managing Tasks', '<p>Go to <strong>Tasks</strong> to view tasks assigned to you or that you have created. Tasks can be assigned to any staff member, prioritised, and linked to a patient. Mark tasks complete once done.</p>', 4],
    ['doctor', 'faq',   'Clinical',     'How do I see a patient\'s vital history?', 'Open the patient profile and click the <strong>Vitals</strong> tab, or go to <strong>Patients → [patient name] → Vitals</strong>. Charts and a tabular history with trend indicators are displayed for each vital type.', 1],
    ['doctor', 'faq',   'Clinical',     'How do I order a questionnaire for a patient?', 'Go to <strong>Questionnaires</strong>, select the template, and assign it to the patient with a due date. The patient will see it in their portal under <strong>My Questionnaires</strong>.', 2],

    // ── Nurse ────────────────────────────────────────────────────────────────
    ['nurse', 'guide', 'Monitoring',   'Daily Alert Review', '<p>Check the <strong>Alerts</strong> section each shift. Alerts are colour-coded by severity: <span style="color:#ef4444">critical</span>, <span style="color:#f59e0b">warning</span>, and <span style="color:#3b82f6">info</span>. Escalate critical alerts to the supervising physician immediately.</p>', 1],
    ['nurse', 'guide', 'Monitoring',   'Recording Vitals', '<p>Open a patient profile and go to the <strong>Vitals</strong> tab. Click <strong>Record Reading</strong> and enter the values. Out-of-range values will automatically generate an alert based on the patient\'s configured thresholds.</p>', 2],
    ['nurse', 'guide', 'Availability', 'Setting Your Availability', '<p>Go to <strong>My Availability</strong> in the sidebar. Set your recurring weekly schedule by toggling each day and entering start/end times. Add date-specific exceptions (days off or extended hours) in the <strong>Exceptions</strong> section below.</p>', 3],
    ['nurse', 'faq',   'Monitoring',   'What do I do if a patient\'s vitals are outside the normal range?', 'An alert is created automatically. Review the alert in the <strong>Alerts</strong> section, contact the patient if needed, and escalate to the physician per your escalation protocol. Document your actions via the patient\'s event log.', 1],
    ['nurse', 'faq',   'Communication','How do I message a patient?', 'Go to <strong>Messages</strong> and click <strong>New Message</strong>. Select the patient from the dropdown. Messages are delivered in-app and can trigger a notification if the patient has push enabled.', 2],

    // ── Medical Assistant ─────────────────────────────────────────────────────
    ['ma', 'guide', 'Patients',      'Adding a New Patient', '<p>Go to <strong>Patients → Add Patient</strong>. Fill in demographics, contact details, insurance, and guarantor information. Assign a primary physician. The patient will receive onboarding instructions to activate their portal account.</p>', 1],
    ['ma', 'guide', 'Appointments',  'Scheduling Appointments', '<p>Go to <strong>Appointments</strong> and click <strong>+ New Appointment</strong>. Select the patient, provider, date, time, and appointment type. The patient and provider will receive a notification.</p>', 2],
    ['ma', 'guide', 'Availability',  'Setting Your Availability', '<p>Go to <strong>My Availability</strong> in the sidebar to configure your weekly schedule and any exceptions such as days off.</p>', 3],
    ['ma', 'faq',   'Patients',      'How do I update a patient\'s insurance details?', 'Open the patient profile, go to the <strong>Insurance</strong> tab, and click <strong>Edit</strong>. Update the fields and save. Changes are logged in the audit trail.', 1],

    // ── Patient ───────────────────────────────────────────────────────────────
    ['patient', 'guide', 'My Health',       'Viewing Your Vitals', '<p>Go to <strong>My Health → Vitals</strong> to see your recorded readings including blood pressure, heart rate, oxygen saturation, temperature, and weight. A chart shows your trend over time.</p>', 1],
    ['patient', 'guide', 'My Health',       'Completing a Questionnaire', '<p>Go to <strong>My Health → Questionnaires</strong> to see questionnaires assigned by your care team. Click <strong>Start</strong> and answer all questions. Your care team will be notified when you submit.</p>', 2],
    ['patient', 'guide', 'Communication',   'Messaging Your Care Team', '<p>Go to <strong>Messages</strong> to send a message to your care team. You will receive a reply in the same thread. Browser notifications will alert you to new messages if you have allowed them.</p>', 3],
    ['patient', 'guide', 'Care',            'Joining a Video Appointment', '<p>When your provider starts a video session, you will receive a notification with a join link. Click the link to open the teleconsult in your browser. No downloads are required — just allow camera and microphone access when prompted.</p>', 4],
    ['patient', 'guide', 'My Data',         'Downloading Your Records', '<p>Go to your <strong>Dashboard</strong> and click <strong>Download My Records</strong> to export your health data as a JSON file. This is your right under HIPAA §164.524.</p>', 5],
    ['patient', 'faq',   'My Health',       'What do the alert colours mean?', '<span style="color:#ef4444">Red</span> = critical (contact your care team immediately), <span style="color:#f59e0b">amber</span> = warning (review soon), <span style="color:#3b82f6">blue</span> = informational.', 1],
    ['patient', 'faq',   'My Health',       'How do I update my contact details?', 'Contact your care team or medical assistant — they can update your demographics and contact information on your behalf.', 2],
    ['patient', 'faq',   'Communication',   'How do I turn on notifications?', 'Open the app in your browser and allow the notification prompt that appears. If you dismissed it, click the lock icon in the browser address bar, find <strong>Notifications</strong>, and set it to <strong>Allow</strong>.', 3],
    ['patient', 'faq',   'Appointments',    'Can I cancel or reschedule an appointment?', 'Send a message to your care team through the <strong>Messages</strong> section requesting the change. They will update the appointment and confirm with you.', 4],
];

$stmt = 'INSERT INTO help_articles (role, type, category, title, content, sort_order) VALUES (?,?,?,?,?,?)';
foreach ($seeds as $row) {
    DB::execute($stmt, $row);
}
echo "Seeded " . count($seeds) . " starter help articles.\n";
echo "Done.\n";
