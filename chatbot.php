<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

$apiKey = "AIzaSyDyeCdtPTO7v5Ps9IKog7618e6CDlSksSc"; 
$model  = "gemma-3-4b-it";

$input = json_decode(file_get_contents("php://input"), true);
$userMessage = $input['message'] ?? '';

if (!$userMessage) {
    echo json_encode(["status"=>"error","message"=>"Message is required"]);
    exit;
}

// 🔹 Force the model to be short & precise
$prompt = "Give a clear and important response. Do NOT include any URLs, links, or references. Question: " . $userMessage;

$url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

$data = ["contents"=>[["parts"=>[["text"=>$prompt]]]]];

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($data)
]);
$response = curl_exec($ch);
curl_close($ch);

$res  = json_decode($response, true);
$text = $res["candidates"][0]["content"]["parts"][0]["text"] ?? "No reply";

// 🧹 Clean unwanted markdown
$cleaned = preg_replace('/[*#`]/', '', $text);     // remove *, #, `
$cleaned = preg_replace('/\d+\./', '', $cleaned);  // remove "1.", "2."
$cleaned = preg_replace('/\s+/', ' ', $cleaned);   // collapse extra spaces

// 🚫 Remove any URLs (http, https, www, domain.tld etc.)
$cleaned = preg_replace('/https?:\/\/\S+|www\.\S+|\b[a-z0-9.-]+\.[a-z]{2,}\b/i', '', $cleaned);

// Split into sentences for chat effect
$messages = preg_split('/(\. |\n)/', $cleaned, -1, PREG_SPLIT_NO_EMPTY);

echo json_encode(
    ["status"=>"success","messages"=>$messages],
    JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
);
