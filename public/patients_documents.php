<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('doctor', 'admin');
$user = currentUser();

$patientId = (int)($_GET['patient_id'] ?? 0);
if (!$patientId) { flash('error','No patient.'); redirect('/public/patients.php'); }

$patient = PatientService::getProfile($patientId);
if (!$patient) { flash('error','Patient not found.'); redirect('/public/patients.php'); }

// Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    verifyCsrf();
    DocumentService::delete((int)$_POST['doc_id'], $patientId);
    flash('success', 'Document deleted.');
    redirect('/public/patients_documents.php?patient_id=' . $patientId);
}

// Upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload' && isset($_FILES['document'])) {
    verifyCsrf();
    $meta = ['category'=>$_POST['category']??'other','title'=>trim($_POST['title']??''),'notes'=>trim($_POST['notes']??'')];
    $id   = DocumentService::upload($patientId, $_FILES['document'], $meta, (int)$user['id']);
    if ($id) {
        flash('success', 'Document uploaded.');
    } else {
        flash('error', 'Upload failed. Check file size (max 20MB).');
    }
    redirect('/public/patients_documents.php?patient_id=' . $patientId);
}

$filterCat = $_GET['category'] ?? '';
$documents = DocumentService::listForPatient($patientId, $filterCat);

$pageTitle  = 'Documents — ' . $patient['full_name'];
$activePage = 'patients';
include __DIR__ . '/../includes/layout_header.php';
?>

<div style="display:flex;align-items:center;gap:.75rem;margin-bottom:1.25rem">
  <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>" class="btn btn-sm btn-secondary">← Back to Profile</a>
  <h2 style="margin:0;font-size:1.15rem;font-weight:600"><?= e($patient['full_name']) ?> — Documents</h2>
</div>

<div class="grid-2col" style="align-items:start">

  <!-- Upload form -->
  <div class="card">
    <div class="card-title">📤 Upload Document</div>
    <form method="POST" enctype="multipart/form-data">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="upload">
      <label>File <span style="color:red">*</span>
        <input type="file" name="document" required accept="*/*">
        <small class="text-muted">Max 20 MB · Any format</small>
      </label>
      <label style="margin-top:.75rem">Title<input type="text" name="title" placeholder="Document title"></label>
      <label style="margin-top:.5rem">Category
        <select name="category">
          <?php foreach (DocumentService::CATEGORIES as $val => $lbl): ?>
          <option value="<?= $val ?>"><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label style="margin-top:.5rem">Notes<textarea name="notes" rows="2" placeholder="Optional notes"></textarea></label>
      <button type="submit" class="btn btn-primary btn-block" style="margin-top:1rem">Upload</button>
    </form>
  </div>

  <!-- Document list -->
  <div class="card">
    <div class="card-title">📂 Documents (<?= count($documents) ?>)
      <div style="float:right;display:flex;gap:.4rem;flex-wrap:wrap">
        <a href="?patient_id=<?= $patientId ?>" class="btn btn-sm <?= !$filterCat?'btn-primary':'btn-secondary' ?>">All</a>
        <?php foreach (DocumentService::CATEGORIES as $val => $lbl): ?>
        <a href="?patient_id=<?= $patientId ?>&category=<?= $val ?>" class="btn btn-sm <?= $filterCat===$val?'btn-primary':'btn-secondary' ?>"><?= $lbl ?></a>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if (empty($documents)): ?>
      <p class="text-muted">No documents uploaded yet.</p>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:.5rem">
      <?php foreach ($documents as $d):
        $isImage  = in_array($d['mime_type'], DocumentService::VIEWABLE_IMAGES);
        $isPdf    = $d['mime_type'] === 'application/pdf';
        $sizeStr  = $d['file_size'] < 1024*1024 ? round($d['file_size']/1024,1).' KB' : round($d['file_size']/1024/1024,1).' MB';
      ?>
      <div style="background:var(--clr-bg);border:1px solid var(--clr-border);border-radius:var(--radius);padding:.75rem 1rem">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem">
          <div style="flex:1">
            <div style="font-weight:600;font-size:.875rem"><?= e($d['title'] ?: $d['original_name']) ?></div>
            <div class="text-muted" style="font-size:.78rem">
              <?= e(DocumentService::CATEGORIES[$d['category']] ?? $d['category']) ?> ·
              <?= e($d['original_name']) ?> · <?= $sizeStr ?> ·
              <?= date('d M Y', strtotime($d['created_at'])) ?> ·
              By <?= e($d['uploader_name']) ?>
            </div>
            <?php if ($d['notes']): ?>
            <div class="text-muted" style="font-size:.78rem;margin-top:.2rem"><?= e($d['notes']) ?></div>
            <?php endif; ?>
          </div>
          <div style="display:flex;gap:.4rem;align-items:center;flex-shrink:0">
            <a href="<?= APP_PATH ?>/public/documents_serve.php?id=<?= $d['id'] ?>&patient_id=<?= $patientId ?>" target="_blank" class="btn btn-sm btn-secondary">View</a>
            <a href="<?= APP_PATH ?>/public/documents_serve.php?id=<?= $d['id'] ?>&patient_id=<?= $patientId ?>&dl=1" class="btn btn-sm btn-secondary">⬇</a>
            <form method="POST" style="display:inline">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="doc_id" value="<?= $d['id'] ?>">
              <button class="btn btn-sm btn-danger" onclick="return confirm('Delete this document?')">✕</button>
            </form>
          </div>
        </div>
        <?php if ($isImage): ?>
        <div style="margin-top:.5rem">
          <img src="<?= APP_PATH ?>/public/documents_serve.php?id=<?= $d['id'] ?>&patient_id=<?= $patientId ?>"
               style="max-width:100%;max-height:200px;border-radius:var(--radius);border:1px solid var(--clr-border)">
        </div>
        <?php elseif ($isPdf): ?>
        <div style="margin-top:.5rem">
          <iframe src="<?= APP_PATH ?>/public/documents_serve.php?id=<?= $d['id'] ?>&patient_id=<?= $patientId ?>"
                  style="width:100%;height:300px;border:1px solid var(--clr-border);border-radius:var(--radius)"></iframe>
        </div>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
