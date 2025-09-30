<?php
header('Content-Type: application/json');
require 'includes/dbconnection.php';

// Read JSON body
$input = json_decode(file_get_contents("php://input"), true);
$user_id = $input['user_id'] ?? '';

if (empty($user_id)) {
    echo json_encode(["status" => "error", "message" => "Missing user_id"]);
    exit;
}

// 🔹 Fetch age of the user
$sql_user = "SELECT age FROM users WHERE id = ?";
$stmt = $conn->prepare($sql_user);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$userData = $result->fetch_assoc();
$stmt->close();

$age = $userData['age'] ?? 20; // default
$is_student = ($age >= 13 && $age <= 22); // student check (not stored in table)

// 🔹 Fetch today’s logged symptoms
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

// 🔹 Fetch current phase from manualphases
$sql_phase = "SELECT response_json FROM cycle_phase_log 
              WHERE user_id = ? 
              ORDER BY created_at DESC LIMIT 1";
$stmt = $conn->prepare($sql_phase);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$phaseData = $result->fetch_assoc();
$stmt->close();

// Fallback if no phase available
$current_phase = $phaseData['current_phase'] ?? "Unknown";

// 🔹 Prepare Gemini prompt
$api_key = "AIzaSyDyeCdtPTO7v5Ps9IKog7618e6CDlSksSc"; // Replace with your key
$model = "gemma-3-4b-it";

$prompt = "Generate 5 self-care tips for each of the following categories:
1. Period & Comfort
2. Energy & Focus
3. Mood & Emotions
4. Nutrition & Cravings
5. Explore All Tips

Consider:
- Age: $age
- Student: " . ($is_student ? "Yes" : "No") . "
- Current Phase: $current_phase
- Symptoms: " . (!empty($symptoms) ? implode(', ', $symptoms) : "None") . "

Format response as JSON:
{
  'Period & Comfort': [ ...5 tips... ],
  'Energy & Focus': [ ...5 tips... ],
  'Mood & Emotions': [ ...5 tips... ],
  'Nutrition & Cravings': [ ...5 tips... ],
  'Explore All Tips': [ ...5 tips... ]
}";

// 🔹 Call Gemini API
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

$data = json_decode($response, true);

// 🔹 Extract AI output
$tips = [];
if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
    $raw = $data['candidates'][0]['content']['parts'][0]['text'];
    $raw = preg_replace('/```(json)?/', '', $raw);
    $raw = trim($raw);

    $decodedTips = json_decode($raw, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decodedTips)) {
        $tips = $decodedTips;

        // ✅ Build "Explore All Tips" as union of other categories
        $allTips = [];
        foreach (["Period & Comfort", "Energy & Focus", "Mood & Emotions", "Nutrition & Cravings"] as $cat) {
            if (isset($tips[$cat]) && is_array($tips[$cat])) {
                $allTips = array_merge($allTips, $tips[$cat]);
            }
        }
        $tips["Explore All Tips"] = $allTips;
    } else {
        $tips = ["message" => "AI response invalid. Try again later."];
    }
} else {
    $tips = ["message" => "No tips available."];
}

// 🔹 Return JSON (always full structure)
echo json_encode([
    "status"   => "success",
    "age"      => $age,
    "is_student" => $is_student,
    "symptoms" => $symptoms,  // will be [] if none
    "phase"    => $current_phase,
    "tips"     => $tips
]);

$conn->close();
?>
