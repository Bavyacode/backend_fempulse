<?php
header("Content-Type: application/json");
include("includes/dbconnection.php");

$response = [];
$data = json_decode(file_get_contents("php://input"));

if (isset($data->user_id) && isset($data->start_date)) {
    $user_id = intval($data->user_id);
    $start_date = $data->start_date;

    // Validate date
    $date_obj = DateTime::createFromFormat('Y-m-d', $start_date);
    if (!$date_obj || $date_obj->format('Y-m-d') !== $start_date) {
        echo json_encode(["success" => false, "message" => "Invalid date format (Y-m-d expected)"]);
        exit;
    }

    // Update cycle_data
    $check = mysqli_query($conn, "SELECT * FROM cycle_data WHERE user_id='$user_id'");
    if (mysqli_num_rows($check) > 0) {
        $update = mysqli_query($conn, "UPDATE cycle_data SET start_date='$start_date' WHERE user_id='$user_id'");
        $response["success"] = $update;
        $response["message"] = $update ? "Start date updated" : "Update failed";
    } else {
        $insert = mysqli_query($conn, "INSERT INTO cycle_data (user_id, start_date) VALUES ('$user_id', '$start_date')");
        $response["success"] = $insert;
        $response["message"] = $insert ? "Start date inserted" : "Insert failed";
    }

    // Insert into user_cycles history (duration & interval_days empty for now)
    $insert_history = mysqli_query($conn, "INSERT INTO user_cycles (user_id, start_date) VALUES ('$user_id', '$start_date')");
} else {
    $response["success"] = false;
    $response["message"] = "Required fields missing";
}

echo json_encode($response);
?>
