<?php
include 'includes/dbconnection.php';
header("Content-Type: application/json");

$data = json_decode(file_get_contents("php://input"));

if (isset($data->user_id) && isset($data->interval_days)) {
    $user_id = intval($data->user_id);
    $interval_days = intval($data->interval_days);

    // Update cycle_data
    mysqli_query($conn, "UPDATE cycle_data SET interval_days = '$interval_days' WHERE user_id = '$user_id'");

    // Update latest user_cycles row
    mysqli_query($conn, "UPDATE user_cycles SET interval_days = '$interval_days' WHERE user_id = '$user_id' ORDER BY id DESC LIMIT 1");

    echo json_encode(["success" => true, "message" => "Interval days updated successfully"]);
} else {
    echo json_encode(["success" => false, "message" => "Required fields missing"]);
}
?>
