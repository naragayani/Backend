<?php
// risk_assessment.php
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
if (!$user_id || !is_numeric($user_id) || intval($user_id) <= 0) {
    send_json(["status" => "error", "message" => "Valid user_id required"], 400);
}
$user_id = intval($user_id);

function calculateHRVFromBPM(array $bpmValues): ?float {
    $filtered = array_filter($bpmValues, fn($b) => $b >= 40 && $b <= 200);
    if (count($filtered) < 2) return null;
    $rr = array_map(fn($b) => 60000.0 / $b, array_values($filtered));
    $diffs = [];
    for ($i = 1, $n = count($rr); $i < $n; $i++) {
        $d = $rr[$i] - $rr[$i - 1];
        $diffs[] = $d * $d;
    }
    if (empty($diffs)) return null;
    return round(min(sqrt(array_sum($diffs) / count($diffs)), 150.0), 2);
}

try {
    $today = date('Y-m-d');

    // Fetch today's BPM readings
    $stmt = $conn->prepare("SELECT bpm FROM hr WHERE user_id=? AND DATE(created_at)=? ORDER BY created_at");
    if (!$stmt) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt->bind_param("is", $user_id, $today);
    $stmt->execute();
    $res = $stmt->get_result();
    $bpmValues = [];
    while ($r = $res->fetch_assoc()) $bpmValues[] = floatval($r['bpm']);
    $stmt->close();

    // If no readings today, return safe defaults instead of an error
    if (empty($bpmValues)) {
        send_json([
            "status" => "success",
            "date" => $today,
            "avg_bpm" => 0.0,
            "min_bpm" => 0,
            "max_bpm" => 0,
            "hrv_rmssd_ms" => null,
            "risk_score" => 0,
            "risk_level" => "Low",
            "factors" => ["No readings today"],
            "recommendations" => ["Take a heart rate measurement to get your risk assessment"]
        ]);
    }

    $avg_bpm = round(array_sum($bpmValues) / count($bpmValues), 1);
    $max_bpm = intval(max($bpmValues));
    $min_bpm = intval(min($bpmValues));
    $hrv = calculateHRVFromBPM($bpmValues);

    // Dynamic risk scoring
    $risk_score = 0;
    $factors = [];
    $reco = [];

    // Heart rate rules
    if ($avg_bpm >= 100) { $risk_score += 20; $factors[] = "Elevated HR"; $reco[] = "Cardio evaluation"; }
    elseif ($avg_bpm <= 50) { $risk_score += 15; $factors[] = "Very low HR"; $reco[] = "Consult provider"; }
    
    if ($max_bpm >= 150) { $risk_score += 10; $factors[] = "High peak HR"; $reco[] = "Monitor exertion"; }
    
    // HRV rules
    if ($hrv !== null && $hrv <= 30) { $risk_score += 8; $factors[] = "Low HRV"; $reco[] = "Stress reduction"; }
    
    // BP rules (check if we have BP data)
    $stmt_bp = $conn->prepare("SELECT systolic, diastolic FROM bp WHERE user_id=? ORDER BY recorded_at DESC LIMIT 1");
    if ($stmt_bp) {
        $stmt_bp->bind_param("i", $user_id);
        $stmt_bp->execute();
        if ($bp_row = $stmt_bp->get_result()->fetch_assoc()) {
            $systolic = (int)$bp_row['systolic'];
            if ($systolic >= 140) { $risk_score += 15; $factors[] = "High BP"; $reco[] = "BP monitoring"; }
            elseif ($systolic >= 130) { $risk_score += 8; $factors[] = "Elevated BP"; $reco[] = "Lifestyle changes"; }
        }
        $stmt_bp->close();
    }

    $risk_score = min(100, $risk_score);
    $risk_level = match (true) {
        $risk_score >= 40 => "High",
        $risk_score >= 20 => "Moderate",
        default => "Low"
    };
    if (empty($reco)) $reco = ["Maintain healthy lifestyle"];
    if (empty($factors)) $factors = ["Normal readings"];

    send_json([
        "status" => "success",
        "date" => $today,
        "avg_bpm" => $avg_bpm,
        "min_bpm" => $min_bpm,
        "max_bpm" => $max_bpm,
        "hrv_rmssd_ms" => $hrv,
        "risk_score" => $risk_score,
        "risk_level" => $risk_level,
        "factors" => $factors,
        "recommendations" => $reco
    ]);
} catch (Exception $e) {
    error_log("Risk assessment error: " . $e->getMessage());
    send_json(["status" => "error", "message" => "Risk assessment failed"], 500);
}
$conn->close();
