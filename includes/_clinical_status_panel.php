<?php
/**
 * _clinical_status_panel.php
 * Patient Clinical Status panel — embedded in patients.php
 *
 * Required: $patientId (int), $conditionLevels (array from ConditionService::getPatientAllLevels)
 * Optional: $canAssess (bool) — true for clinical staff
 */
$canAssess = $canAssess ?? in_array(currentUser()['role'] ?? '', ['doctor','nurse','app','ma','admin']);

// Tier styling helpers
$tierBg    = [1 => '#dcfce7', 2 => '#fef3c7', 3 => '#fee2e2'];
$tierColor = [1 => '#166534', 2 => '#92400e', 3 => '#991b1b'];
$tierLabel = [1 => 'Stable',  2 => 'Warning', 3 => 'Critical'];
$tierIcon  = [1 => '🟢',      2 => '🟡',      3 => '🔴'];

$hasAny = !empty($conditionLevels);
?>

<div class="card" id="clinical-status-panel">
  <div class="card-title" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem">
    <span>📊 Clinical Status</span>
    <?php if ($canAssess): ?>
    <button class="btn btn-sm btn-primary" onclick="openAssessModal()"
            style="font-size:.78rem">+ Assess Condition</button>
    <?php endif; ?>
  </div>

  <?php if (!$hasAny): ?>
  <p class="text-muted" style="font-size:.84rem;margin:.25rem 0">
    No conditions being monitored.
    <?php if ($canAssess): ?>
    <a href="#" onclick="openAssessModal();return false"
       style="color:var(--clr-primary)">Add one →</a>
    <?php endif; ?>
  </p>
  <?php else: ?>

  <div style="display:flex;flex-direction:column;gap:.35rem">
    <?php foreach ($conditionLevels as $ck => $row):
      $cInfo = ConditionService::CONDITIONS[$ck] ?? ['icon' => '🏥', 'label' => ucfirst($ck)];
      $tier  = (int)($row['tier'] ?? 1);
      $bg    = $tierBg[$tier]    ?? '#f1f5f9';
      $clr   = $tierColor[$tier] ?? '#334155';
    ?>
    <div style="display:flex;align-items:center;gap:.6rem;padding:.45rem .6rem;
                background:#f8fafc;border:1px solid var(--clr-border);
                border-radius:.5rem;flex-wrap:wrap">

      <!-- Condition name -->
      <span style="font-size:.85rem;font-weight:600;flex:1;min-width:120px">
        <?= $cInfo['icon'] ?> <?= htmlspecialchars($cInfo['label']) ?>
      </span>

      <!-- Level badge -->
      <span style="background:<?= $bg ?>;color:<?= $clr ?>;
                   border-radius:9999px;padding:.2em .75em;
                   font-size:.77rem;font-weight:700;white-space:nowrap">
        <?= $tierIcon[$tier] ?> <?= htmlspecialchars($row['level_name']) ?>
      </span>

      <!-- Source + time -->
      <span style="font-size:.72rem;color:var(--clr-muted);white-space:nowrap">
        <?= $row['source'] === 'auto_vital' ? '⚡ Auto' : '👤 Manual' ?>
        · <?= date('d M', strtotime($row['assessed_at'])) ?>
      </span>

      <!-- Needs review badge -->
      <?php if ($row['needs_review']): ?>
      <span style="background:#fef3c7;color:#b45309;border-radius:9999px;
                   padding:.15em .55em;font-size:.7rem;font-weight:700">
        ⚠️ Needs Review
      </span>
      <?php endif; ?>

      <!-- Actions -->
      <div style="display:flex;gap:.35rem;flex-shrink:0">
        <button class="btn btn-sm btn-secondary"
                style="font-size:.72rem;padding:.2rem .5rem"
                onclick="openGuidanceDrawer('<?= htmlspecialchars($ck) ?>','<?= htmlspecialchars($row['level_code']) ?>')">
          📋 Guidance
        </button>
        <?php if ($canAssess): ?>
        <button class="btn btn-sm btn-secondary"
                style="font-size:.72rem;padding:.2rem .5rem"
                onclick="openAssessModal('<?= htmlspecialchars($ck) ?>')">
          ✏️
        </button>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <?php endif; ?>
</div>

<!-- ── Guidance Drawer ─────────────────────────────────────────────────────── -->
<div id="guidance-drawer-backdrop"
     style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.35);z-index:1000"
     onclick="closeGuidanceDrawer()"></div>

<div id="guidance-drawer"
     style="display:none;position:fixed;top:0;right:0;bottom:0;width:420px;max-width:95vw;
            background:#fff;box-shadow:-4px 0 24px rgba(0,0,0,.15);z-index:1001;
            overflow-y:auto;padding:1.25rem 1.5rem">

  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem">
    <h3 id="guidance-title" style="font-size:1rem;font-weight:700;margin:0">Guidance</h3>
    <button onclick="closeGuidanceDrawer()"
            style="background:none;border:none;font-size:1.25rem;cursor:pointer;color:var(--clr-muted)">✕</button>
  </div>

  <div id="guidance-content">
    <div style="text-align:center;padding:2rem;color:var(--clr-muted)">Loading…</div>
  </div>
</div>

<!-- ── Assess Modal ────────────────────────────────────────────────────────── -->
<div id="assess-modal-backdrop"
     style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:1100;
            display:none;align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:.75rem;width:480px;max-width:95vw;
              box-shadow:0 16px 48px rgba(0,0,0,.2);padding:1.5rem">

    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.1rem">
      <h3 style="font-size:1rem;font-weight:700;margin:0">📊 Assess Condition Level</h3>
      <button onclick="closeAssessModal()"
              style="background:none;border:none;font-size:1.2rem;cursor:pointer">✕</button>
    </div>

    <form id="assess-form" onsubmit="submitAssessment(event)">
      <?= csrfField() ?>
      <input type="hidden" name="patient_id" value="<?= $patientId ?>">

      <!-- Condition selector -->
      <div style="margin-bottom:.85rem">
        <label style="font-size:.83rem;font-weight:600;display:block;margin-bottom:.3rem">
          Condition
        </label>
        <select name="condition_key" id="assess-condition-select"
                onchange="loadLevelsForCondition(this.value)"
                style="width:100%;padding:.45rem .6rem;border:1px solid var(--clr-border);
                       border-radius:.375rem;font-size:.88rem">
          <option value="">— Select condition —</option>
          <?php foreach (ConditionService::CONDITIONS as $ck => $ci): ?>
          <option value="<?= $ck ?>"><?= $ci['icon'] ?> <?= htmlspecialchars($ci['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Level selector (populated dynamically) -->
      <div style="margin-bottom:.85rem">
        <label style="font-size:.83rem;font-weight:600;display:block;margin-bottom:.3rem">
          Current Level
        </label>
        <div id="assess-levels-container">
          <p style="font-size:.82rem;color:var(--clr-muted)">Select a condition first</p>
        </div>
        <input type="hidden" name="level_code" id="assess-level-code">
      </div>

      <!-- Notes -->
      <div style="margin-bottom:1rem">
        <label style="font-size:.83rem;font-weight:600;display:block;margin-bottom:.3rem">
          Clinical Notes <span style="font-weight:400;color:var(--clr-muted)">(optional)</span>
        </label>
        <textarea name="notes" rows="2"
                  style="width:100%;padding:.45rem .6rem;border:1px solid var(--clr-border);
                         border-radius:.375rem;font-size:.85rem;resize:vertical"
                  placeholder="Reason for this assessment…"></textarea>
      </div>

      <div style="display:flex;gap:.6rem;justify-content:flex-end">
        <button type="button" class="btn btn-sm btn-secondary" onclick="closeAssessModal()">Cancel</button>
        <button type="submit" class="btn btn-sm btn-primary" id="assess-submit-btn">Save Assessment</button>
      </div>
    </form>
  </div>
</div>

<script>
// ── Condition level data (injected server-side) ───────────────────────────────
const ALL_CONDITION_LEVELS = <?= json_encode(
    array_map(fn($ck) => ConditionService::getLevels($ck),
              array_keys(ConditionService::CONDITIONS)),
    JSON_UNESCAPED_UNICODE
) ?>;
const CONDITION_KEYS = <?= json_encode(array_keys(ConditionService::CONDITIONS)) ?>;
const COND_LEVELS_MAP = {};
CONDITION_KEYS.forEach((k, i) => { COND_LEVELS_MAP[k] = ALL_CONDITION_LEVELS[i]; });

const TIER_BG    = {1:'#dcfce7', 2:'#fef3c7', 3:'#fee2e2'};
const TIER_COLOR = {1:'#166534', 2:'#92400e', 3:'#991b1b'};
const TIER_ICON  = {1:'🟢', 2:'🟡', 3:'🔴'};

// ── Guidance Drawer ───────────────────────────────────────────────────────────
function openGuidanceDrawer(conditionKey, levelCode) {
    document.getElementById('guidance-drawer-backdrop').style.display = 'block';
    document.getElementById('guidance-drawer').style.display = 'block';

    const cInfo = <?= json_encode(ConditionService::CONDITIONS, JSON_UNESCAPED_UNICODE) ?>;
    document.getElementById('guidance-title').textContent =
        (cInfo[conditionKey]?.icon ?? '📊') + ' ' + (cInfo[conditionKey]?.label ?? conditionKey);

    document.getElementById('guidance-content').innerHTML =
        '<div style="text-align:center;padding:2rem;color:var(--clr-muted)">Loading…</div>';

    fetch(`<?= APP_PATH ?>/api/condition_guidance.php?condition=${encodeURIComponent(conditionKey)}&level=${encodeURIComponent(levelCode)}&patient_id=<?= $patientId ?>`)
        .then(r => r.json())
        .then(renderGuidance)
        .catch(() => {
            document.getElementById('guidance-content').innerHTML =
                '<p style="color:#dc2626">Failed to load guidance.</p>';
        });
}

function closeGuidanceDrawer() {
    document.getElementById('guidance-drawer-backdrop').style.display = 'none';
    document.getElementById('guidance-drawer').style.display = 'none';
}

function renderGuidance(data) {
    let html = '';

    // Level description
    if (data.level) {
        const tier = parseInt(data.level.tier);
        html += `<div style="background:${TIER_BG[tier]};color:${TIER_COLOR[tier]};
                              border-radius:.5rem;padding:.65rem .85rem;margin-bottom:1rem;
                              font-size:.84rem">
            <div style="font-weight:700;font-size:.9rem;margin-bottom:.25rem">
                ${TIER_ICON[tier]} ${data.level.level_name}
            </div>
            <div>${data.level.description ?? ''}</div>
        </div>`;
    }

    // Auto-suggested level from latest vitals
    if (data.auto_level) {
        const al = data.auto_level;
        const tier = parseInt(al.tier);
        html += `<div style="background:#fffbeb;border:1px solid #fcd34d;
                              border-radius:.4rem;padding:.5rem .75rem;margin-bottom:1rem;
                              font-size:.8rem;color:#92400e">
            ⚡ <strong>Latest vitals suggest:</strong> ${al.level_name}
            &nbsp;·&nbsp;
            <a href="#" onclick="quickUpdateLevel('${al.condition_key}','${al.level_code}');return false"
               style="color:#92400e;text-decoration:underline">Update level</a>
        </div>`;
    }

    // Escalation criteria
    if (data.escalation?.length) {
        html += `<div style="margin-bottom:1rem">
            <div style="font-size:.8rem;font-weight:700;color:#dc2626;
                        text-transform:uppercase;letter-spacing:.04em;margin-bottom:.4rem">
                ⚡ Notify Provider Immediately If:
            </div>
            <ul style="margin:0;padding-left:1.2rem;font-size:.82rem;color:#7f1d1d;
                       list-style:disc;display:flex;flex-direction:column;gap:.2rem">`;
        data.escalation.forEach(e => {
            html += `<li>${escHtml(e.criterion)}</li>`;
        });
        html += '</ul></div>';
    }

    // RN Actions
    if (data.guidance?.rn_action?.length) {
        html += buildGuidanceSection('📋 RN / MA Actions', data.guidance.rn_action, '#1e3a5f', '#eff6ff');
    }

    // Documentation
    if (data.guidance?.documentation?.length) {
        html += buildGuidanceSection('📝 Documentation Required', data.guidance.documentation, '#14532d', '#f0fdf4');
    }

    // Assessment questions
    if (data.guidance?.assessment?.length) {
        html += buildGuidanceSection('🔍 Assessment Questions', data.guidance.assessment, '#4a1d96', '#f5f3ff');
    }

    // Mark reviewed button
    if (data.needs_review) {
        html += `<div style="margin-top:1rem">
            <button class="btn btn-sm btn-primary" style="width:100%"
                    onclick="markReviewed('${data.condition_key}')">
                ✅ Mark as Reviewed
            </button>
        </div>`;
    }

    document.getElementById('guidance-content').innerHTML = html || '<p class="text-muted">No guidance available.</p>';
}

function buildGuidanceSection(title, items, color, bg) {
    let html = `<div style="margin-bottom:1rem">
        <div style="font-size:.8rem;font-weight:700;color:${color};
                    text-transform:uppercase;letter-spacing:.04em;margin-bottom:.4rem;
                    background:${bg};padding:.3rem .5rem;border-radius:.3rem">
            ${title}
        </div>
        <ol style="margin:0;padding-left:1.3rem;font-size:.83rem;
                   display:flex;flex-direction:column;gap:.25rem">`;
    items.forEach(item => {
        html += `<li>${escHtml(item)}</li>`;
    });
    html += '</ol></div>';
    return html;
}

function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str));
    return d.innerHTML;
}

function markReviewed(conditionKey) {
    fetch('<?= APP_PATH ?>/api/condition_assess.php', {
        method: 'POST',
        headers: {'Content-Type':'application/json','X-CSRF-Token':'<?= $_SESSION['csrf_token'] ?? '' ?>'},
        body: JSON.stringify({action:'mark_reviewed', patient_id:<?= $patientId ?>, condition_key:conditionKey, _csrf:'<?= csrfToken() ?>'})
    }).then(() => location.reload());
}

function quickUpdateLevel(conditionKey, levelCode) {
    if (!confirm('Update condition level to suggested value?')) return;
    fetch('<?= APP_PATH ?>/api/condition_assess.php', {
        method: 'POST',
        headers: {'Content-Type':'application/json','X-CSRF-Token':'<?= $_SESSION['csrf_token'] ?? '' ?>'},
        body: JSON.stringify({action:'quick_update', patient_id:<?= $patientId ?>, condition_key:conditionKey, level_code:levelCode, _csrf:'<?= csrfToken() ?>'})
    }).then(() => location.reload());
}

// ── Assessment Modal ──────────────────────────────────────────────────────────
function openAssessModal(prefillCondition) {
    const backdrop = document.getElementById('assess-modal-backdrop');
    backdrop.style.display = 'flex';
    if (prefillCondition) {
        const sel = document.getElementById('assess-condition-select');
        sel.value = prefillCondition;
        loadLevelsForCondition(prefillCondition);
    }
}

function closeAssessModal() {
    document.getElementById('assess-modal-backdrop').style.display = 'none';
}

function loadLevelsForCondition(conditionKey) {
    const container = document.getElementById('assess-levels-container');
    document.getElementById('assess-level-code').value = '';

    const levels = COND_LEVELS_MAP[conditionKey];
    if (!levels || !levels.length) {
        container.innerHTML = '<p style="font-size:.82rem;color:var(--clr-muted)">No levels found.</p>';
        return;
    }

    let html = '<div style="display:flex;flex-direction:column;gap:.35rem">';
    levels.forEach(lv => {
        const tier = parseInt(lv.tier);
        html += `<label style="cursor:pointer;display:flex;align-items:flex-start;gap:.5rem;
                               padding:.45rem .6rem;border:2px solid transparent;
                               border-radius:.4rem;background:#f8fafc;
                               transition:.15s" class="level-option"
                        onclick="selectLevel(this,'${lv.level_code}')">
            <input type="radio" name="_level_display" value="${lv.level_code}"
                   style="margin-top:.2rem;flex-shrink:0">
            <div>
                <div style="font-size:.84rem;font-weight:600;color:${TIER_COLOR[tier]}">
                    ${TIER_ICON[tier]} ${lv.level_name}
                </div>
                <div style="font-size:.77rem;color:var(--clr-muted);margin-top:.1rem">${lv.description ?? ''}</div>
            </div>
        </label>`;
    });
    html += '</div>';
    container.innerHTML = html;
}

function selectLevel(el, levelCode) {
    document.querySelectorAll('.level-option').forEach(o => {
        o.style.borderColor = 'transparent';
        o.style.background = '#f8fafc';
    });
    el.style.borderColor = 'var(--clr-primary)';
    el.style.background = '#eff6ff';
    document.getElementById('assess-level-code').value = levelCode;
    el.querySelector('input[type=radio]').checked = true;
}

async function submitAssessment(e) {
    e.preventDefault();
    const form = e.target;
    const conditionKey = form.condition_key.value;
    const levelCode    = document.getElementById('assess-level-code').value;
    const notes        = form.notes.value;
    const patientId    = <?= $patientId ?>;

    if (!conditionKey) { alert('Please select a condition.'); return; }
    if (!levelCode)    { alert('Please select a level.'); return; }

    const btn = document.getElementById('assess-submit-btn');
    btn.disabled = true;
    btn.textContent = 'Saving…';

    try {
        const res = await fetch('<?= APP_PATH ?>/api/condition_assess.php', {
            method: 'POST',
            headers: {'Content-Type':'application/json',
                      'X-CSRF-Token': '<?= csrfToken() ?>'},
            body: JSON.stringify({
                action: 'set_level',
                patient_id: patientId,
                condition_key: conditionKey,
                level_code: levelCode,
                notes: notes
            })
        });
        const data = await res.json();
        if (data.ok) {
            closeAssessModal();
            location.reload();
        } else {
            alert(data.error ?? 'Failed to save assessment.');
        }
    } finally {
        btn.disabled = false;
        btn.textContent = 'Save Assessment';
    }
}

// Close modal on backdrop click
document.getElementById('assess-modal-backdrop').addEventListener('click', function(e) {
    if (e.target === this) closeAssessModal();
});
</script>
