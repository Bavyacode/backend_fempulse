<?php
include 'includes/dbconnection.php';
header('Content-Type: application/json');

// Read JSON body
$input = json_decode(file_get_contents("php://input"), true);
$user_id = isset($input['user_id']) ? intval($input['user_id']) : 0;

if ($user_id <= 0) {
    echo json_encode(["status"=>false, "message"=>"Invalid or missing user_id"]);
    exit;
}

$query = "
SELECT s.name, COUNT(sl.id) as frequency
FROM symptom_logs sl
JOIN symptoms s ON sl.symptom_id = s.id
WHERE sl.user_id = $user_id
GROUP BY s.id
ORDER BY frequency DESC
LIMIT 5
";

$result = $conn->query($query);

$data = [];
while ($row = $result->fetch_assoc()) {
    $data[] = $row;
}

echo json_encode(["top_symptoms" => $data]);
