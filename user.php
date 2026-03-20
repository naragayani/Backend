<?php
// user.php
require 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $userId = intval($_GET['user_id'] ?? 0);
    if ($userId <= 0) send_json(["status" => "error", "message" => "Invalid user_id"], 400);

    $stmt = $conn->prepare("SELECT id as user_id, name, age, sex, height, phone, email, profile_picture FROM users WHERE id=?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    if ($row = $stmt->get_result()->fetch_assoc()) {
        send_json(["status" => "success", "data" => $row]);
    } else {
        // Return 200 with null data instead of 404 to avoid app thinking there is a network error
        send_json(["status" => "success", "data" => null, "message" => "Not found"]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $userId = intval($data['user_id'] ?? 0);
    if ($userId <= 0) send_json(["status" => "error", "message" => "Invalid user_id"], 400);

    $stmt = $conn->prepare("UPDATE users SET name=?, age=?, sex=?, height=?, phone=?, email=?, profile_picture=? WHERE id=?");
    $stmt->bind_param("sisssssi", $data['name'], $data['age'], $data['sex'], $data['height'], $data['phone'], $data['email'], $data['profile_picture'], $userId);
    if ($stmt->execute()) {
        send_json(["status" => "success", "message" => "Updated"]);
    } else {
        send_json(["status" => "error", "message" => "Update failed"], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $data = json_decode(file_get_contents('php://input'), true);
    $userId = intval($data['user_id'] ?? 0);
    if ($userId <= 0) send_json(["status" => "error", "message" => "Invalid user_id"], 400);
    $stmt = $conn->prepare("DELETE FROM users WHERE id=?");
    $stmt->bind_param("i", $userId);
    if ($stmt->execute()) {
        send_json(["status" => "success", "message" => "Deleted"]);
    } else {
        send_json(["status" => "error", "message" => "Delete failed"], 500);
    }
}

send_json(["status" => "error", "message" => "Method not allowed"], 405);
