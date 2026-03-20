<?php
// monthly_report.php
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
    $filtered = array_filter($bpmValues, fn($b)=>$b>=40 && $b<=200);
    if (count($filtered) < 2) return null;
    $rrs = array_map(fn($b)=>60000/$b, array_values($filtered));
    $diffs = [];
    for ($i=1;$i<count($rrs);$i++) { $d = $rrs[$i]-$rrs[$i-1]; $diffs[] = $d*$d; }
    return round(min(sqrt(array_sum($diffs)/count($diffs)), 150), 2);
}

function getRestingHeartRate($bpmValues) {
    if (empty($bpmValues)) return null;
    $filtered = array_filter($bpmValues, fn($b)=>$b>=40 && $b<=200);
    if (empty($filtered)) return null;
    sort($filtered);
    $vals = array_values($filtered);
    $total = count($vals);
    // Take the lowest 20% but always at least 3 samples (or all if fewer than 3)
    // This prevents collapsing to a single value on small datasets
    $sliceCount = max(min(3, $total), intval($total * 0.2));
    $slice = array_slice($vals, 0, $sliceCount);
    return round(array_sum($slice) / count($slice), 1);
}

try {
    $month_start = date('Y-m-d', strtotime('-29 days'));
    $today = date('Y-m-d');

    // HR Summary
    $stmt_hr = $conn->prepare("SELECT AVG(bpm) as avg_bpm, MIN(bpm) as min_bpm, MAX(bpm) as max_bpm FROM hr 
                               WHERE user_id=? AND DATE(created_at) BETWEEN ? AND ? AND bpm BETWEEN 40 AND 200");
    if (!$stmt_hr) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt_hr->bind_param("iss", $user_id, $month_start, $today);
    $stmt_hr->execute();
    $hr = $stmt_hr->get_result()->fetch_assoc();
    $stmt_hr->close();

    // All BPMs for HRV + resting HR
    $stmt_bpm = $conn->prepare("SELECT bpm FROM hr WHERE user_id=? AND DATE(created_at) BETWEEN ? AND ? AND bpm BETWEEN 40 AND 200 ORDER BY created_at");
    if (!$stmt_bpm) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt_bpm->bind_param("iss", $user_id, $month_start, $today);
    $stmt_bpm->execute();
    $bpm_res = $stmt_bpm->get_result();
    $bpmValues = [];
    while ($row = $bpm_res->fetch_assoc()) $bpmValues[] = floatval($row['bpm']);
    $stmt_bpm->close();

    // BP Summary
    $stmt_bp = $conn->prepare("SELECT AVG(systolic) as avg_systolic, AVG(diastolic) as avg_diastolic FROM bp 
                               WHERE user_id=? AND DATE(recorded_at) BETWEEN ? AND ?");
    if (!$stmt_bp) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt_bp->bind_param("iss", $user_id, $month_start, $today);
    $stmt_bp->execute();
    $bp = $stmt_bp->get_result()->fetch_assoc();
    $stmt_bp->close();

    // Measurement count
    $stmt_count = $conn->prepare("SELECT COUNT(*) as count FROM hr WHERE user_id=? AND DATE(created_at) BETWEEN ? AND ?");
    if (!$stmt_count) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt_count->bind_param("iss", $user_id, $month_start, $today);
    $stmt_count->execute();
    $countRes = $stmt_count->get_result()->fetch_assoc();
    $stmt_count->close();

    // Daily readings for the month
    $stmt_daily = $conn->prepare("
        SELECT 
            DATE(h.created_at) as date,
            AVG(h.bpm) as avg_bpm,
            IFNULL(AVG(b.systolic), 0) as avg_systolic,
            IFNULL(AVG(b.diastolic), 0) as avg_diastolic,
            COUNT(h.id) as measurement_count,
            GROUP_CONCAT(h.bpm) as day_bpms
        FROM hr h
        LEFT JOIN bp b ON h.user_id = b.user_id AND DATE(h.created_at) = DATE(b.recorded_at)
        WHERE h.user_id = ? AND DATE(h.created_at) BETWEEN ? AND ?
        GROUP BY DATE(h.created_at)
        ORDER BY DATE(h.created_at)
    ");
    if (!$stmt_daily) send_json(["status" => "error", "message" => "DB error: " . $conn->error], 500);
    $stmt_daily->bind_param("iss", $user_id, $month_start, $today);
    $stmt_daily->execute();
    $daily_res = $stmt_daily->get_result();
    $daily_readings = [];
    while ($row = $daily_res->fetch_assoc()) {
        $dayBpms = array_map('floatval', explode(',', $row['day_bpms']));
        $daily_readings[] = [
            "date" => $row['date'],
            "avg_bpm" => round(floatval($row['avg_bpm'] ?? 0), 1),
            "avg_systolic" => intval(round(floatval($row['avg_systolic'] ?? 0))),
            "avg_diastolic" => intval(round(floatval($row['avg_diastolic'] ?? 0))),
            "measurement_count" => intval($row['measurement_count'] ?? 0),
            "hrv" => calculateHRVFromBPM($dayBpms)
        ];
    }
    $stmt_daily->close();

    // Dynamic Risk Assessment based on real data
    $avgBpm = floatval($hr['avg_bpm'] ?? 0);
    $avgSystolic = floatval($bp['avg_systolic'] ?? 0);
    $riskScore = 0;
    $factors = [];
    $reco = [];
    if ($avgBpm >= 100) { $riskScore += 20; $factors[] = "Elevated Heart Rate"; $reco[] = "Cardio evaluation recommended"; }
    elseif ($avgBpm > 0 && $avgBpm <= 50) { $riskScore += 15; $factors[] = "Low Heart Rate"; $reco[] = "Consult healthcare provider"; }
    if ($avgSystolic >= 140) { $riskScore += 20; $factors[] = "High Blood Pressure"; $reco[] = "BP monitoring recommended"; }
    elseif ($avgSystolic >= 130) { $riskScore += 10; $factors[] = "Elevated Blood Pressure"; $reco[] = "Lifestyle modifications suggested"; }
    if (empty($factors)) { $factors[] = "Normal Range"; $reco[] = "Maintain current healthy lifestyle"; }
    $riskLevel = $riskScore >= 40 ? "High" : ($riskScore >= 20 ? "Moderate" : "Low");

    $hrv = calculateHRVFromBPM($bpmValues);
    $resting_hr = getRestingHeartRate($bpmValues);

    send_json([
        "status" => "success",
        "weekly_summary" => [ // Key kept as weekly_summary for frontend parity
            "avg_bpm" => round(floatval($hr['avg_bpm'] ?? 0), 1),
            "min_bpm" => intval($hr['min_bpm'] ?? 0),
            "max_bpm" => intval($hr['max_bpm'] ?? 0),
            "avg_bp_systolic" => intval(round(floatval($bp['avg_systolic'] ?? 0))),
            "avg_bp_diastolic" => intval(round(floatval($bp['avg_diastolic'] ?? 0))),
            "avg_hrv" => $hrv,
            "resting_heart_rate" => $resting_hr,
            "measurement_count" => intval($countRes['count'] ?? 0),
            "period" => "monthly"
        ],
        "daily_readings" => $daily_readings,
        "risk_assessment" => [
            "riskLevel" => $riskLevel,
            "riskScore" => $riskScore,
            "factors" => $factors,
            "recommendations" => $reco
        ]
    ]);
} catch (Exception $e) {
    error_log("Monthly report error: " . $e->getMessage());
    send_json(["status" => "error", "message" => "Report failed: " . $e->getMessage()], 500);
}
$conn->close();