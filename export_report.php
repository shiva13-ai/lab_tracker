<?php
// C:\xampp\htdocs\lab_tracker\export_report.php
// ─────────────────────────────────────────────────────────────────────────────
// Session Attendance & Violation Report Exporter
// Supports two formats driven by ?format=csv  or  ?format=html (print-to-PDF)
// ─────────────────────────────────────────────────────────────────────────────

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

// ── Query Parameters ──────────────────────────────────────────────────────────
$format   = isset($_GET['format']) ? strtolower(trim($_GET['format'])) : 'csv';
$dateStr  = date('Y-m-d_H-i-s');
$labLabel = isset($_GET['lab']) ? htmlspecialchars(trim($_GET['lab'])) : 'Lab Session';

// ── DB Connection ─────────────────────────────────────────────────────────────
$conn = new mysqli('localhost', 'root', 'Shiva@120', 'lab_tracker');
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(['error' => 'DB Connection Failed']);
    exit;
}

// ── Attendance Data (all seats that checked in) ───────────────────────────────
$sessionSQL = "
    SELECT
        a.seat_id,
        a.roll_number,
        COALESCE(s.name, 'Unregistered') AS student_name,
        a.status,
        a.ip_address,
        a.mac_address,
        a.rtt_ms,
        a.seq_num,
        a.distraction_count,
        a.spoof_alert,
        COALESCE(a.spoof_reason, '—') AS spoof_reason,
        a.last_heartbeat,
        TIMESTAMPDIFF(SECOND, a.last_heartbeat, NOW()) AS seconds_since_ping,
        CASE
            WHEN a.spoof_alert = 1 THEN 'SPOOFED'
            WHEN TIMESTAMPDIFF(SECOND, a.last_heartbeat, NOW()) > 20
                 AND a.status = 'active' THEN 'OFFLINE'
            ELSE UPPER(a.status)
        END AS computed_status
    FROM active_sessions a
    LEFT JOIN students s ON a.roll_number = s.roll_number
    ORDER BY a.seat_id
";
$sessResult = $conn->query($sessionSQL);
$sessions   = [];
while ($row = $sessResult->fetch_assoc()) {
    $sessions[] = $row;
}

// ── Violation Log (all entries from network_logs) ─────────────────────────────
$logsSQL = "
    SELECT id, seat_id, roll_number, ip_address, mac_address,
           event_type, details, created_at
    FROM network_logs
    ORDER BY id DESC
    LIMIT 200
";
$logsResult = $conn->query($logsSQL);
$logs       = [];
while ($l = $logsResult->fetch_assoc()) {
    $logs[] = $l;
}

// ── Summary Aggregates ────────────────────────────────────────────────────────
$totalCheckedIn = count($sessions);
$focused        = 0; $distracted = 0; $offline = 0; $spoofed = 0;
$totalViolations= 0; $avgRtt = 0;
foreach ($sessions as $s) {
    $avgRtt += intval($s['rtt_ms']);
    $totalViolations += intval($s['distraction_count']);
    switch ($s['computed_status']) {
        case 'ACTIVE':    $focused++;    break;
        case 'DISTRACTED':$distracted++; break;
        case 'OFFLINE':   $offline++;    break;
        case 'SPOOFED':   $spoofed++;    break;
    }
}
$avgRtt = $totalCheckedIn ? round($avgRtt / $totalCheckedIn) : 0;

$conn->close();

// ═════════════════════════════════════════════════════════════════════════════
// FORMAT: CSV
// ═════════════════════════════════════════════════════════════════════════════
if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header("Content-Disposition: attachment; filename=\"lab_report_{$dateStr}.csv\"");
    $out = fopen('php://output', 'w');

    // ── Report header block ──────────────────────────────────────────────────
    fputcsv($out, ['LAB FOCUS & OSI TELEMETRY — ATTENDANCE & VIOLATION REPORT']);
    fputcsv($out, ['Generated', date('Y-m-d H:i:s'), 'Lab', $labLabel]);
    fputcsv($out, []);

    // ── Summary ──────────────────────────────────────────────────────────────
    fputcsv($out, ['=== SESSION SUMMARY ===']);
    fputcsv($out, ['Total Checked-in', $totalCheckedIn]);
    fputcsv($out, ['Focused (Active)', $focused]);
    fputcsv($out, ['Distracted Alerts', $distracted]);
    fputcsv($out, ['Offline (Timeout)', $offline]);
    fputcsv($out, ['Spoof Alerts (L2/L3)', $spoofed]);
    fputcsv($out, ['Total Distraction Events', $totalViolations]);
    fputcsv($out, ['Avg LAN RTT (ms)', $avgRtt]);
    fputcsv($out, []);

    // ── Attendance table ──────────────────────────────────────────────────────
    fputcsv($out, ['=== ATTENDANCE REGISTER ===']);
    fputcsv($out, [
        'Seat ID', 'Roll Number', 'Student Name', 'Status',
        'Bound IPv4 (L3)', 'Bound MAC (L2)', 'RTT (ms)',
        'Pkt Seq #', 'Distraction Count', 'Spoof Alert',
        'Spoof Reason', 'Last Heartbeat', 'Seconds Since Ping'
    ]);
    foreach ($sessions as $s) {
        fputcsv($out, [
            $s['seat_id'],      $s['roll_number'],     $s['student_name'],
            $s['computed_status'], $s['ip_address'],   $s['mac_address'],
            $s['rtt_ms'],       $s['seq_num'],         $s['distraction_count'],
            $s['spoof_alert'] ? 'YES' : 'No',
            $s['spoof_reason'], $s['last_heartbeat'],  $s['seconds_since_ping']
        ]);
    }
    fputcsv($out, []);

    // ── Violation log ─────────────────────────────────────────────────────────
    fputcsv($out, ['=== VIOLATION & PACKET EVENT LOG ===']);
    fputcsv($out, ['Log ID', 'Seat', 'Roll Number', 'Event Type',
                   'Source IPv4', 'Source MAC', 'Details', 'Timestamp']);
    foreach ($logs as $l) {
        fputcsv($out, [
            $l['id'],         $l['seat_id'],    $l['roll_number'],
            $l['event_type'], $l['ip_address'], $l['mac_address'],
            $l['details'],    $l['created_at']
        ]);
    }
    fclose($out);
    exit;
}

// ═════════════════════════════════════════════════════════════════════════════
// FORMAT: HTML (print this page → Save as PDF in any browser)
// ═════════════════════════════════════════════════════════════════════════════
header('Content-Type: text/html; charset=UTF-8');

// Helper: status badge colour
function badgeStyle($status) {
    $colours = [
        'ACTIVE'    => '#15803d:#dcfce7',
        'DISTRACTED'=> '#991b1b:#fee2e2',
        'OFFLINE'   => '#92400e:#fef3c7',
        'SPOOFED'   => '#6b21a8:#f3e8ff',
    ];
    $pair = isset($colours[$status]) ? $colours[$status] : '#334155:#f1f5f9';
    [$fg, $bg] = explode(':', $pair);
    return "color:{$fg};background:{$bg};padding:2px 8px;border-radius:4px;font-size:0.75rem;font-weight:700;";
}
function eventStyle($type) {
    $map = [
        'SPOOF_ALERT'=> 'color:#7c3aed;font-weight:700',
        'FOCUS_LOST' => 'color:#dc2626;font-weight:700',
        'SYN_CHECKIN'=> 'color:#15803d;font-weight:700',
    ];
    return $map[$type] ?? 'color:#334155';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<title>Lab Session Report — <?= htmlspecialchars($labLabel) ?> — <?= date('Y-m-d') ?></title>
<style>
  /* ── Reset & base ── */
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 12px; color: #1e293b; background: #fff; padding: 24px; }

  /* ── Print rules ── */
  @media print {
    body { padding: 8px; }
    .no-print { display: none !important; }
    table { page-break-inside: auto; }
    tr    { page-break-inside: avoid; page-break-after: auto; }
    thead { display: table-header-group; }
    .section { page-break-inside: avoid; margin-bottom: 16px; }
  }

  /* ── Header ── */
  .report-header { display: flex; justify-content: space-between; align-items: flex-start;
                   border-bottom: 3px solid #0f172a; padding-bottom: 12px; margin-bottom: 20px; }
  .report-header h1 { font-size: 18px; font-weight: 800; color: #0f172a; line-height: 1.3; }
  .report-header .meta { font-size: 11px; color: #64748b; margin-top: 4px; }
  .report-header .stamp { text-align: right; font-size: 11px; color: #64748b; }
  .report-header .stamp strong { display: block; font-size: 13px; color: #0f172a; }

  /* ── KPI Cards ── */
  .kpi-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 8px; margin-bottom: 20px; }
  .kpi { border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 8px; text-align: center; }
  .kpi .val { font-size: 22px; font-weight: 800; color: #0f172a; }
  .kpi .lbl { font-size: 9px; text-transform: uppercase; color: #94a3b8; margin-top: 3px; letter-spacing: 0.05em; }

  /* ── Section heading ── */
  .section-title { font-size: 11px; font-weight: 800; text-transform: uppercase;
                   letter-spacing: 0.1em; color: #fff; background: #0f172a;
                   padding: 6px 12px; border-radius: 6px 6px 0 0; }

  /* ── Tables ── */
  table { width: 100%; border-collapse: collapse; font-size: 11px; }
  thead th { background: #f8fafc; font-weight: 700; padding: 6px 8px;
             text-align: left; border-bottom: 2px solid #e2e8f0; white-space: nowrap; }
  tbody td { padding: 5px 8px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
  tbody tr:hover { background: #f8fafc; }
  tbody tr.alert-row { background: #fef2f2; }
  tbody tr.spoof-row { background: #faf5ff; }
  code { font-family: 'Consolas', monospace; font-size: 10px; color: #475569; }

  /* ── Footer ── */
  .footer { margin-top: 24px; padding-top: 12px; border-top: 1px solid #e2e8f0;
            font-size: 10px; color: #94a3b8; display: flex; justify-content: space-between; }

  /* ── Print button ── */
  .print-bar { display: flex; gap: 10px; justify-content: flex-end; margin-bottom: 20px; }
  .btn { padding: 8px 18px; border: none; border-radius: 8px; font-size: 12px;
         font-weight: 700; cursor: pointer; }
  .btn-primary   { background: #0f172a; color: #fff; }
  .btn-secondary { background: #e2e8f0; color: #1e293b; }
  .section { margin-bottom: 20px; border: 1px solid #e2e8f0; border-radius: 0 0 8px 8px; }
</style>
</head>
<body>

<!-- Print / Download Bar (hidden when printing) -->
<div class="print-bar no-print">
  <button class="btn btn-secondary" onclick="window.close()">Close</button>
  <a href="?format=csv&lab=<?= urlencode($labLabel) ?>" class="btn btn-secondary" style="text-decoration:none">
    ⬇ Download CSV
  </a>
  <button class="btn btn-primary" onclick="window.print()">🖨 Print / Save as PDF</button>
</div>

<!-- Report Header -->
<div class="report-header">
  <div>
    <h1>Lab Focus &amp; OSI Telemetry<br>Attendance &amp; Violation Report</h1>
    <div class="meta">
      Lab / Session: <strong><?= htmlspecialchars($labLabel) ?></strong>
      &nbsp;|&nbsp; System: Computer Networks &amp; Full-Stack Engineering Lab
    </div>
  </div>
  <div class="stamp">
    <strong><?= date('D, d M Y') ?></strong>
    Generated at: <?= date('H:i:s') ?><br>
    Total Students Checked In: <?= $totalCheckedIn ?> / 30
  </div>
</div>

<!-- KPI Summary Cards -->
<div class="kpi-grid">
  <div class="kpi"><div class="val"><?= $totalCheckedIn ?></div><div class="lbl">Checked In</div></div>
  <div class="kpi"><div class="val" style="color:#15803d"><?= $focused ?></div><div class="lbl">Focused</div></div>
  <div class="kpi"><div class="val" style="color:#dc2626"><?= $distracted ?></div><div class="lbl">Distracted</div></div>
  <div class="kpi"><div class="val" style="color:#92400e"><?= $offline ?></div><div class="lbl">Offline</div></div>
  <div class="kpi"><div class="val" style="color:#6b21a8"><?= $spoofed ?></div><div class="lbl">Spoof Alerts</div></div>
  <div class="kpi"><div class="val" style="color:#dc2626"><?= $totalViolations ?></div><div class="lbl">Total Violations</div></div>
  <div class="kpi"><div class="val" style="color:#0284c7"><?= $avgRtt ?>ms</div><div class="lbl">Avg LAN RTT</div></div>
</div>

<!-- Attendance Register Table -->
<div class="section-title">Attendance Register — All Checked-In Nodes</div>
<div class="section">
<table>
  <thead>
    <tr>
      <th>Seat</th>
      <th>Roll Number</th>
      <th>Student Name</th>
      <th>Final Status</th>
      <th>L3 Bound IPv4</th>
      <th>L2 Bound MAC</th>
      <th>Avg RTT</th>
      <th>Pkt Seq #</th>
      <th>Distractions</th>
      <th>Spoof?</th>
      <th>Spoof Reason</th>
      <th>Last Heartbeat</th>
    </tr>
  </thead>
  <tbody>
  <?php if (empty($sessions)): ?>
    <tr><td colspan="12" style="text-align:center;padding:20px;color:#94a3b8">
      No active sessions found. Run the simulator or have students check in first.
    </td></tr>
  <?php else: foreach ($sessions as $s):
    $rowClass = $s['spoof_alert'] ? 'spoof-row' : ($s['computed_status'] === 'DISTRACTED' ? 'alert-row' : '');
  ?>
    <tr class="<?= $rowClass ?>">
      <td><strong><?= htmlspecialchars($s['seat_id']) ?></strong></td>
      <td><code><?= htmlspecialchars($s['roll_number']) ?></code></td>
      <td><?= htmlspecialchars($s['student_name']) ?></td>
      <td><span style="<?= badgeStyle($s['computed_status']) ?>"><?= $s['computed_status'] ?></span></td>
      <td><code><?= htmlspecialchars($s['ip_address']) ?></code></td>
      <td><code><?= htmlspecialchars($s['mac_address']) ?></code></td>
      <td><?= intval($s['rtt_ms']) ?> ms</td>
      <td><?= intval($s['seq_num']) ?></td>
      <td style="text-align:center;<?= intval($s['distraction_count']) > 0 ? 'color:#dc2626;font-weight:700' : '' ?>">
        <?= intval($s['distraction_count']) ?>
      </td>
      <td style="text-align:center;<?= $s['spoof_alert'] ? 'color:#6b21a8;font-weight:700' : '' ?>">
        <?= $s['spoof_alert'] ? '⚠ YES' : 'No' ?>
      </td>
      <td style="font-size:10px;color:#64748b"><?= htmlspecialchars($s['spoof_reason']) ?></td>
      <td style="font-size:10px"><?= $s['last_heartbeat'] ?></td>
    </tr>
  <?php endforeach; endif; ?>
  </tbody>
</table>
</div>

<!-- Violation & Packet Event Log -->
<div class="section-title">Live LAN Packet &amp; Violation Log (Latest <?= count($logs) ?> Events)</div>
<div class="section">
<table>
  <thead>
    <tr>
      <th>#</th>
      <th>Seat</th>
      <th>Roll Number</th>
      <th>Event Type</th>
      <th>Source IPv4 (L3)</th>
      <th>Source MAC (L2)</th>
      <th>Details / Reason</th>
      <th>Timestamp</th>
    </tr>
  </thead>
  <tbody>
  <?php if (empty($logs)): ?>
    <tr><td colspan="8" style="text-align:center;padding:20px;color:#94a3b8">
      No events logged yet.
    </td></tr>
  <?php else: foreach ($logs as $l):
    $rowClass = $l['event_type'] === 'SPOOF_ALERT' ? 'spoof-row' : ($l['event_type'] === 'FOCUS_LOST' ? 'alert-row' : '');
  ?>
    <tr class="<?= $rowClass ?>">
      <td style="color:#94a3b8"><?= intval($l['id']) ?></td>
      <td><strong><?= htmlspecialchars($l['seat_id']) ?></strong></td>
      <td><code><?= htmlspecialchars($l['roll_number']) ?></code></td>
      <td><span style="<?= eventStyle($l['event_type']) ?>"><?= htmlspecialchars($l['event_type']) ?></span></td>
      <td><code><?= htmlspecialchars($l['ip_address']) ?></code></td>
      <td><code><?= htmlspecialchars($l['mac_address']) ?></code></td>
      <td style="font-size:10px"><?= htmlspecialchars($l['details']) ?></td>
      <td style="font-size:10px;color:#64748b"><?= $l['created_at'] ?></td>
    </tr>
  <?php endforeach; endif; ?>
  </tbody>
</table>
</div>

<!-- Footer -->
<div class="footer">
  <span>Zero-Install Lab Focus &amp; OSI Network Telemetry Portal — Computer Networks Lab Report</span>
  <span>Exported: <?= date('Y-m-d H:i:s') ?></span>
</div>

</body>
</html>
