<?php
// C:\xampp\htdocs\lab_tracker\reset_session.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

$data = json_decode(file_get_contents('php://input'), true);
$conn = new mysqli('localhost', 'root', 'Shiva@120', 'lab_tracker');

if (isset($data['seat_id']) && $data['seat_id'] !== 'ALL') {
    // Reset a single student's status back to active or clear their seat
    $seat = $conn->real_escape_string($data['seat_id']);
    if (!empty($data['action']) && $data['action'] === 'forgive') {
        $conn->query("UPDATE active_sessions SET status='active', spoof_alert=0, spoof_reason=NULL WHERE seat_id='$seat'");
    } else {
        $conn->query("DELETE FROM active_sessions WHERE seat_id='$seat'");
    }
} else {
    // Clear entire lab session
    $conn->query("TRUNCATE TABLE active_sessions");
    $conn->query("TRUNCATE TABLE network_logs");
}

$conn->close();
echo json_encode(['success' => true]);
?>