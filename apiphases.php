<?php
include 'includes/dbconnection.php';
header('Content-Type: application/json');
date_default_timezone_set('Asia/Kolkata');
ini_set('max_execution_time', 300); // 300 seconds = 5 minutes
set_time_limit(300); // Another way to increase time


// ---------- Input ----------
$input = json_decode(file_get_contents('php://input'), true);
$user_id = $input['user_id'] ?? null;

if (!$user_id) {
    echo json_encode(['status' => false, 'message' => 'User ID missing']);
    exit;
}

// ---------- Fetch user cycle ----------
$sql = "SELECT start_date, duration, interval_days FROM cycle_data WHERE user_id=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$cycle_data = $result->fetch_assoc();
$stmt->close();

if (!$cycle_data) {
    echo json_encode(['status' => false, 'message' => 'No cycle data found']);
    exit;
}

// ---------- Prepare AI prompt ----------
$start_date = $cycle_data['start_date'];
$cycle_length = (int)$cycle_data['interval_days'];
$period_length = (int)$cycle_data['duration'];
$today = date('Y-m-d');

$prompt = "
You are a menstrual cycle expert.  
Inputs: 
- Start date: $start_date
- Cycle length: $cycle_length days
- Period length: $period_length days
- Today: $today

Compute phases: Menstrual 🩸, Follicular 🌱, Ovulatory 💧, Luteal 🌙.  
Return JSON with:
{
  \"status\": true,
  \"current_phase\": {\"name\": \"\", \"emoji\": \"\", \"start\": \"\", \"end\": \"\", \"days_remaining\": \"\"},
  \"next_period\": {\"date\": \"\"},
  \"next_phase\": {\"emoji\": \"\", \"name\": \"\", \"start\": \"\", \"end\": \"\"},
  \"cycle_phase_overview\": [
    {\"emoji\": \"🩸\", \"name\": \"Menstrual\", \"range\": \"\"},
    {\"emoji\": \"🌱\", \"name\": \"Follicular\", \"range\": \"\"},
    {\"emoji\": \"💧\", \"name\": \"Ovulatory\", \"range\": \"\"},
    {\"emoji\": \"🌙\", \"name\": \"Luteal\", \"range\": \"\"}
  ],
  \"snapshot\": {\"last_period\": \"\", \"cycle_length\": \"\", \"period_length\": \"\", \"previous_phase\": \"\"}
}
- Format dates as \"Mon DD\".  
- \"days_remaining\": \"X days remaining\", or \"1 day before\"/\"2 days before\" if ≤7 days.  
- Return only valid JSON.
";

// ---------- Call AI API ----------
$apiKey = "AIzaSyDyeCdtPTO7v5Ps9IKog7618e6CDlSksSc"; // ⚠️ Replace with your actual Gemini API key.
$model = "gemma-3-4b-it"; // You can change this to "gemini-pro-vision" or other available models.

// Set the API endpoint for content generation.
$url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";


// Create the data payload for the API request.
$data = [
    "contents" => [
        [
            "parts" => [
                [
                    "text" => "Hi gemini"
                ]
            ]
        ]
    ]
];

// Initialize cURL.
$ch = curl_init();

// Set cURL options.
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/json"
]);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Not recommended for production.

// Execute the cURL request.
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

// Check for cURL errors.
if(curl_errno($ch)){
    echo 'Curl error: ' . curl_error($ch);
}

// Close cURL handle.
curl_close($ch);

// ---------- Process AI response ----------
$data = json_decode($response, true);
if (isset($data['choices'][0]['message']['content'])) {
    // Remove any ```json or ``` wrapping
    $rawContent = $data['choices'][0]['message']['content'];
    $rawContent = trim($rawContent);
    $rawContent = preg_replace('/^```json\s*/', '', $rawContent); // remove starting ```json
    $rawContent = preg_replace('/```$/', '', $rawContent);        // remove ending ```
    
    $jsonContent = json_decode($rawContent, true);
    if ($jsonContent) {
        echo json_encode($jsonContent, JSON_PRETTY_PRINT);
    } else {
        echo json_encode([
            "status" => false,
            "message" => "Failed to decode AI JSON",
            "raw" => $rawContent
        ]);
    }
} else {
    echo json_encode([
        "status" => false,
        "message" => "Invalid AI response",
        "raw" => $data
    ]);
}


$conn->close();
?>
