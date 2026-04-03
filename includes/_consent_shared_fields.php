<?php
/**
 * Shared consent form fields — included inside each method panel.
 * Requires: $typeOpts, $scopeOpts (from patients_consent.php context).
 */
?>
<div class="form-row" style="margin-bottom:.65rem">
  <div class="form-col">
    <div class="form-field" style="margin-bottom:0">
      <label>Consent Type</label>
      <select name="consent_type">
        <?php foreach ($typeOpts as $val => $lbl): ?>
          <option value="<?= $val ?>"><?= htmlspecialchars($lbl) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <div class="form-col">
    <div class="form-field" style="margin-bottom:0">
      <label>Valid Until <span style="font-weight:400;color:var(--clr-muted)">(leave blank = indefinite)</span></label>
      <input type="date" name="valid_until" min="<?= date('Y-m-d') ?>">
    </div>
  </div>
</div>

<div class="form-field">
  <label>Scope of Authorization</label>
  <div class="scope-checks">
    <?php foreach ($scopeOpts as $key => $label): ?>
      <label class="scope-check">
        <input type="checkbox" name="scope[]" value="<?= $key ?>" checked>
        <?= htmlspecialchars($label) ?>
      </label>
    <?php endforeach; ?>
  </div>
</div>

<div class="form-field">
  <label>Internal Notes <span style="font-weight:400;color:var(--clr-muted)">(not shown to patient)</span></label>
  <textarea name="notes" placeholder="Reason for request, reference number…"></textarea>
</div>
