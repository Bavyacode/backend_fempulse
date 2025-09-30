<?php
header('Content-Type: application/json');

$GEMINI_API_KEY = "YOUR_GEMINI_API_KEY"; // Store securely

$data = json_decode(file_get_contents("php://input"), true);
$start_date = $data['start_date'] ?? null;
$duration = $data['duration'] ?? null;
$interval_days = $data['interval_days'] ?? null;

if (!$start_date || !$duration || !$interval_days) {
    echo json_encode(['status' => false, 'message' => 'Missing fields']);
    exit;
}

$prompt = "Given the menstrual cycle start date: $start_date, 
cycle duration: $duration days, and interval: $interval_days days, 
predict the phases for each date in the month and assign emojis.";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, "https://generativelanguage.googleapis.com/v1/models/gemini-pro:generateContent?key=" . $GEMINI_API_KEY);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    "contents" => [
        ["parts" => [["text" => $prompt]]]
    ]
]));

$response = curl_exec($ch);
curl_close($ch);

echo $response;
