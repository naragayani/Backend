<?php
// forgot.php
require 'config.php'; // Includes ob_start() and send_json

header("Content-Type: application/json");
ini_set('log_errors', 1);
error_reporting(E_ALL);

$rawInput = file_get_contents("php://input");
$input = json_decode($rawInput, true);

if (!$input) {
    error_log("Failed to decode JSON input: " . $rawInput);
}

$response = ['status' => 'error', 'message' => 'Invalid request data'];

if (isset($input['emailOrPhone'])) {
    $emailOrPhone    = trim($input['emailOrPhone']);
    $newPassword     = isset($input['new_password']) ? trim($input['new_password']) : "";
    $confirmPassword = isset($input['confirm_password']) ? trim($input['confirm_password']) : "";

    // Check if user exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? OR phone = ?");
    if ($stmt) {
        $stmt->bind_param("ss", $emailOrPhone, $emailOrPhone);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            $response = ['status' => 'error', 'message' => 'User with this email or phone not found'];
            send_json($response, 404);
        } else {
            // CASE 1: Verification only
            if (empty($newPassword) && empty($confirmPassword)) {
                $response = ['status' => 'success', 'message' => 'User verified. Please enter your new password.'];
                send_json($response);
            } else {
                // CASE 2: Actual Reset
                if ($newPassword !== $confirmPassword) {
                    $response = ['status' => 'error', 'message' => 'Passwords do not match'];
                    send_json($response, 400);
                } elseif (strlen($newPassword) < 8) {
                    $response = ['status' => 'error', 'message' => 'Password must be at least 8 characters'];
                    send_json($response, 400);
                } else {
                    $user = $result->fetch_assoc();
                    $userId = $user['id'];

                    $update = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                    if ($update) {
                        $update->bind_param("si", $newPassword, $userId);
                        if ($update->execute()) {
                            $response = ['status' => 'success', 'message' => 'Password updated successfully'];
                            send_json($response);
                        } else {
                            $response = ['status' => 'error', 'message' => 'Failed to update database'];
                            send_json($response, 500);
                        }
                        $update->close();
                    } else {
                        send_json(['status' => 'error', 'message' => 'Database prepare failed'], 500);
                    }
                }
            }
        }
        $stmt->close();
    } else {
        send_json(['status' => 'error', 'message' => 'Database query failed'], 500);
    }
} else {
    send_json(['status' => 'error', 'message' => 'Email or phone required'], 400);
}

$conn->close();
