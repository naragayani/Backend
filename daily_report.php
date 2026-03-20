<?php
// daily_report.php
require 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    send_json(["status" => "error", "message" => "Method not allowed"], 405);
}

$user_id = $_GET['user_id'] ?? null;
if (!$user_id || !is_numeric($user_id) || $user_id <= 0) {
    send_json(["status" => "error", "message" => "Valid user_id is required"], 400);
}
$user_id = intval($user_id);

function calculateHRVFromBPM($bpmValues) {
    if (count($bpmValues) < 2) return null;
    $rrs = [];
    foreach ($bpmValues as $bpm) if ($bpm > 0) $rrs[] = 60000 / $bpm;
    if (count($rrs) < 2) return null;
    $mean = array_sum($rrs) / count($rrs);
    $squaredDiffs = array_map(function($rr) use ($mean) { return pow($rr - $mean, 2); }, $rrs);
    return round(sqrt(array_sum($squaredDiffs) / (count($rrs) - 1)), 2);
}

function getRestingHeartRate($bpmValues) {
    if (empty($bpmValues)) return null;
    sort($bpmValues);
    $slice = array_slice($bpmValues, 0, max(1, intval(count($bpmValues) * 0.2)));
    return round(array_sum($slice) / count($slice), 1);
}

try {
    $today = date('Y-m-d');

    // Heart rate summary
    $stmt_hr = $conn->prepare("SELECT AVG(bpm) as avg_bpm, MIN(bpm) as min_bpm, MAX(bpm) as max_bpm FROM hr WHERE user_id=? AND DATE(created_at)=?");
    if (!$stmt_hr) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt_hr->bind_param("is", $user_id, $today);
    $stmt_hr->execute();
    $hr = $stmt_hr->get_result()->fetch_assoc();
    $stmt_hr->close();

    // All BPM values for HRV & resting HR
    $stmt_bpm = $conn->prepare("SELECT bpm FROM hr WHERE user_id=? AND DATE(created_at)=? ORDER BY created_at");
    if (!$stmt_bpm) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt_bpm->bind_param("is", $user_id, $today);
    $stmt_bpm->execute();
    $bpm_result = $stmt_bpm->get_result();
    $bpmValues = [];
    while ($row = $bpm_result->fetch_assoc()) $bpmValues[] = floatval($row['bpm']);
    $stmt_bpm->close();

    // Blood pressure summary
    $stmt_bp = $conn->prepare("SELECT AVG(systolic) as avg_systolic, AVG(diastolic) as avg_diastolic FROM bp WHERE user_id=? AND DATE(recorded_at)=?");
    if (!$stmt_bp) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt_bp->bind_param("is", $user_id, $today);
    $stmt_bp->execute();
    $bp = $stmt_bp->get_result()->fetch_assoc();
    $stmt_bp->close();

    // Measurement count
    $stmt_count = $conn->prepare("SELECT COUNT(*) as count FROM hr WHERE user_id=? AND DATE(created_at)=?");
    if (!$stmt_count) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt_count->bind_param("is", $user_id, $today);
    $stmt_count->execute();
    $countRes = $stmt_count->get_result()->fetch_assoc();
    $stmt_count->close();

    $hrv = calculateHRVFromBPM($bpmValues);
    $resting_hr = getRestingHeartRate($bpmValues);
    $measurement_count = intval($countRes['count'] ?? 0);

    send_json([
        "status" => "success",
        "weekly_summary" => [
            "avg_bpm" => round(floatval($hr['avg_bpm'] ?? 0), 1),
            "min_bpm" => intval($hr['min_bpm'] ?? 0),
            "max_bpm" => intval($hr['max_bpm'] ?? 0),
            "avg_bp_systolic" => intval(round(floatval($bp['avg_systolic'] ?? 0))),
            "avg_bp_diastolic" => intval(round(floatval($bp['avg_diastolic'] ?? 0))),
            "avg_hrv" => $hrv,
            "resting_heart_rate" => $resting_hr,
            "measurement_count" => $measurement_count
        ],
        "daily_readings" => [
            [
                "date" => $today,
                "avg_bpm" => round(floatval($hr['avg_bpm'] ?? 0), 1),
                "avg_systolic" => intval(round(floatval($bp['avg_systolic'] ?? 0))),
                "avg_diastolic" => intval(round(floatval($bp['avg_diastolic'] ?? 0))),
                "measurement_count" => $measurement_count,
                "hrv" => $hrv
            ]
        ]
    ]);
} catch (Exception $e) {
    error_log("Daily report error: " . $e->getMessage());
    send_json(["status" => "error", "message" => "Failed to generate report"], 500);
}
$conn->close();
