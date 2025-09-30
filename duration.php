<?php
header("Content-Type: application/json");
include 'includes/dbconnection.php';

$data = json_decode(file_get_contents("php://input"));

if (isset($data->user_id) && isset($data->duration)) {
    $user_id = intval($data->user_id);
    $duration = intval($data->duration);

    // Get latest user_cycles record for this user
    $res = mysqli_query($conn, "SELECT start_date FROM user_cycles WHERE user_id='$user_id' ORDER BY id DESC LIMIT 1");
    if ($row = mysqli_fetch_assoc($res)) {
        $start_date = $row['start_date'];
        $end_date = date('Y-m-d', strtotime($start_date . " + " . ($duration - 1) . " days"));

        // Update cycle_data
        mysqli_query($conn, "UPDATE cycle_data SET duration='$duration' WHERE user_id='$user_id'");

        // Update latest user_cycles row
        mysqli_query($conn, "UPDATE user_cycles SET duration='$duration', end_date='$end_date' WHERE user_id='$user_id' ORDER BY id DESC LIMIT 1");

        echo json_encode([
            "success" => true,
            "message" => "Duration updated successfully",
            "end_date" => $end_date
        ]);
    } else {
        echo json_encode(["success" => false, "message" => "No cycle found for user"]);
    }
} else {
    echo json_encode(["success" => false, "message" => "Required fields missing"]);
}
?>
