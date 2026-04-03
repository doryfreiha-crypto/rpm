<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$admin = currentUser();

$activeTab = $_GET['tab'] ?? 'catalog';
$tabs = [
    'catalog'     => '📋 Catalog',
    'inventory'   => '🗃️ Inventory',
    'assignments' => '🔗 Assignments',
];
$activePage = 'devices';

// ── POST handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    // ── Catalog ───────────────────────────────────────────────────────────
    if ($action === 'save_type') {
        $id = !empty($_POST['type_id']) ? (int)$_POST['type_id'] : null;
        DeviceService::saveType([
            'name'           => trim($_POST['name'] ?? ''),
            'manufacturer'   => trim($_POST['manufacturer'] ?? ''),
            'model'          => trim($_POST['model'] ?? ''),
            'category'       => $_POST['category'] ?? 'other',
            'vital_mappings' => trim($_POST['vital_mappings'] ?? ''),
            'description'    => trim($_POST['description'] ?? ''),
            'is_active'      => isset($_POST['is_active']) ? 1 : 0,
        ], $id);
        flash('success', $id ? 'Device type updated.' : 'Device type added.');
        redirect('/public/admin/devices.php?tab=catalog');

    } elseif ($action === 'delete_type') {
        $id = (int)($_POST['type_id'] ?? 0);
        // Only allow delete if no devices of this type exist
        $inUse = DB::queryOne('SELECT id FROM devices WHERE device_type_id=? LIMIT 1', [$id]);
        if ($inUse) {
            flash('error', 'Cannot delete — devices of this type exist in inventory.');
        } else {
            DB::execute('DELETE FROM device_types WHERE id=?', [$id]);
            auditLog('delete_device_type', 'device_types', $id);
            flash('success', 'Device type deleted.');
        }
        redirect('/public/admin/devices.php?tab=catalog');

    // ── Inventory ─────────────────────────────────────────────────────────
    } elseif ($action === 'save_device') {
        $id = !empty($_POST['device_id']) ? (int)$_POST['device_id'] : null;
        DeviceService::saveDevice([
            'device_type_id'   => (int)($_POST['device_type_id'] ?? 0),
            'serial_number'    => trim($_POST['serial_number'] ?? ''),
            'mac_address'      => trim($_POST['mac_address'] ?? ''),
            'firmware_version' => trim($_POST['firmware_version'] ?? ''),
            'status'           => $_POST['status'] ?? 'available',
            'notes'            => trim($_POST['notes'] ?? ''),
            'purchased_at'     => $_POST['purchased_at'] ?: null,
            'warranty_until'   => $_POST['warranty_until'] ?: null,
        ], $id);
        flash('success', $id ? 'Device updated.' : 'Device added to inventory.');
        redirect('/public/admin/devices.php?tab=inventory');

    } elseif ($action === 'delete_device') {
        $id = (int)($_POST['device_id'] ?? 0);
        if (!DeviceService::deleteDevice($id)) {
            flash('error', 'Cannot delete — device has assignment history.');
        } else {
            flash('success', 'Device removed from inventory.');
        }
        redirect('/public/admin/devices.php?tab=inventory');

    // ── Assignments ───────────────────────────────────────────────────────
    } elseif ($action === 'return_device') {
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        if ($assignmentId) {
            DeviceService::returnDevice($assignmentId, (int)$admin['id']);
            flash('success', 'Device marked as returned.');
        }
        redirect('/public/admin/devices.php?tab=assignments');
    }
}

// ── Data loading ──────────────────────────────────────────────────────────
$deviceTypes  = DeviceService::listTypes();
$devices      = DeviceService::listDevices();
$assignments  = DeviceService::listAllAssignments($_GET['search'] ?? '');
$allTypes     = DeviceService::listTypes(true); // for dropdowns

// Edit modals pre-load
$editType   = !empty($_GET['edit_type'])   ? DeviceService::getType((int)$_GET['edit_type'])   : null;
$editDevice = !empty($_GET['edit_device']) ? DeviceService::getDevice((int)$_GET['edit_device']) : null;

$pageTitle = 'Device Management';
include __DIR__ . '/../../includes/layout_header.php';
?>
<style>
.dev-badge {
  display:inline-block;padding:.15rem .55rem;border-radius:999px;
  font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;
}
.badge-success   { background:#d1fae5;color:#065f46; }
.badge-primary   { background:#dbeafe;color:#1e40af; }
.badge-warning   { background:#fef3c7;color:#92400e; }
.badge-secondary { background:#f1f5f9;color:#475569; }
.badge-danger    { background:#fee2e2;color:#991b1b; }
.dev-subtabs { display:flex;gap:.25rem;margin-bottom:1.25rem;border-bottom:2px solid var(--clr-border); }
.dev-subtab  { padding:.45rem 1.1rem;border:none;background:none;cursor:pointer;
               font-size:.875rem;font-weight:500;color:var(--clr-muted);
               border-bottom:3px solid transparent;margin-bottom:-2px;transition:all .15s; }
.dev-subtab.active { color:var(--clr-primary);border-bottom-color:var(--clr-primary);font-weight:700; }
.dev-panel   { display:none; }
.dev-panel.active { display:block; }
.section-hdr { font-size:.75rem;font-weight:800;text-transform:uppercase;
               letter-spacing:.06em;color:var(--clr-muted);margin:1.25rem 0 .6rem;
               padding-bottom:.35rem;border-bottom:1px solid var(--clr-border); }
.icon-cat { font-size:1.1rem;margin-right:.35rem; }
</style>

<div class="topbar">
  <div class="topbar-title">📡 Device Management</div>
</div>
<div class="page-body">

<!-- Tab navigation -->
<div class="dev-subtabs">
  <?php foreach ($tabs as $key => $label): ?>
  <button type="button"
          class="dev-subtab <?= $activeTab === $key ? 'active' : '' ?>"
          onclick="switchDevTab('<?= $key ?>')"
          id="dtab-btn-<?= $key ?>">
    <?= $label ?>
  </button>
  <?php endforeach; ?>
</div>

<!-- ══ CATALOG TAB ════════════════════════════════════════════════════════ -->
<div class="dev-panel <?= $activeTab === 'catalog' ? 'active' : '' ?>" id="dtab-catalog">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem">
    <h2 style="margin:0;font-size:1rem;font-weight:700">Device Catalog</h2>
    <button type="button" class="btn btn-primary btn-sm" onclick="openModal('modal-add-type')">
      + Add Device Type
    </button>
  </div>

  <?php if (empty($deviceTypes)): ?>
    <p class="text-muted">No device types defined yet.</p>
  <?php else: ?>
  <table style="width:100%;font-size:.85rem;border-collapse:collapse">
    <thead>
      <tr style="border-bottom:2px solid var(--clr-border)">
        <th style="padding:.5rem .75rem;text-align:left">Name</th>
        <th style="padding:.5rem .75rem;text-align:left">Category</th>
        <th style="padding:.5rem .75rem;text-align:left">Manufacturer / Model</th>
        <th style="padding:.5rem .75rem;text-align:left">Vital Mappings</th>
        <th style="padding:.5rem .75rem;text-align:center">Status</th>
        <th style="padding:.5rem .75rem"></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($deviceTypes as $t): ?>
    <tr style="border-bottom:1px solid var(--clr-border)">
      <td style="padding:.55rem .75rem;font-weight:600">
        <?= DeviceService::categoryIcon($t['category']) ?>
        <?= e($t['name']) ?>
      </td>
      <td style="padding:.55rem .75rem">
        <?= e(DeviceService::CATEGORIES[$t['category']] ?? $t['category']) ?>
      </td>
      <td style="padding:.55rem .75rem;color:var(--clr-muted)">
        <?= e(implode(' / ', array_filter([$t['manufacturer'], $t['model']])) ?: '—') ?>
      </td>
      <td style="padding:.55rem .75rem;font-size:.78rem;color:var(--clr-muted)">
        <?= $t['vital_mappings'] ? e($t['vital_mappings']) : '<em>—</em>' ?>
      </td>
      <td style="padding:.55rem .75rem;text-align:center">
        <span class="dev-badge <?= $t['is_active'] ? 'badge-success' : 'badge-secondary' ?>">
          <?= $t['is_active'] ? 'Active' : 'Inactive' ?>
        </span>
      </td>
      <td style="padding:.55rem .75rem;white-space:nowrap;text-align:right">
        <a href="?tab=catalog&edit_type=<?= $t['id'] ?>"
           class="btn btn-sm btn-secondary">✏️ Edit</a>
        <form method="POST" style="display:inline"
              onsubmit="return confirm('Delete this device type?')">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="delete_type">
          <input type="hidden" name="type_id" value="<?= $t['id'] ?>">
          <button class="btn btn-sm btn-danger">✕</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<!-- ══ INVENTORY TAB ═════════════════════════════════════════════════════ -->
<div class="dev-panel <?= $activeTab === 'inventory' ? 'active' : '' ?>" id="dtab-inventory">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem">
    <h2 style="margin:0;font-size:1rem;font-weight:700">Device Inventory</h2>
    <button type="button" class="btn btn-primary btn-sm" onclick="openModal('modal-add-device')">
      + Add Device
    </button>
  </div>

  <?php if (empty($devices)): ?>
    <p class="text-muted">No devices in inventory yet. Add devices above.</p>
  <?php else: ?>
  <table style="width:100%;font-size:.85rem;border-collapse:collapse">
    <thead>
      <tr style="border-bottom:2px solid var(--clr-border)">
        <th style="padding:.5rem .75rem;text-align:left">Type</th>
        <th style="padding:.5rem .75rem;text-align:left">Serial #</th>
        <th style="padding:.5rem .75rem;text-align:left">MAC / Firmware</th>
        <th style="padding:.5rem .75rem;text-align:left">Purchased</th>
        <th style="padding:.5rem .75rem;text-align:left">Warranty Until</th>
        <th style="padding:.5rem .75rem;text-align:center">Status</th>
        <th style="padding:.5rem .75rem"></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($devices as $d): ?>
    <tr style="border-bottom:1px solid var(--clr-border)">
      <td style="padding:.55rem .75rem;font-weight:600">
        <?= DeviceService::categoryIcon($d['category']) ?>
        <?= e($d['type_name']) ?>
        <?php if ($d['type_manufacturer']): ?>
          <span style="font-weight:400;color:var(--clr-muted);font-size:.78rem">
            · <?= e($d['type_manufacturer']) ?>
            <?= $d['type_model'] ? ' ' . e($d['type_model']) : '' ?>
          </span>
        <?php endif; ?>
      </td>
      <td style="padding:.55rem .75rem;font-family:monospace"><?= e($d['serial_number'] ?: '—') ?></td>
      <td style="padding:.55rem .75rem;font-size:.78rem;color:var(--clr-muted)">
        <?= $d['mac_address'] ? e($d['mac_address']) : '' ?>
        <?= ($d['mac_address'] && $d['firmware_version']) ? ' / ' : '' ?>
        <?= $d['firmware_version'] ? 'fw ' . e($d['firmware_version']) : '' ?>
        <?= (!$d['mac_address'] && !$d['firmware_version']) ? '—' : '' ?>
      </td>
      <td style="padding:.55rem .75rem;font-size:.82rem">
        <?= $d['purchased_at'] ? date('d M Y', strtotime($d['purchased_at'])) : '—' ?>
      </td>
      <td style="padding:.55rem .75rem;font-size:.82rem">
        <?php
        if ($d['warranty_until']) {
            $wexp = strtotime($d['warranty_until']);
            $wExpired = $wexp < time();
            echo '<span style="' . ($wExpired ? 'color:#dc2626' : '') . '">'
                . date('d M Y', $wexp) . ($wExpired ? ' ⚠️' : '') . '</span>';
        } else {
            echo '—';
        }
        ?>
      </td>
      <td style="padding:.55rem .75rem;text-align:center">
        <span class="dev-badge <?= DeviceService::statusBadge($d['status']) ?>">
          <?= DeviceService::STATUSES[$d['status']] ?? $d['status'] ?>
        </span>
      </td>
      <td style="padding:.55rem .75rem;white-space:nowrap;text-align:right">
        <a href="?tab=inventory&edit_device=<?= $d['id'] ?>"
           class="btn btn-sm btn-secondary">✏️ Edit</a>
        <?php if ($d['status'] === 'available'): ?>
        <form method="POST" style="display:inline"
              onsubmit="return confirm('Permanently delete this device?')">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="delete_device">
          <input type="hidden" name="device_id" value="<?= $d['id'] ?>">
          <button class="btn btn-sm btn-danger">✕</button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<!-- ══ ASSIGNMENTS TAB ═══════════════════════════════════════════════════ -->
<div class="dev-panel <?= $activeTab === 'assignments' ? 'active' : '' ?>" id="dtab-assignments">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem">
    <h2 style="margin:0;font-size:1rem;font-weight:700">Active Assignments</h2>
    <form method="GET" style="display:flex;gap:.5rem;align-items:center">
      <input type="hidden" name="tab" value="assignments">
      <input type="text" name="search" placeholder="Search patient, device, serial…"
             value="<?= e($_GET['search'] ?? '') ?>"
             style="width:220px;font-size:.85rem">
      <button class="btn btn-sm btn-secondary">🔍 Search</button>
    </form>
  </div>

  <?php if (empty($assignments)): ?>
    <p class="text-muted">No active device assignments found.</p>
  <?php else: ?>
  <table style="width:100%;font-size:.85rem;border-collapse:collapse">
    <thead>
      <tr style="border-bottom:2px solid var(--clr-border)">
        <th style="padding:.5rem .75rem;text-align:left">Patient</th>
        <th style="padding:.5rem .75rem;text-align:left">Device</th>
        <th style="padding:.5rem .75rem;text-align:left">Serial #</th>
        <th style="padding:.5rem .75rem;text-align:left">Assigned</th>
        <th style="padding:.5rem .75rem;text-align:left">Assigned By</th>
        <th style="padding:.5rem .75rem;text-align:left">Notes</th>
        <th style="padding:.5rem .75rem"></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($assignments as $a): ?>
    <tr style="border-bottom:1px solid var(--clr-border)">
      <td style="padding:.55rem .75rem;font-weight:600">
        <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $a['patient_id'] ?>"
           style="color:var(--clr-primary)">
          <?= e($a['patient_name']) ?>
        </a>
      </td>
      <td style="padding:.55rem .75rem">
        <?= DeviceService::categoryIcon($a['category']) ?>
        <?= e($a['type_name']) ?>
      </td>
      <td style="padding:.55rem .75rem;font-family:monospace;font-size:.82rem">
        <?= e($a['serial_number'] ?: '—') ?>
      </td>
      <td style="padding:.55rem .75rem;font-size:.82rem">
        <?= date('d M Y', strtotime($a['assigned_at'])) ?>
      </td>
      <td style="padding:.55rem .75rem;font-size:.82rem;color:var(--clr-muted)">
        <?= e($a['assigned_by_name']) ?>
      </td>
      <td style="padding:.55rem .75rem;font-size:.82rem;color:var(--clr-muted);max-width:150px">
        <?= e($a['notes'] ?: '—') ?>
      </td>
      <td style="padding:.55rem .75rem;text-align:right">
        <form method="POST"
              onsubmit="return confirm('Mark this device as returned?')">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="return_device">
          <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
          <button class="btn btn-sm btn-secondary">↩ Return</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

</div><!-- /.page-body -->

<!-- ══ MODAL: Add / Edit Device Type ════════════════════════════════════ -->
<?php $et = $editType ?? null; ?>
<div id="modal-add-type" class="modal-overlay" style="<?= $et ? 'display:flex' : 'display:none' ?>">
  <div class="modal-box" style="max-width:560px;width:100%">
    <div class="modal-header">
      <span><?= $et ? '✏️ Edit Device Type' : '+ Add Device Type' ?></span>
      <button type="button" class="modal-close" onclick="closeModal('modal-add-type')">✕</button>
    </div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="save_type">
      <input type="hidden" name="type_id" value="<?= $et['id'] ?? '' ?>">
      <div class="form-grid" style="grid-template-columns:1fr 1fr">
        <label style="grid-column:span 2">Name *
          <input type="text" name="name" required
                 value="<?= e($et['name'] ?? '') ?>" placeholder="e.g. Blood Pressure Monitor">
        </label>
        <label>Manufacturer
          <input type="text" name="manufacturer"
                 value="<?= e($et['manufacturer'] ?? '') ?>" placeholder="e.g. Omron">
        </label>
        <label>Model
          <input type="text" name="model"
                 value="<?= e($et['model'] ?? '') ?>" placeholder="e.g. HEM-7121">
        </label>
        <label>Category
          <select name="category">
            <?php foreach (DeviceService::CATEGORIES as $v => $lbl): ?>
            <option value="<?= $v ?>"
              <?= ($et['category'] ?? 'other') === $v ? 'selected' : '' ?>>
              <?= DeviceService::categoryIcon($v) ?> <?= $lbl ?>
            </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Vital Mappings
          <input type="text" name="vital_mappings"
                 value="<?= e($et['vital_mappings'] ?? '') ?>"
                 placeholder="systolic,diastolic,heart_rate">
          <span style="font-size:.72rem;color:var(--clr-muted)">Comma-separated vital field names</span>
        </label>
        <label style="grid-column:span 2">Description
          <textarea name="description" rows="2"><?= e($et['description'] ?? '') ?></textarea>
        </label>
        <label style="grid-column:span 2;display:flex;align-items:center;gap:.5rem">
          <input type="checkbox" name="is_active" value="1"
                 <?= ($et['is_active'] ?? 1) ? 'checked' : '' ?> style="width:auto">
          Active
        </label>
      </div>
      <div style="margin-top:1rem;display:flex;gap:.5rem;justify-content:flex-end">
        <button type="button" class="btn btn-secondary"
                onclick="closeModal('modal-add-type')">Cancel</button>
        <button type="submit" class="btn btn-primary">
          <?= $et ? '💾 Save Changes' : '+ Add Type' ?>
        </button>
      </div>
    </form>
  </div>
</div>

<!-- ══ MODAL: Add / Edit Device (Inventory) ════════════════════════════ -->
<?php $ed = $editDevice ?? null; ?>
<div id="modal-add-device" class="modal-overlay" style="<?= $ed ? 'display:flex' : 'display:none' ?>">
  <div class="modal-box" style="max-width:560px;width:100%">
    <div class="modal-header">
      <span><?= $ed ? '✏️ Edit Device' : '+ Add Device to Inventory' ?></span>
      <button type="button" class="modal-close" onclick="closeModal('modal-add-device')">✕</button>
    </div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="save_device">
      <input type="hidden" name="device_id" value="<?= $ed['id'] ?? '' ?>">
      <div class="form-grid" style="grid-template-columns:1fr 1fr">
        <label style="grid-column:span 2">Device Type *
          <select name="device_type_id" required>
            <option value="">— Select Type —</option>
            <?php foreach ($allTypes as $t): ?>
            <option value="<?= $t['id'] ?>"
              <?= (int)($ed['device_type_id'] ?? 0) === (int)$t['id'] ? 'selected' : '' ?>>
              <?= DeviceService::categoryIcon($t['category']) ?>
              <?= e($t['name']) ?>
              <?= $t['manufacturer'] ? ' · '.e($t['manufacturer']) : '' ?>
              <?= $t['model'] ? ' '.e($t['model']) : '' ?>
            </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Serial Number
          <input type="text" name="serial_number"
                 value="<?= e($ed['serial_number'] ?? '') ?>" placeholder="SN-00000001">
        </label>
        <label>MAC Address
          <input type="text" name="mac_address"
                 value="<?= e($ed['mac_address'] ?? '') ?>" placeholder="AA:BB:CC:DD:EE:FF">
        </label>
        <label>Firmware Version
          <input type="text" name="firmware_version"
                 value="<?= e($ed['firmware_version'] ?? '') ?>" placeholder="1.0.0">
        </label>
        <label>Status
          <select name="status">
            <?php foreach (DeviceService::STATUSES as $v => $lbl): ?>
            <option value="<?= $v ?>"
              <?= ($ed['status'] ?? 'available') === $v ? 'selected' : '' ?>><?= $lbl ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Purchased Date
          <input type="date" name="purchased_at"
                 value="<?= e($ed['purchased_at'] ?? '') ?>">
        </label>
        <label>Warranty Until
          <input type="date" name="warranty_until"
                 value="<?= e($ed['warranty_until'] ?? '') ?>">
        </label>
        <label style="grid-column:span 2">Notes
          <textarea name="notes" rows="2"><?= e($ed['notes'] ?? '') ?></textarea>
        </label>
      </div>
      <div style="margin-top:1rem;display:flex;gap:.5rem;justify-content:flex-end">
        <button type="button" class="btn btn-secondary"
                onclick="closeModal('modal-add-device')">Cancel</button>
        <button type="submit" class="btn btn-primary">
          <?= $ed ? '💾 Save Changes' : '+ Add to Inventory' ?>
        </button>
      </div>
    </form>
  </div>
</div>

<script>
function switchDevTab(key) {
  document.querySelectorAll('.dev-subtab').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.dev-panel').forEach(p => p.classList.remove('active'));
  document.getElementById('dtab-btn-' + key).classList.add('active');
  document.getElementById('dtab-' + key).classList.add('active');
  // Keep URL state clean without reload
  const url = new URL(window.location);
  url.searchParams.set('tab', key);
  history.replaceState({}, '', url);
}
function openModal(id)  { document.getElementById(id).style.display = 'flex'; }
function closeModal(id) { document.getElementById(id).style.display = 'none'; }
// Close modal on overlay click
document.querySelectorAll('.modal-overlay').forEach(el => {
  el.addEventListener('click', e => { if (e.target === el) el.style.display = 'none'; });
});
</script>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
