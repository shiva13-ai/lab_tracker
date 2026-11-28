<?php
// C:\xampp\htdocs\lab_tracker\status_update.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!isset($data['roll_number'], $data['seat_id'], $data['status'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid packet payload']);
    exit;
}

$roll_number = strtoupper(trim($data['roll_number']));
$seat_id     = strtoupper(trim($data['seat_id']));
$status      = $data['status']; // 'active' or 'distracted'
$rtt_ms      = isset($data['rtt_ms']) ? intval($data['rtt_ms']) : 0;
$seq_num     = isset($data['seq_num']) ? intval($data['seq_num']) : 1;
$reason      = isset($data['reason']) ? $data['reason'] : 'Heartbeat Ping';

// LAYER 3: Capture Client IPv4 Address (supports Local Wi-Fi and WAN/Cloudflare Tunnel)
$client_ip = $_SERVER['REMOTE_ADDR'];
$is_cellular_wan = false;

if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
    $client_ip = trim($_SERVER['HTTP_CF_CONNECTING_IP']);
    $is_cellular_wan = true;
} elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
    $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
    $forwarded_ip = trim($parts[0]);
    if (filter_var($forwarded_ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        $client_ip = $forwarded_ip;
        $is_cellular_wan = true;
    }
}

// LAYER 2: Resolve Physical MAC Address from Server's ARP Cache
function getMacAddress($ip, $is_cellular_wan = false) {
    if ($is_cellular_wan) {
        return 'CELLULAR-4G/5G';
    }
    if ($ip === '127.0.0.1' || $ip === '::1') {
        return '00:00:00:00:00:01 (LOCAL)';
    }
    // Execute OS ARP table lookup for the specific IP
    $arp_output = shell_exec("arp -a " . escapeshellarg($ip));
    if ($arp_output && preg_match('/([0-9a-fA-F]{2}[:-]){5}[0-9a-fA-F]{2}/', $arp_output, $matches)) {
        return strtoupper(str_replace('-', ':', $matches[0]));
    }
    return 'ARP-PENDING';
}

$client_mac = getMacAddress($client_ip, $is_cellular_wan);

$conn = new mysqli('localhost', 'root', 'Shiva@120', 'lab_tracker');
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(['error' => 'DB Connection Failed']);
    exit;
}

// Check if student's Hall Ticket / Roll Number exists in the students registry
$student_check = $conn->prepare("SELECT name FROM students WHERE roll_number = ?");
$student_check->bind_param("s", $roll_number);
$student_check->execute();
$student_record = $student_check->get_result()->fetch_assoc();
$student_check->close();

if (!$student_record) {
    http_response_code(403);
    echo json_encode([
        'error' => 'UNREGISTERED_STUDENT',
        'message' => "Hall ticket / Roll Number '{$roll_number}' is not registered in the database. Please contact your lecturer to register your hall ticket."
    ]);
    $conn->close();
    exit;
}

$student_name = $student_record['name'];

// ── ANTI-PROXY RULE 1: Prevent duplicate simultaneous logins across different seats ──
$dup_stmt = $conn->prepare("
    SELECT seat_id, ip_address, mac_address, TIMESTAMPDIFF(SECOND, last_heartbeat, NOW()) AS secs_since_ping 
    FROM active_sessions 
    WHERE roll_number = ? AND seat_id != ?
");
$dup_stmt->bind_param("ss", $roll_number, $seat_id);
$dup_stmt->execute();
$dup_session = $dup_stmt->get_result()->fetch_assoc();
$dup_stmt->close();

if ($dup_session) {
    http_response_code(409); // 409 Conflict
    $msg = "Hall Ticket '{$roll_number}' ({$student_name}) is ALREADY logged in at Seat {$dup_session['seat_id']}! Simultaneous logins with the same hall ticket are blocked.";

    // Log security violation to network_logs
    $event_type = 'PROXY_ATTEMPT';
    $log_details = "Duplicate login blocked! Student {$roll_number} ({$student_name}) attempted login at Seat {$seat_id} from IP {$client_ip}, but is already active at Seat {$dup_session['seat_id']}";
    $log = $conn->prepare("INSERT INTO network_logs (seat_id, roll_number, ip_address, mac_address, event_type, details) VALUES (?, ?, ?, ?, ?, ?)");
    $log->bind_param("ssssss", $seat_id, $roll_number, $client_ip, $client_mac, $event_type, $log_details);
    $log->execute();
    $log->close();
    $conn->close();

    echo json_encode([
        'error' => 'DUPLICATE_LOGIN',
        'message' => $msg,
        'active_seat' => $dup_session['seat_id']
    ]);
    exit;
}

// ── Check existing session on current seat ──
$stmt = $conn->prepare("SELECT roll_number, ip_address, mac_address, status, distraction_count, last_distraction_reason, spoof_alert, spoof_reason FROM active_sessions WHERE seat_id = ?");
$stmt->bind_param("s", $seat_id);
$stmt->execute();
$existing = $stmt->get_result()->fetch_assoc();
$stmt->close();

// ── ANTI-PROXY RULE 2: Prevent claiming an already occupied seat with a different hall ticket ──
if ($existing && $existing['roll_number'] !== $roll_number) {
    http_response_code(409);
    $msg = "Seat {$seat_id} is already occupied by {$existing['roll_number']}. Please select an empty seat or ask your lecturer to clear it.";

    $event_type = 'SEAT_COLLISION';
    $log_details = "Seat takeover blocked! {$roll_number} ({$student_name}) tried to claim Seat {$seat_id}, but it is occupied by {$existing['roll_number']}";
    $log = $conn->prepare("INSERT INTO network_logs (seat_id, roll_number, ip_address, mac_address, event_type, details) VALUES (?, ?, ?, ?, ?, ?)");
    $log->bind_param("ssssss", $seat_id, $roll_number, $client_ip, $client_mac, $event_type, $log_details);
    $log->execute();
    $log->close();
    $conn->close();

    echo json_encode([
        'error' => 'SEAT_OCCUPIED',
        'message' => $msg
    ]);
    exit;
}

// ── ANTI-PROXY RULE 3: Prevent duplicate device new check-in on the same seat by a different student ──
if ($existing && $existing['roll_number'] !== $roll_number && $seq_num === 1 && $existing['ip_address'] !== $client_ip && (!empty($existing['status']) && $existing['status'] !== 'offline')) {
    http_response_code(409);
    $msg = "Seat {$seat_id} is already active with {$existing['roll_number']} from device {$existing['ip_address']}. Ask lecturer to reset seat before switching devices.";

    $event_type = 'SPOOF_ALERT';
    $log_details = "Duplicate device check-in blocked! Seat {$seat_id} is bound to IP {$existing['ip_address']}; rejected new device IP {$client_ip}";
    $log = $conn->prepare("INSERT INTO network_logs (seat_id, roll_number, ip_address, mac_address, event_type, details) VALUES (?, ?, ?, ?, ?, ?)");
    $log->bind_param("ssssss", $seat_id, $roll_number, $client_ip, $client_mac, $event_type, $log_details);
    $log->execute();
    $log->close();

    $conn->query("UPDATE active_sessions SET spoof_alert = 1, spoof_reason = 'Duplicate device check-in from IP $client_ip', status = 'spoofed' WHERE seat_id = '$seat_id'");
    $conn->close();

    echo json_encode([
        'error' => 'DEVICE_CONFLICT',
        'message' => $msg
    ]);
    exit;
}

$spoof_alert = 0;
$spoof_reason = null;
$distraction_count = 0;
$last_distraction_reason = null;

if ($existing) {
    $distraction_count = intval($existing['distraction_count']);
    $spoof_alert = intval($existing['spoof_alert']);
    $spoof_reason = $existing['spoof_reason'];
    $last_distraction_reason = $existing['last_distraction_reason'];

    // If same student connects with seq_num === 1 (new checkin / refresh), reset spoof alert & rebind
    if ($existing['roll_number'] === $roll_number && $seq_num === 1) {
        $spoof_alert = 0;
        $spoof_reason = null;
    } else {
        // ANTI-SPOOFING RULE 1: Same seat logged in from a different IP mid-session
        if ($existing['roll_number'] === $roll_number && $existing['ip_address'] !== $client_ip) {
            $spoof_alert = 1;
            $spoof_reason = "Layer-3 IP mismatch! Bound: {$existing['ip_address']}, Packet from: {$client_ip}";
            $status = 'spoofed';
        }
        // ANTI-SPOOFING RULE 2: MAC Address changed mid-session
        if (
            $existing['roll_number'] === $roll_number &&
            $existing['mac_address'] !== 'ARP-PENDING' &&
            $client_mac !== 'ARP-PENDING' &&
            $existing['mac_address'] !== $client_mac
        ) {
            $spoof_alert = 1;
            $spoof_reason = "Layer-2 MAC Spoof detected! Bound: {$existing['mac_address']}, New: {$client_mac}";
            $status = 'spoofed';
        }
    }
}

if ($status === 'distracted') {
    $distraction_count++;
    $last_distraction_reason = $reason;
}

// Insert or Update Session Record
$upsert = $conn->prepare("
    INSERT INTO active_sessions 
        (seat_id, roll_number, status, ip_address, mac_address, rtt_ms, seq_num, distraction_count, last_distraction_reason, spoof_alert, spoof_reason, last_heartbeat)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ON DUPLICATE KEY UPDATE
        roll_number = VALUES(roll_number),
        status = IF(spoof_alert = 1, 'spoofed', VALUES(status)),
        ip_address = VALUES(ip_address),
        mac_address = IF(VALUES(mac_address) = 'ARP-PENDING', mac_address, VALUES(mac_address)),
        rtt_ms = VALUES(rtt_ms),
        seq_num = VALUES(seq_num),
        distraction_count = ?,
        last_distraction_reason = ?,
        spoof_alert = ?,
        spoof_reason = ?,
        last_heartbeat = NOW()
");

$upsert->bind_param(
    "sssssiiisisisis",
    $seat_id, $roll_number, $status, $client_ip, $client_mac,
    $rtt_ms, $seq_num, $distraction_count, $last_distraction_reason, $spoof_alert, $spoof_reason,
    $distraction_count, $last_distraction_reason, $spoof_alert, $spoof_reason
);
$upsert->execute();
$upsert->close();

// Log critical events (Check-in, Distraction, or Spoof Alert) into network_logs
if ($seq_num === 1 || $status === 'distracted' || $spoof_alert === 1) {
    $event_type = $spoof_alert ? 'SPOOF_ALERT' : ($status === 'distracted' ? 'FOCUS_LOST' : 'SYN_CHECKIN');
    $log_details = ($spoof_alert ? $spoof_reason : $reason) . " [{$student_name}]";
    $log = $conn->prepare("INSERT INTO network_logs (seat_id, roll_number, ip_address, mac_address, event_type, details) VALUES (?, ?, ?, ?, ?, ?)");
    $log->bind_param("ssssss", $seat_id, $roll_number, $client_ip, $client_mac, $event_type, $log_details);
    $log->execute();
    $log->close();
}

$conn->close();

echo json_encode([
    'ack'          => true,
    'seq_num'      => $seq_num,
    'server_time'  => round(microtime(true) * 1000),
    'bound_ip'     => $client_ip,
    'bound_mac'    => $client_mac,
    'student_name' => $student_name,
    'status'       => $status,
    'spoof_alert'  => (bool)$spoof_alert
]);
?>