<?php
header('Content-Type: application/json');
require 'includes/dbconnection.php';

// Remove emojis from tip text
function remove_emojis($text) {
    return preg_replace('/[\x{1F300}-\x{1FAFF}\x{1F600}-\x{1F64F}\x{1F680}-\x{1F6FF}\x{2600}-\x{26FF}]/u', '', $text);
}

// Read JSON input
$input = json_decode(file_get_contents("php://input"), true);
$user_id = $input['user_id'] ?? '';

if (empty($user_id)) {
    echo json_encode(["status" => "error", "message" => "Missing user_id"]);
    exit;
}

// Fetch age
$sql_user = "SELECT age FROM users WHERE id = ?";
$stmt = $conn->prepare($sql_user);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$userData = $result->fetch_assoc();
$stmt->close();

$ageCategory = "adult";
if ($userData && isset($userData['age'])) {
    $age = (int)$userData['age'];
    if ($age < 18) $ageCategory = "teen";
    elseif ($age <= 35) $ageCategory = "young_adult";
    elseif ($age <= 50) $ageCategory = "adult";
    else $ageCategory = "senior";
}

// Fetch today's symptoms
$sql_symptoms = "SELECT s.name, s.category 
                 FROM symptom_logs sl
                 JOIN symptoms s ON sl.symptom_id = s.id
                 WHERE sl.user_id = ? AND sl.log_date = CURDATE()";
$stmt = $conn->prepare($sql_symptoms);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$symptoms = [];
while ($row = $result->fetch_assoc()) $symptoms[] = $row['name'];
$stmt->close();

if (!empty($symptoms)) {
    $symptomText = "The user has logged the following symptoms: " . implode(", ", $symptoms) . ".";
} else {
    $symptomText = "No symptoms logged today.";
}
// Fetch current cycle phase
$sql_phase = "SELECT response_json FROM cycle_phase_log 
              WHERE user_id = ? 
              ORDER BY created_at DESC LIMIT 1";
$stmt = $conn->prepare($sql_phase);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$phaseData = $result->fetch_assoc();
$stmt->close();

$current_phase = "Unknown";
if ($phaseData) {
    $decoded = json_decode($phaseData['response_json'], true);
    if (isset($decoded['current_phase']['name'])) $current_phase = $decoded['current_phase']['name'];
}

// Decide number of tips
$symptomCount = count($symptoms);
$tipCount = ($symptomCount <= 3) ? 3 : (($symptomCount <= 6) ? 6 : rand(8, 10));

// Gemini AI prompt
$api_key = "IzaSyDyeCdtPTO7v5Ps9IKog7618e6CDlSksSc"; // replace
$model = "gemma-3-4b-it";

$prompt = "The user has logged the following symptoms: " . implode(", ", $symptoms) . 
          ". Current menstrual cycle phase: $current_phase. Age category: $ageCategory. " .
          "Provide exactly $tipCount personalized self-care tips that: " .
          "- Are actionable, practical, age & phase-specific\n" .
          "- Use only one emoji per tip (emoji field only)\n" .
          "- Remove any emoji from tip text\n" .
          "Output strictly as a JSON array of objects: [{\"tip\":\"...\",\"emoji\":\"...\"}]";

// Call Gemini AI
$ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    "contents" => [[ "parts" => [[ "text" => $prompt ]]]]
]));
$response = curl_exec($ch);
curl_close($ch);

$data = json_decode($response, true);
$notifications = [];

// Parse AI response safely
if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
    $raw = preg_replace('/```(json)?/', '', trim($data['candidates'][0]['content']['parts'][0]['text']));
    $decodedTips = json_decode($raw, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decodedTips)) {
        foreach ($decodedTips as $item) {
            if (isset($item['tip']) && isset($item['emoji'])) {
                $notifications[] = [
                    "title" => "Self-care Tip " . $item['emoji'],
                    "message" => trim(remove_emojis($item['tip'])),
                    "emoji" => $item['emoji']
                ];
            }
        }
        $notifications = array_slice($notifications, 0, $tipCount);
    }
}

// Fallback if AI fails
if (empty($notifications)) {
    $notifications[] = ["title"=>"Tip Unavailable ⚠️","message"=>"AI response invalid. Try again later.","emoji"=>"⚠️"];
}

// Return JSON
echo json_encode([
    "status" => "success",
    "notifications" => $notifications
]);

$conn->close();
?>
