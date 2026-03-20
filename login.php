<?php
// login.php
require 'config.php'; // Includes ob_start() and send_json

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

ini_set('log_errors', 1);
error_reporting(E_ALL);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

$rawInput = file_get_contents("php://input");
$input = json_decode($rawInput, true);

if (!$input || !isset($input['emailOrPhone']) || !isset($input['password'])) {
    send_json(["status" => "error", "message" => "Email/phone and password required"], 400);
}

$emailOrPhone = trim($input['emailOrPhone']);
$password = trim($input['password']);

// Determine if input is email or phone
$isEmail = filter_var($emailOrPhone, FILTER_VALIDATE_EMAIL);
$email = $isEmail ? $emailOrPhone : null;
$phone = !$isEmail ? $emailOrPhone : null;

// Fetch user by email or phone
$sql = "SELECT id, name, email, phone, age, sex, height, profile_picture, password FROM users WHERE email = ? OR phone = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    send_json(["status"=>"error","message"=>"SQL Prepare Failed: ".$conn->error], 500);
}

$stmt->bind_param("ss", $email, $phone);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    if ($password === $row['password']) {
        unset($row['password']);
        
        $response = [
            "status" => "success",
            "message" => "Login successful",
            "user_id" => (int)$row['id'],
            "user_data" => [
                "id" => (int)$row['id'],
                "name" => $row['name'] ?: "CoreCare User",
                "email" => $row['email'] ?: "",
                "phone" => $row['phone'] ?: "",
                "age" => isset($row['age']) ? (int)$row['age'] : 0,
                "gender" => $row['sex'] ?: "Other",
                "height" => isset($row['height']) ? (float)$row['height'] : 0.0,
                "avatar" => $row['profile_picture'] ?: ""
            ]
        ];
        
        error_log("Login Successful for: " . $emailOrPhone);
        send_json($response);
    } else {
        send_json(["status" => "error", "message" => "Invalid password"], 401);
    }
} else {
    // Return 200 with error status instead of 404
    send_json(["status" => "error", "message" => "User not found"]);
}

$stmt->close();
$conn->close();
