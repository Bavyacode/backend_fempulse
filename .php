<?php
header('Content-Type: application/json');
require 'includes/dbconnection.php';

$input = json_decode(file_get_contents("php://input"), true);
$user_id = $input['user_id'] ?? null;
$duration = $input['duration'] ?? null;

if (empty($user_id) || empty($duration)) {
    echo json_encode(["status" => "error", "message" => "Missing fields"]);
    http_response_code(400);
    exit;
}

$sql = "UPDATE cycle_data SET duration = ? WHERE user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $duration, $user_id);

if ($stmt->execute()) {
    echo json_encode(["status" => "success", "message" => "Updated"]);
} else {
    echo json_encode(["status" => "error", "message" => "DB update failed"]);
}
?>
