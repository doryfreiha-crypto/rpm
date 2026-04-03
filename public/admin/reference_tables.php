<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$user = currentUser();

$tab    = in_array($_GET['tab'] ?? '', ['allergies','icd10','doctors']) ? $_GET['tab'] : 'allergies';
$editId = trim($_GET['edit'] ?? '');    // numeric for allergies/doctors, code string for icd10
$search = trim($_GET['search'] ?? '');
$catF   = trim($_GET['cat'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;
$offset  = ($page - 1) * $perPage;

$errors = [];

// ── POST handler ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    // ── ALLERGIES ──
    if ($action === 'save_allergy') {
        $id       = (int)($_POST['allergy_id'] ?? 0);
        $name     = trim($_POST['name'] ?? '');
        $category = $_POST['category'] ?? '';
        $allowed  = ['drug','food','environmental'];

        if (!$name)                          $errors[] = 'Name is required.';
        if (!in_array($category, $allowed))  $errors[] = 'Invalid category.';

        if (!$errors) {
            if ($id) {
                DB::execute('UPDATE allergies SET name=?, category=? WHERE id=?',
                    [$name, $category, $id]);
                flash('success', 'Allergy updated.');
            } else {
                DB::execute('INSERT INTO allergies (name, category) VALUES (?,?)',
                    [$name, $category]);
                flash('success', 'Allergy added.');
            }
            redirect('/public/admin/reference_tables.php?tab=allergies');
        }

    } elseif ($action === 'delete_allergy') {
        $id = (int)$_POST['allergy_id'];
        // check if in use
        $inUse = DB::queryOne(
            'SELECT COUNT(*) c FROM patient_allergies WHERE allergy_name = (SELECT name FROM allergies WHERE id=?)',
            [$id]
        )['c'] ?? 0;
        if ($inUse > 0) {
            flash('error', "Cannot delete — this allergen is referenced in {$inUse} patient record(s).");
        } else {
            DB::execute('DELETE FROM allergies WHERE id=?', [$id]);
            flash('success', 'Allergy deleted.');
        }
        redirect('/public/admin/reference_tables.php?tab=allergies');

    // ── ICD-10 ──
    } elseif ($action === 'save_icd10') {
        $origCode = trim($_POST['orig_code'] ?? '');
        $code     = strtoupper(trim($_POST['code'] ?? ''));
        $desc     = trim($_POST['description'] ?? '');
        $cat      = trim($_POST['icd_category'] ?? '');

        if (!$code)  $errors[] = 'Code is required.';
        if (!$desc)  $errors[] = 'Description is required.';
        if (!$cat)   $errors[] = 'Category is required.';
        if ($code && strlen($code) > 10) $errors[] = 'Code must be ≤ 10 characters.';

        if (!$errors) {
            if ($origCode) {
                // edit — if code changed, check uniqueness
                if ($code !== $origCode) {
                    $exists = DB::queryOne('SELECT 1 FROM icd10_codes WHERE code=?', [$code]);
                    if ($exists) $errors[] = "Code {$code} already exists.";
                }
                if (!$errors) {
                    if ($code !== $origCode) {
                        // rename: insert new, delete old
                        DB::execute('INSERT INTO icd10_codes (code,description,category) VALUES (?,?,?)
                                     ON DUPLICATE KEY UPDATE description=?, category=?',
                            [$code, $desc, $cat, $desc, $cat]);
                        DB::execute('DELETE FROM icd10_codes WHERE code=?', [$origCode]);
                    } else {
                        DB::execute('UPDATE icd10_codes SET description=?, category=? WHERE code=?',
                            [$desc, $cat, $code]);
                    }
                    flash('success', 'ICD-10 code updated.');
                    redirect('/public/admin/reference_tables.php?tab=icd10');
                }
            } else {
                $exists = DB::queryOne('SELECT 1 FROM icd10_codes WHERE code=?', [$code]);
                if ($exists) {
                    $errors[] = "Code {$code} already exists.";
                } else {
                    DB::execute('INSERT INTO icd10_codes (code,description,category) VALUES (?,?,?)',
                        [$code, $desc, $cat]);
                    flash('success', 'ICD-10 code added.');
                    redirect('/public/admin/reference_tables.php?tab=icd10');
                }
            }
        }

    } elseif ($action === 'delete_icd10') {
        $code = trim($_POST['code'] ?? '');
        DB::execute('DELETE FROM icd10_codes WHERE code=?', [$code]);
        flash('success', 'ICD-10 code deleted.');
        redirect('/public/admin/reference_tables.php?tab=icd10');

    // ── DOCTOR PROFILES ──
    } elseif ($action === 'save_doctor') {
        $dpId      = (int)$_POST['dp_id'];
        $specialty = trim($_POST['specialty'] ?? '');
        $license   = trim($_POST['license_number'] ?? '');
        $hospital  = trim($_POST['hospital'] ?? '');
        $bio       = trim($_POST['bio'] ?? '');

        DB::execute(
            'INSERT INTO doctor_profiles (user_id, specialty, license_number, hospital, bio)
             VALUES ((SELECT user_id FROM doctor_profiles WHERE id=?), ?,?,?,?)
             ON DUPLICATE KEY UPDATE specialty=?, license_number=?, hospital=?, bio=?',
            [$dpId, $specialty, $license, $hospital, $bio,
                    $specialty, $license, $hospital, $bio]
        );
        // simpler: just UPDATE by id
        DB::execute(
            'UPDATE doctor_profiles SET specialty=?, license_number=?, hospital=?, bio=?
             WHERE id=?',
            [$specialty, $license, $hospital, $bio, $dpId]
        );
        flash('success', 'Doctor profile updated.');
        redirect('/public/admin/reference_tables.php?tab=doctors');
    }
}

// ── Data for current tab ──────────────────────────────────────────────────

// -- Allergies --
$allergies = $allergyTotal = $allergyCategories = null;
if ($tab === 'allergies') {
    $where  = [];
    $params = [];
    if ($search) { $where[] = 'name LIKE ?'; $params[] = "%{$search}%"; }
    if ($catF)   { $where[] = 'category = ?'; $params[] = $catF; }
    $wSql   = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $allergyTotal = (int)(DB::queryOne("SELECT COUNT(*) c FROM allergies {$wSql}", $params)['c'] ?? 0);
    $allergies    = DB::query("SELECT * FROM allergies {$wSql} ORDER BY category, name LIMIT {$perPage} OFFSET {$offset}", $params);
    $allergyCategories = DB::query('SELECT DISTINCT category FROM allergies ORDER BY category');
}

// -- ICD-10 --
$icd10 = $icd10Total = $icd10Categories = null;
if ($tab === 'icd10') {
    $where  = [];
    $params = [];
    if ($search) { $where[] = '(code LIKE ? OR description LIKE ?)'; $params[] = "%{$search}%"; $params[] = "%{$search}%"; }
    if ($catF)   { $where[] = 'category = ?'; $params[] = $catF; }
    $wSql  = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $icd10Total      = (int)(DB::queryOne("SELECT COUNT(*) c FROM icd10_codes {$wSql}", $params)['c'] ?? 0);
    $icd10           = DB::query("SELECT * FROM icd10_codes {$wSql} ORDER BY code LIMIT {$perPage} OFFSET {$offset}", $params);
    $icd10Categories = DB::query('SELECT DISTINCT category FROM icd10_codes ORDER BY category');
}

// -- Doctor profiles --
$doctors = $doctorTotal = null;
if ($tab === 'doctors') {
    $where  = [];
    $params = [];
    if ($search) { $where[] = '(u.full_name LIKE ? OR dp.specialty LIKE ? OR dp.hospital LIKE ?)';
        $params[] = "%{$search}%"; $params[] = "%{$search}%"; $params[] = "%{$search}%"; }
    $wSql = $where ? 'WHERE u.is_active = 1 AND ' . implode(' AND ', $where)
                   : 'WHERE u.is_active = 1';

    $doctorTotal = (int)(DB::queryOne(
        "SELECT COUNT(*) c FROM users u
         LEFT JOIN doctor_profiles dp ON dp.user_id = u.id
         {$wSql} AND u.role = 'doctor'", $params)['c'] ?? 0);

    $doctors = DB::query(
        "SELECT u.id AS user_id, u.full_name, u.email,
                COALESCE(dp.id,0) AS dp_id,
                dp.specialty, dp.license_number, dp.hospital, dp.bio
           FROM users u
           LEFT JOIN doctor_profiles dp ON dp.user_id = u.id
          {$wSql} AND u.role = 'doctor'
          ORDER BY u.full_name
          LIMIT {$perPage} OFFSET {$offset}", $params);

    // Ensure every doctor has a profile row
    foreach ($doctors as $d) {
        if (!$d['dp_id']) {
            DB::execute('INSERT IGNORE INTO doctor_profiles (user_id) VALUES (?)', [$d['user_id']]);
        }
    }
    if (array_filter($doctors, fn($d) => !$d['dp_id'])) {
        // Re-fetch after ensuring rows exist
        $doctors = DB::query(
            "SELECT u.id AS user_id, u.full_name, u.email,
                    dp.id AS dp_id, dp.specialty, dp.license_number, dp.hospital, dp.bio
               FROM users u
               JOIN doctor_profiles dp ON dp.user_id = u.id
              {$wSql} AND u.role = 'doctor'
              ORDER BY u.full_name
              LIMIT {$perPage} OFFSET {$offset}", $params);
    }
}

// ── Prefetch edit row ─────────────────────────────────────────────────────
$editRow = null;
if ($editId && $tab === 'allergies') {
    $editRow = DB::queryOne('SELECT * FROM allergies WHERE id=?', [(int)$editId]);
} elseif ($editId && $tab === 'icd10') {
    $editRow = DB::queryOne('SELECT * FROM icd10_codes WHERE code=?', [$editId]);
} elseif ($editId && $tab === 'doctors') {
    $editRow = DB::queryOne(
        'SELECT u.full_name, dp.* FROM doctor_profiles dp JOIN users u ON u.id=dp.user_id WHERE dp.id=?',
        [(int)$editId]
    );
}

$pageTitle  = 'Reference Tables';
$activePage = 'references';
include __DIR__ . '/../../includes/layout_header.php';

// Helper: build URL preserving current tab/search/page, merging new params
function refUrl(array $params = []): string {
    global $tab, $search, $catF, $page;
    $base = ['tab' => $tab, 'search' => $search, 'cat' => $catF, 'page' => $page];
    $merged = array_filter(array_merge($base, $params), fn($v) => $v !== '' && $v !== null && $v !== 0);
    return APP_PATH . '/public/admin/reference_tables.php?' . http_build_query($merged);
}
?>

<style>
/* ── page tabs ─────────────────────────── */
.ref-tabs { display:flex; gap:0; border-bottom:2px solid var(--clr-border); margin-bottom:1.5rem }
.ref-tab {
  padding:.55rem 1.1rem; font-size:.875rem; font-weight:600;
  color:var(--clr-muted); text-decoration:none; border-bottom:2px solid transparent;
  margin-bottom:-2px; transition:color .15s, border-color .15s;
  display:flex; align-items:center; gap:.35rem;
}
.ref-tab:hover { color:var(--clr-text) }
.ref-tab.active { color:var(--clr-primary); border-bottom-color:var(--clr-primary) }

/* ── action bar ── */
.ref-bar {
  display:flex; gap:.5rem; flex-wrap:wrap; align-items:center;
  margin-bottom:1rem;
}
.ref-bar input[type=text],
.ref-bar select {
  padding:.38rem .65rem; font-size:.85rem;
  border:1px solid var(--clr-border); border-radius:.375rem;
  background:var(--clr-surface); color:var(--clr-text);
}
.ref-bar input[type=text] { min-width:220px }

/* ── inline form panel ── */
.form-panel {
  background:var(--clr-surface); border:1px solid var(--clr-border);
  border-radius:var(--radius); padding:1.1rem 1.25rem;
  margin-bottom:1.25rem; display:none;
}
.form-panel.open { display:block }
.form-panel h4 { font-size:.875rem; font-weight:700; margin-bottom:.85rem }
.form-row { display:flex; gap:.75rem; flex-wrap:wrap; margin-bottom:.65rem }
.form-col { flex:1; min-width:160px }
.form-col label { font-size:.78rem; font-weight:600; color:var(--clr-muted); display:block; margin-bottom:.2rem }
.form-col input,
.form-col select,
.form-col textarea {
  width:100%; font-size:.875rem; padding:.4rem .6rem;
  border:1px solid var(--clr-border); border-radius:.375rem;
  background:#fff; color:var(--clr-text);
}
.form-col textarea { min-height:70px; resize:vertical }
.form-actions { display:flex; gap:.5rem; justify-content:flex-end; margin-top:.5rem }

/* ── table ── */
.ref-table { width:100%; border-collapse:collapse; font-size:.85rem }
.ref-table th {
  text-align:left; padding:.55rem .75rem;
  background:#f8fafc; font-size:.75rem; font-weight:700;
  text-transform:uppercase; letter-spacing:.04em;
  color:var(--clr-muted); border-bottom:1px solid var(--clr-border);
}
.ref-table td { padding:.55rem .75rem; border-bottom:1px solid var(--clr-border); vertical-align:middle }
.ref-table tr:hover td { background:#f8fafc }
.ref-table tr.editing td { background:#eff6ff }
.cat-chip {
  display:inline-flex; padding:.1rem .5rem;
  border-radius:9999px; font-size:.72rem; font-weight:600;
}
.cat-chip.drug         { background:#fce7f3; color:#9d174d }
.cat-chip.food         { background:#dcfce7; color:#14532d }
.cat-chip.environmental{ background:#dbeafe; color:#1e40af }
.cat-chip.other        { background:#f1f5f9; color:#475569 }

/* ── confirm delete ── */
.del-confirm { display:none; align-items:center; gap:.35rem }
.del-confirm.show { display:flex }
.del-inline { display:inline-flex }
.del-inline.hide { display:none }

/* ── pagination ── */
.pagination { display:flex; gap:.35rem; margin-top:1rem; flex-wrap:wrap; align-items:center }
.pag-btn {
  padding:.3rem .7rem; border-radius:.35rem; font-size:.8rem; font-weight:600;
  border:1px solid var(--clr-border); background:var(--clr-surface); color:var(--clr-text);
  text-decoration:none;
}
.pag-btn.active { background:var(--clr-primary); color:#fff; border-color:var(--clr-primary) }
.pag-btn:hover:not(.active) { background:#f1f5f9 }
</style>

<!-- Page header -->
<div style="margin-bottom:1.25rem">
  <h2 style="font-size:1.1rem;font-weight:700">Reference Tables</h2>
  <p class="text-muted">Manage system-wide lookup data used across the application.</p>
</div>

<!-- Tabs -->
<div class="ref-tabs">
  <a href="<?= refUrl(['tab'=>'allergies','page'=>1,'edit'=>'']) ?>"
     class="ref-tab <?= $tab==='allergies'?'active':'' ?>">💊 Allergens</a>
  <a href="<?= refUrl(['tab'=>'icd10','page'=>1,'edit'=>'']) ?>"
     class="ref-tab <?= $tab==='icd10'?'active':'' ?>">🩺 ICD-10 Codes</a>
  <a href="<?= refUrl(['tab'=>'doctors','page'=>1,'edit'=>'']) ?>"
     class="ref-tab <?= $tab==='doctors'?'active':'' ?>">👨‍⚕️ Doctor Profiles</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger" style="margin-bottom:1rem">
    <?= implode('<br>', array_map('e', $errors)) ?>
  </div>
<?php endif; ?>


<?php /* ═══════════════════════════════════════════════════════ ALLERGIES ═══ */ ?>
<?php if ($tab === 'allergies'): ?>

<!-- Action bar -->
<div class="ref-bar">
  <form method="GET" style="display:contents">
    <input type="hidden" name="tab" value="allergies">
    <input type="text"   name="search" value="<?= e($search) ?>" placeholder="Search allergen name…">
    <select name="cat" onchange="this.form.submit()">
      <option value="">All categories</option>
      <?php foreach ($allergyCategories as $c): ?>
        <option value="<?= $c['category'] ?>" <?= $catF===$c['category']?'selected':'' ?>>
          <?= ucfirst($c['category']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-sm btn-secondary">Search</button>
    <?php if ($search || $catF): ?>
      <a href="<?= refUrl(['search'=>'','cat'=>'','page'=>1]) ?>" class="btn btn-sm btn-secondary">Clear</a>
    <?php endif; ?>
  </form>
  <div style="margin-left:auto">
    <span class="text-muted" style="font-size:.82rem;margin-right:.5rem"><?= $allergyTotal ?> records</span>
    <button class="btn btn-sm btn-primary" onclick="openPanel('allergy-panel','Add New Allergen',null)">
      ＋ Add Allergen
    </button>
  </div>
</div>

<!-- Add / Edit form panel -->
<div class="form-panel <?= ($editRow && $tab==='allergies') ? 'open':'' ?>" id="allergy-panel">
  <h4 id="allergy-panel-title"><?= ($editRow && $tab==='allergies') ? 'Edit Allergen' : 'Add New Allergen' ?></h4>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save_allergy">
    <input type="hidden" name="allergy_id" id="allergy_id"
           value="<?= ($editRow && $tab==='allergies') ? (int)$editRow['id'] : '' ?>">
    <div class="form-row">
      <div class="form-col" style="flex:2">
        <label>Allergen Name <span style="color:#ef4444">*</span></label>
        <input type="text" name="name" id="allergy_name" required maxlength="150"
               value="<?= ($editRow && $tab==='allergies') ? e($editRow['name']) : '' ?>">
      </div>
      <div class="form-col">
        <label>Category <span style="color:#ef4444">*</span></label>
        <select name="category" id="allergy_cat" required>
          <?php foreach (['drug','food','environmental'] as $c): ?>
            <option value="<?= $c ?>"
              <?= (($editRow && $tab==='allergies') && $editRow['category']===$c) ? 'selected' : '' ?>>
              <?= ucfirst($c) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-actions">
      <button type="button" class="btn btn-sm btn-secondary"
              onclick="closePanel('allergy-panel')">Cancel</button>
      <button type="submit" class="btn btn-sm btn-primary">
        <?= ($editRow && $tab==='allergies') ? '✅ Save Changes' : '➕ Add Allergen' ?>
      </button>
    </div>
  </form>
</div>

<!-- Table -->
<div style="background:var(--clr-surface);border:1px solid var(--clr-border);border-radius:var(--radius);overflow:hidden">
  <table class="ref-table">
    <thead>
      <tr>
        <th>#</th>
        <th>Name</th>
        <th>Category</th>
        <th style="text-align:right">Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php if (empty($allergies)): ?>
      <tr><td colspan="4" style="text-align:center;color:var(--clr-muted);padding:1.5rem">No records found.</td></tr>
    <?php else: foreach ($allergies as $row): ?>
      <tr id="ar-<?= $row['id'] ?>">
        <td class="text-muted" style="width:50px"><?= $row['id'] ?></td>
        <td style="font-weight:500"><?= e($row['name']) ?></td>
        <td><span class="cat-chip <?= $row['category'] ?>"><?= ucfirst($row['category']) ?></span></td>
        <td style="text-align:right;white-space:nowrap">
          <button class="btn btn-sm btn-secondary"
                  onclick="editAllergy(<?= $row['id'] ?>, <?= json_encode($row['name']) ?>, <?= json_encode($row['category']) ?>)">
            ✏️ Edit
          </button>
          <!-- Delete with inline confirm -->
          <span class="del-inline" id="del-show-<?= $row['id'] ?>">
            <button type="button" class="btn btn-sm"
                    style="background:#fee2e2;color:#dc2626;border-color:#fecaca"
                    onclick="showDelConfirm(<?= $row['id'] ?>)">🗑️ Delete</button>
          </span>
          <span class="del-confirm" id="del-confirm-<?= $row['id'] ?>">
            <span style="font-size:.8rem;color:#dc2626">Sure?</span>
            <form method="POST" style="display:inline">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="delete_allergy">
              <input type="hidden" name="allergy_id" value="<?= $row['id'] ?>">
              <button class="btn btn-sm" style="background:#dc2626;color:#fff;border-color:#dc2626">Yes, delete</button>
            </form>
            <button type="button" class="btn btn-sm btn-secondary"
                    onclick="hideDelConfirm(<?= $row['id'] ?>)">Cancel</button>
          </span>
        </td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>
<?php
  $totalPages = (int)ceil($allergyTotal / $perPage);
  include_once __DIR__ . '/../../includes/pagination_helper.php';
  renderPagination($page, $totalPages, fn($p) => refUrl(['page'=>$p]));
?>


<?php /* ═══════════════════════════════════════════════════════ ICD-10 ═══ */ ?>
<?php elseif ($tab === 'icd10'): ?>

<div class="ref-bar">
  <form method="GET" style="display:contents">
    <input type="hidden" name="tab" value="icd10">
    <input type="text"   name="search" value="<?= e($search) ?>" placeholder="Search code or description…">
    <select name="cat" onchange="this.form.submit()">
      <option value="">All categories</option>
      <?php foreach ($icd10Categories as $c): ?>
        <option value="<?= e($c['category']) ?>" <?= $catF===$c['category']?'selected':'' ?>>
          <?= e($c['category']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-sm btn-secondary">Search</button>
    <?php if ($search || $catF): ?>
      <a href="<?= refUrl(['search'=>'','cat'=>'','page'=>1]) ?>" class="btn btn-sm btn-secondary">Clear</a>
    <?php endif; ?>
  </form>
  <div style="margin-left:auto">
    <span class="text-muted" style="font-size:.82rem;margin-right:.5rem"><?= $icd10Total ?> records</span>
    <button class="btn btn-sm btn-primary" onclick="openPanel('icd10-panel','Add New ICD-10 Code',null)">
      ＋ Add Code
    </button>
  </div>
</div>

<!-- Add / Edit panel -->
<div class="form-panel <?= ($editRow && $tab==='icd10') ? 'open':'' ?>" id="icd10-panel">
  <h4 id="icd10-panel-title"><?= ($editRow && $tab==='icd10') ? 'Edit ICD-10 Code' : 'Add New ICD-10 Code' ?></h4>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action"    value="save_icd10">
    <input type="hidden" name="orig_code" id="icd10_orig"
           value="<?= ($editRow && $tab==='icd10') ? e($editRow['code']) : '' ?>">
    <div class="form-row">
      <div class="form-col" style="max-width:140px">
        <label>Code <span style="color:#ef4444">*</span></label>
        <input type="text" name="code" id="icd10_code" required maxlength="10"
               style="text-transform:uppercase"
               value="<?= ($editRow && $tab==='icd10') ? e($editRow['code']) : '' ?>">
      </div>
      <div class="form-col" style="flex:3">
        <label>Description <span style="color:#ef4444">*</span></label>
        <input type="text" name="description" id="icd10_desc" required maxlength="255"
               value="<?= ($editRow && $tab==='icd10') ? e($editRow['description']) : '' ?>">
      </div>
      <div class="form-col">
        <label>Category <span style="color:#ef4444">*</span></label>
        <input type="text" name="icd_category" id="icd10_cat" required maxlength="100"
               value="<?= ($editRow && $tab==='icd10') ? e($editRow['category']) : '' ?>">
      </div>
    </div>
    <div class="form-actions">
      <button type="button" class="btn btn-sm btn-secondary"
              onclick="closePanel('icd10-panel')">Cancel</button>
      <button type="submit" class="btn btn-sm btn-primary">
        <?= ($editRow && $tab==='icd10') ? '✅ Save Changes' : '➕ Add Code' ?>
      </button>
    </div>
  </form>
</div>

<div style="background:var(--clr-surface);border:1px solid var(--clr-border);border-radius:var(--radius);overflow:hidden">
  <table class="ref-table">
    <thead>
      <tr>
        <th style="width:110px">Code</th>
        <th>Description</th>
        <th>Category</th>
        <th style="text-align:right">Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php if (empty($icd10)): ?>
      <tr><td colspan="4" style="text-align:center;color:var(--clr-muted);padding:1.5rem">No records found.</td></tr>
    <?php else: foreach ($icd10 as $row): $escapedCode = htmlspecialchars($row['code'], ENT_QUOTES); ?>
      <tr>
        <td><code style="font-size:.82rem;background:#f1f5f9;padding:.1rem .4rem;border-radius:.25rem"><?= e($row['code']) ?></code></td>
        <td><?= e($row['description']) ?></td>
        <td><span class="cat-chip other"><?= e($row['category']) ?></span></td>
        <td style="text-align:right;white-space:nowrap">
          <button class="btn btn-sm btn-secondary"
                  onclick="editIcd10(<?= json_encode($row['code']) ?>,<?= json_encode($row['description']) ?>,<?= json_encode($row['category']) ?>)">
            ✏️ Edit
          </button>
          <span class="del-inline" id="del-show-<?= $escapedCode ?>">
            <button type="button" class="btn btn-sm"
                    style="background:#fee2e2;color:#dc2626;border-color:#fecaca"
                    onclick="showDelConfirm('<?= $escapedCode ?>')">🗑️</button>
          </span>
          <span class="del-confirm" id="del-confirm-<?= $escapedCode ?>">
            <span style="font-size:.8rem;color:#dc2626">Delete <?= e($row['code']) ?>?</span>
            <form method="POST" style="display:inline">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="delete_icd10">
              <input type="hidden" name="code"   value="<?= e($row['code']) ?>">
              <button class="btn btn-sm" style="background:#dc2626;color:#fff;border-color:#dc2626">Yes</button>
            </form>
            <button type="button" class="btn btn-sm btn-secondary"
                    onclick="hideDelConfirm('<?= $escapedCode ?>')">No</button>
          </span>
        </td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>
<?php
  $totalPages = (int)ceil($icd10Total / $perPage);
  include_once __DIR__ . '/../../includes/pagination_helper.php';
  renderPagination($page, $totalPages, fn($p) => refUrl(['page'=>$p]));
?>


<?php /* ════════════════════════════════════════════════ DOCTOR PROFILES ═══ */ ?>
<?php elseif ($tab === 'doctors'): ?>

<div class="ref-bar">
  <form method="GET" style="display:contents">
    <input type="hidden" name="tab" value="doctors">
    <input type="text"   name="search" value="<?= e($search) ?>" placeholder="Search by name, specialty, hospital…">
    <button type="submit" class="btn btn-sm btn-secondary">Search</button>
    <?php if ($search): ?>
      <a href="<?= refUrl(['search'=>'','page'=>1]) ?>" class="btn btn-sm btn-secondary">Clear</a>
    <?php endif; ?>
  </form>
  <div style="margin-left:auto">
    <span class="text-muted" style="font-size:.82rem;margin-right:.5rem"><?= $doctorTotal ?> doctors</span>
    <a href="<?= APP_PATH ?>/public/admin/add_user.php" class="btn btn-sm btn-secondary">＋ Add Doctor</a>
  </div>
</div>

<!-- Edit panel -->
<div class="form-panel <?= ($editRow && $tab==='doctors') ? 'open':'' ?>" id="doctor-panel">
  <h4 id="doctor-panel-title">
    Edit Profile
    <?php if ($editRow && $tab==='doctors'): ?>
      — <?= e($editRow['full_name']) ?>
    <?php endif; ?>
  </h4>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save_doctor">
    <input type="hidden" name="dp_id"  id="doctor_dp_id"
           value="<?= ($editRow && $tab==='doctors') ? (int)$editRow['id'] : '' ?>">
    <div class="form-row">
      <div class="form-col">
        <label>Specialty</label>
        <input type="text" name="specialty" id="doctor_specialty" maxlength="100"
               value="<?= ($editRow && $tab==='doctors') ? e($editRow['specialty']) : '' ?>">
      </div>
      <div class="form-col">
        <label>License Number</label>
        <input type="text" name="license_number" id="doctor_license" maxlength="80"
               value="<?= ($editRow && $tab==='doctors') ? e($editRow['license_number']) : '' ?>">
      </div>
      <div class="form-col">
        <label>Hospital / Practice</label>
        <input type="text" name="hospital" id="doctor_hospital" maxlength="150"
               value="<?= ($editRow && $tab==='doctors') ? e($editRow['hospital']) : '' ?>">
      </div>
    </div>
    <div class="form-row">
      <div class="form-col">
        <label>Biography / Notes</label>
        <textarea name="bio" id="doctor_bio"><?= ($editRow && $tab==='doctors') ? e($editRow['bio']) : '' ?></textarea>
      </div>
    </div>
    <div class="form-actions">
      <button type="button" class="btn btn-sm btn-secondary"
              onclick="closePanel('doctor-panel')">Cancel</button>
      <button type="submit" class="btn btn-sm btn-primary">✅ Save Profile</button>
    </div>
  </form>
</div>

<div style="background:var(--clr-surface);border:1px solid var(--clr-border);border-radius:var(--radius);overflow:hidden">
  <table class="ref-table">
    <thead>
      <tr>
        <th>Doctor</th>
        <th>Specialty</th>
        <th>License</th>
        <th>Hospital / Practice</th>
        <th style="text-align:right">Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php if (empty($doctors)): ?>
      <tr><td colspan="5" style="text-align:center;color:var(--clr-muted);padding:1.5rem">No doctors found.</td></tr>
    <?php else: foreach ($doctors as $d): ?>
      <tr>
        <td>
          <div style="font-weight:600"><?= e($d['full_name']) ?></div>
          <div class="text-muted" style="font-size:.75rem"><?= e($d['email']) ?></div>
        </td>
        <td><?= e($d['specialty'] ?? '—') ?></td>
        <td><?= e($d['license_number'] ?? '—') ?></td>
        <td><?= e($d['hospital'] ?? '—') ?></td>
        <td style="text-align:right">
          <button class="btn btn-sm btn-secondary"
                  onclick="editDoctor(<?= $d['dp_id'] ?>,<?= json_encode($d['full_name']) ?>,<?= json_encode($d['specialty']??'') ?>,<?= json_encode($d['license_number']??'') ?>,<?= json_encode($d['hospital']??'') ?>,<?= json_encode($d['bio']??'') ?>)">
            ✏️ Edit Profile
          </button>
          <a href="<?= APP_PATH ?>/public/admin/users.php?search=<?= urlencode($d['full_name']) ?>"
             class="btn btn-sm btn-secondary">👤 User</a>
        </td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>
<?php
  $totalPages = (int)ceil($doctorTotal / $perPage);
  include_once __DIR__ . '/../../includes/pagination_helper.php';
  renderPagination($page, $totalPages, fn($p) => refUrl(['page'=>$p]));
?>

<?php endif; ?>

<script>
/* ── Panel helpers ── */
function openPanel(id, title, data) {
  document.getElementById(id).classList.add('open');
  const t = document.getElementById(id + '-title');
  if (t && title) t.textContent = title;
}
function closePanel(id) {
  document.getElementById(id).classList.remove('open');
}

/* ── Allergy edit ── */
function editAllergy(id, name, cat) {
  document.getElementById('allergy_id').value   = id;
  document.getElementById('allergy_name').value = name;
  document.getElementById('allergy_cat').value  = cat;
  document.getElementById('allergy-panel-title').textContent = 'Edit Allergen';
  document.getElementById('allergy-panel').classList.add('open');
  document.getElementById('allergy-panel').scrollIntoView({ behavior:'smooth', block:'nearest' });
}

/* ── ICD-10 edit ── */
function editIcd10(code, desc, cat) {
  document.getElementById('icd10_orig').value = code;
  document.getElementById('icd10_code').value = code;
  document.getElementById('icd10_desc').value = desc;
  document.getElementById('icd10_cat').value  = cat;
  document.getElementById('icd10-panel-title').textContent = 'Edit ICD-10 Code';
  document.getElementById('icd10-panel').classList.add('open');
  document.getElementById('icd10-panel').scrollIntoView({ behavior:'smooth', block:'nearest' });
}

/* ── Doctor edit ── */
function editDoctor(dpId, name, specialty, license, hospital, bio) {
  document.getElementById('doctor_dp_id').value    = dpId;
  document.getElementById('doctor_specialty').value = specialty;
  document.getElementById('doctor_license').value   = license;
  document.getElementById('doctor_hospital').value  = hospital;
  document.getElementById('doctor_bio').value       = bio;
  document.getElementById('doctor-panel-title').textContent = 'Edit Profile — ' + name;
  document.getElementById('doctor-panel').classList.add('open');
  document.getElementById('doctor-panel').scrollIntoView({ behavior:'smooth', block:'nearest' });
}

/* ── Delete confirm toggle ── */
function showDelConfirm(id) {
  document.getElementById('del-show-'    + id).classList.remove('del-inline');
  document.getElementById('del-show-'    + id).classList.add('hide');
  document.getElementById('del-confirm-' + id).classList.add('show');
}
function hideDelConfirm(id) {
  document.getElementById('del-confirm-' + id).classList.remove('show');
  document.getElementById('del-show-'    + id).classList.remove('hide');
  document.getElementById('del-show-'    + id).classList.add('del-inline');
}
</script>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
