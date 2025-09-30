<?php
include "includes/dbconnection.php";

session_start();

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");

$data = json_decode(file_get_contents("php://input"), true);

if (isset($data['email']) && isset($data['password'])) {
    $email = trim($data['email']);
    $password = $data['password'];

    $stmt = $conn->prepare("SELECT id,username, password FROM users WHERE email = ?");
    $stmt->bind_param("s", $email); 
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows === 1) {
        $stmt->bind_result($userId, $username, $hashedPassword);
        $stmt->fetch();

        if (password_verify($password, $hashedPassword)) {
            // Set session variables
            $_SESSION['user_id'] = $userId;
            $_SESSION['email'] = $email;
            $_SESSION['logged_in'] = true;

            echo json_encode([
                "status" => "success",
                "message" => "Login successful",
                "user_id" => $userId,
                "email" => $email,
                "username" => $username
            ]);
        } else {
            echo json_encode(["status" => "error", "message" => "Incorrect password"]);
        }
    } else {
        echo json_encode(["status" => "error", "message" => "User not found"]);
    }

    $stmt->close();
} else {
    echo json_encode(["status" => "error", "message" => "Missing email or password"]);
}

$conn->close();
?>
