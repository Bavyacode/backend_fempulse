<?php
include 'includes/dbconnection.php';
header('Content-Type: application/json');

$data = json_decode(file_get_contents("php://input"), true);

$user_id    = $data['user_id'] ?? null;
$start_date = $data['start_date'] ?? null;
$end_date   = $data['end_date'] ?? null;

if (!$user_id || !$start_date) {
    echo json_encode(['status' => false, 'message' => 'Missing required fields']);
    exit;
}

$conn->begin_transaction();

try {
    if (empty($end_date)) {
        // ===== CASE 1: START DATE ONLY =====

        // Get most recent start_date and duration from cycle_data
        $stmt = $conn->prepare("SELECT start_date, duration FROM cycle_data 
                                 WHERE user_id = ? 
                                 ORDER BY start_date DESC LIMIT 1");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $prev_cycle = $stmt->get_result()->fetch_assoc();

        $interval_days = null;
        $duration_placeholder = null;

        if ($prev_cycle) {
            $interval_days = (new DateTime($start_date))->diff(new DateTime($prev_cycle['start_date']))->days;
            $duration_placeholder = $prev_cycle['duration']; // keep previous duration until end_date is given
        }

        // Get last 3-4 intervals from user_cycles for averages
        $stmt = $conn->prepare("SELECT start_date FROM user_cycles 
                                 WHERE user_id = ? 
                                 ORDER BY start_date DESC LIMIT 4");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $cycles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $avg_interval = null;
        if (count($cycles) >= 3) {
            $intervals = [];
            for ($i = 0; $i < count($cycles) - 1; $i++) {
                $date1 = new DateTime($cycles[$i]['start_date']);
                $date2 = new DateTime($cycles[$i + 1]['start_date']);
                $intervals[] = $date1->diff($date2)->days;
            }
            $avg_interval = array_sum($intervals) / count($intervals);
        }

        // Insert into user_cycles (start only, with placeholder duration)
        $stmt = $conn->prepare("INSERT INTO user_cycles (user_id, start_date, interval_days, duration, created_at)
                                VALUES (?, ?, ?, ?, NOW())");
        $stmt->bind_param("isii", $user_id, $start_date, $interval_days, $duration_placeholder);
        $stmt->execute();

        // Update cycle_data (no final duration yet)
        if ($avg_interval) {
            $stmt = $conn->prepare("INSERT INTO cycle_data (user_id, start_date, interval_days, avg_interval, duration)
                                    VALUES (?, ?, ?, ?, ?)
                                    ON DUPLICATE KEY UPDATE start_date=VALUES(start_date),
                                                            interval_days=VALUES(interval_days),
                                                            avg_interval=VALUES(avg_interval),
                                                            duration=VALUES(duration)");
            $stmt->bind_param("isidi", $user_id, $start_date, $interval_days, $avg_interval, $duration_placeholder);
        } else {
            $stmt = $conn->prepare("INSERT INTO cycle_data (user_id, start_date, interval_days, duration)
                                    VALUES (?, ?, ?, ?)
                                    ON DUPLICATE KEY UPDATE start_date=VALUES(start_date),
                                                            interval_days=VALUES(interval_days),
                                                            duration=VALUES(duration)");
            $stmt->bind_param("isii", $user_id, $start_date, $interval_days, $duration_placeholder);
        }
        $stmt->execute();

        $conn->commit();
        echo json_encode(['status' => true, 'message' => 'Start date saved successfully']);
        exit;
    }

    // ===== CASE 2: END DATE PROVIDED =====

    // Calculate duration
    $duration = (new DateTime($end_date))->diff(new DateTime($start_date))->days + 1;

    // Update user_cycles with end_date & duration
    $stmt = $conn->prepare("UPDATE user_cycles 
                            SET end_date=?, duration=? 
                            WHERE user_id=? AND start_date=?");
    $stmt->bind_param("siis", $end_date, $duration, $user_id, $start_date);
    $stmt->execute();

    // Get last 3 completed cycles for averages
    $stmt = $conn->prepare("SELECT duration FROM user_cycles 
                            WHERE user_id = ? AND end_date IS NOT NULL 
                            ORDER BY start_date DESC LIMIT 3");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $durations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $avg_duration = null;
    if (count($durations) >= 3) {
        $duration_values = array_column($durations, 'duration');
        $avg_duration = array_sum($duration_values) / count($duration_values);
    }

    // Update cycle_data with duration & averages
    if ($avg_duration) {
        $stmt = $conn->prepare("UPDATE cycle_data 
                                SET duration=?, avg_duration=? 
                                WHERE user_id=?");
        $stmt->bind_param("dii", $duration, $avg_duration, $user_id);
    } else {
        $stmt = $conn->prepare("UPDATE cycle_data 
                                SET duration=? 
                                WHERE user_id=?");
        $stmt->bind_param("ii", $duration, $user_id);
    }
    $stmt->execute();

    $conn->commit();
    echo json_encode(['status' => true, 'message' => 'End date updated successfully']);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['status' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
