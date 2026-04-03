<?php
// Signal to security.php that video CSP + camera/mic permissions are needed
define('TELECONSULT_JOIN_PAGE', true);

require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$user  = currentUser();
$token = trim($_GET['token'] ?? '');

if (!$token) {
    flash('error', 'Invalid session link.');
    redirect('/public/teleconsult.php');
}

$session = TeleconsultService::getByToken($token);
if (!$session) {
    flash('error', 'Session not found or link has expired.');
    redirect('/public/teleconsult.php');
}

// Only the patient or the assigned doctor may join
$isDoctor  = (int)$user['id'] === (int)$session['doctor_id'];
$isPatient = (int)$user['id'] === (int)$session['patient_id'];
if (!$isDoctor && !$isPatient && $user['role'] !== 'admin') {
    flash('error', 'You are not authorised to join this session.');
    redirect('/public/dashboard.php');
}

// Auto-save notes via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_notes'])) {
    verifyCsrf();
    TeleconsultService::saveNotes((int)$session['id'], trim($_POST['doctor_notes'] ?? ''));
    echo json_encode(['ok' => true]);
    exit;
}

// End session (form POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['end_session'])) {
    verifyCsrf();
    TeleconsultService::endSession((int)$session['id'], trim($_POST['doctor_notes'] ?? ''));
    flash('success', 'Session completed and notes saved.');
    redirect('/public/teleconsult.php');
}

// Mark as started when joining (only once)
if ($session['status'] === 'scheduled') {
    TeleconsultService::startSession((int)$session['id']);
    $session['status'] = 'active';
}

// ── Build Daily.co room URL with a private meeting token ──────────────────
$dailyConfigured = DailyService::configured();
$dailyUrl        = '';
$dailyError      = '';

if ($dailyConfigured && $session['status'] !== 'cancelled') {
    try {
        // Session expiry = scheduled_at + duration + 30 min grace period
        $expiry = strtotime($session['scheduled_at'])
                + ($session['duration_min'] * 60)
                + 1800;
        $expiry = max($expiry, time() + 3600); // at least 1 hour from now

        // Ensure the Daily room exists (creates it if not)
        DailyService::ensureRoom($session['room_token'], $expiry);

        // Generate a personal meeting token for this participant
        $meetingToken = DailyService::createToken(
            $session['room_token'],
            $user['full_name'],
            $isDoctor,   // doctors are room owners
            $expiry
        );

        $roomBaseUrl = DailyService::roomUrl($session['room_token']);
        $dailyUrl    = $roomBaseUrl . '?t=' . $meetingToken;

    } catch (Throwable $e) {
        $dailyError = $e->getMessage();
        error_log('[Teleconsult] Daily.co error: ' . $dailyError);
    }
}

$pageTitle  = '📹 Video Consultation';
$activePage = 'teleconsult';
include __DIR__ . '/../includes/layout_header.php';
?>

<style>
#join-layout {
  display:grid;
  grid-template-columns:1fr 340px;
  gap:1rem;
  height:calc(100vh - 120px);
  min-height:480px;
}
@media (max-width:900px) {
  #join-layout { grid-template-columns:1fr; height:auto }
}
#video-frame {
  border-radius:var(--radius);overflow:hidden;
  border:2px solid var(--clr-border);
  display:flex;flex-direction:column;
}
#video-frame iframe {
  flex:1;width:100%;border:none;min-height:400px;
}
#sidebar {
  display:flex;flex-direction:column;gap:1rem;overflow-y:auto;
}
.info-row { display:flex;align-items:flex-start;gap:.5rem;font-size:.85rem;margin-bottom:.4rem }
.info-row .lbl { font-weight:600;color:var(--clr-muted);font-size:.75rem;
                  text-transform:uppercase;letter-spacing:.04em;min-width:70px }
#notes-textarea {
  width:100%;min-height:200px;resize:vertical;font-size:.875rem;
  padding:.65rem .75rem;border:1px solid var(--clr-border);
  border-radius:.375rem;font-family:inherit;line-height:1.5;
}
#notes-textarea:focus { outline:2px solid var(--clr-primary);border-color:var(--clr-primary) }
#save-indicator {
  font-size:.72rem;color:var(--clr-muted);margin-top:.25rem;transition:opacity .3s;
}
.session-timer {
  font-size:1.5rem;font-weight:800;color:var(--clr-primary);
  font-variant-numeric:tabular-nums;letter-spacing:.03em;
}
.pre-join-overlay {
  position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:100;
  display:flex;align-items:center;justify-content:center;
}
.pre-join-card {
  background:#fff;border-radius:.75rem;padding:2rem 2.5rem;
  max-width:440px;width:90%;text-align:center;
  box-shadow:0 20px 60px rgba(0,0,0,.3);
}
</style>

<?php if ($session['status'] === 'cancelled'): ?>
<div class="alert" style="background:#fee2e2;border:1px solid #fecaca;color:#991b1b;padding:1rem;border-radius:var(--radius)">
  ❌ This session was cancelled.
  <?= $session['cancel_reason'] ? 'Reason: ' . e($session['cancel_reason']) : '' ?>
</div>

<?php elseif (!$dailyConfigured): ?>
<div class="alert" style="background:#fef3c7;border:1px solid #fcd34d;color:#92400e;padding:1.25rem;border-radius:var(--radius)">
  <strong>⚙️ Video provider not configured.</strong><br>
  An administrator must set up the Daily.co API key and domain in
  <a href="<?= APP_PATH ?>/public/admin/settings.php?tab=video" style="color:#92400e;font-weight:600">Admin → Settings → Video</a>
  before video consultations can start.
</div>

<?php elseif ($dailyError): ?>
<div class="alert" style="background:#fee2e2;border:1px solid #fecaca;color:#991b1b;padding:1.25rem;border-radius:var(--radius)">
  <strong>❌ Could not connect to video service.</strong><br>
  <?= e($dailyError) ?><br>
  <small>Check your Daily.co API key and domain in Admin → Settings → Video.</small>
</div>

<?php else: ?>

<!-- Pre-join overlay (confirm before entering) -->
<div class="pre-join-overlay" id="pre-join">
  <div class="pre-join-card">
    <div style="font-size:3rem;margin-bottom:.75rem">📹</div>
    <h2 style="font-size:1.1rem;font-weight:700;margin-bottom:.25rem">Ready to Join?</h2>
    <p style="font-size:.875rem;color:var(--clr-muted);margin-bottom:1.25rem">
      <?= $isDoctor ? 'Patient: <strong>' . e($session['patient_name']) . '</strong>' : 'Doctor: <strong>' . e($session['doctor_name']) . '</strong>' ?><br>
      <?= date('D d M Y H:i', strtotime($session['scheduled_at'])) ?>
      · <?= $session['duration_min'] ?> min
    </p>
    <p style="font-size:.8rem;color:var(--clr-muted);margin-bottom:1.5rem">
      Make sure your camera and microphone are connected and working.
    </p>
    <div style="display:flex;gap:.75rem;justify-content:center">
      <a href="<?= $isPatient ? APP_PATH . '/public/dashboard.php' : APP_PATH . '/public/teleconsult.php' ?>"
         class="btn btn-secondary">Cancel</a>
      <button type="button" class="btn btn-primary" onclick="startJoin()"
              style="font-weight:700">
        📹 Join Now
      </button>
    </div>
  </div>
</div>

<!-- Main layout -->
<div style="margin-bottom:.75rem;display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
  <a href="<?= $isPatient ? APP_PATH . '/public/dashboard.php' : APP_PATH . '/public/teleconsult.php' ?>"
     class="btn btn-sm btn-secondary">← Back</a>
  <div>
    <span style="font-weight:700">
      <?= $isDoctor ? 'Session with ' . e($session['patient_name']) : 'Consultation with Dr. ' . e($session['doctor_name']) ?>
    </span>
    <span class="text-muted" style="font-size:.82rem;margin-left:.5rem">
      · <?= date('d M Y H:i', strtotime($session['scheduled_at'])) ?>
      · <?= $session['duration_min'] ?> min
    </span>
  </div>
  <span style="margin-left:auto;font-size:.82rem;color:var(--clr-muted)">
    Duration: <span id="timer" class="session-timer">00:00</span>
  </span>
</div>

<div id="join-layout">

  <!-- Video panel -->
  <div id="video-frame">
    <div id="video-placeholder" style="flex:1;display:flex;align-items:center;justify-content:center;
                                        background:#0f172a;color:#94a3b8;flex-direction:column;gap:.75rem;
                                        min-height:400px;border-radius:var(--radius)">
      <div style="font-size:3rem">📹</div>
      <div>Click "Join Now" to start the video call</div>
    </div>
  </div>

  <!-- Sidebar -->
  <div id="sidebar">

    <!-- Session info -->
    <div class="card" style="padding:1.1rem">
      <div class="card-title" style="font-size:.85rem">Session Info</div>
      <div class="info-row">
        <span class="lbl">Status</span>
        <span style="font-size:.8rem;background:#dcfce7;color:#15803d;
                     padding:.1rem .5rem;border-radius:9999px;font-weight:700">
          🟢 <?= TeleconsultService::statusLabel($session['status']) ?>
        </span>
      </div>
      <?php if ($isDoctor): ?>
      <div class="info-row">
        <span class="lbl">Patient</span>
        <div>
          <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $session['patient_id'] ?>"
             style="font-weight:600;color:var(--clr-primary);font-size:.85rem">
            <?= e($session['patient_name']) ?>
          </a>
          <?php if ($session['patient_email']): ?>
          <div style="font-size:.75rem;color:var(--clr-muted)"><?= e($session['patient_email']) ?></div>
          <?php endif; ?>
        </div>
      </div>
      <?php else: ?>
      <div class="info-row">
        <span class="lbl">Doctor</span>
        <span style="font-size:.85rem;font-weight:600"><?= e($session['doctor_name']) ?></span>
      </div>
      <?php endif; ?>
      <?php if ($session['chief_complaint']): ?>
      <div class="info-row">
        <span class="lbl">Reason</span>
        <span style="font-size:.82rem"><?= e($session['chief_complaint']) ?></span>
      </div>
      <?php endif; ?>

      <!-- Open Daily in a new tab (fallback for iframe issues) -->
      <?php if ($dailyUrl): ?>
      <a href="<?= e($dailyUrl) ?>" target="_blank" rel="noopener noreferrer"
         class="btn btn-sm btn-secondary btn-block"
         style="margin-top:.75rem;text-align:center">
        ↗ Open in Full Screen
      </a>
      <?php endif; ?>
    </div>

    <?php if ($isDoctor): ?>
    <!-- Clinical notes (doctors only) -->
    <div class="card" style="padding:1.1rem;flex:1;display:flex;flex-direction:column">
      <div class="card-title" style="font-size:.85rem">📝 Clinical Notes</div>
      <textarea id="notes-textarea" name="doctor_notes"
                placeholder="Assessment, plan, medication changes, follow-up instructions…"><?= e($session['doctor_notes'] ?? '') ?></textarea>
      <div id="save-indicator">Auto-saves as you type…</div>

      <form method="POST" id="end-form" style="margin-top:.75rem">
        <?= csrfField() ?>
        <input type="hidden" name="end_session" value="1">
        <input type="hidden" name="doctor_notes" id="end-notes-input">
        <button type="submit" class="btn btn-block"
                style="background:#dc2626;color:#fff;border-color:#dc2626;font-weight:700"
                onclick="document.getElementById('end-notes-input').value = document.getElementById('notes-textarea').value"
                onmousedown="document.getElementById('end-notes-input').value = document.getElementById('notes-textarea').value">
          ✅ End Session &amp; Save Notes
        </button>
      </form>
    </div>
    <?php endif; ?>
  </div>
</div>

<script>
// ── Pre-join overlay ──────────────────────────────────────────────────────
let sessionStartTime = null;

function startJoin() {
  document.getElementById('pre-join').style.display = 'none';
  loadDailyRoom();
  sessionStartTime = Date.now();
  startTimer();
}

// ── Load Daily.co prebuilt UI iframe ─────────────────────────────────────
function loadDailyRoom() {
  const placeholder = document.getElementById('video-placeholder');
  if (!placeholder) return;

  const dailyUrl = <?= json_encode($dailyUrl) ?>;
  if (!dailyUrl) return;

  const iframe = document.createElement('iframe');
  iframe.src = dailyUrl;
  iframe.allow = 'camera; microphone; fullscreen; display-capture; autoplay; picture-in-picture';
  iframe.allowFullscreen = true;
  iframe.style.cssText = 'flex:1;width:100%;border:none;min-height:400px;';
  iframe.title = 'Video Consultation';
  placeholder.replaceWith(iframe);
}

// ── Session timer ─────────────────────────────────────────────────────────
function startTimer() {
  setInterval(() => {
    if (!sessionStartTime) return;
    const elapsed = Math.floor((Date.now() - sessionStartTime) / 1000);
    const m = String(Math.floor(elapsed / 60)).padStart(2, '0');
    const s = String(elapsed % 60).padStart(2, '0');
    const el = document.getElementById('timer');
    if (el) el.textContent = m + ':' + s;

    // Warn at scheduled duration
    const limitSec = <?= $session['duration_min'] ?> * 60;
    if (elapsed >= limitSec && el) el.style.color = '#ef4444';
  }, 1000);
}

<?php if ($isDoctor): ?>
// ── Auto-save clinical notes ──────────────────────────────────────────────
let saveTimer = null;
const notesEl = document.getElementById('notes-textarea');
const saveInd = document.getElementById('save-indicator');

if (notesEl) {
  notesEl.addEventListener('input', () => {
    saveInd.textContent = 'Unsaved changes…';
    saveInd.style.color = '#d97706';
    clearTimeout(saveTimer);
    saveTimer = setTimeout(autoSave, 2500);
  });
}

function autoSave() {
  const notes = notesEl ? notesEl.value : '';
  const fd = new FormData();
  fd.append('save_notes', '1');
  fd.append('doctor_notes', notes);
  fd.append('<?= CSRF_TOKEN_KEY ?>', '<?= $_SESSION[CSRF_TOKEN_KEY] ?? '' ?>');

  fetch(window.location.href, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(() => {
      if (saveInd) {
        saveInd.textContent = '✓ Saved ' + new Date().toLocaleTimeString();
        saveInd.style.color = '#059669';
      }
    })
    .catch(() => {
      if (saveInd) { saveInd.textContent = 'Save failed — check connection'; saveInd.style.color = '#dc2626'; }
    });
}

// Warn before closing if unsaved notes
window.addEventListener('beforeunload', e => {
  if (saveInd && saveInd.style.color === 'rgb(217, 119, 6)') {
    e.preventDefault();
    e.returnValue = '';
  }
});
<?php endif; ?>
</script>

<?php endif; // not cancelled ?>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
