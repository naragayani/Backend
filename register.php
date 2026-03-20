<?php
// register.php
require 'config.php'; // Includes ob_start() and send_json

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

ini_set('log_errors', 1);
error_reporting(E_ALL);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$rawInput = file_get_contents("php://input");
$input = json_decode($rawInput, true);

if (!$input) {
    error_log("Register: Failed to decode JSON input: " . $rawInput);
    send_json(["status" => "error", "message" => "Invalid JSON format"], 400);
}

if (!isset($input['emailOrPhone']) || !isset($input['password'])) {
    send_json(["status" => "error", "message" => "Email/phone and password required"], 400);
}

$emailOrPhone = trim($input['emailOrPhone']);
$password = trim($input['password']);
$name = trim($input['name'] ?? '');
$age = isset($input['age']) ? intval($input['age']) : null;
$height = isset($input['height']) ? floatval($input['height']) : null;

if (empty($emailOrPhone) || empty($password)) {
    send_json(["status" => "error", "message" => "Empty fields provided"], 400);
}

// Password strength matching Kotlin validation
if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^\da-zA-Z]).{8,}$/', $password)) {
    send_json(["status" => "error", "message" => "Password must be at least 8 characters with upper, lower, number, and symbol"], 400);
}

$isEmail = filter_var($emailOrPhone, FILTER_VALIDATE_EMAIL);
$email = $isEmail ? $emailOrPhone : null;
$phone = !$isEmail ? $emailOrPhone : null;

error_log("Registration attempt for: " . ($email ?? $phone) . " (isEmail: " . ($isEmail ? 'yes' : 'no') . ")");

// Check if user already exists
$checkSql = "SELECT id FROM users WHERE email = ? OR phone = ?";
$stmt = $conn->prepare($checkSql);
if (!$stmt) {
    send_json(["status" => "error", "message" => "DB Prepare Error: " . $conn->error], 500);
}

$stmt->bind_param("ss", $email, $phone);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $existing = $result->fetch_assoc();
    error_log("Registration Conflict: User already exists with ID: " . $existing['id']);
    send_json([
        "status" => "error", 
        "message" => "User with this email or phone already exists",
        "user_id" => (int)$existing['id']
    ], 409);
}
$stmt->close();

// Insert new user
$insertSql = "INSERT INTO users (email, phone, password, name, age, height, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW())";
$stmt = $conn->prepare($insertSql);
if (!$stmt) {
    send_json(["status" => "error", "message" => "Insert Prepare Error: " . $conn->error], 500);
}

$stmt->bind_param("ssssid", $email, $phone, $password, $name, $age, $height);

if ($stmt->execute()) {
    $userId = $conn->insert_id;
    error_log("User registered successfully: ID=$userId");
    send_json([
        "status" => "success",
        "message" => "User registered successfully",
        "user_id" => (int)$userId
    ]);
} else {
    error_log("User insert failed: " . $stmt->error);
    send_json(["status" => "error", "message" => "Registration fail: " . $stmt->error], 500);
}

$stmt->close();
$conn->close();