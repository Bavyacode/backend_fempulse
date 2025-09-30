<?php
include 'includes/dbconnection.php';
header('Content-Type: application/json');
date_default_timezone_set('Asia/Kolkata');

// ---------- Input ----------
$inputJSON = file_get_contents('php://input');
$data = json_decode($inputJSON, true);

$user_id = $data['user_id'] ?? '';

if (empty($user_id)) {
    echo json_encode(['status' => false, 'message' => 'Missing user_id']);
    exit;
}

try {
    // Fetch past 1 year cycles
    $stmt = $conn->prepare("
        SELECT 
            id, 
            DATE_FORMAT(start_date, '%b %d') AS start_date, 
            DATE_FORMAT(end_date, '%b %d') AS end_date, 
            duration, 
            interval_days, 
            YEAR(start_date) AS year,
            start_date AS start_date_full -- keep full date for sorting
        FROM user_cycles
        WHERE user_id = ?
          AND start_date >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)
        ORDER BY start_date DESC
    ");

    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $history = [];
    while ($row = $result->fetch_assoc()) {
        $year = $row['year'];
        unset($row['year']);
        $start_date_full = $row['start_date_full'];
        unset($row['start_date_full']);

        $history[$year][] = array_merge($row, ['start_date_full' => $start_date_full]);
    }

    // Sort years descending
    if (!empty($history)) {
        krsort($history); // most recent year first

        // Sort cycles within each year by full date descending
        foreach ($history as $year => &$cycles) {
            usort($cycles, function($a, $b) {
                $timeA = strtotime($a['start_date_full']);
                $timeB = strtotime($b['start_date_full']);
                return $timeB <=> $timeA; // descending
            });

            // Remove the helper field after sorting
            foreach ($cycles as &$cycle) {
                unset($cycle['start_date_full']);
            }
            unset($cycle);
        }
        unset($cycles);
    }

    echo json_encode([
        'status' => true,
        'message' => 'Cycle history grouped year-wise (last 1 year)',
        'history' => $history
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => false,
        'message' => 'Server error',
        'error' => $e->getMessage()
    ]);
}
