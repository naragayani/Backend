<?php
// weight.php
require 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
    if ($userId <= 0) send_json(["status" => "error", "message" => "Valid user_id required"], 400);

    $stmt = $conn->prepare("SELECT weight, height, bmi, bmi_category, recorded_at FROM bmi WHERE user_id = ? ORDER BY recorded_at DESC LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        send_json(["status" => "success", "data" => [
            "user_id" => (int)$userId, "weight" => (float)$row['weight'], "height" => (float)$row['height'],
            "bmi" => (float)$row['bmi'], "category" => $row['bmi_category'] ?? "Unknown", "recorded_at" => $row['recorded_at']
        ]]);
    } else {
        // Return 200 with null data instead of 404
        send_json(["status" => "success", "data" => null, "message" => "No record found"]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents("php://input"), true) ?: $_POST;
    $userId = intval($input['user_id'] ?? 0);
    $weight = floatval($input['weight'] ?? 0);
    $height = floatval($input['height'] ?? 0);
    if ($userId <= 0 || $weight <= 0 || $height <= 0) send_json(["status" => "error", "message" => "Valid data required"], 400);

    $bmi = round($weight / pow($height/100, 2), 1);
    // Must match DB enum exactly: 'Underweight','Normal','Overweight','Obese'
    if ($bmi < 18.5) $category = "Underweight";
    elseif ($bmi < 25) $category = "Normal";
    elseif ($bmi < 30) $category = "Overweight";
    else $category = "Obese";

    $stmt = $conn->prepare("INSERT INTO bmi (user_id, weight, height, bmi, bmi_category) VALUES (?, ?, ?, ?, ?)");
    if (!$stmt) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt->bind_param("iddds", $userId, $weight, $height, $bmi, $category);
    if ($stmt->execute()) {
        send_json(["status" => "success", "message" => "Saved", "data" => ["bmi" => $bmi, "category" => $category]]);
    } else {
        send_json(["status" => "error", "message" => "Save failed: " . $stmt->error], 500);
    }
}

send_json(["status" => "error", "message" => "Method not allowed"], 405);