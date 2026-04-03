<?php
define('MESSAGES_PAGE', true);
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();
$user = currentUser();
$uid  = (int)$user['id'];

// ── POST: send a message ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verifyCsrf();
    if ($_POST['action'] === 'send') {
        $to             = (int)($_POST['receiver_id'] ?? 0);
        $body           = trim($_POST['body']            ?? '');
        $subj           = trim($_POST['subject']         ?? '');
        $attachmentUrl  = trim($_POST['attachment_url']  ?? '');
        $attachmentType = trim($_POST['attachment_type'] ?? '');
        $attachmentName = trim($_POST['attachment_name'] ?? '');
        if ($to && ($body || $attachmentUrl)) {
            MessageService::send($uid, $to, $body, $subj, null,
                                 $attachmentUrl, $attachmentType, $attachmentName);
        }
        $backTo = $to ?: (int)($_POST['back_with'] ?? 0);
        redirect('/public/messages.php' . ($backTo ? '?with=' . $backTo : ''));
    }
}

// ── Load conversation list ──────────────────────────────────────────────────
$conversations = MessageService::conversations($uid);
$totalUnread   = MessageService::unreadCount($uid);

// ── Load active thread (when ?with=ID) ─────────────────────────────────────
$withId   = (int)($_GET['with'] ?? 0);
$composing = isset($_GET['compose']);
$thread   = [];
$otherUser = null;

if ($withId) {
    $thread    = MessageService::conversationWith($uid, $withId);
    $otherUser = DB::queryOne('SELECT id, full_name, role FROM users WHERE id = ?', [$withId]);
    MessageService::markReadWith($uid, $withId);
    // Update local unread count after marking read
    foreach ($conversations as &$c) {
        if ((int)$c['other_id'] === $withId) { $c['unread_count'] = 0; }
    }
    unset($c);
}

// ── Build contacts list for compose ────────────────────────────────────────
if ($user['role'] === 'patient') {
    $profile  = PatientService::getProfile($uid);
    $contacts = [];
    if ($profile && $profile['assigned_doctor']) {
        $doc = DB::queryOne('SELECT id, full_name, role FROM users WHERE id = ?', [$profile['assigned_doctor']]);
        if ($doc) $contacts[] = $doc;
    }
} elseif ($user['role'] === 'doctor') {
    $rawPatients = PatientService::listForDoctor($uid);
    $contacts = array_map(fn($p) => ['id' => $p['id'], 'full_name' => $p['full_name'], 'role' => 'patient'], $rawPatients);
} else {
    $contacts = DB::query(
        'SELECT id, full_name, role FROM users WHERE id != ? AND is_active = 1 ORDER BY role, full_name',
        [$uid]
    );
}

// Pre-select recipient when coming from patient context
$ctxPatientId = $user['role'] !== 'patient' ? (int)($_GET['patient_id'] ?? 0) : 0;

// Role display labels
$roleLabels = ['doctor' => 'Physician', 'app' => 'APP', 'nurse' => 'Nurse', 'ma' => 'MA',
               'admin' => 'Admin', 'patient' => 'Patient'];

$pageTitle  = 'Messages';
$activePage = 'messages';
include __DIR__ . '/../includes/layout_header.php';

function msgInitials(string $name): string {
    $parts = explode(' ', trim($name));
    $i = strtoupper(substr($parts[0] ?? '', 0, 1) . substr($parts[1] ?? '', 0, 1));
    return $i ?: '?';
}
function avatarColor(string $name): string {
    $colors = ['#2563eb','#7c3aed','#db2777','#059669','#d97706','#dc2626','#0891b2'];
    return $colors[abs(crc32($name)) % count($colors)];
}
function fmtMsgDate(string $iso): string {
    $ts   = strtotime($iso);
    $diff = time() - $ts;
    if ($diff < 86400)    return date('H:i', $ts);
    if ($diff < 604800)   return date('D', $ts);
    return date('d M', $ts);
}
?>

<style>
/* ── Messaging layout ───────────────────────────────────────────────── */
.msg-layout {
  display: grid;
  grid-template-columns: 300px 1fr;
  gap: 0;
  height: calc(100vh - 130px);
  min-height: 500px;
  background: var(--clr-surface);
  border: 1px solid var(--clr-border);
  border-radius: var(--radius, 8px);
  overflow: hidden;
}

/* Left panel */
.msg-sidebar {
  border-right: 1px solid var(--clr-border);
  display: flex;
  flex-direction: column;
  overflow: hidden;
}
.msg-sidebar-header {
  padding: .875rem 1rem;
  border-bottom: 1px solid var(--clr-border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  background: var(--clr-bg);
}
.msg-sidebar-title {
  font-weight: 700;
  font-size: .95rem;
  color: var(--clr-text);
}
.msg-list { flex: 1; overflow-y: auto; }
.msg-row {
  display: flex;
  align-items: center;
  gap: .75rem;
  padding: .75rem 1rem;
  border-bottom: 1px solid var(--clr-border);
  cursor: pointer;
  text-decoration: none;
  color: var(--clr-text);
  transition: background .12s;
}
.msg-row:hover { background: var(--clr-bg); }
.msg-row.active { background: #e0f2fe; border-left: 3px solid var(--clr-primary); }
.msg-row.unread { background: #f0f9ff; }
.msg-row.unread .msg-row-name,
.msg-row.unread .msg-row-preview { font-weight: 700; }

/* Avatar circle */
.msg-avatar {
  flex-shrink: 0;
  width: 40px; height: 40px;
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-weight: 700; font-size: .85rem; color: #fff;
}
.msg-row-body { flex: 1; min-width: 0; }
.msg-row-top  { display: flex; justify-content: space-between; align-items: baseline; }
.msg-row-name { font-size: .875rem; color: var(--clr-text); }
.msg-row-time { font-size: .72rem; color: var(--clr-muted); white-space: nowrap; margin-left: .5rem; }
.msg-row-preview {
  font-size: .78rem; color: var(--clr-muted);
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.msg-unread-badge {
  background: var(--clr-primary); color: #fff;
  border-radius: 9999px; font-size: .7rem; font-weight: 700;
  padding: .1em .45em; min-width: 18px; text-align: center;
}
.msg-empty-list {
  padding: 2rem 1rem; text-align: center; color: var(--clr-muted); font-size: .85rem;
}

/* Right panel */
.msg-main {
  display: flex;
  flex-direction: column;
  overflow: hidden;
}
.msg-thread-header {
  padding: .875rem 1.25rem;
  border-bottom: 1px solid var(--clr-border);
  display: flex;
  align-items: center;
  gap: .75rem;
  background: var(--clr-bg);
}
.msg-thread-title  { font-weight: 700; font-size: .95rem; }
.msg-thread-sub    { font-size: .78rem; color: var(--clr-muted); }

/* Bubbles */
.msg-bubbles {
  flex: 1;
  overflow-y: auto;
  padding: 1.25rem 1.5rem;
  display: flex;
  flex-direction: column;
  gap: .75rem;
}
.msg-bubble-wrap {
  display: flex;
  flex-direction: column;
}
.msg-bubble-wrap.mine  { align-items: flex-end; }
.msg-bubble-wrap.theirs { align-items: flex-start; }
.msg-bubble-sender-row {
  display: flex;
  align-items: center;
  gap: .4rem;
  margin-bottom: .25rem;
}
.msg-bubble-wrap.mine .msg-bubble-sender-row { flex-direction: row-reverse; }
.msg-bubble-sender-name { font-size: .72rem; color: var(--clr-muted); }
.bubble {
  max-width: 68%;
  padding: .625rem .875rem;
  border-radius: 1rem;
  font-size: .875rem;
  line-height: 1.5;
  word-break: break-word;
}
.bubble.mine   {
  background: var(--clr-primary); color: #fff;
  border-bottom-right-radius: .25rem;
}
.bubble.theirs {
  background: var(--clr-bg); color: var(--clr-text);
  border: 1px solid var(--clr-border);
  border-bottom-left-radius: .25rem;
}
.bubble-time {
  font-size: .7rem;
  color: var(--clr-muted);
  margin-top: .2rem;
}
.bubble.mine + .bubble-time { text-align: right; color: #a0c8d0; }

/* Reply / compose form */
.msg-reply-bar {
  border-top: 1px solid var(--clr-border);
  padding: .75rem 1.25rem;
  background: var(--clr-bg);
  display: flex;
  align-items: flex-end;
  gap: .75rem;
}
.msg-reply-bar textarea {
  flex: 1;
  resize: none;
  border-radius: .75rem;
  padding: .5rem .75rem;
  font-size: .875rem;
  max-height: 100px;
  min-height: 40px;
  border: 1px solid var(--clr-border);
}
.msg-reply-bar { flex-wrap: wrap; }
@keyframes recpulse { 0%,100%{opacity:1} 50%{opacity:.3} }
.msg-placeholder {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: .75rem;
  color: var(--clr-muted);
  font-size: .9rem;
}
.msg-placeholder .ico { font-size: 2.5rem; }

/* Compose panel */
.msg-compose {
  flex: 1;
  overflow-y: auto;
  padding: 1.5rem;
}
.msg-compose h3 { font-size: 1rem; font-weight: 700; margin-bottom: 1.25rem; }

@media (max-width: 700px) {
  .msg-layout { grid-template-columns: 1fr; height: auto; }
  .msg-sidebar { display: <?= ($withId || $composing) ? 'none' : 'flex' ?>; }
  .msg-main    { display: <?= (!$withId && !$composing) ? 'none' : 'flex' ?>; min-height: 60vh; }
}
</style>

<?php if ($ctxPatientId && !$withId): ?>
<div style="display:flex;align-items:center;gap:.75rem;margin-bottom:1rem">
  <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $ctxPatientId ?>" class="btn btn-sm btn-secondary">← Back to Profile</a>
</div>
<?php endif; ?>

<div class="msg-layout">

  <!-- ── Left sidebar: conversation list ─────────────────────────────── -->
  <aside class="msg-sidebar">
    <div class="msg-sidebar-header">
      <span class="msg-sidebar-title">
        Messages
        <?php if ($totalUnread > 0): ?>
          <span class="msg-unread-badge"><?= $totalUnread ?></span>
        <?php endif; ?>
      </span>
      <a href="<?= APP_PATH ?>/public/messages.php?compose=1" class="btn btn-sm btn-primary" style="padding:.3rem .65rem;font-size:.78rem">✏ New</a>
    </div>

    <div class="msg-list">
      <?php if (empty($conversations)): ?>
        <p class="msg-empty-list">No conversations yet.</p>
      <?php else: ?>
        <?php foreach ($conversations as $c):
          $isActive  = (int)$c['other_id'] === $withId;
          $isMine    = (int)$c['sender_id'] === $uid;
          $rawBody   = $c['body'] ?? '';
          if (!$rawBody) {
              $rawBody = match($c['attachment_type'] ?? '') {
                  'image' => '📷 Image', 'audio' => '🎤 Voice message', default => '…'
              };
          }
          $preview   = ($isMine ? 'You: ' : '') . htmlspecialchars(strip_tags($rawBody), ENT_QUOTES);
          $preview   = mb_substr($preview, 0, 55) . (mb_strlen($preview) > 55 ? '…' : '');
          $unread    = (int)$c['unread_count'];
          $color     = avatarColor($c['other_name']);
        ?>
        <a href="<?= APP_PATH ?>/public/messages.php?with=<?= (int)$c['other_id'] ?>"
           class="msg-row<?= $isActive ? ' active' : ($unread > 0 ? ' unread' : '') ?>">
          <div class="msg-avatar" style="background:<?= $color ?>">
            <?= msgInitials($c['other_name']) ?>
          </div>
          <div class="msg-row-body">
            <div class="msg-row-top">
              <span class="msg-row-name"><?= e($c['other_name']) ?></span>
              <span class="msg-row-time"><?= fmtMsgDate($c['sent_at']) ?></span>
            </div>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem">
              <span class="msg-row-preview"><?= $preview ?></span>
              <?php if ($unread > 0): ?>
                <span class="msg-unread-badge"><?= $unread ?></span>
              <?php endif; ?>
            </div>
          </div>
        </a>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </aside>

  <!-- ── Right panel ─────────────────────────────────────────────────── -->
  <div class="msg-main">

    <?php if ($withId && $otherUser): ?>
      <!-- ── Thread view ─────────────────────────────────────────────── -->
      <div class="msg-thread-header">
        <div class="msg-avatar" style="background:<?= avatarColor($otherUser['full_name']) ?>;width:36px;height:36px;font-size:.8rem">
          <?= msgInitials($otherUser['full_name']) ?>
        </div>
        <div>
          <div class="msg-thread-title"><?= e($otherUser['full_name']) ?></div>
          <div class="msg-thread-sub"><?= $roleLabels[$otherUser['role']] ?? ucfirst($otherUser['role']) ?></div>
        </div>
        <div style="margin-left:auto">
          <a href="<?= APP_PATH ?>/public/messages.php" class="btn btn-sm btn-secondary" style="font-size:.78rem">← Back</a>
        </div>
      </div>

      <div class="msg-bubbles" id="bubbles">
        <?php if (empty($thread)): ?>
          <p style="text-align:center;color:var(--clr-muted);font-size:.85rem;margin-top:2rem">No messages yet. Say hello!</p>
        <?php else: ?>
          <?php foreach ($thread as $msg):
            $mine = (int)$msg['sender_id'] === $uid;
            $side = $mine ? 'mine' : 'theirs';
          ?>
          <div class="msg-bubble-wrap <?= $side ?>">
            <div class="msg-bubble-sender-row">
              <div class="msg-avatar" style="background:<?= avatarColor($msg['sender_name']) ?>;width:26px;height:26px;font-size:.65rem">
                <?= msgInitials($msg['sender_name']) ?>
              </div>
              <span class="msg-bubble-sender-name"><?= $mine ? 'You' : e($msg['sender_name']) ?></span>
            </div>
            <?php if (!empty($msg['subject']) && $msg['subject'] !== ('Re: ' . ($thread[0]['subject'] ?? ''))): ?>
              <div style="font-size:.72rem;color:var(--clr-muted);margin-bottom:.15rem;max-width:68%">
                <?= e($msg['subject']) ?>
              </div>
            <?php endif; ?>
            <?php if (!empty($msg['attachment_url'])): ?>
              <?php if ($msg['attachment_type'] === 'image'): ?>
                <div class="bubble <?= $side ?>" style="padding:.4rem">
                  <img src="<?= e($msg['attachment_url']) ?>"
                       style="max-width:280px;max-height:220px;border-radius:8px;display:block;cursor:pointer"
                       onclick="window.open(this.src,'_blank')"
                       alt="<?= e($msg['attachment_name'] ?? 'image') ?>">
                  <?php if (!empty($msg['body'])): ?>
                    <div style="margin-top:.4rem;padding:.2rem .4rem;<?= $mine ? 'color:#fff' : '' ?>"><?= nl2br(e($msg['body'])) ?></div>
                  <?php endif; ?>
                </div>
              <?php elseif ($msg['attachment_type'] === 'audio'): ?>
                <div class="bubble <?= $side ?>" style="min-width:220px">
                  <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.25rem">
                    <span style="font-size:1.1rem">🎤</span>
                    <audio controls src="<?= e($msg['attachment_url']) ?>"
                           style="height:32px;flex:1;outline:none"></audio>
                  </div>
                  <?php if (!empty($msg['body'])): ?>
                    <div style="font-size:.83rem;margin-top:.2rem;<?= $mine ? 'color:#fff' : '' ?>"><?= nl2br(e($msg['body'])) ?></div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            <?php elseif (!empty($msg['body'])): ?>
              <div class="bubble <?= $side ?>"><?= nl2br(e($msg['body'])) ?></div>
            <?php endif; ?>
            <span class="bubble-time"><?= date('d M H:i', strtotime($msg['sent_at'])) ?></span>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <div class="msg-reply-bar" id="reply-bar">
        <!-- Attachment preview strip -->
        <div id="attach-preview" style="display:none;width:100%;margin-bottom:.5rem">
          <div style="display:flex;align-items:center;gap:.75rem;background:#f0f9ff;
                      border:1px solid #bae6fd;border-radius:.5rem;padding:.5rem .75rem">
            <span id="attach-preview-label" style="flex:1;font-size:.82rem;color:#0369a1"></span>
            <button type="button" onclick="clearAttach()"
                    style="background:none;border:none;color:#dc2626;cursor:pointer;font-size:.9rem;font-weight:700">✕</button>
          </div>
        </div>
        <!-- Recording indicator (replaces textarea while recording) -->
        <div id="rec-indicator" style="display:none;flex:1;align-items:center;gap:.5rem;
             background:#fee2e2;border:1px solid #fca5a5;border-radius:.75rem;padding:.4rem .75rem">
          <span style="width:10px;height:10px;border-radius:50%;background:#ef4444;
                       animation:recpulse 1s ease-in-out infinite"></span>
          <span style="font-size:.85rem;color:#dc2626;font-weight:600">Recording… <span id="rec-secs">0:00</span></span>
        </div>

        <form method="POST" id="reply-form" style="display:contents">
          <?= csrfField() ?>
          <input type="hidden" name="action"          value="send">
          <input type="hidden" name="receiver_id"     value="<?= $withId ?>">
          <input type="hidden" name="back_with"       value="<?= $withId ?>">
          <input type="hidden" name="attachment_url"  id="f-attach-url">
          <input type="hidden" name="attachment_type" id="f-attach-type">
          <input type="hidden" name="attachment_name" id="f-attach-name">
          <!-- Hidden file input -->
          <input type="file" id="file-input" accept="image/*" style="display:none"
                 onchange="onFileSelected(this)">

          <button type="button" title="Attach image"
                  onclick="document.getElementById('file-input').click()"
                  style="flex-shrink:0;width:36px;height:36px;border-radius:50%;
                         background:#f1f5f9;border:1px solid var(--clr-border);
                         cursor:pointer;font-size:1rem">📎</button>

          <button type="button" id="mic-btn" title="Hold to record voice"
                  onmousedown="startRec()" onmouseup="stopRec()"
                  ontouchstart="startRec(event)" ontouchend="stopRec(event)"
                  style="flex-shrink:0;width:36px;height:36px;border-radius:50%;
                         background:#f1f5f9;border:1px solid var(--clr-border);
                         cursor:pointer;font-size:1rem">🎤</button>

          <textarea name="body" rows="1" id="reply-input" placeholder="Type a reply…"
                    style="display:block"
                    onkeydown="if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();submitReply();}"></textarea>

          <button type="button" id="send-btn" onclick="submitReply()"
                  class="btn btn-primary" style="align-self:flex-end;flex-shrink:0">Send</button>
        </form>
      </div>

    <?php elseif ($composing): ?>
      <!-- ── Compose view ────────────────────────────────────────────── -->
      <div class="msg-thread-header">
        <span class="msg-thread-title">✉️ New Message</span>
        <div style="margin-left:auto">
          <a href="<?= APP_PATH ?>/public/messages.php" class="btn btn-sm btn-secondary" style="font-size:.78rem">✕ Cancel</a>
        </div>
      </div>

      <div class="msg-compose">
        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="send">

          <div class="form-grid" style="margin-bottom:1rem">
            <label>To
              <select name="receiver_id" required autofocus>
                <option value="">— Select recipient —</option>
                <?php foreach (array_filter($contacts) as $c): ?>
                <option value="<?= (int)$c['id'] ?>"
                  <?= (int)$c['id'] === $ctxPatientId ? 'selected' : '' ?>>
                  <?= e($c['full_name']) ?>
                  <?php if (!empty($c['role'])): ?>
                    (<?= $roleLabels[$c['role']] ?? ucfirst($c['role']) ?>)
                  <?php endif; ?>
                </option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Subject<input type="text" name="subject" placeholder="Subject (optional)"></label>
          </div>

          <label>Message
            <textarea name="body" rows="8" required placeholder="Write your message…" style="margin-top:.35rem"></textarea>
          </label>

          <div style="margin-top:1rem;display:flex;gap:.75rem">
            <button type="submit" class="btn btn-primary">Send Message</button>
            <a href="<?= APP_PATH ?>/public/messages.php" class="btn btn-secondary">Cancel</a>
          </div>
        </form>
      </div>

    <?php else: ?>
      <!-- ── Empty state ─────────────────────────────────────────────── -->
      <div class="msg-placeholder">
        <span class="ico">💬</span>
        <span>Select a conversation or start a new one</span>
        <a href="<?= APP_PATH ?>/public/messages.php?compose=1" class="btn btn-primary">✏ New Message</a>
      </div>
    <?php endif; ?>

  </div><!-- /.msg-main -->
</div><!-- /.msg-layout -->

<script>
// ── Scroll bubbles to bottom ─────────────────────────────────────────────────
(function() {
  var b = document.getElementById('bubbles');
  if (b) b.scrollTop = b.scrollHeight;
  var ta = document.getElementById('reply-input');
  if (ta) {
    ta.addEventListener('input', function() {
      this.style.height = 'auto';
      this.style.height = Math.min(this.scrollHeight, 100) + 'px';
    });
  }
})();

// ── Attachment state ─────────────────────────────────────────────────────────
var _attachUrl = '', _attachType = '', _attachName = '';

function setAttach(url, type, name) {
  _attachUrl = url; _attachType = type; _attachName = name;
  document.getElementById('f-attach-url').value  = url;
  document.getElementById('f-attach-type').value = type;
  document.getElementById('f-attach-name').value = name;
  var label = type === 'image' ? '📷 ' + name : '🎤 Voice message (' + name + ')';
  document.getElementById('attach-preview-label').textContent = label;
  document.getElementById('attach-preview').style.display = 'block';
}
function clearAttach() {
  _attachUrl = _attachType = _attachName = '';
  document.getElementById('f-attach-url').value  = '';
  document.getElementById('f-attach-type').value = '';
  document.getElementById('f-attach-name').value = '';
  document.getElementById('attach-preview').style.display = 'none';
}

// ── File upload helper ───────────────────────────────────────────────────────
async function uploadFile(file) {
  var fd = new FormData();
  fd.append('file', file);
  var r = await fetch('<?= APP_PATH ?>/api/mobile/upload.php', { method:'POST', body:fd });
  var d = await r.json();
  if (!d.ok) throw new Error(d.error || 'Upload failed');
  return d; // { url, type, name }
}

// ── Image picker ─────────────────────────────────────────────────────────────
async function onFileSelected(input) {
  var file = input.files[0];
  if (!file) return;
  var btn = document.getElementById('send-btn');
  btn.disabled = true; btn.textContent = 'Uploading…';
  try {
    var d = await uploadFile(file);
    setAttach(d.url, d.type, d.name);
  } catch(e) { alert('Upload error: ' + e.message); }
  finally { btn.disabled = false; btn.textContent = 'Send'; input.value = ''; }
}

// ── Voice recording (MediaRecorder) ─────────────────────────────────────────
var _mediaRec = null, _audioChunks = [], _recInterval = null, _recSecs = 0;

function showMicDeniedHelp() {
  var existing = document.getElementById('mic-blocked-banner');
  if (existing) { existing.remove(); }

  var isWin = navigator.userAgent.indexOf('Windows') !== -1;

  var banner = document.createElement('div');
  banner.id = 'mic-blocked-banner';
  banner.style.cssText =
    'position:fixed;top:0;left:0;right:0;z-index:9999;' +
    'background:#1e293b;color:#f8fafc;' +
    'padding:1rem 1.5rem;display:flex;align-items:flex-start;gap:1rem;' +
    'box-shadow:0 4px 24px rgba(0,0,0,.35);font-size:.875rem;line-height:1.6;max-height:90vh;overflow-y:auto';

  var winNote = isWin
    ? '<li style="margin-top:.5rem"><strong>Windows privacy block (most common):</strong> ' +
        'Windows → <em>Settings → Privacy &amp; Security → Microphone</em> → make sure ' +
        '"Microphone access" is <strong>On</strong> and your browser (Chrome / Edge / Firefox) is toggled <strong>On</strong> in the list below.</li>'
    : '';

  banner.innerHTML =
    '<span style="font-size:1.5rem;flex-shrink:0;padding-top:.1rem">🎤</span>' +
    '<div style="flex:1">' +
      '<div style="font-weight:700;font-size:.95rem;margin-bottom:.4rem">Microphone access was denied</div>' +
      '<div style="color:#cbd5e1">Check each of these in order:</div>' +
      '<ol style="margin:.45rem 0 .6rem 1.2rem;padding:0;color:#cbd5e1">' +
        winNote +
        '<li><strong>Browser site permission:</strong> click the 🔒 lock icon in the address bar → ' +
          '<em>Microphone</em> → set to <em>Allow</em>, then ' +
          '<a href="javascript:location.reload()" style="color:#60a5fa;text-decoration:underline">reload the page</a>.</li>' +
        '<li><strong>Chrome / Edge — site settings:</strong> go to ' +
          '<em>Settings → Privacy and security → Site settings → Microphone</em> and make sure this site is not in the "Blocked" list.</li>' +
      '</ol>' +
      '<div style="font-size:.78rem;color:#64748b">Error: NotAllowedError — Permission denied</div>' +
    '</div>' +
    '<button onclick="document.getElementById(\'mic-blocked-banner\').remove()" ' +
      'style="background:none;border:none;color:#94a3b8;font-size:1.3rem;cursor:pointer;' +
             'flex-shrink:0;align-self:flex-start;padding:0 .25rem">✕</button>';

  document.body.prepend(banner);
}

async function startRec(e) {
  if (e) e.preventDefault();
  if (_mediaRec) return;

  // Check browser support
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    alert('Your browser does not support audio recording. Please use Chrome, Firefox, or Edge.');
    return;
  }

  // Request microphone access directly — browser shows its native Allow/Block
  // dialog on first use, or works silently if already granted.
  // We do NOT pre-check navigator.permissions because it can mis-report the state
  // in some browsers and block the prompt from ever appearing.
  var stream;
  try {
    stream = await navigator.mediaDevices.getUserMedia({ audio: true });
  } catch(err) {
    if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
      showMicDeniedHelp();
    } else if (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError') {
      alert('No microphone was found. Please connect a microphone and try again.');
    } else {
      alert('Could not access microphone (' + err.name + '): ' + err.message);
    }
    return;
  }

  // Pick the best supported mimeType (varies by browser)
  var mimeType = '';
  var candidates = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/ogg', 'audio/mp4'];
  for (var i = 0; i < candidates.length; i++) {
    if (MediaRecorder.isTypeSupported(candidates[i])) { mimeType = candidates[i]; break; }
  }
  _audioChunks = [];
  try {
    _mediaRec = mimeType
      ? new MediaRecorder(stream, { mimeType: mimeType })
      : new MediaRecorder(stream);
  } catch(err) {
    stream.getTracks().forEach(function(t) { t.stop(); });
    alert('Your browser cannot record audio in the required format: ' + err.message);
    return;
  }
  _mediaRec.ondataavailable = function(ev) { if (ev.data.size > 0) _audioChunks.push(ev.data); };
  _mediaRec.start();
  _recSecs = 0;
  document.getElementById('rec-indicator').style.display = 'flex';
  document.getElementById('reply-input').style.display   = 'none';
  document.getElementById('rec-secs').textContent = '0:00';
  _recInterval = setInterval(function() {
    _recSecs++;
    var m = Math.floor(_recSecs/60), s = _recSecs%60;
    document.getElementById('rec-secs').textContent = m+':'+(s<10?'0':'')+s;
  }, 1000);
  document.getElementById('mic-btn').style.background = '#fee2e2';
}

async function stopRec(e) {
  if (e) e.preventDefault();
  if (!_mediaRec) return;
  clearInterval(_recInterval);
  document.getElementById('rec-indicator').style.display = 'none';
  document.getElementById('reply-input').style.display   = 'block';
  document.getElementById('mic-btn').style.background    = '#f1f5f9';

  var btn = document.getElementById('send-btn');
  btn.disabled = true; btn.textContent = 'Uploading…';

  var recMime = _mediaRec.mimeType || 'audio/webm';
  var recExt  = recMime.includes('ogg') ? 'ogg' : recMime.includes('mp4') ? 'mp4' : 'webm';
  _mediaRec.onstop = async function() {
    try {
      var blob = new Blob(_audioChunks, { type: recMime });
      var file = new File([blob], 'voice_' + Date.now() + '.' + recExt, { type: recMime });
      var d = await uploadFile(file);
      setAttach(d.url, d.type, d.name);
    } catch(err) {
      alert('Upload error: ' + err.message);
    }
    finally { btn.disabled = false; btn.textContent = 'Send'; }
  };
  _mediaRec.stream.getTracks().forEach(function(t){t.stop();});
  _mediaRec.stop();
  _mediaRec = null;
}

// ── Submit ────────────────────────────────────────────────────────────────────
function submitReply() {
  var body    = (document.getElementById('reply-input')?.value || '').trim();
  var hasAtt  = !!_attachUrl;
  if (!body && !hasAtt) return;
  document.getElementById('reply-form').submit();
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
