<?php
// heartbeat.php
require 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $userId = intval($_GET['user_id'] ?? 1);
    $type = $_GET['type'] ?? 'latest';
    try {
        if ($type === 'history') {
            $stmt = $conn->prepare("SELECT id, bpm, category, created_at, created_at as timestamp, created_at as recorded_at FROM hr WHERE user_id = ? ORDER BY created_at DESC");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            $result = [];
            while ($row = $res->fetch_assoc()) {
                $result[] = $row;
            }
            send_json(["status" => "success", "data" => $result, "records" => $result]);
        } else {
            $stmt = $conn->prepare("SELECT id, bpm, category, created_at FROM hr WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $latest = $stmt->get_result()->fetch_assoc();
            if ($latest) {
                send_json([
                    "status" => "success", 
                    "bpm" => (int)$latest['bpm'], 
                    "category" => $latest['category'], 
                    "timestamp" => $latest['created_at'],
                    "data" => [
                        "id" => (int)$latest['id'],
                        "bpm" => (int)$latest['bpm'],
                        "category" => $latest['category'],
                        "timestamp" => $latest['created_at']
                    ]
                ]);
            } else {
                send_json(["status" => "success", "bpm" => 0, "category" => "No category", "message" => "No measurements found", "data" => null]);
            }
        }
    } catch (Exception $e) {
        send_json(["status" => "error", "message" => "Database error: " . $e->getMessage()], 500);
    }
}

// Define category function at file scope to prevent duplicate-definition Fatal Errors
// on concurrent requests (which caused HTTP 500 when the function was inside the POST block)
function getBpmCategory($bpm) {
    if ($bpm < 60) return "Bradycardia";
    if ($bpm <= 100) return "Normal";
    if ($bpm <= 120) return "Elevated";
    return "Tachycardia";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true) ?: $_POST;
    
    $userId = intval($data['user_id'] ?? 0);
    $bpm = intval($data['bpm'] ?? 0);
    
    if ($userId <= 0) {
        send_json(["status" => "error", "message" => "Valid user_id required"], 400);
    }
    if ($bpm < 30 || $bpm > 220) {
        send_json(["status" => "error", "message" => "Valid BPM required (30-220)"], 400);
    }

    $category = getBpmCategory($bpm);
    try {
        $stmt = $conn->prepare("INSERT INTO hr (user_id, bpm, category) VALUES (?, ?, ?)");
        $stmt->bind_param("iis", $userId, $bpm, $category);
        if ($stmt->execute()) {
            $insertId = $conn->insert_id;
            $timestamp = date('Y-m-d H:i:s');
            send_json([
                "status" => "success", 
                "message" => "Heart rate saved successfully",
                "bpm" => (int)$bpm, 
                "category" => $category, 
                "timestamp" => $timestamp,
                "data" => [
                    "id" => $insertId,
                    "user_id" => $userId,
                    "bpm" => (int)$bpm,
                    "category" => $category,
                    "timestamp" => $timestamp
                ]
            ]);
        } else {
            send_json(["status" => "error", "message" => "Store failed: " . $conn->error], 500);
        }
    } catch (Exception $e) {
        send_json(["status" => "error", "message" => "Database error: " . $e->getMessage()], 500);
    }
}

send_json(["status" => "error", "message" => "Method not allowed"], 405);
