<?php
include "includes/dbconnection.php";
header('Content-Type: application/json');

// Get JSON input
$data = json_decode(file_get_contents("php://input"), true);

if (!$data || !is_array($data) || !isset($data['user_id'])) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Invalid input. user_id required"]);
    exit;
}

$user_id = intval($data['user_id']);

// --- Handle updates for `users` table ---
$user_fields = [];
$user_params = [];
$user_types = "";

if (isset($data['username'])) {
    $user_fields[] = "username = ?";
    $user_params[] = trim($data['username']);
    $user_types .= "s";
}
if (isset($data['age'])) {
    $user_fields[] = "age = ?";
    $user_params[] = intval($data['age']);
    $user_types .= "i";
}
if (isset($data['email'])) {
    $user_fields[] = "email = ?";
    $user_params[] = trim($data['email']);
    $user_types .= "s";
}
if (!empty($data['password'])) {
    $user_fields[] = "password = ?";
    $user_params[] = password_hash($data['password'], PASSWORD_DEFAULT);
    $user_types .= "s";
}

$success_user = true;
if (!empty($user_fields)) {
    $sql = "UPDATE users SET " . implode(", ", $user_fields) . " WHERE id = ?";
    $user_params[] = $user_id;
    $user_types .= "i";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($user_types, ...$user_params);
    $success_user = $stmt->execute();
    $stmt->close();
}

// --- Handle updates for `cycle_data` table ---
$cycle_fields = [];
$cycle_params = [];
$cycle_types = "";

if (isset($data['cycle_duration'])) {
    $cycle_fields[] = "duration = ?";
    $cycle_params[] = intval($data['cycle_duration']);
    $cycle_types .= "i";
}
if (isset($data['cycle_length'])) {
    $cycle_fields[] = "interval_days = ?";
    $cycle_params[] = intval($data['cycle_length']);
    $cycle_types .= "i";
}

$success_cycle = true;
if (!empty($cycle_fields)) {
    $sql2 = "UPDATE cycle_data SET " . implode(", ", $cycle_fields) . " WHERE user_id = ?";
    $cycle_params[] = $user_id;
    $cycle_types .= "i";

    $stmt2 = $conn->prepare($sql2);
    $stmt2->bind_param($cycle_types, ...$cycle_params);
    $success_cycle = $stmt2->execute();
    $stmt2->close();
}

// --- Fetch updated profile ---
$sql3 = "SELECT u.id, u.username, u.email, u.age, c.duration AS cycle_duration, c.interval_days AS cycle_length
         FROM users u
         LEFT JOIN cycle_data c ON u.id = c.user_id
         WHERE u.id = ?";
$stmt3 = $conn->prepare($sql3);
$stmt3->bind_param("i", $user_id);
$stmt3->execute();
$result = $stmt3->get_result();
$profile = $result->fetch_assoc();
$stmt3->close();

if ($success_user && $success_cycle && $profile) {
    echo json_encode([
        "status" => "success",
        "message" => "Profile updated successfully",
        "profile" => $profile
    ]);
} else {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Failed to update profile"]);
}

$conn->close();
?>
