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

$query = "SELECT duration, interval_days FROM user_cycles WHERE user_id = $user_id ORDER BY start_date ASC";
$result = $conn->query($query);

if (!$result) {
    echo json_encode(["status"=>false, "message"=>"SQL Error: " . $conn->error]);
    exit;
}

if ($result->num_rows === 0) {
    echo json_encode(["status"=>false, "message"=>"No cycle data found for user_id $user_id"]);
    exit;
}

$durations = [];
$intervals = [];

while ($row = $result->fetch_assoc()) {
    $durations[] = (int)$row['duration'];
    $intervals[] = (int)$row['interval_days'];
}

$response = [];

// ----- PERIOD DURATION -----
$avg_duration = array_sum($durations) / count($durations);
$variation_duration = max($durations) - min($durations);

$response['period_duration_trends'] = $durations;
$response['average_duration'] = round($avg_duration, 1);
$response['duration_variation'] = $variation_duration;

// ----- CYCLE LENGTH -----
$avg_cycle = array_sum($intervals) / count($intervals);
$variation_cycle = max($intervals) - min($intervals);

$response['cycle_length_trends'] = $intervals;



// ----- REGULARITY -----
$mean = array_sum($intervals) / count($intervals);
$sumSquares = 0;
foreach ($intervals as $i) { $sumSquares += pow($i - $mean, 2); }
$stdDev = sqrt($sumSquares / count($intervals));
$regularity = max(0, 100 - ($stdDev * 10));


echo json_encode($response);
?>
