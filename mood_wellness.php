<?php
// mood_wellness.php
require 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $userId = intval($_GET['user_id'] ?? 0);
    if ($userId <= 0) send_json(["status" => "error", "message" => "Invalid user_id"], 400);

    $stmt = $conn->prepare("SELECT latest_mood, latest_symptoms, latest_heart_rate, latest_context_note, mood_updated_at FROM users WHERE id = ?");
    if (!$stmt) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $latest = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($latest && $latest['latest_mood']) {
        send_json([
            "status" => "success",
            "mood" => $latest['latest_mood'],
            "symptoms" => $latest['latest_symptoms'] ? explode(',', $latest['latest_symptoms']) : [],
            "heart_rate" => (int)($latest['latest_heart_rate'] ?? 0),
            "context_note" => $latest['latest_context_note'] ?? "",
            "timestamp" => $latest['mood_updated_at']
        ]);
    } else {
        send_json([
            "status" => "success",
            "mood" => "neutral",
            "symptoms" => [],
            "heart_rate" => 0,
            "context_note" => "",
            "timestamp" => null,
            "message" => "No mood data recorded yet"
        ]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!$data) send_json(["status" => "error", "message" => "Invalid JSON body"], 400);

    $userId = intval($data['user_id'] ?? 0);
    if ($userId <= 0) send_json(["status" => "error", "message" => "Invalid user_id"], 400);

    $mood = $data['mood'] ?? null;
    if (!$mood) send_json(["status" => "error", "message" => "Mood required"], 400);

    $symptomsString = is_array($data['symptoms'] ?? null) ? implode(',', $data['symptoms']) : '';
    $heartRate = intval($data['heart_rate'] ?? 0);
    $contextNote = $data['context_note'] ?? '';

    $stmt = $conn->prepare("UPDATE users SET latest_mood = ?, latest_symptoms = ?, latest_heart_rate = ?, latest_context_note = ?, mood_updated_at = NOW() WHERE id = ?");
    if (!$stmt) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt->bind_param("ssisi", $mood, $symptomsString, $heartRate, $contextNote, $userId);
    
    if ($stmt->execute()) {
        if ($stmt->affected_rows === 0) {
            send_json(["status" => "error", "message" => "User not found"], 404);
        }
        send_json([
            "status" => "success",
            "message" => "Mood updated successfully",
            "mood" => $mood,
            "timestamp" => date('Y-m-d H:i:s')
        ]);
    } else {
        send_json(["status" => "error", "message" => "Update failed: " . $stmt->error], 500);
    }
    $stmt->close();
}

send_json(["status" => "error", "message" => "Method not allowed"], 405);
