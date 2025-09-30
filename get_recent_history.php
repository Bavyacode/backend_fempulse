<?php
include 'includes/dbconnection.php';
header('Content-Type: application/json');
date_default_timezone_set('Asia/Kolkata');

// ---------- Input ----------
$inputJSON = file_get_contents('php://input');
$data = json_decode($inputJSON, true);

$user_id = $data['user_id'] ?? '';

if (empty($user_id)) {
    echo json_encode(['status' => false, 'message' => 'Missing user_id']);
    exit;
}

try {
    // Fetch the last 3 cycles ordered by real DATE
    $stmt = $conn->prepare("
        SELECT 
    id,
    DATE_FORMAT(start_date, '%b %d, %Y') AS start_date,
    DATE_FORMAT(end_date, '%b %d, %Y') AS end_date,
    duration,
    interval_days
FROM user_cycles
WHERE user_id = ?
ORDER BY CAST(start_date AS DATE) DESC
LIMIT 3;

    ");

    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $history = [];
    while ($row = $result->fetch_assoc()) {
        $history[] = [
            'id'            => (int)$row['id'],
            'start_date'    => $row['start_date'],
            'end_date'      => $row['end_date'],
            'duration'      => (int)$row['duration'],
            'interval_days' => (int)$row['interval_days']
        ];
    }

    echo json_encode([
        'status'  => true,
        'message' => 'Recent 3 cycle history',
        'history' => $history
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => false,
        'message' => 'Server error',
        'error'   => $e->getMessage()
    ]);
}
