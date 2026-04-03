<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$user = currentUser();

$results = null;

// ── POST: run migration ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'migrate_documents') {
        $results = ['type' => 'documents', 'data' => DocumentService::migrateEncrypt()];
        auditLog('storage_encrypt_migrate', 'admin', 0,
            ['encrypted' => $results['data']['encrypted'],
             'skipped'   => $results['data']['skipped'],
             'errors'    => count($results['data']['errors'])]);

    } elseif ($action === 'migrate_consents') {
        // Consent documents migration
        $rows  = DB::query("SELECT * FROM patient_consents WHERE document_path IS NOT NULL");
        $stats = ['encrypted' => 0, 'skipped' => 0, 'errors' => []];
        foreach ($rows as $row) {
            $path = __DIR__ . '/../../storage/consents/' . $row['document_path'];
            if (!file_exists($path)) { $stats['skipped']++; continue; }
            try {
                $changed = StorageCrypto::encryptFile($path);
                $changed ? $stats['encrypted']++ : $stats['skipped']++;
            } catch (Throwable $e) {
                $stats['errors'][] = basename($path) . ': ' . $e->getMessage();
            }
        }
        $results = ['type' => 'consents', 'data' => $stats];
        auditLog('storage_encrypt_migrate', 'admin', 0,
            ['type' => 'consents', 'encrypted' => $stats['encrypted']]);
    }
}

// ── Stats: count encrypted vs plaintext ──────────────────────────────────
function scanStorageDir(string $baseDir): array
{
    $stats = ['total' => 0, 'encrypted' => 0, 'plaintext' => 0, 'missing' => 0];
    if (!is_dir($baseDir)) return $stats;

    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        $baseDir, FilesystemIterator::SKIP_DOTS
    ));
    foreach ($it as $file) {
        if (!$file->isFile() || $file->getFilename() === '.htaccess') continue;
        $stats['total']++;
        try {
            $stats[StorageCrypto::isFileEncrypted($file->getPathname())
                ? 'encrypted' : 'plaintext']++;
        } catch (Throwable) {
            $stats['missing']++;
        }
    }
    return $stats;
}

$docStats     = scanStorageDir(__DIR__ . '/../../storage/documents');
$consentStats = scanStorageDir(__DIR__ . '/../../storage/consents');

$keyHexFull = StorageCrypto::keyHex();
// Mask the key — show only first 8 and last 4 characters (HIPAA security best practice)
$keyHex   = substr($keyHexFull, 0, 8) . str_repeat('•', 52) . substr($keyHexFull, -4);
$keyFile  = realpath(__DIR__ . '/../../storage/.keyfile') ?: '(not yet generated)';
$fromEnv  = (getenv('FILE_ENC_KEY') !== false && strlen(getenv('FILE_ENC_KEY')) === 64);

$pageTitle  = 'Storage Encryption';
$activePage = 'encryption';
include __DIR__ . '/../../includes/layout_header.php';
?>

<style>
.enc-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);padding:1.25rem 1.5rem;margin-bottom:1rem
}
.enc-card h3 { font-size:.9rem;font-weight:700;margin-bottom:.75rem }
.stat-grid { display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:.5rem;margin-bottom:.75rem }
.stat-box { background:#f8fafc;border:1px solid var(--clr-border);border-radius:.4rem;
            padding:.65rem .75rem;text-align:center }
.stat-box .num { font-size:1.4rem;font-weight:700;display:block }
.stat-box .lbl { font-size:.72rem;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.05em }
.stat-box.green { background:#f0fdf4;border-color:#86efac }
.stat-box.green .num { color:#16a34a }
.stat-box.red { background:#fef2f2;border-color:#fecaca }
.stat-box.red .num { color:#dc2626 }
.stat-box.yellow { background:#fffbeb;border-color:#fde68a }
.stat-box.yellow .num { color:#d97706 }

.key-box { background:#0f172a;color:#e2e8f0;border-radius:.4rem;
           padding:.75rem 1rem;font-family:monospace;font-size:.78rem;
           word-break:break-all;letter-spacing:.03em;position:relative }
.key-copy { position:absolute;top:.5rem;right:.5rem;padding:.2rem .5rem;
            font-size:.72rem;background:#1e293b;color:#94a3b8;border:1px solid #334155;
            border-radius:.3rem;cursor:pointer;font-family:inherit }
.key-copy:hover { background:#334155;color:#e2e8f0 }

.progress-row { display:flex;align-items:center;gap:.75rem;margin-bottom:.35rem }
.progress-bar { flex:1;height:8px;background:#e2e8f0;border-radius:9999px;overflow:hidden }
.progress-fill { height:100%;background:#22c55e;border-radius:9999px;transition:width .5s }
.progress-fill.partial { background:#f59e0b }
.progress-fill.zero    { background:#ef4444 }
</style>

<!-- Page header -->
<div style="margin-bottom:1.25rem">
  <div class="text-muted" style="font-size:.8rem;margin-bottom:.2rem">
    <a href="<?= APP_PATH ?>/public/admin/compliance.php">← Compliance</a>
  </div>
  <h2 style="font-size:1.1rem;font-weight:700">Storage Encryption</h2>
  <p class="text-muted">AES-256-GCM encryption at rest for all uploaded files (HIPAA §164.312(a)(2)(iv))</p>
</div>

<!-- Migration result banner -->
<?php if ($results): ?>
  <?php $d = $results['data']; $t = $results['type'] ?>
  <div style="background:<?= empty($d['errors']) ? '#f0fdf4' : '#fef2f2' ?>;
              border:1px solid <?= empty($d['errors']) ? '#86efac' : '#fecaca' ?>;
              border-radius:var(--radius);padding:.85rem 1.1rem;margin-bottom:1.25rem">
    <div style="font-weight:700;font-size:.9rem;margin-bottom:.25rem">
      <?= empty($d['errors']) ? '✅' : '⚠️' ?> Migration complete (<?= $t ?>)
    </div>
    <div style="font-size:.83rem;color:var(--clr-muted)">
      <?= $d['encrypted'] ?> file(s) encrypted ·
      <?= $d['skipped']   ?> already encrypted (skipped) ·
      <?= count($d['errors']) ?> error(s)
    </div>
    <?php foreach ($d['errors'] as $err): ?>
      <div style="font-size:.78rem;color:#dc2626;margin-top:.25rem">⚠ <?= e($err) ?></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- ── Encryption key ── -->
<div class="enc-card">
  <h3>🔑 Encryption Key</h3>
  <div style="display:flex;gap:.65rem;flex-wrap:wrap;margin-bottom:.85rem">
    <span style="font-size:.8rem;padding:.25rem .65rem;border-radius:9999px;
                 <?= $fromEnv
                   ? 'background:#f0fdf4;border:1px solid #86efac;color:#166534'
                   : 'background:#fef3c7;border:1px solid #fde68a;color:#92400e' ?>">
      <?= $fromEnv ? '✅ Loaded from environment variable (FILE_ENC_KEY)' : '⚠️ Loaded from key file (development mode)' ?>
    </span>
  </div>

  <?php if (!$fromEnv): ?>
  <p style="font-size:.82rem;color:#92400e;background:#fffbeb;border:1px solid #fde68a;
            padding:.65rem .9rem;border-radius:.4rem;margin-bottom:.75rem;line-height:1.6">
    <strong>Production recommendation:</strong>
    Set the <code>FILE_ENC_KEY</code> environment variable to the hex string below,
    then delete <code><?= e($keyFile) ?></code>.
    Storing the key in an env var separates it from the encrypted data.
  </p>
  <?php endif; ?>

  <div style="font-size:.78rem;color:var(--clr-muted);margin-bottom:.3rem">
    256-bit key — masked for security. Back up the full key using the server environment variable only.
  </div>
  <div class="key-box" id="keyBox" style="letter-spacing:.06em">
    <?= e($keyHex) ?>
  </div>
  <div style="font-size:.75rem;color:#92400e;background:#fffbeb;border:1px solid #fde68a;
              border-radius:.375rem;padding:.5rem .75rem;margin-top:.5rem;line-height:1.6">
    <strong>Security notice:</strong> The full key is intentionally not displayed here.
    Store it exclusively in the <code>FILE_ENC_KEY</code> server environment variable.
    Never share it via email, chat, or any unencrypted channel.
  </div>
  <?php if (!$fromEnv): ?>
  <div style="font-size:.73rem;color:var(--clr-muted);margin-top:.35rem">
    Key file: <code><?= e($keyFile) ?></code>
  </div>
  <?php endif; ?>
</div>

<!-- ── Document storage status ── -->
<div class="enc-card">
  <h3>📂 Patient Documents</h3>

  <?php
  $docTotal = $docStats['total'];
  $docPct   = $docTotal ? round($docStats['encrypted'] / $docTotal * 100) : 100;
  $docClass = $docPct === 100 ? '' : ($docPct > 0 ? 'partial' : 'zero');
  ?>

  <div class="stat-grid">
    <div class="stat-box"><span class="num"><?= $docStats['total'] ?></span><span class="lbl">Total Files</span></div>
    <div class="stat-box green"><span class="num"><?= $docStats['encrypted'] ?></span><span class="lbl">Encrypted</span></div>
    <div class="stat-box <?= $docStats['plaintext'] > 0 ? 'red' : '' ?>">
      <span class="num"><?= $docStats['plaintext'] ?></span><span class="lbl">Plaintext</span>
    </div>
  </div>

  <div class="progress-row">
    <span style="font-size:.78rem;color:var(--clr-muted);width:100px">Encrypted</span>
    <div class="progress-bar">
      <div class="progress-fill <?= $docClass ?>" style="width:<?= $docPct ?>%"></div>
    </div>
    <span style="font-size:.78rem;font-weight:600;width:36px"><?= $docPct ?>%</span>
  </div>

  <?php if ($docStats['plaintext'] > 0): ?>
  <form method="POST" style="margin-top:.75rem">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="migrate_documents">
    <button class="btn btn-primary btn-sm">
      🔐 Encrypt All <?= $docStats['plaintext'] ?> Plaintext Document(s) Now
    </button>
    <span style="font-size:.75rem;color:var(--clr-muted);margin-left:.5rem">
      Safe to re-run — already encrypted files are skipped.
    </span>
  </form>
  <?php else: ?>
    <div style="font-size:.82rem;color:#166534;margin-top:.5rem">✅ All files are encrypted.</div>
  <?php endif; ?>
</div>

<!-- ── Consent documents status ── -->
<div class="enc-card">
  <h3>📄 Consent Documents</h3>

  <?php
  $conTotal = $consentStats['total'];
  $conPct   = $conTotal ? round($consentStats['encrypted'] / $conTotal * 100) : 100;
  $conClass = $conPct === 100 ? '' : ($conPct > 0 ? 'partial' : 'zero');
  ?>

  <div class="stat-grid">
    <div class="stat-box"><span class="num"><?= $conTotal ?></span><span class="lbl">Total Files</span></div>
    <div class="stat-box green"><span class="num"><?= $consentStats['encrypted'] ?></span><span class="lbl">Encrypted</span></div>
    <div class="stat-box <?= $consentStats['plaintext'] > 0 ? 'red' : '' ?>">
      <span class="num"><?= $consentStats['plaintext'] ?></span><span class="lbl">Plaintext</span>
    </div>
  </div>

  <div class="progress-row">
    <span style="font-size:.78rem;color:var(--clr-muted);width:100px">Encrypted</span>
    <div class="progress-bar">
      <div class="progress-fill <?= $conClass ?>" style="width:<?= $conPct ?>%"></div>
    </div>
    <span style="font-size:.78rem;font-weight:600;width:36px"><?= $conPct ?>%</span>
  </div>

  <?php if ($consentStats['plaintext'] > 0): ?>
  <form method="POST" style="margin-top:.75rem">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="migrate_consents">
    <button class="btn btn-primary btn-sm">
      🔐 Encrypt All <?= $consentStats['plaintext'] ?> Plaintext Consent Document(s) Now
    </button>
  </form>
  <?php else: ?>
    <div style="font-size:.82rem;color:#166534;margin-top:.5rem">✅ All files are encrypted.</div>
  <?php endif; ?>
</div>

<!-- ── How it works ── -->
<div class="enc-card" style="background:#f8fafc">
  <h3>ℹ️ How It Works</h3>
  <ul style="font-size:.82rem;color:var(--clr-muted);line-height:1.8;padding-left:1.25rem">
    <li><strong>Algorithm:</strong> AES-256-GCM (authenticated encryption — detects tampering)</li>
    <li><strong>Key size:</strong> 256 bits · unique random 96-bit IV per file</li>
    <li><strong>Format:</strong> <code>RPM\x01</code> magic header + IV + auth tag + ciphertext</li>
    <li><strong>Backward compatible:</strong> old plaintext files are served transparently until migrated</li>
    <li><strong>Secure delete:</strong> on document deletion, file is overwritten with random bytes before removal</li>
    <li><strong>Key separation:</strong> key is never stored in the database; recommended to keep it in an environment variable</li>
  </ul>
</div>


<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
