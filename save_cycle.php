<?php
include 'includes/dbconnection.php';
header('Content-Type: application/json');
date_default_timezone_set('Asia/Kolkata');

$inputJSON = file_get_contents('php://input');
$data = json_decode($inputJSON, true);

if (!$data || !isset($data['user_id']) || !isset($data['dates']) || !is_array($data['dates'])) {
    echo json_encode(['status' => false, 'message' => 'Invalid input']);
    exit;
}

$user_id = (int)$data['user_id'];
$dates   = array_filter(array_map('trim', $data['dates']));
sort($dates);

if (empty($dates)) {
    // If no dates at all selected, delete everything
    $stmt = $conn->prepare("DELETE FROM user_cycles WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();

    echo json_encode(['status' => true, 'message' => 'All cycles deleted (no dates selected)']);
    exit;
}

// ---------------- DELETE unselected months ----------------
$selectedMonths = array_unique(array_map(function($d) {
    return date('Y-m', strtotime($d)); // ex: "2025-08"
}, $dates));

$placeholders = implode(',', array_fill(0, count($selectedMonths), '?'));
$types = str_repeat('s', count($selectedMonths));
$params = array_merge([$user_id], $selectedMonths);

// Build delete query
$sql = "
    DELETE FROM user_cycles
    WHERE user_id = ?
      AND DATE_FORMAT(start_date, '%Y-%m') NOT IN ($placeholders)
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i".$types, ...$params);
$stmt->execute();

// ---------- Group clicked dates into continuous ranges ----------
$ranges = [];
$range_start = $dates[0];
$prev = $dates[0];

for ($i = 1; $i < count($dates); $i++) {
    $curr = $dates[$i];
    $prev_dt = new DateTime($prev);
    $next_of_prev = (clone $prev_dt)->modify('+1 day')->format('Y-m-d');

    if ($next_of_prev !== $curr) {
        $ranges[] = [$range_start, $prev];
        $range_start = $curr;
    }
    $prev = $curr;
}
$ranges[] = [$range_start, $prev];

usort($ranges, function($a, $b) {
    return strtotime($a[0]) <=> strtotime($b[0]);
});

$logged_cycles = [];

$conn->begin_transaction();
try {
    // ---------- Insert new/edited cycles ----------
    foreach ($ranges as $range) {
        list($start_date, $end_date) = $range;
        $duration = (new DateTime($start_date))->diff(new DateTime($end_date))->days + 1;

        // Delete overlapping existing cycles
        $stmt = $conn->prepare(
            "SELECT id 
             FROM user_cycles
             WHERE user_id = ? AND NOT (end_date < ? OR start_date > ?)"
        );
        $stmt->bind_param("iss", $user_id, $start_date, $end_date);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        if (!empty($res)) {
            $delStmt = $conn->prepare("DELETE FROM user_cycles WHERE id = ?");
            foreach ($res as $r) {
                $delStmt->bind_param("i", $r['id']);
                $delStmt->execute();
            }
        }

        // Insert new/edited cycle
        $ins = $conn->prepare(
            "INSERT INTO user_cycles (user_id, start_date, end_date, duration, interval_days)
             VALUES (?, ?, ?, ?, 0)"
        );
        $ins->bind_param("issi", $user_id, $start_date, $end_date, $duration);
        $ins->execute();
        $insertedId = $ins->insert_id;

        $logged_cycles[] = [
            'id'           => $insertedId,
            'start_date'   => $start_date,
            'end_date'     => $end_date,
            'duration'     => $duration,
            'interval_days'=> 0
        ];
    }

    // ---------- Recompute interval_days ----------
    $stmt = $conn->prepare("SELECT id, start_date, end_date FROM user_cycles WHERE user_id = ? ORDER BY start_date ASC");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $all = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $prev_end = null;
    $upd = $conn->prepare("UPDATE user_cycles SET interval_days = ? WHERE id = ?");

    foreach ($all as $cycle) {
        $interval_days = 0;
        if ($prev_end !== null) {
            $diffSeconds = strtotime($cycle['start_date']) - strtotime($prev_end);
            $interval_days = ($diffSeconds > 0) ? floor($diffSeconds / 86400) : 0;
        }

        if ($interval_days === 0) {
            $interval_days = 28;
        }

        $upd->bind_param("ii", $interval_days, $cycle['id']);
        $upd->execute();

        $prev_end = $cycle['end_date'];
    }

    // ---------- Recompute averages and update cycle_data ----------
    $stmt = $conn->prepare("SELECT duration, interval_days FROM user_cycles WHERE user_id = ? AND end_date IS NOT NULL");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $durations = array_map('intval', array_column($rows, 'duration'));
    $intervals = array_map('intval', array_column($rows, 'interval_days'));

    $avg_duration = !empty($durations) ? (int)round(array_sum($durations) / count($durations)) : null;
    $avg_interval = !empty($intervals) ? (int)round(array_sum($intervals) / count($intervals)) : null;

    $stmt = $conn->prepare("SELECT start_date FROM user_cycles WHERE user_id = ? ORDER BY start_date DESC LIMIT 1");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $current_start = $res['start_date'] ?? null;

    $upsert = $conn->prepare(
        "INSERT INTO cycle_data (user_id, start_date, duration, interval_days)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE start_date = VALUES(start_date), duration = VALUES(duration), interval_days = VALUES(interval_days)"
    );
    $upsert->bind_param("isii", $user_id, $current_start, $avg_duration, $avg_interval);
    $upsert->execute();

    $conn->commit();

    echo json_encode([
        'status' => true,
        'message' => 'Saved and merged cycles successfully',
        'logged_cycles' => $logged_cycles,
        'cycle_data' => [
            'avg_duration' => $avg_duration,
            'avg_interval' => $avg_interval,
            'current_start' => $current_start
        ]
    ]);
    exit;

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => false, 'message' => 'Server error', 'error' => $e->getMessage()]);
    exit;
}
