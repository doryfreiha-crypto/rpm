<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$admin = currentUser();

BAAService::syncExpired();

// ── POST handlers ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $name = trim($_POST['name'] ?? '');
        if (!$name) { flash('error', 'Name is required.'); redirect('/public/admin/baa.php'); }
        BAAService::save($_POST, (int)$admin['id']);
        flash('success', $_POST['id'] ? 'Business associate updated.' : 'Business associate added.');
        redirect('/public/admin/baa.php');

    } elseif ($action === 'delete') {
        $id = (int)($_POST['ba_id'] ?? 0);
        if ($id) BAAService::delete($id);
        flash('success', 'Business associate removed.');
        redirect('/public/admin/baa.php');
    }
}

$associates = BAAService::listAll();
$editing    = null;
if (isset($_GET['edit'])) {
    $editing = BAAService::get((int)$_GET['edit']);
}

$pageTitle  = 'Business Associates (BAA)';
$activePage = 'baa';
include __DIR__ . '/../../includes/layout_header.php';

$statusColour = [
    'pending'    => ['bg'=>'#fef3c7','border'=>'#fde68a','text'=>'#92400e','label'=>'⏳ Pending'],
    'active'     => ['bg'=>'#f0fdf4','border'=>'#86efac','text'=>'#166534','label'=>'✅ Active'],
    'expired'    => ['bg'=>'#fef2f2','border'=>'#fecaca','text'=>'#991b1b','label'=>'❌ Expired'],
    'terminated' => ['bg'=>'#f8fafc','border'=>'#e2e8f0','text'=>'#64748b','label'=>'🚫 Terminated'],
];
?>

<!-- Header -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.25rem;flex-wrap:wrap;gap:.75rem">
  <div>
    <div class="text-muted" style="font-size:.8rem;margin-bottom:.2rem">
      <a href="<?= APP_PATH ?>/public/admin/compliance.php">← Compliance</a>
    </div>
    <h2 style="margin:0;font-size:1.1rem;font-weight:700">Business Associates (BAA)</h2>
    <p class="text-muted" style="font-size:.82rem;margin:.25rem 0 0">
      Track Business Associate Agreements for vendors that handle ePHI — HIPAA §164.308(b) / HITECH §13401
    </p>
  </div>
  <a href="?add=1" class="btn btn-primary btn-sm">+ Add Business Associate</a>
</div>

<!-- Add / Edit form -->
<?php if (isset($_GET['add']) || $editing): ?>
<div class="card" style="margin-bottom:1.25rem">
  <div class="card-title"><?= $editing ? '✏️ Edit Business Associate' : '➕ Add Business Associate' ?></div>
  <form method="POST" style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save">
    <?php if ($editing): ?>
      <input type="hidden" name="id" value="<?= $editing['id'] ?>">
    <?php endif; ?>

    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Company Name *</label>
      <input type="text" name="name" required value="<?= e($editing['name'] ?? '') ?>" style="width:100%">
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Service / Purpose *</label>
      <input type="text" name="service_type" required value="<?= e($editing['service_type'] ?? '') ?>"
             placeholder="e.g. SMS Communications, Video Teleconsult" style="width:100%">
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Contact Name</label>
      <input type="text" name="contact_name" value="<?= e($editing['contact_name'] ?? '') ?>" style="width:100%">
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Contact Email</label>
      <input type="email" name="contact_email" value="<?= e($editing['contact_email'] ?? '') ?>" style="width:100%">
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">BAA Signed Date</label>
      <input type="date" name="baa_signed_date" value="<?= e($editing['baa_signed_date'] ?? '') ?>" style="width:100%">
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">BAA Expiry Date</label>
      <input type="date" name="baa_expiry_date" value="<?= e($editing['baa_expiry_date'] ?? '') ?>" style="width:100%">
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Status</label>
      <select name="status" style="width:100%">
        <?php foreach (BAAService::STATUSES as $s): ?>
          <option value="<?= $s ?>" <?= ($editing['status'] ?? 'pending') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Notes / BAA URL</label>
      <input type="text" name="notes" value="<?= e($editing['notes'] ?? '') ?>"
             placeholder="Link to signed BAA document or notes" style="width:100%">
    </div>

    <div style="grid-column:1/-1;display:flex;gap:.5rem;margin-top:.25rem">
      <button type="submit" class="btn btn-primary">💾 Save</button>
      <a href="<?= APP_PATH ?>/public/admin/baa.php" class="btn btn-secondary">Cancel</a>
    </div>
  </form>
</div>
<?php endif; ?>

<!-- Associates list -->
<?php if (empty($associates)): ?>
  <div class="card">
    <p class="text-muted" style="font-size:.85rem">No business associates recorded yet.</p>
  </div>
<?php else: ?>
<div class="card" style="padding:0;overflow:hidden">
  <table style="width:100%;border-collapse:collapse;font-size:.84rem">
    <thead>
      <tr style="background:#f8fafc;border-bottom:2px solid var(--clr-border)">
        <th style="padding:.65rem 1rem;text-align:left;font-size:.72rem;text-transform:uppercase;letter-spacing:.05em">Company</th>
        <th style="padding:.65rem 1rem;text-align:left;font-size:.72rem;text-transform:uppercase;letter-spacing:.05em">Service</th>
        <th style="padding:.65rem 1rem;text-align:left;font-size:.72rem;text-transform:uppercase;letter-spacing:.05em">BAA Signed</th>
        <th style="padding:.65rem 1rem;text-align:left;font-size:.72rem;text-transform:uppercase;letter-spacing:.05em">Expiry</th>
        <th style="padding:.65rem 1rem;text-align:left;font-size:.72rem;text-transform:uppercase;letter-spacing:.05em">Status</th>
        <th style="padding:.65rem 1rem;text-align:right;font-size:.72rem;text-transform:uppercase;letter-spacing:.05em">Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($associates as $ba):
      $sc = $statusColour[$ba['status']] ?? $statusColour['pending'];
      $expiringSoon = $ba['status'] === 'active'
                   && !empty($ba['baa_expiry_date'])
                   && strtotime($ba['baa_expiry_date']) <= strtotime('+30 days');
    ?>
    <tr style="border-bottom:1px solid var(--clr-border)">
      <td style="padding:.65rem 1rem;font-weight:600">
        <?= e($ba['name']) ?>
        <?php if (!empty($ba['contact_name'])): ?>
          <div class="text-muted" style="font-size:.75rem;font-weight:400"><?= e($ba['contact_name']) ?></div>
        <?php endif; ?>
      </td>
      <td style="padding:.65rem 1rem;color:var(--clr-muted)"><?= e($ba['service_type']) ?></td>
      <td style="padding:.65rem 1rem">
        <?php if ($ba['baa_signed_date']): ?>
          <?= date('d M Y', strtotime($ba['baa_signed_date'])) ?>
        <?php else: ?>
          <span style="color:#dc2626;font-weight:600">Not signed</span>
        <?php endif; ?>
      </td>
      <td style="padding:.65rem 1rem">
        <?php if ($ba['baa_expiry_date']): ?>
          <span style="color:<?= $expiringSoon ? '#d97706' : 'inherit' ?>;font-weight:<?= $expiringSoon ? '700' : '400' ?>">
            <?= date('d M Y', strtotime($ba['baa_expiry_date'])) ?>
            <?= $expiringSoon ? ' ⚠️' : '' ?>
          </span>
        <?php else: ?>
          <span class="text-muted">—</span>
        <?php endif; ?>
      </td>
      <td style="padding:.65rem 1rem">
        <span style="background:<?= $sc['bg'] ?>;border:1px solid <?= $sc['border'] ?>;
                     color:<?= $sc['text'] ?>;border-radius:9999px;padding:.15em .65em;
                     font-size:.72rem;font-weight:700;white-space:nowrap">
          <?= $sc['label'] ?>
        </span>
      </td>
      <td style="padding:.65rem 1rem;text-align:right">
        <div style="display:flex;gap:.4rem;justify-content:flex-end">
          <a href="?edit=<?= $ba['id'] ?>" class="btn btn-sm btn-secondary">✏️ Edit</a>
          <form method="POST" style="margin:0" onsubmit="return confirm('Remove <?= addslashes(e($ba['name'])) ?>?')">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="ba_id" value="<?= $ba['id'] ?>">
            <button class="btn btn-sm btn-secondary" style="color:#dc2626">🗑</button>
          </form>
        </div>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<!-- HIPAA reminder -->
<div class="card" style="margin-top:1rem;background:#f8fafc;font-size:.82rem">
  <div style="font-weight:600;margin-bottom:.5rem">📋 HIPAA BAA Requirements</div>
  <ul style="margin:0;padding-left:1.25rem;color:var(--clr-muted);line-height:1.8">
    <li>A signed BAA is required with every vendor that creates, receives, maintains or transmits ePHI on your behalf (HIPAA §164.308(b)(1)).</li>
    <li>BAAs must specify permitted uses/disclosures, safeguards, subcontractor requirements, and breach notification obligations (§164.504(e)).</li>
    <li>Under HITECH §13401, Business Associates are directly liable for HIPAA compliance.</li>
    <li>Review and renew BAAs whenever a vendor's services change or at contract renewal.</li>
  </ul>
</div>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
