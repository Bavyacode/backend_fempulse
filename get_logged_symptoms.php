<?php
header('Content-Type: application/json');
require 'includes/dbconnection.php';

// Read JSON body
$input = json_decode(file_get_contents("php://input"), true);
$user_id = $input['user_id'] ?? '';

if (empty($user_id)) {
    echo json_encode(["status" => "error", "message" => "Missing user_id"]);
    exit;
}

$sql = "SELECT sl.id, s.name, s.emoji, s.category, sl.log_date 
        FROM symptom_logs sl
        JOIN symptoms s ON sl.symptom_id = s.id
        WHERE sl.user_id = ?
        ORDER BY sl.log_date DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$logs = [];
while ($row = $result->fetch_assoc()) {
    $logs[] = $row;
}

echo json_encode([
    "status" => "success",
    "logs"   => $logs
]);

$stmt->close();
$conn->close();
?>
