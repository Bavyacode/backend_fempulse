<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

include("includes/dbconnection.php");

// Debugging (remove in production)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

// Read JSON input
$input = json_decode(file_get_contents("php://input"), true);
$feedback = trim($input['feedback'] ?? '');
$userEmail = trim($input['email'] ?? '');

if (empty($feedback)) {
    echo json_encode(["status" => "error", "message" => "Feedback is empty"]);
    exit;
}

// --- 1. Store Feedback in Database ---
try {
    $stmt = $conn->prepare("INSERT INTO feedback (email, message, created_at) VALUES (?, ?, NOW())");
    $stmt->bind_param("ss", $userEmail, $feedback);
    $stmt->execute();
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "DB Error: " . $e->getMessage()]);
    exit;
}

// --- 2. Email Settings ---
$supportEmail = "fempulse.health@gmail.com";
$gmailUser    = "fempulse.health@gmail.com";
$gmailPass    = "lhkappulxogwahmu" ;// 🔒 Use Gmail App Password

// --- 3. Send Notification to Support ---
$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = $gmailUser;
    $mail->Password   = $gmailPass;
    $mail->SMTPSecure = 'tls';
    $mail->Port       = 587;

    $mail->setFrom($supportEmail, 'FemPulse App');
    $mail->addAddress($supportEmail, 'FemPulse Support');

    $mail->isHTML(true);
    $mail->Subject = "New Feedback Received";
    $mail->Body    = nl2br("📩 Feedback:<br>$feedback<br><br>👤 User Email: " . ($userEmail ?: "Not provided"));

    $mail->send();

    // --- 4. Auto-Reply to User (if email provided) ---
    if (!empty($userEmail)) {
        $reply = new PHPMailer(true);
        $reply->isSMTP();
        $reply->Host       = 'smtp.gmail.com';
        $reply->SMTPAuth   = true;
        $reply->Username   = $gmailUser;
        $reply->Password   = $gmailPass;
        $reply->SMTPSecure = 'tls';
        $reply->Port       = 587;

        $reply->setFrom($supportEmail, 'FemPulse Team');
        $reply->addAddress($userEmail);

        $reply->isHTML(true);
        $reply->Subject = "Thank you for your feedback!";
        $reply->Body    = "Hello,<br><br>Thank you for submitting your feedback.<br>Our team will review it soon.<br><br>– FemPulse Team";

        $reply->send();
    }

    echo json_encode(["status" => "success", "message" => "Feedback saved & email sent"]);
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Mail Error: " . $mail->ErrorInfo]);
}
