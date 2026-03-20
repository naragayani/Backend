<?php
// delete_account.php
require 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Retrofit might send user_id as a query param or in the body depending on the call
// ApiClient.kt uses @Query("user_id") for deleteAccount
$userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

if ($userId <= 0) {
    // Try to get from body as fallback
    $data = json_decode(file_get_contents('php://input'), true);
    $userId = isset($data['user_id']) ? intval($data['user_id']) : 0;
}

if ($userId <= 0) {
    send_json(["status" => "error", "message" => "Valid user_id is required"], 400);
}

try {
    // Audit log
    error_log("Delete account requested for user ID: $userId");

    // Begin transaction
    $conn->autocommit(false);

    // Delete related records first to avoid foreign key issues (if any)
    $tables = ['hr', 'bp', 'bmi'];
    foreach ($tables as $table) {
        $stmt = $conn->prepare("DELETE FROM $table WHERE user_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
        }
    }

    // Finally delete the user
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected > 0) {
            $conn->commit();
            send_json(["status" => "success", "message" => "Account and all associated data deleted successfully"]);
        } else {
            $conn->rollback();
            send_json(["status" => "error", "message" => "User not found or already deleted"], 404);
        }
    } else {
        $conn->rollback();
        send_json(["status" => "error", "message" => "Database error during deletion"], 500);
    }

} catch (Exception $e) {
    if (isset($conn)) $conn->rollback();
    error_log("Deletion error: " . $e->getMessage());
    send_json(["status" => "error", "message" => "Server error during account deletion"], 500);
} finally {
    if (isset($conn)) {
        $conn->autocommit(true);
        $conn->close();
    }
}
