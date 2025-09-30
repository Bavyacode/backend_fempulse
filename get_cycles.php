<?php
include 'includes/dbconnection.php';
header('Content-Type: application/json');

$inputJSON = file_get_contents('php://input');
$data = json_decode($inputJSON, true);

$user_id = intval($data['user_id'] ?? 0);
if (!$user_id) {
    echo json_encode(['status' => false, 'message' => 'Missing user_id']);
    exit;
}

$stmt = $conn->prepare("SELECT start_date, end_date FROM user_cycles WHERE user_id = ? ORDER BY start_date ASC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$dates = [];
while ($row = $result->fetch_assoc()) {
    // expand ranges into individual dates
    $curr = new DateTime($row['start_date']);
    $end  = new DateTime($row['end_date']);
    while ($curr <= $end) {
        $dates[] = $curr->format('Y-m-d');
        $curr->modify('+1 day');
    }
}

echo json_encode([
    'status' => true,
    'dates'  => $dates
]);
