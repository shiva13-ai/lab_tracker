<?php
// C:\xampp\htdocs\lab_tracker\live_dashboard.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$conn = new mysqli('localhost', 'root', 'Shiva@120', 'lab_tracker');
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

// Fetch all active seat sessions and calculate seconds since last heartbeat
$sql = "
    SELECT 
        a.seat_id,
        a.roll_number,
        COALESCE(s.name, 'Unregistered Student') AS student_name,
        a.status,
        a.ip_address,
        a.mac_address,
        a.rtt_ms,
        a.seq_num,
        a.distraction_count,
        a.last_distraction_reason,
        a.spoof_alert,
        a.spoof_reason,
        a.last_heartbeat,
        TIMESTAMPDIFF(SECOND, a.last_heartbeat, NOW()) AS seconds_since_ping
    FROM active_sessions a
    LEFT JOIN students s ON a.roll_number = s.roll_number
";

$result = $conn->query($sql);
$sessions = [];
$wifi_students = 0;
$cellular_students = 0;

while ($row = $result->fetch_assoc()) {
    // If heartbeat is older than 20 seconds and not already spoofed/distracted, mark as offline (Yellow)
    if (intval($row['seconds_since_ping']) > 20 && $row['status'] === 'active') {
        $row['computed_status'] = 'offline';
    } else {
        $row['computed_status'] = $row['spoof_alert'] == 1 ? 'spoofed' : $row['status'];
    }

    if ($row['mac_address'] === 'CELLULAR-4G/5G') {
        $row['connection_type'] = 'CELLULAR';
        $cellular_students++;
    } else {
        $row['connection_type'] = 'WIFI';
        $wifi_students++;
    }

    $sessions[$row['seat_id']] = $row;
}

// Fetch latest 15 network packet events for the Sniffer Console
$logs_result = $conn->query("SELECT * FROM network_logs ORDER BY id DESC LIMIT 15");
$logs = [];
while ($l = $logs_result->fetch_assoc()) {
    $logs[] = $l;
}

$conn->close();

// Query local ARP table for all active devices connected to Lab Wi-Fi subnet
$total_wifi_devices = 0;
$arp_raw = shell_exec("arp -a");
if ($arp_raw) {
    // Count dynamic MAC address entries on the local subnet (excludes broadcast/multicast)
    preg_match_all('/([0-9a-fA-F]{2}[:-]){5}[0-9a-fA-F]{2}\s+dynamic/i', $arp_raw, $arp_matches);
    $total_wifi_devices = count($arp_matches[0]);
}

echo json_encode([
    'timestamp' => date('H:i:s'),
    'sessions'  => $sessions,
    'logs'      => $logs,
    'network_stats' => [
        'wifi_students'       => $wifi_students,
        'cellular_students'   => $cellular_students,
        'total_wifi_devices'  => max($total_wifi_devices, $wifi_students),
        'active_lab_nodes'    => count($sessions)
    ]
]);
?>