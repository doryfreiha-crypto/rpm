<?php
/**
 * Partial: Multi-row Vital Comparison editor.
 *
 * Included in the Add Question form and the inline Edit Question form in
 * public/admin/questionnaire_edit.php.
 *
 * When included from the edit form the caller sets:
 *   $vcExisting  — array of rows from questionnaire_question_vitals (may be empty)
 *
 * POST arrays consumed by self_parseVitalComparisons():
 *   vc_field[], vc_lookback[], vc_delta[], vc_unit[], vc_dir[], vc_priority[], vc_message[]
 */
$_vcExisting = $vcExisting ?? [];
$_uid        = 'vc' . substr(md5(uniqid()), 0, 8);  // unique suffix for IDs
?>
<div class="vc-editor-wrap" style="background:#f0f9ff;border:1px solid #bae6fd;
     border-radius:var(--radius);padding:.875rem 1rem;margin-top:.75rem">

  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.6rem">
    <span style="font-size:.78rem;font-weight:700">
      📊 Vital Comparisons
      <span style="font-weight:400;color:#0369a1;font-size:.72rem">
        — compare this number answer against the patient's historical vitals
      </span>
    </span>
    <button type="button"
            onclick="vcAddRow('<?= $_uid ?>')"
            class="btn btn-sm btn-secondary"
            style="font-size:.72rem;padding:.2rem .6rem">
      + Add Comparison
    </button>
  </div>

  <!-- Row list -->
  <div id="vcList-<?= $_uid ?>">
    <?php if (empty($_vcExisting)): ?>
    <div class="vc-empty" style="font-size:.75rem;color:#64748b;padding:.35rem 0">
      No comparisons configured. Click "+ Add Comparison" to add one.
      <br><em>Only applies to Number-type questions. Fires an alert when the reported
      value differs from the patient's recorded vital by more than the threshold.</em>
    </div>
    <?php else: ?>
      <?php foreach ($_vcExisting as $_i => $_vc): ?>
        <?php include __DIR__ . '/_vital_compare_row.php'; ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<!-- Row template (hidden, cloned by JS) -->
<template id="vcRowTpl-<?= $_uid ?>">
  <?php $_i = '__IDX__'; $_vc = []; include __DIR__ . '/_vital_compare_row.php'; ?>
</template>

<script>
(function () {
  const uid = '<?= $_uid ?>';

  window.vcAddRow = window.vcAddRow || function (u) {
    const list = document.getElementById('vcList-' + u);
    const tpl  = document.getElementById('vcRowTpl-' + u);
    if (!list || !tpl) return;

    // Remove empty state notice
    const empty = list.querySelector('.vc-empty');
    if (empty) empty.remove();

    const idx  = list.querySelectorAll('.vc-row').length;
    const html = tpl.innerHTML.replace(/__IDX__/g, idx);
    const div  = document.createElement('div');
    div.innerHTML = html;
    list.appendChild(div.firstElementChild);
  };

  window.vcRemoveRow = window.vcRemoveRow || function (btn) {
    const row  = btn.closest('.vc-row');
    const list = row.closest('[id^="vcList-"]');
    row.remove();
    if (list && !list.querySelector('.vc-row')) {
      list.innerHTML = '<div class="vc-empty" style="font-size:.75rem;color:#64748b;padding:.35rem 0">'
        + 'No comparisons configured. Click "+ Add Comparison" to add one.</div>';
    }
  };
})();
</script>

<?php unset($_vcExisting, $_uid, $_vc, $_i); ?>
