<?php
header('Content-Type: application/json');
require 'includes/dbconnection.php';

// Function to remove emojis from a string
function remove_emojis($text) {
    return preg_replace('/[\x{1F300}-\x{1FAFF}\x{1F600}-\x{1F64F}\x{1F680}-\x{1F6FF}\x{2600}-\x{26FF}]/u', '', $text);
}

// Read JSON body
$input = json_decode(file_get_contents("php://input"), true);
$user_id = $input['user_id'] ?? '';

if (empty($user_id)) {
    echo json_encode(["status" => "error", "message" => "Missing user_id"]);
    exit;
}

// Fetch age of the user
$sql_user = "SELECT age FROM users WHERE id = ?";
$stmt = $conn->prepare($sql_user);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$userData = $result->fetch_assoc();
$stmt->close();

$ageCategory = "adult"; // default
if ($userData && isset($userData['age'])) {
    $age = (int)$userData['age'];
    if ($age < 18) {
        $ageCategory = "teen";
    } elseif ($age <= 35) {
        $ageCategory = "young_adult";
    } elseif ($age <= 50) {
        $ageCategory = "adult";
    } else {
        $ageCategory = "senior";
    }
}

// Fetch today’s logged symptoms
$sql = "SELECT s.name, s.category 
        FROM symptom_logs sl
        JOIN symptoms s ON sl.symptom_id = s.id
        WHERE sl.user_id = ?
        AND sl.log_date = CURDATE()";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$symptoms = [];
while ($row = $result->fetch_assoc()) {
    $symptoms[] = $row['name'];
}
$stmt->close();

// If no symptoms found
if (empty($symptoms)) {
    echo json_encode([
        "status" => "success",
        "tips"   => [["tip" => "No symptoms logged today. Please log symptoms to get personalized tips.", "emoji" => "📝"]]
    ]);
    $conn->close();
    exit;
}

// Fetch current phase from cycle_phase_log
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
    if (isset($decoded['current_phase']['name'])) {
        $current_phase = $decoded['current_phase']['name'];
    }
}

// Decide number of tips
$symptomCount = count($symptoms);
if ($symptomCount <= 3) {
    $tipCount = 3;
} elseif ($symptomCount <= 6) {
    $tipCount = 6;
} else {
    $tipCount = rand(8, 10);
}

// Prepare Gemini prompt
$api_key = "AIzaSyDyeCdtPTO7v5Ps9IKog7618e6CDlSksSc"; // Replace with your key
$model = "gemma-3-4b-it";

$prompt = "The user has logged the following symptoms: " . implode(", ", $symptoms) . 
          ".\nCurrent menstrual cycle phase: $current_phase.\nAge category: $ageCategory.\n\n" .
          "Provide exactly $tipCount personalized self-care tips that:\n" .
          "- Are actionable and specific, not generic (avoid 'sleep more' or 'drink water')\n" .
          "- Include practical suggestions such as specific foods, light exercises, stress management techniques, or study/work adjustments\n" .
          "- Adapt each tip to the user's age category and menstrual phase\n" .
          "- Keep tips short, clear, and easy to follow\n" .
          "- Include exactly one professional emoji per tip in the \"emoji\" field ONLY.\n" .
          "- Do NOT include any emoji inside the tip text itself.\n" .
          "- If the tip text contains any emoji, remove it.\n\n".
          "Output strictly as a JSON array of objects, for example:\n" .
          "[\n" .
          "  {\"tip\": \"Eat anti-inflammatory foods like berries and leafy greens.\", \"emoji\": \"🍓\"},\n" .
          "  {\"tip\": \"Do gentle yoga stretches to relieve tension.\", \"emoji\": \"🧘‍♀️\"}\n" .
          "]";

// Call Gemini API
$ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}");

curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    "contents" => [[ "parts" => [[ "text" => $prompt ]]]]
]));

$response = curl_exec($ch);
if ($response === false) {
    echo json_encode(["status" => "error", "message" => curl_error($ch)]);
    curl_close($ch);
    exit;
}
curl_close($ch);

// Debug Gemini response (optional)
file_put_contents('debug_gemini.json', $response);

// Extract tips safely
$data = json_decode($response, true);
$tips = [];

if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
    $raw = $data['candidates'][0]['content']['parts'][0]['text'];
    $raw = preg_replace('/```(json)?/', '', $raw);
    $raw = trim($raw);

    $decodedTips = json_decode($raw, true);

    if (json_last_error() === JSON_ERROR_NONE && is_array($decodedTips)) {
        foreach ($decodedTips as $item) {
            if (isset($item['tip']) && isset($item['emoji'])) {
                $tips[] = [
                    'tip' => trim(remove_emojis($item['tip'])),
                    'emoji' => $item['emoji']
                ];
            }
        }
        $tips = array_slice($tips, 0, $tipCount);
    } else {
        $tips = [["tip" => "AI response invalid. Try again later.", "emoji" => "⚠️"]];
    }
} else {
    $tips = [["tip" => "No tips available.", "emoji" => "ℹ️"]];
}

// Return JSON
echo json_encode([
    "status"   => "success",
    "symptoms" => $symptoms,
    "phase"    => $current_phase,
    "tips"     => $tips
]);

$conn->close();
?>
