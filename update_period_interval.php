<?php
header('Content-Type: application/json');
require 'includes/dbconnection.php';

// Read JSON input
$input = json_decode(file_get_contents("php://input"), true);

$user_id = $input['user_id'] ?? '';
$interval_days = $input['interval_days'] ?? '';

// ✅ Validate input
if (empty($user_id) || empty($interval_days)) {
    echo json_encode(["status" => "error", "message" => "Missing user_id or interval_days"]);
    exit;
}

// ✅ Update interval_days for the user
$sql = "UPDATE cycle_data SET interval_days = ? WHERE user_id = ?";
$stmt = $conn->prepare($sql);

if (!$stmt) {
    echo json_encode(["status" => "error", "message" => "Prepare failed: " . $conn->error]);
    exit;
}

$stmt->bind_param("ii", $interval_days, $user_id);

if ($stmt->execute()) {
    echo json_encode(["status" => "success", "message" => "Updated"]);
} else {
    echo json_encode(["status" => "error", "message" => "Database update failed"]);
}

$stmt->close();
$conn->close();
?>
