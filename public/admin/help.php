<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$admin = currentUser();

// ── POST handlers ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        try {
            HelpService::save($_POST, (int)$admin['id']);
            flash('success', empty($_POST['id']) ? 'Article created.' : 'Article updated.');
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/public/admin/help.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['article_id'] ?? 0);
        if ($id) {
            HelpService::delete($id);
            flash('success', 'Article deleted.');
        }
        redirect('/public/admin/help.php');
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['article_id'] ?? 0);
        if ($id) HelpService::togglePublished($id);
        redirect('/public/admin/help.php');
    }
}

// ── Filters ───────────────────────────────────────────────────────────────────
$filterRole = $_GET['role'] ?? '';
$filterType = $_GET['type'] ?? '';
$articles   = HelpService::getAll(
    $filterRole !== '' ? $filterRole : null,
    $filterType !== '' ? $filterType : null
);

// Editing?
$editing = null;
if (isset($_GET['edit'])) {
    $editing = HelpService::get((int)$_GET['edit']);
}
$isAdding = isset($_GET['add']) || $editing;

$pageTitle  = 'Help Center — Manage Articles';
$activePage = 'help_admin';
include __DIR__ . '/../../includes/layout_header.php';

$roleOptions = array_merge(['_global' => 'All roles (global)'], array_map(
    fn($v) => $v['label'],
    ROLES
));

$typeBadge = [
    'guide' => ['bg' => '#eff6ff', 'border' => '#bfdbfe', 'text' => '#1d4ed8', 'label' => '📖 Guide'],
    'faq'   => ['bg' => '#f0fdf4', 'border' => '#86efac', 'text' => '#166534', 'label' => '❓ FAQ'],
];
$roleBadgeColor = [
    '_global' => '#f8fafc',
    'admin'   => '#fef3c7',
    'doctor'  => '#eff6ff',
    'app'     => '#f0fdf4',
    'nurse'   => '#fdf4ff',
    'ma'      => '#fff7ed',
    'patient' => '#fef2f2',
];
?>

<style>
.filter-bar      { display:flex; gap:.6rem; align-items:center; flex-wrap:wrap; margin-bottom:1.25rem; }
.filter-bar select { padding:.35rem .6rem; border:1px solid #e2e8f0; border-radius:.35rem;
                     font-size:.83rem; background:#fff; }
.art-table       { width:100%; border-collapse:collapse; font-size:.85rem; }
.art-table th    { background:#f8fafc; padding:.6rem .8rem; text-align:left; font-weight:600;
                   font-size:.78rem; color:var(--clr-muted); border-bottom:2px solid #e2e8f0; }
.art-table td    { padding:.6rem .8rem; border-bottom:1px solid #f1f5f9; vertical-align:middle; }
.art-table tr:last-child td { border-bottom:none; }
.art-table tr:hover td { background:#fafafa; }
.badge-sm        { display:inline-block; padding:.18rem .5rem; border-radius:.3rem;
                   font-size:.72rem; font-weight:600; border:1px solid; }
.pub-on          { color:#166534; background:#f0fdf4; border-color:#86efac; }
.pub-off         { color:#92400e; background:#fef3c7; border-color:#fde68a; }
.form-card       { background:#fff; border:1px solid #e2e8f0; border-radius:.5rem;
                   padding:1.25rem 1.5rem; margin-bottom:1.5rem; }
.form-card h3    { margin:0 0 1rem; font-size:.95rem; font-weight:700; }
.field-row       { display:grid; grid-template-columns:1fr 1fr; gap:.85rem; margin-bottom:.85rem; }
.field-row.triple{ grid-template-columns:1fr 1fr 1fr; }
.field-row.full  { grid-template-columns:1fr; }
.field-row label { display:flex; flex-direction:column; gap:.3rem; font-size:.83rem; font-weight:600; }
.field-row input,
.field-row select,
.field-row textarea { padding:.45rem .6rem; border:1px solid #e2e8f0; border-radius:.35rem;
                      font-size:.85rem; font-family:inherit; }
.field-row textarea { resize:vertical; min-height:140px; }
.content-hint    { font-size:.75rem; font-weight:400; color:var(--clr-muted); margin-top:.15rem; }
.table-card      { background:#fff; border:1px solid #e2e8f0; border-radius:.5rem; overflow:hidden; }
.action-btns     { display:flex; gap:.4rem; align-items:center; flex-wrap:wrap; }
</style>

<!-- Page header -->
<div style="display:flex;align-items:center;justify-content:space-between;
            margin-bottom:1.25rem;flex-wrap:wrap;gap:.75rem">
  <div>
    <div class="text-muted" style="font-size:.8rem;margin-bottom:.2rem">System</div>
    <h2 style="margin:0;font-size:1.1rem;font-weight:700">Help Center — Manage Articles</h2>
    <p class="text-muted" style="font-size:.82rem;margin:.25rem 0 0">
      Create and manage help guides and FAQ entries shown to each user role.
    </p>
  </div>
  <div style="display:flex;gap:.5rem">
    <a href="<?= APP_PATH ?>/public/help.php" target="_blank" class="btn btn-secondary btn-sm">
      👁 Preview (your role)
    </a>
    <a href="?add=1" class="btn btn-primary btn-sm">+ Add Article</a>
  </div>
</div>

<!-- ── Add / Edit Form ───────────────────────────────────────────────────── -->
<?php if ($isAdding): ?>
<div class="form-card">
  <h3><?= $editing ? 'Edit Article' : 'New Article' ?></h3>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save">
    <?php if ($editing): ?>
    <input type="hidden" name="id" value="<?= (int)$editing['id'] ?>">
    <?php endif; ?>

    <div class="field-row triple">
      <label>Role
        <select name="role">
          <?php foreach ($roleOptions as $val => $label): ?>
          <option value="<?= $val === '_global' ? '' : e($val) ?>"
            <?= ($editing ? ($editing['role'] ?? '') : '') === ($val === '_global' ? '' : $val) ? 'selected' : '' ?>>
            <?= e($label) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Type
        <select name="type">
          <option value="guide" <?= ($editing['type'] ?? '') === 'guide' ? 'selected' : '' ?>>📖 Guide</option>
          <option value="faq"   <?= ($editing['type'] ?? '') === 'faq'   ? 'selected' : '' ?>>❓ FAQ</option>
        </select>
      </label>
      <label>Category
        <input type="text" name="category"
               value="<?= e($editing['category'] ?? 'General') ?>"
               placeholder="e.g. Getting Started"
               list="cat-suggestions">
        <datalist id="cat-suggestions">
          <?php foreach (['Getting Started','Account','Patients','Monitoring','Clinical','Communication',
                          'Appointments','Teleconsult','Tasks','Availability','Compliance',
                          'Administration','System','My Health','Care','My Data'] as $cat): ?>
          <option value="<?= e($cat) ?>">
          <?php endforeach; ?>
        </datalist>
      </label>
    </div>

    <div class="field-row full">
      <label>
        <?= ($editing['type'] ?? 'guide') === 'faq' ? 'Question' : 'Section Title' ?>
        <input type="text" name="title"
               value="<?= e($editing['title'] ?? '') ?>"
               placeholder="<?= ($editing['type'] ?? 'guide') === 'faq' ? 'e.g. How do I reset my password?' : 'e.g. Getting Started with Alerts' ?>"
               required>
      </label>
    </div>

    <div class="field-row full">
      <label>
        <?= ($editing['type'] ?? 'guide') === 'faq' ? 'Answer' : 'Content (HTML allowed)' ?>
        <textarea name="content" placeholder="Enter content. Basic HTML tags like <p>, <ul>, <li>, <strong> are supported."><?= e($editing['content'] ?? '') ?></textarea>
        <span class="content-hint">Basic HTML is supported: &lt;p&gt;, &lt;ul&gt;, &lt;li&gt;, &lt;strong&gt;, &lt;em&gt;, &lt;a href&gt;, &lt;code&gt;</span>
      </label>
    </div>

    <div class="field-row" style="grid-template-columns:100px 1fr auto;align-items:end">
      <label>Sort Order
        <input type="number" name="sort_order" min="0" max="999"
               value="<?= (int)($editing['sort_order'] ?? 0) ?>">
      </label>
      <label style="flex-direction:row;align-items:center;gap:.5rem;padding-top:1.4rem">
        <input type="checkbox" name="published" value="1"
               <?= ($editing ? (int)$editing['published'] : 1) ? 'checked' : '' ?>>
        <span style="font-weight:400">Published (visible to users)</span>
      </label>
      <div style="display:flex;gap:.5rem;padding-top:1.25rem">
        <button type="submit" class="btn btn-primary btn-sm">
          <?= $editing ? '💾 Save Changes' : '+ Create Article' ?>
        </button>
        <a href="<?= APP_PATH ?>/public/admin/help.php" class="btn btn-secondary btn-sm">Cancel</a>
      </div>
    </div>
  </form>
</div>
<?php endif; ?>

<!-- ── Filters ───────────────────────────────────────────────────────────── -->
<form method="GET" class="filter-bar">
  <select name="role" onchange="this.form.submit()">
    <option value="">All roles</option>
    <option value="_global" <?= $filterRole === '_global' ? 'selected' : '' ?>>Global (all roles)</option>
    <?php foreach (ROLES as $rKey => $rMeta): ?>
    <option value="<?= e($rKey) ?>" <?= $filterRole === $rKey ? 'selected' : '' ?>>
      <?= e($rMeta['label']) ?>
    </option>
    <?php endforeach; ?>
  </select>
  <select name="type" onchange="this.form.submit()">
    <option value="">All types</option>
    <option value="guide" <?= $filterType === 'guide' ? 'selected' : '' ?>>📖 Guide</option>
    <option value="faq"   <?= $filterType === 'faq'   ? 'selected' : '' ?>>❓ FAQ</option>
  </select>
  <?php if ($filterRole || $filterType): ?>
  <a href="<?= APP_PATH ?>/public/admin/help.php" class="btn btn-secondary btn-sm">✕ Clear</a>
  <?php endif; ?>
  <span class="text-muted" style="font-size:.8rem;margin-left:.25rem">
    <?= count($articles) ?> article<?= count($articles) !== 1 ? 's' : '' ?>
  </span>
</form>

<!-- ── Articles Table ────────────────────────────────────────────────────── -->
<div class="table-card">
<?php if (empty($articles)): ?>
  <div style="text-align:center;padding:2.5rem;color:var(--clr-muted);font-size:.88rem">
    No articles found.
    <a href="?add=1" style="color:var(--clr-primary)">Add the first one.</a>
  </div>
<?php else: ?>
<table class="art-table">
  <thead>
    <tr>
      <th>#</th>
      <th>Role</th>
      <th>Type</th>
      <th>Category</th>
      <th>Title</th>
      <th style="text-align:center">Order</th>
      <th style="text-align:center">Status</th>
      <th>Actions</th>
    </tr>
  </thead>
  <tbody>
  <?php foreach ($articles as $art): ?>
  <?php
    $roleKey  = $art['role'] ?? null;
    $roleLabel = $roleKey ? (ROLES[$roleKey]['label'] ?? ucfirst($roleKey)) : 'All roles';
    $roleBg   = $roleBadgeColor[$roleKey ?? '_global'] ?? '#f8fafc';
    $tb       = $typeBadge[$art['type']] ?? $typeBadge['guide'];
  ?>
  <tr>
    <td style="color:var(--clr-muted)"><?= (int)$art['id'] ?></td>
    <td>
      <span class="badge-sm" style="background:<?= $roleBg ?>;border-color:#e2e8f0;color:#334155">
        <?= e($roleLabel) ?>
      </span>
    </td>
    <td>
      <span class="badge-sm" style="background:<?= $tb['bg'] ?>;border-color:<?= $tb['border'] ?>;color:<?= $tb['text'] ?>">
        <?= $tb['label'] ?>
      </span>
    </td>
    <td style="color:var(--clr-muted)"><?= e($art['category']) ?></td>
    <td style="max-width:320px">
      <span title="<?= e($art['title']) ?>">
        <?= e(mb_strimwidth($art['title'], 0, 70, '…')) ?>
      </span>
    </td>
    <td style="text-align:center;color:var(--clr-muted)"><?= (int)$art['sort_order'] ?></td>
    <td style="text-align:center">
      <form method="POST" style="display:inline">
        <?= csrfField() ?>
        <input type="hidden" name="action"     value="toggle">
        <input type="hidden" name="article_id" value="<?= (int)$art['id'] ?>">
        <button type="submit" class="badge-sm <?= $art['published'] ? 'pub-on' : 'pub-off' ?>"
                style="border:none;cursor:pointer;padding:.25rem .55rem">
          <?= $art['published'] ? '✅ Published' : '⏸ Draft' ?>
        </button>
      </form>
    </td>
    <td>
      <div class="action-btns">
        <a href="?edit=<?= (int)$art['id'] ?>" class="btn btn-secondary btn-sm">✏️ Edit</a>
        <form method="POST" style="display:inline"
              onsubmit="return confirm('Delete this article?')">
          <?= csrfField() ?>
          <input type="hidden" name="action"     value="delete">
          <input type="hidden" name="article_id" value="<?= (int)$art['id'] ?>">
          <button type="submit" class="btn btn-danger btn-sm">🗑</button>
        </form>
      </div>
    </td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</div>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
