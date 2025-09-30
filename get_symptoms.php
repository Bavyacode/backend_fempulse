<?php
header('Content-Type: application/json');
require 'includes/dbconnection.php';  // your reusable DB connection

// Read JSON body
$input = json_decode(file_get_contents("php://input"), true);
$category = $input['category'] ?? '';

if (empty($category)) {
    echo json_encode(["status" => "error", "message" => "Missing category"]);
    exit;
}

$stmt = $conn->prepare("SELECT id, name, emoji FROM symptoms WHERE category = ?");
$stmt->bind_param("s", $category);
$stmt->execute();
$result = $stmt->get_result();

$symptoms = [];
while ($row = $result->fetch_assoc()) {
    $symptoms[] = $row;
}

echo json_encode([
    "status"   => "success",
    "symptoms" => $symptoms
]);

$stmt->close();
$conn->close();
?>
