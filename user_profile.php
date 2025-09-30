<?php
include "includes/dbconnection.php";

header('Content-Type: application/json');

$data = json_decode(file_get_contents("php://input"), true);

if (!$data || !isset($data['user_id'])) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "user_id required"]);
    exit;
}

$user_id = intval($data['user_id']);

// Fetch user details
$sql = "SELECT id, username, email, age FROM users WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$userResult = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Fetch cycle details
$sql2 = "SELECT duration, interval_days FROM cycle_data WHERE user_id = ?";
$stmt2 = $conn->prepare($sql2);
$stmt2->bind_param("i", $user_id);
$stmt2->execute();
$cycleResult = $stmt2->get_result()->fetch_assoc();
$stmt2->close();

if ($userResult) {
    echo json_encode([
        "status" => "success",
        "profile" => [
            "username" => $userResult['username'],
            "email" => $userResult['email'],
            "age" => $userResult['age'],
            "cycle_duration" => $cycleResult['duration'] ?? null,
            "cycle_length" => $cycleResult['interval_days'] ?? null
        ]
    ]);
} else {
    echo json_encode(["status" => "error", "message" => "User not found"]);
}

$conn->close();
?>
