<?php
include 'includes/dbconnection.php';
header('Content-Type: application/json');
date_default_timezone_set('Asia/Kolkata');

// ---------- Helpers ----------
function formatDate(DateTime $date) {
    return $date->format('M j'); // e.g., Jul 17
}

function daysDiff(DateTime $a, DateTime $b): int {
    $a = (clone $a)->setTime(0,0,0);
    $b = (clone $b)->setTime(0,0,0);
    return (int)$a->diff($b)->format('%r%a');
}

// ---------- Input ----------
$input = json_decode(file_get_contents('php://input'), true);
$user_id = $input['user_id'] ?? null;

if (!$user_id) {
    echo json_encode(['status' => false, 'message' => 'User ID missing']);
    exit;
}

// ---------- Fetch latest logged cycle ----------
$sql = "SELECT start_date, duration, interval_days
FROM cycle_data
WHERE user_id = ?
ORDER BY start_date DESC
LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$cycle_data = $result->fetch_assoc();
$stmt->close();

// ---------- Default if no log ----------
if (!$cycle_data) {
    $cycle_data = [
        'start_date'    => date('Y-m-d', strtotime('-28 days')), // fallback
        'duration'      => 5,
        'interval_days' => 28
    ];
    $last_logged_period = null; // No period logged
} else {
    $last_logged_period = [
        'start' => (new DateTime($cycle_data['start_date']))->format('M j'),
        'end'   => (new DateTime($cycle_data['start_date']))->modify('+' . ($cycle_data['duration'] - 1) . ' days')->format('M j')
    ];
}

// ---------- Normalize ----------
$today = new DateTime('today');
$first_start   = new DateTime($cycle_data['start_date']);
$cycle_length  = !empty($cycle_data['interval_days']) ? (int)$cycle_data['interval_days'] : 28;
$period_length = !empty($cycle_data['duration'])      ? (int)$cycle_data['duration']      : 5;

// Roll start forward to active cycle
$diffDays = daysDiff($first_start, $today);
$cycles_passed = ($diffDays >= 0) ? (int) floor($diffDays / $cycle_length) : 0;
$current_cycle_start = (clone $first_start)->modify('+' . ($cycles_passed * $cycle_length) . ' days');

// ---------- Compute predicted phases ----------
$menstrual_start  = clone $current_cycle_start;
$menstrual_end    = (clone $menstrual_start)->modify('+' . ($period_length - 1) . ' days');

$follicular_start = (clone $menstrual_end)->modify('+1 day');
$follicular_end   = (clone $current_cycle_start)->modify('+9 days');

$ovulatory_start  = (clone $current_cycle_start)->modify('+10 days');
$ovulatory_end    = (clone $current_cycle_start)->modify('+12 days');

$luteal_start     = (clone $current_cycle_start)->modify('+13 days');
$luteal_end       = (clone $current_cycle_start)->modify('+' . ($cycle_length - 1) . ' days');

$phases = [
    ['name' => 'Menstrual',  'start' => $menstrual_start,  'end' => $menstrual_end,  'emoji' => '🩸'],
    ['name' => 'Follicular', 'start' => $follicular_start, 'end' => $follicular_end, 'emoji' => '🌱'],
    ['name' => 'Ovulatory',  'start' => $ovulatory_start,  'end' => $ovulatory_end,  'emoji' => '💧'],
    ['name' => 'Luteal',     'start' => $luteal_start,     'end' => $luteal_end,     'emoji' => '🌙'],
];

// ---------- Detect current / prev / next ----------
$current_phase = null;
$previous_phase = null;
$next_phase = null;

foreach ($phases as $i => $phase) {
    $todayDate = $today->format('Y-m-d');
    $startDate = $phase['start']->format('Y-m-d');
    $endDate   = $phase['end']->format('Y-m-d');

    if ($todayDate >= $startDate && $todayDate <= $endDate) {
        $current_phase = $phase;
        $previous_phase = $phases[($i - 1 + count($phases)) % count($phases)];
        break;
    }
}

// Find the next phase that starts after today
foreach ($phases as $phase) {
    if ($phase['start'] > $today) {
        $next_phase = $phase;
        break;
    }
}

// If no future phase → Menstrual of next cycle
if (!$next_phase) {
    $next_cycle_start = (clone $current_cycle_start)->modify('+' . $cycle_length . ' days');
    $next_phase = [
        'name'  => 'Menstrual',
        'emoji' => '🩸',
        'start' => $next_cycle_start,
        'end'   => (clone $next_cycle_start)->modify('+' . ($period_length - 1) . ' days')
    ];
}

// ---------- Next period ----------
$next_period_start = (clone $current_cycle_start)->modify('+' . $cycle_length . ' days');

// Add year for next_period only
$next_period_formatted = $next_period_start->format('M j Y'); // e.g., Dec 28 2025

$days_remaining_to_next_period = daysDiff($today, $next_period_start);

// ---------- Build JSON ----------
$response = [
    'status' => true,
    'current_phase' => $current_phase ? [
        'name' => "You are in your ".$current_phase['name']." phase",
        'emoji' => $current_phase['emoji'],
        'start' => formatDate($current_phase['start']),
        'end'   => formatDate($current_phase['end']),
        'days_remaining' => $current_phase && $current_phase['name'] === 'Menstrual'
            ? null
            : $days_remaining_to_next_period . " days remaining"

    ] : null,
    'next_period' => [
        'date' => $next_period_formatted // ✅ Includes year now
    ],
    'next_phase' => $next_phase ? [
        'emoji' => $next_phase['emoji'],
        'name' => $next_phase['name'],
        'start' => formatDate($next_phase['start']),
        'end'   => formatDate($next_phase['end'])
    ] : null,
    'cycle_phase_overview' => [
        [
            'emoji' => $phases[0]['emoji'],
            'name'  => 'Menstrual',
            'range' => formatDate($menstrual_start) . " – " . formatDate($menstrual_end)
        ],
        [
            'emoji' => $phases[1]['emoji'],
            'name'  => 'Follicular',
            'range' => formatDate($follicular_start) . " – " . formatDate($follicular_end)
        ],
        [
            'emoji' => $phases[2]['emoji'],
            'name'  => 'Ovulatory',
            'range' => formatDate($ovulatory_start) . " – " . formatDate($ovulatory_end)
        ],
        [
            'emoji' => $phases[3]['emoji'],
            'name'  => 'Luteal',
            'range' => formatDate($luteal_start) . " – " . formatDate($luteal_end)
        ]
    ],
    'snapshot' => [
        'last_period' => $last_logged_period 
            ? $last_logged_period['start']." – ".$last_logged_period['end'] 
            : "No period logged yet",
        'cycle_length' => $cycle_length . " days",
        'period_length' => $period_length . " days",
        'previous_phase' => $previous_phase ? $previous_phase['name']  : null
    ]
];

// ---------- Save ----------
$response_json = json_encode($response);

$sql = "INSERT INTO cycle_phase_log (user_id, response_json) 
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE response_json = VALUES(response_json), created_at = CURRENT_TIMESTAMP";
$stmt = $conn->prepare($sql);
$stmt->bind_param("is", $user_id, $response_json);
$stmt->execute();
$stmt->close();

// ---------- Output ----------
echo $response_json;
$conn->close();
?>
