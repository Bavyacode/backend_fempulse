<?php
header('Content-Type: application/json');
include("includes/dbconnection.php");
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ✅ Allow only POST requests
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

 $data = json_decode(file_get_contents("php://input"));

if (
 isset($data->username) &&
 isset($data->email) &&
 isset($data->password) &&
 isset($data->age)
 ) {
 $username = $data->username;
 $email = $data->email;
 $password = password_hash($data->password, PASSWORD_BCRYPT);
 $age = $data->age;
 if ($age < 10 || $age > 55) {
 echo json_encode(["success" => false, "message" => "Age must be between 10 and 55."]);
 exit();
}
 $check = $conn->prepare("SELECT * FROM users WHERE email = ?");
 $check->bind_param("s", $email);
 $check->execute();
 $result = $check->get_result();

 if ($result->num_rows > 0) {
 echo json_encode(["success" => false, "message" => "Email already registered."]);
 } else {
 $stmt = $conn->prepare("INSERT INTO users (username, email, password, age) VALUES (?, ?, ?, ?)");
 $stmt->bind_param("sssi", $username, $email, $password, $age);

if ($stmt->execute()) {
 $user_id = $stmt->insert_id;
echo json_encode([
 "success" => true,
"message" => "User registered successfully.",
 "user_id" => $user_id
 ]);
 } else {
 echo json_encode(["success" => false, "message" => "Registration failed."]);
 }

 $stmt->close();
 }
 } else {
 echo json_encode(["success" => false, "message" => "All fields are required."]);
 }

 $conn->close();

} else {
 http_response_code(405); // Method Not Allowed
 echo json_encode(["success" => false, "message" => "Method not allowed"]);
}
?>
