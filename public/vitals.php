<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$user      = currentUser();
$patientId = (int)($_GET['patient_id'] ?? $user['id']);

if ($user['role'] === 'patient') $patientId = (int)$user['id'];

// PHI access log (HIPAA §164.312(b))
auditLog('phi_access', 'vitals', $patientId, ['section' => 'vitals_history']);

$thresh = PatientService::getThresholds($patientId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $data = [
        'heart_rate'       => $_POST['heart_rate']       !== '' ? (float)$_POST['heart_rate']     : null,
        'systolic_bp'      => $_POST['systolic_bp']      !== '' ? (int)$_POST['systolic_bp']      : null,
        'diastolic_bp'     => $_POST['diastolic_bp']     !== '' ? (int)$_POST['diastolic_bp']     : null,
        'respiratory_rate' => $_POST['respiratory_rate'] !== '' ? (int)$_POST['respiratory_rate'] : null,
        'spo2'             => $_POST['spo2']             !== '' ? (float)$_POST['spo2']           : null,
        'o2_device'        => $_POST['o2_device']        ?: null,
        'o2_flow_rate'     => $_POST['o2_flow_rate']     !== '' ? (float)$_POST['o2_flow_rate']   : null,
        'temperature'      => $_POST['temperature']      !== '' ? (float)$_POST['temperature']    : null,
        'blood_glucose'    => $_POST['blood_glucose']    !== '' ? (float)$_POST['blood_glucose']  : null,
        'weight_kg'        => $_POST['weight_kg']        !== '' ? (float)$_POST['weight_kg']      : null,
        'notes'            => trim($_POST['notes'] ?? ''),
        'source'           => 'manual',
        'recorded_at'      => date('Y-m-d H:i:s'),
    ];
    VitalService::record($patientId, $data, $user['role'] !== 'patient' ? (int)$user['id'] : null);
    flash('success', 'Vitals saved successfully.');
    redirect('/public/vitals.php?patient_id=' . $patientId);
}

$from   = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to     = $_GET['to']   ?? date('Y-m-d');
$vitals = VitalService::range($patientId, $from . ' 00:00:00', $to . ' 23:59:59');
$stats  = VitalService::stats($patientId, $from . ' 00:00:00', $to . ' 23:59:59');

$patient     = PatientService::getProfile($patientId);
$patientName = $patient['full_name'] ?? ('Patient #' . $patientId);

$o2DeviceLabels = [
    'room_air'              => 'Room Air',
    'nasal_cannula'         => 'Nasal Cannula',
    'simple_mask'           => 'Simple Mask',
    'venturi_mask'          => 'Venturi Mask',
    'non_rebreather'        => 'Non-Rebreather Mask',
    'high_flow'             => 'High-Flow (HFNC)',
    'bipap'                 => 'BiPAP',
    'cpap'                  => 'CPAP',
    'mechanical_ventilation'=> 'Mechanical Ventilation',
    'other'                 => 'Other',
];

$pageTitle  = 'Vitals — ' . $patientName;
$activePage = 'vitals';
include __DIR__ . '/../includes/layout_header.php';
?>

<?php if ($user['role'] !== 'patient'): ?>
<div style="display:flex;align-items:center;gap:.75rem;margin-bottom:1.25rem">
  <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>" class="btn btn-sm btn-secondary">← Back to Profile</a>
  <h2 style="margin:0;font-size:1.15rem;font-weight:600"><?= e($patientName) ?> — Vitals</h2>
</div>
<?php endif; ?>

<div class="grid-2col" style="align-items:start">

  <!-- ── Entry Form ── -->
  <div class="card">
    <div class="card-title">📝 Log New Reading</div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="patient_id" value="<?= $patientId ?>">

      <!-- Cardiovascular -->
      <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
                  color:var(--clr-muted);margin-bottom:.5rem">Cardiovascular</div>
      <div class="form-grid" style="margin-bottom:.75rem">
        <label>Heart Rate (bpm)
          <input type="number" name="heart_rate" min="20" max="300" step="1" placeholder="72">
        </label>
        <label>Systolic BP (mmHg)
          <input type="number" name="systolic_bp" min="50" max="300" step="1" placeholder="120">
        </label>
        <label>Diastolic BP (mmHg)
          <input type="number" name="diastolic_bp" min="30" max="200" step="1" placeholder="80">
        </label>
      </div>

      <!-- Respiratory -->
      <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
                  color:var(--clr-muted);margin-bottom:.5rem">Respiratory</div>
      <div class="form-grid" style="margin-bottom:.75rem">
        <label>Respiratory Rate (br/min)
          <input type="number" name="respiratory_rate" min="4" max="60" step="1" placeholder="16">
        </label>
        <label>SpO₂ — Oxygen Saturation (%)
          <input type="number" name="spo2" min="50" max="100" step="0.1" placeholder="98.0">
        </label>
        <label>Oxygen Device
          <select name="o2_device">
            <option value="">— None / not recorded —</option>
            <?php foreach ($o2DeviceLabels as $val => $lbl): ?>
              <option value="<?= $val ?>"><?= $lbl ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>O₂ Flow Rate (L/min)
          <input type="number" name="o2_flow_rate" min="0" max="60" step="0.5" placeholder="2.0">
          <span style="font-size:.7rem;color:var(--clr-muted)">Leave blank for room air / not applicable</span>
        </label>
      </div>

      <!-- Other -->
      <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
                  color:var(--clr-muted);margin-bottom:.5rem">Other</div>
      <div class="form-grid" style="margin-bottom:.75rem">
        <label>Temperature (°C)
          <input type="number" name="temperature" min="30" max="45" step="0.1" placeholder="36.5">
        </label>
        <label>Blood Glucose (mg/dL)
          <input type="number" name="blood_glucose" min="20" max="600" step="0.1" placeholder="100">
        </label>
        <label>Weight (kg)
          <input type="number" name="weight_kg" min="10" max="500" step="0.1" placeholder="70.0">
        </label>
      </div>

      <label>Notes
        <textarea name="notes" rows="2" placeholder="Optional notes…"></textarea>
      </label>
      <button type="submit" class="btn btn-primary btn-block" style="margin-top:1rem">Save Reading</button>
    </form>
  </div>

  <!-- ── Stats ── -->
  <div class="card">
    <div class="card-title">📊 Stats
      <form method="GET" style="display:inline-flex;gap:.5rem;float:right">
        <input type="hidden" name="patient_id" value="<?= $patientId ?>">
        <input type="date" name="from" value="<?= e($from) ?>" style="padding:.25rem .5rem;font-size:.8rem">
        <input type="date" name="to"   value="<?= e($to) ?>"   style="padding:.25rem .5rem;font-size:.8rem">
        <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
      </form>
    </div>
    <?php if ($stats && ($stats['total'] ?? 0) > 0): ?>
    <table>
      <thead><tr><th>Metric</th><th>Avg</th><th>Min</th><th>Max</th></tr></thead>
      <tbody>
        <tr><td>Heart Rate</td>     <td><?= $stats['hr_avg']   ?> bpm</td>    <td><?= $stats['hr_min']   ?></td><td><?= $stats['hr_max']   ?></td></tr>
        <tr><td>Systolic BP</td>    <td><?= $stats['sbp_avg']  ?> mmHg</td>   <td><?= $stats['sbp_min']  ?></td><td><?= $stats['sbp_max']  ?></td></tr>
        <tr><td>Diastolic BP</td>   <td><?= $stats['dbp_avg']  ?> mmHg</td>   <td><?= $stats['dbp_min']  ?></td><td><?= $stats['dbp_max']  ?></td></tr>
        <tr><td>Resp. Rate</td>     <td><?= $stats['rr_avg']   ?> br/min</td> <td><?= $stats['rr_min']   ?></td><td><?= $stats['rr_max']   ?></td></tr>
        <tr><td>SpO₂</td>           <td><?= $stats['spo2_avg'] ?>%</td>       <td><?= $stats['spo2_min'] ?></td><td><?= $stats['spo2_max'] ?></td></tr>
        <tr><td>O₂ Flow</td>        <td><?= $stats['o2f_avg']  ?> L/min</td>  <td><?= $stats['o2f_min']  ?></td><td><?= $stats['o2f_max']  ?></td></tr>
        <tr><td>Temperature</td>    <td><?= $stats['temp_avg'] ?>°C</td>      <td><?= $stats['temp_min'] ?></td><td><?= $stats['temp_max'] ?></td></tr>
        <tr><td>Blood Glucose</td>  <td><?= $stats['gluc_avg'] ?> mg/dL</td>  <td><?= $stats['gluc_min'] ?></td><td><?= $stats['gluc_max'] ?></td></tr>
      </tbody>
    </table>
    <?php else: ?>
      <p class="text-muted">No data for selected period.</p>
    <?php endif; ?>
  </div>
</div>

<!-- ── Trend Chart ── -->
<div class="card mt-4">
  <div class="card-title">Trend Chart</div>
  <div style="display:flex;gap:.5rem;margin-bottom:.75rem;flex-wrap:wrap">
    <?php foreach ([
      'hr'   => 'Heart Rate',
      'sbp'  => 'Systolic BP',
      'dbp'  => 'Diastolic BP',
      'rr'   => 'Resp. Rate',
      'spo2' => 'SpO₂',
      'o2f'  => 'O₂ Flow',
      'temp' => 'Temp',
      'gluc' => 'Glucose',
    ] as $k => $lbl): ?>
    <button class="btn btn-sm btn-secondary chart-toggle <?= $k==='hr'?'active':'' ?>"
            data-metric="<?= $k ?>"><?= $lbl ?></button>
    <?php endforeach; ?>
  </div>
  <canvas id="trendChart" height="90"></canvas>
</div>

<!-- ── History Table ── -->
<div class="card mt-4">
  <div class="card-title">📋 History (<?= count($vitals) ?> records)</div>
  <div class="table-wrap">
  <table>
    <thead>
      <tr>
        <th>Date / Time</th>
        <th>HR</th>
        <th>BP</th>
        <th>RR</th>
        <th>SpO₂</th>
        <th>O₂ Device</th>
        <th>O₂ L/min</th>
        <th>Temp</th>
        <th>Glucose</th>
        <th>Notes</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach (array_reverse($vitals) as $v): ?>
    <tr>
      <td style="white-space:nowrap"><?= date('d M Y H:i', strtotime($v['recorded_at'])) ?></td>
      <td><?= $v['heart_rate']       ? e($v['heart_rate']).' bpm'                                        : '—' ?></td>
      <td style="white-space:nowrap"><?= ($v['systolic_bp'] && $v['diastolic_bp'])
              ? e($v['systolic_bp']).'/'.e($v['diastolic_bp']).' mmHg'                                   : '—' ?></td>
      <td><?= $v['respiratory_rate'] ? e($v['respiratory_rate']).' br/min'                               : '—' ?></td>
      <td><?= $v['spo2']             ? e($v['spo2']).'%'                                                 : '—' ?></td>
      <td style="font-size:.8rem;white-space:nowrap">
        <?= $v['o2_device'] ? e($o2DeviceLabels[$v['o2_device']] ?? $v['o2_device'])                     : '—' ?>
      </td>
      <td><?= $v['o2_flow_rate']     ? e($v['o2_flow_rate']).' L'                                        : '—' ?></td>
      <td><?= $v['temperature']      ? e($v['temperature']).'°C'                                         : '—' ?></td>
      <td><?= $v['blood_glucose']    ? e($v['blood_glucose']).' mg/dL'                                   : '—' ?></td>
      <td style="font-size:.8rem"><?= e($v['notes'] ?? '') ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<script src="<?= APP_PATH ?>/public/js/chart.umd.min.js"></script>
<script>
const RAW = <?= json_encode(array_values($vitals), JSON_HEX_TAG) ?>;
const METRICS = {
  hr:   { label:'Heart Rate (bpm)',    field:'heart_rate',       color:'#0ea5e9' },
  sbp:  { label:'Systolic BP (mmHg)',  field:'systolic_bp',      color:'#f59e0b' },
  dbp:  { label:'Diastolic BP (mmHg)', field:'diastolic_bp',     color:'#fb923c' },
  rr:   { label:'Resp. Rate (br/min)', field:'respiratory_rate', color:'#06b6d4' },
  spo2: { label:'SpO₂ (%)',            field:'spo2',             color:'#22c55e' },
  o2f:  { label:'O₂ Flow (L/min)',     field:'o2_flow_rate',     color:'#84cc16' },
  temp: { label:'Temp (°C)',           field:'temperature',      color:'#ef4444' },
  gluc: { label:'Glucose (mg/dL)',     field:'blood_glucose',    color:'#8b5cf6' },
};
let chart;
function buildChart(metric) {
  const m   = METRICS[metric];
  const lbl = RAW.map(r => r.recorded_at.slice(5,16));
  const val = RAW.map(r => r[m.field] !== null ? parseFloat(r[m.field]) : null);
  if (chart) chart.destroy();
  chart = new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: { labels: lbl, datasets: [{ label: m.label, data: val, borderColor: m.color,
        backgroundColor: m.color+'22', tension:.4, fill:true, pointRadius:4, spanGaps:false }] },
    options: { plugins: { legend:{ display:false } },
               scales: { x:{ ticks:{ maxTicksLimit:10, font:{size:10} } }, y:{ beginAtZero:false } } }
  });
}
buildChart('hr');
document.querySelectorAll('.chart-toggle').forEach(btn => {
  btn.addEventListener('click', function() {
    document.querySelectorAll('.chart-toggle').forEach(b => b.classList.remove('active'));
    this.classList.add('active');
    buildChart(this.dataset.metric);
  });
});
</script>
<style>.chart-toggle.active{background:var(--clr-primary);color:#fff;border-color:var(--clr-primary)}</style>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
