<?php
// manage_students.php - Student Registration & Hall Ticket Registry API
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$conn = new mysqli('localhost', 'root', 'Shiva@120', 'lab_tracker');
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed: ' . $conn->connect_error]);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

// 1. GET: Lookup single student by roll_number, or get all students
if ($method === 'GET') {
    if (isset($_GET['roll_number']) && trim($_GET['roll_number']) !== '') {
        $roll = strtoupper(trim($_GET['roll_number']));
        $stmt = $conn->prepare("
            SELECT 
                s.roll_number, 
                s.name,
                a.seat_id,
                a.ip_address,
                a.status,
                TIMESTAMPDIFF(SECOND, a.last_heartbeat, NOW()) AS seconds_since_ping
            FROM students s
            LEFT JOIN active_sessions a ON s.roll_number = a.roll_number
            WHERE s.roll_number = ?
        ");
        $stmt->bind_param("s", $roll);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($res) {
            $active_session = null;
            if (!empty($res['seat_id'])) {
                $active_session = [
                    'seat_id' => $res['seat_id'],
                    'ip_address' => $res['ip_address'],
                    'status' => $res['status'],
                    'seconds_since_ping' => intval($res['seconds_since_ping'])
                ];
            }

            echo json_encode([
                'exists' => true,
                'student' => [
                    'roll_number' => $res['roll_number'],
                    'name' => $res['name']
                ],
                'active_session' => $active_session
            ]);
        } else {
            http_response_code(404);
            echo json_encode([
                'exists' => false,
                'message' => "Hall ticket '{$roll}' is not registered in the database."
            ]);
        }
        $conn->close();
        exit;
    }

    // List all students along with their current active session seat (if checked-in)
    $result = $conn->query("
        SELECT 
            s.roll_number, 
            s.name, 
            a.seat_id, 
            a.status,
            a.ip_address,
            a.last_heartbeat
        FROM students s
        LEFT JOIN active_sessions a ON s.roll_number = a.roll_number
        ORDER BY s.roll_number ASC
    ");
    $students = [];
    while ($row = $result->fetch_assoc()) {
        $students[] = $row;
    }
    echo json_encode([
        'students' => $students,
        'total' => count($students)
    ]);
    $conn->close();
    exit;
}

// 2. POST: Register new student or batch seed
if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);

    // Batch seed request
    if (isset($data['action']) && $data['action'] === 'seed_roster') {
        $roster = [
            ["21X01A0501", "Aarav Sharma"],
            ["21X01A0502", "Diya Patel"],
            ["21X01A0503", "Rohan Verma"],
            ["21X01A0504", "Sneha Reddy"],
            ["21X01A0505", "Vikram Nair"],
            ["21X01A0506", "Ananya Iyer"],
            ["21X01A0507", "Karthik Raj"],
            ["21X01A0508", "Priya Menon"],
            ["21X01A0509", "Arjun Bose"],
            ["21X01A0510", "Kavya Krishnan"],
            ["21X01A0511", "Rahul Gupta"],
            ["21X01A0512", "Meera Nambiar"],
            ["21X01A0513", "Siddharth Joshi"],
            ["21X01A0514", "Lakshmi Pillai"],
            ["21X01A0515", "Aditya Singh"],
            ["21X01A0516", "Pooja Sharma"],
            ["21X01A0517", "Nikhil Das"],
            ["21X01A0518", "Divya Rao"],
            ["21X01A0519", "Suresh Kumar"],
            ["21X01A0520", "Ritu Agarwal"],
            ["21X01A0521", "Vivek Tiwari"],
            ["21X01A0522", "Nandini Patil"],
            ["21X01A0523", "Harish Yadav"],
            ["21X01A0524", "Shreya Sinha"],
            ["21X01A0525", "Manish Chopra"],
            ["21X01A0526", "Anjali Seth"],
            ["21X01A0527", "Deepak Verma"],
            ["21X01A0528", "Smitha Nair"],
            ["21X01A0529", "Rajesh Kumar"],
            ["21X01A0530", "Tanvi Mehta"]
        ];

        $stmt = $conn->prepare("INSERT INTO students (roll_number, name) VALUES (?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name)");
        foreach ($roster as $item) {
            $stmt->bind_param("ss", $item[0], $item[1]);
            $stmt->execute();
        }
        $stmt->close();
        echo json_encode([
            'success' => true,
            'message' => 'Seeded all 30 students successfully into registry!'
        ]);
        $conn->close();
        exit;
    }

    if (empty($data['roll_number']) || empty($data['name'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Both roll_number and name are required']);
        exit;
    }

    $roll = strtoupper(trim($data['roll_number']));
    $name = trim($data['name']);

    $stmt = $conn->prepare("INSERT INTO students (roll_number, name) VALUES (?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name)");
    $stmt->bind_param("ss", $roll, $name);
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => "Student {$roll} ({$name}) registered successfully!",
            'student' => ['roll_number' => $roll, 'name' => $name]
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to register student: ' . $stmt->error]);
    }
    $stmt->close();
    $conn->close();
    exit;
}

// 3. DELETE: Remove student from registry
if ($method === 'DELETE') {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    $roll = isset($data['roll_number']) ? strtoupper(trim($data['roll_number'])) : (isset($_GET['roll_number']) ? strtoupper(trim($_GET['roll_number'])) : '');

    if (!$roll) {
        http_response_code(400);
        echo json_encode(['error' => 'roll_number is required for deletion']);
        exit;
    }

    $stmt = $conn->prepare("DELETE FROM students WHERE roll_number = ?");
    $stmt->bind_param("s", $roll);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();
    $conn->close();

    echo json_encode(['success' => true, 'affected_rows' => $affected]);
    exit;
}
?>
