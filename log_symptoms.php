<?php
header('Content-Type: application/json');
require 'includes/dbconnection.php';

$input = json_decode(file_get_contents("php://input"), true);
$user_id     = $input['user_id'] ?? '';
$symptom_ids = $input['symptom_id'] ?? [];

if (empty($user_id) || empty($symptom_ids) || !is_array($symptom_ids)) {
    echo json_encode(["status" => "error", "message" => "Missing user_id or symptom_id(s)"]);
    exit;
}

$stmt = $conn->prepare("INSERT INTO symptom_logs (user_id, symptom_id, log_date) VALUES (?, ?, CURDATE())");

$success = true;
foreach ($symptom_ids as $sid) {
    $stmt->bind_param("ii", $user_id, $sid);
    if (!$stmt->execute()) {
        $success = false;
    }
}

if ($success) {
    echo json_encode([
        "status"  => "success",
        "message" => "Symptoms logged successfully",
        "data"    => [
            "user_id"     => $user_id,
            "symptom_ids" => $symptom_ids
        ]
    ]);
} else {
    echo json_encode(["status" => "error", "message" => "Failed to log some symptoms"]);
}

$stmt->close();
$conn->close();
?>
