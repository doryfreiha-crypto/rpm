<?php
/**
 * Partial: single vital-comparison row.
 * Expected variables: $_i (int|string index), $_vc (array, may be empty for template).
 *
 * Supported vital fields must match QuestionnaireService::VITAL_FIELDS.
 */
$_fields = [
    ''                 => '— Select vital —',
    'weight_kg'        => 'Weight (kg)',
    'systolic_bp'      => 'Systolic BP (mmHg)',
    'diastolic_bp'     => 'Diastolic BP (mmHg)',
    'heart_rate'       => 'Heart Rate (bpm)',
    'spo2'             => 'SpO₂ (%)',
    'temperature'      => 'Temperature (°C)',
    'blood_glucose'    => 'Blood Glucose (mg/dL)',
    'respiratory_rate' => 'Resp. Rate (breaths/min)',
];

$_lookbackPresets = [1, 2, 3, 7, 14, 30, 60, 90];

$_rField    = $_vc['vital_field']   ?? '';
$_rLookback = $_vc['lookback_days'] ?? 7;
$_rDelta    = $_vc['delta']         ?? '';
$_rUnit     = $_vc['unit']          ?? 'abs';
$_rDir      = $_vc['dir']           ?? 'either';
$_rPriority = $_vc['priority']      ?? 'warning';
$_rMsg      = $_vc['message']       ?? '';
?>
<div class="vc-row" style="background:#fff;border:1px solid #bae6fd;border-radius:.375rem;
     padding:.65rem .75rem;margin-bottom:.4rem">

  <!-- Row header -->
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.5rem">
    <span style="font-size:.72rem;font-weight:700;color:#0369a1">
      Comparison #<span class="vc-row-num"><?= is_int($_i) ? $_i + 1 : '?' ?></span>
    </span>
    <button type="button" onclick="vcRemoveRow(this)"
            class="btn btn-sm btn-danger" style="padding:.1rem .45rem;font-size:.7rem">✕ Remove</button>
  </div>

  <!-- Line 1: field + lookback + delta + unit -->
  <div style="display:flex;gap:.4rem;flex-wrap:wrap;align-items:flex-end;margin-bottom:.4rem">

    <div style="flex:1.5;min-width:160px">
      <label style="font-size:.72rem;font-weight:600;display:block;margin-bottom:.15rem">Vital field</label>
      <select name="vc_field[]" style="font-size:.78rem">
        <?php foreach ($_fields as $_fk => $_fl): ?>
          <option value="<?= htmlspecialchars($_fk) ?>"
                  <?= $_rField === $_fk ? 'selected' : '' ?>>
            <?= htmlspecialchars($_fl) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div style="min-width:130px">
      <label style="font-size:.72rem;font-weight:600;display:block;margin-bottom:.15rem">
        Baseline (days ago)
      </label>
      <div style="display:flex;gap:.25rem;align-items:center">
        <input type="number" name="vc_lookback[]"
               value="<?= htmlspecialchars((string)$_rLookback) ?>"
               min="1" max="3650" step="1"
               style="width:60px;font-size:.8rem;padding:.3rem .4rem;
                      border:1px solid var(--clr-border);border-radius:.35rem">
        <span style="font-size:.72rem;color:var(--clr-muted)">days ago</span>
      </div>
      <!-- Quick presets -->
      <div style="display:flex;gap:.2rem;flex-wrap:wrap;margin-top:.2rem">
        <?php foreach ($_lookbackPresets as $_p): ?>
          <button type="button"
                  onclick="this.closest('.vc-row').querySelector('[name=\'vc_lookback[]\']').value=<?= $_p ?>"
                  style="font-size:.65rem;padding:.05rem .3rem;border:1px solid #bae6fd;
                         border-radius:9999px;background:#f0f9ff;color:#0369a1;cursor:pointer">
            <?= $_p ?>d
          </button>
        <?php endforeach; ?>
      </div>
    </div>

    <div style="min-width:130px">
      <label style="font-size:.72rem;font-weight:600;display:block;margin-bottom:.15rem">
        Alert threshold
      </label>
      <div style="display:flex;gap:.25rem;align-items:center">
        <span style="font-size:.8rem;color:var(--clr-muted)">±</span>
        <input type="number" name="vc_delta[]"
               value="<?= htmlspecialchars((string)$_rDelta) ?>"
               min="0.01" step="0.01" placeholder="e.g. 2"
               style="width:65px;font-size:.8rem;padding:.3rem .4rem;
                      border:1px solid var(--clr-border);border-radius:.35rem">
        <select name="vc_unit[]" style="font-size:.75rem;padding:.3rem .35rem;
                border:1px solid var(--clr-border);border-radius:.35rem">
          <option value="abs" <?= $_rUnit === 'abs' ? 'selected' : '' ?>>units</option>
          <option value="pct" <?= $_rUnit === 'pct' ? 'selected' : '' ?>>%</option>
        </select>
      </div>
    </div>

    <div style="min-width:150px">
      <label style="font-size:.72rem;font-weight:600;display:block;margin-bottom:.15rem">Direction</label>
      <select name="vc_dir[]" style="font-size:.78rem">
        <option value="either"   <?= $_rDir === 'either'   ? 'selected' : '' ?>>Either ↕</option>
        <option value="increase" <?= $_rDir === 'increase' ? 'selected' : '' ?>>Increase ↑ only</option>
        <option value="decrease" <?= $_rDir === 'decrease' ? 'selected' : '' ?>>Decrease ↓ only</option>
      </select>
    </div>

    <div style="min-width:130px">
      <label style="font-size:.72rem;font-weight:600;display:block;margin-bottom:.15rem">Alert priority</label>
      <select name="vc_priority[]" style="font-size:.78rem">
        <option value="advisory" <?= $_rPriority === 'advisory' ? 'selected' : '' ?>>T1 Advisory</option>
        <option value="warning"  <?= $_rPriority === 'warning'  ? 'selected' : '' ?>>T2 Warning</option>
        <option value="critical" <?= $_rPriority === 'critical' ? 'selected' : '' ?>>T3 Critical</option>
      </select>
    </div>
  </div>

  <!-- Line 2: custom message (optional) -->
  <div>
    <label style="font-size:.72rem;font-weight:600;display:block;margin-bottom:.15rem">
      Custom alert message
      <span style="font-weight:400;color:var(--clr-muted)">(leave blank for auto-generated)</span>
    </label>
    <input type="text" name="vc_message[]"
           value="<?= htmlspecialchars((string)$_rMsg) ?>"
           maxlength="255"
           placeholder="e.g. Weight gain since last week — review fluid intake"
           style="width:100%;font-size:.78rem;padding:.35rem .55rem;
                  border:1px solid var(--clr-border);border-radius:.35rem">
  </div>
</div>
<?php unset($_fields, $_lookbackPresets, $_rField, $_rLookback, $_rDelta, $_rUnit, $_rDir, $_rPriority, $_rMsg); ?>
