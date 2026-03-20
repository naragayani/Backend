<?php
// stress.php
require 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    send_json(["status" => "error", "message" => "Method not allowed"], 405);
}

$userId = intval($_GET['user_id'] ?? 0);
if ($userId <= 0) send_json(["status" => "error", "message" => "Invalid user_id"], 400);

try {
    $bpmValues = [];
    $systolic = null;
    $diastolic = null;

    // Fetch recent heart rate readings
    $stmt = $conn->prepare("SELECT bpm FROM hr WHERE user_id = ? ORDER BY created_at DESC LIMIT 30");
    if (!$stmt) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) $bpmValues[] = intval($row['bpm']);
    $stmt->close();

    // Fetch latest blood pressure
    $stmt = $conn->prepare("SELECT systolic, diastolic FROM bp WHERE user_id = ? ORDER BY recorded_at DESC LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        if ($row = $stmt->get_result()->fetch_assoc()) {
            $systolic = (int)$row['systolic'];
            $diastolic = (int)$row['diastolic'];
        }
        $stmt->close();
    }

    // Calculate stress
    $stress = 0;
    $category = "Low";
    if (count($bpmValues) > 0) {
        $curr = $bpmValues[0];
        $stress = $curr >= 120 ? 50 : ($curr >= 100 ? 35 : ($curr >= 80 ? 15 : 5));
        if ($systolic !== null && $systolic >= 140) $stress += 15;
        $stress = min(100, $stress);
        $category = $stress <= 25 ? "Low" : ($stress <= 55 ? "Moderate" : "High");
    }

    send_json([
        "status" => "success",
        "stress_percentage" => (double)$stress,
        "stress_category" => $category,
        "bpm" => $bpmValues[0] ?? null,
        "category" => $category,
        "systolic" => $systolic,
        "diastolic" => $diastolic
    ]);
} catch (Exception $e) {
    error_log("Stress calculation error: " . $e->getMessage());
    send_json(["status" => "error", "message" => "Stress calculation failed"], 500);
}