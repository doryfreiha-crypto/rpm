<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$user    = currentUser();
$grouped = HelpService::getForRole($user['role']);
$guides  = $grouped['guide'] ?? [];
$faqs    = $grouped['faq']   ?? [];

$roleLabels = [
    'admin'   => 'Administrator',
    'doctor'  => 'Physician',
    'app'     => 'Advanced Practice Provider',
    'nurse'   => 'Registered Nurse',
    'ma'      => 'Medical Assistant',
    'patient' => 'Patient',
];

$pageTitle  = 'Help & User Guide';
$activePage = 'help';
include __DIR__ . '/../includes/layout_header.php';
?>

<style>
.help-tabs        { display:flex; gap:.5rem; margin-bottom:1.5rem; border-bottom:2px solid #e2e8f0; }
.help-tab-btn     { background:none; border:none; padding:.6rem 1.1rem; font-size:.9rem; font-weight:600;
                    color:var(--clr-muted); cursor:pointer; border-bottom:3px solid transparent;
                    margin-bottom:-2px; transition:color .15s, border-color .15s; }
.help-tab-btn.active  { color:var(--clr-primary); border-bottom-color:var(--clr-primary); }
.help-tab-pane    { display:none; }
.help-tab-pane.active { display:block; }

.help-category    { margin-bottom:2rem; }
.help-cat-title   { font-size:.7rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase;
                    color:var(--clr-muted); margin-bottom:.75rem; padding-bottom:.35rem;
                    border-bottom:1px solid #e2e8f0; }
.help-article     { background:#fff; border:1px solid #e2e8f0; border-radius:.5rem;
                    margin-bottom:.75rem; overflow:hidden; }
.help-art-title   { padding:.85rem 1.1rem; font-size:.92rem; font-weight:600; color:var(--clr-text);
                    cursor:default; display:flex; align-items:center; gap:.5rem; }
.help-art-body    { padding:.1rem 1.1rem 1rem; font-size:.88rem; color:var(--clr-text);
                    line-height:1.7; border-top:1px solid #f1f5f9; }
.help-art-body p  { margin:.6rem 0; }
.help-art-body ul,
.help-art-body ol { padding-left:1.3rem; margin:.5rem 0; }
.help-art-body li { margin-bottom:.3rem; }

/* FAQ accordion */
.faq-item         { background:#fff; border:1px solid #e2e8f0; border-radius:.5rem;
                    margin-bottom:.5rem; overflow:hidden; }
.faq-question     { padding:.85rem 1.1rem; font-size:.9rem; font-weight:600; color:var(--clr-text);
                    cursor:pointer; display:flex; justify-content:space-between; align-items:center;
                    gap:.75rem; user-select:none; }
.faq-question:hover { background:#f8fafc; }
.faq-chevron      { font-size:.7rem; color:var(--clr-muted); transition:transform .2s; flex-shrink:0; }
.faq-item.open .faq-chevron { transform:rotate(180deg); }
.faq-answer       { display:none; padding:.1rem 1.1rem .9rem; font-size:.87rem; color:var(--clr-text);
                    line-height:1.7; border-top:1px solid #f1f5f9; }
.faq-item.open .faq-answer { display:block; }

.help-empty       { text-align:center; padding:3rem 1rem; color:var(--clr-muted); font-size:.9rem; }
.role-badge       { display:inline-block; padding:.2rem .55rem; border-radius:.3rem; font-size:.72rem;
                    font-weight:600; background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe;
                    margin-left:.25rem; }
</style>

<!-- Page header -->
<div style="display:flex;align-items:flex-start;justify-content:space-between;
            margin-bottom:1.5rem;flex-wrap:wrap;gap:.75rem">
  <div>
    <h2 style="margin:0;font-size:1.15rem;font-weight:700">
      Help &amp; User Guide
      <span class="role-badge"><?= e($roleLabels[$user['role']] ?? ucfirst($user['role'])) ?></span>
    </h2>
    <p class="text-muted" style="font-size:.83rem;margin:.25rem 0 0">
      Guides and answers tailored to your role. Use the tabs to switch between step-by-step guides and the FAQ.
    </p>
  </div>
  <a href="<?= APP_PATH ?>/public/help.php" class="btn btn-secondary btn-sm">↺ Refresh</a>
</div>

<!-- Tabs -->
<div class="help-tabs">
  <button class="help-tab-btn active" onclick="switchTab('guide',this)">📖 Guide</button>
  <button class="help-tab-btn"        onclick="switchTab('faq',this)">❓ FAQ</button>
</div>

<!-- ── GUIDE TAB ──────────────────────────────────────────────────────────── -->
<div id="tab-guide" class="help-tab-pane active">
<?php if (empty($guides)): ?>
  <div class="help-empty">No guide articles are available for your role yet.</div>
<?php else: ?>
  <?php foreach ($guides as $category => $articles): ?>
  <div class="help-category">
    <div class="help-cat-title"><?= e($category) ?></div>
    <?php foreach ($articles as $article): ?>
    <div class="help-article">
      <div class="help-art-title">
        <span style="color:var(--clr-primary);font-size:.9rem">▸</span>
        <?= e($article['title']) ?>
      </div>
      <div class="help-art-body"><?= $article['content'] /* trusted admin-entered HTML */ ?></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>
<?php endif; ?>
</div>

<!-- ── FAQ TAB ────────────────────────────────────────────────────────────── -->
<div id="tab-faq" class="help-tab-pane">
<?php if (empty($faqs)): ?>
  <div class="help-empty">No FAQ entries are available for your role yet.</div>
<?php else: ?>
  <?php foreach ($faqs as $category => $articles): ?>
  <div class="help-category">
    <div class="help-cat-title"><?= e($category) ?></div>
    <?php foreach ($articles as $article): ?>
    <div class="faq-item" onclick="toggleFaq(this)">
      <div class="faq-question">
        <span><?= e($article['title']) ?></span>
        <span class="faq-chevron">▼</span>
      </div>
      <div class="faq-answer"><?= $article['content'] /* trusted admin-entered HTML */ ?></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>
<?php endif; ?>
</div>

<script>
function switchTab(name, btn) {
  document.querySelectorAll('.help-tab-pane').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.help-tab-btn').forEach(b => b.classList.remove('active'));
  document.getElementById('tab-' + name).classList.add('active');
  btn.classList.add('active');
}
function toggleFaq(el) {
  el.classList.toggle('open');
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
