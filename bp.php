<?php
// bp.php
require 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Manual BP calculation with step-by-step process
function manualCalculateBPFromBpm($bpm, $userId = null) {
    // Step 1: Validate and clamp heart rate
    $original_bpm = $bpm;
    $bpm = max(40, min(180, $bpm));
    
    $steps = [];
    $steps[] = "Step 1: Heart rate validation - Input: {$original_bpm} BPM, Clamped: {$bpm} BPM";
    
    // Step 2: Determine base physiological state
    $resting_hr = 70;
    $base_systolic = 120;
    $base_diastolic = 80;
    
    $steps[] = "Step 2: Base values - Resting HR: {$resting_hr}, Base BP: {$base_systolic}/{$base_diastolic}";
    
    // Step 3: Calculate HR deviation and physiological response
    $hr_deviation = $bpm - $resting_hr;
    $steps[] = "Step 3: HR deviation from resting = {$hr_deviation} BPM";
    
    // Step 4: Manual calculation based on physiological principles
    if ($bpm < 50) {
        $systolic_adjustment = -25 + ($bpm - 40) * 0.5;
        $diastolic_adjustment = -15 + ($bpm - 40) * 0.3;
        $condition = "Severe Bradycardia";
        $steps[] = "Step 4a: Severe bradycardia detected";
    } elseif ($bpm < 60) {
        $systolic_adjustment = -15 + ($bpm - 50) * 1.0;
        $diastolic_adjustment = -10 + ($bpm - 50) * 0.5;
        $condition = "Mild Bradycardia";
        $steps[] = "Step 4b: Mild bradycardia";
    } elseif ($bpm <= 100) {
        $systolic_adjustment = $hr_deviation * 0.4;
        $diastolic_adjustment = $hr_deviation * 0.2;
        $condition = "Normal Range";
        $steps[] = "Step 4c: Normal HR range";
    } elseif ($bpm <= 120) {
        $excess_hr = $bpm - 100;
        $systolic_adjustment = 12 + ($excess_hr * 0.8);
        $diastolic_adjustment = 4 + ($excess_hr * 0.4);
        $condition = "Mild Tachycardia";
        $steps[] = "Step 4d: Mild tachycardia";
    } elseif ($bpm <= 150) {
        $excess_hr = $bpm - 100;
        $systolic_adjustment = 16 + ($excess_hr * 0.6);
        $diastolic_adjustment = 8 + ($excess_hr * 0.3);
        $condition = "Moderate Tachycardia";
        $steps[] = "Step 4e: Moderate tachycardia";
    } else {
        $excess_hr = $bpm - 100;
        $systolic_adjustment = 20 + ($excess_hr * 0.4);
        $diastolic_adjustment = 10 + ($excess_hr * 0.2);
        $condition = "Severe Tachycardia";
        $steps[] = "Step 4f: Severe tachycardia";
    }
    
    $calculated_systolic = $base_systolic + $systolic_adjustment;
    $calculated_diastolic = $base_diastolic + $diastolic_adjustment;
    
    $final_systolic = max(85, min(200, round($calculated_systolic)));
    $final_diastolic = max(50, min(130, round($calculated_diastolic)));
    
    if ($final_diastolic >= $final_systolic) {
        $final_diastolic = $final_systolic - 20;
    }
    
    $pulse_pressure = $final_systolic - $final_diastolic;
    $mean_arterial_pressure = round($final_diastolic + ($pulse_pressure / 3));
    
    if ($bpm >= 60 && $bpm <= 100) $confidence = 0.95;
    elseif ($bpm >= 50 && $bpm <= 120) $confidence = 0.85;
    elseif ($bpm >= 40 && $bpm <= 150) $confidence = 0.75;
    else $confidence = 0.60;
    
    return [
        'systolic' => $final_systolic,
        'diastolic' => $final_diastolic,
        'pulse_pressure' => $pulse_pressure,
        'mean_arterial_pressure' => $mean_arterial_pressure,
        'confidence' => $confidence,
        'physiological_condition' => $condition,
        'calculation_steps' => $steps
    ];
}

function getBpCategoryDetailed($systolic, $diastolic) {
    if ($systolic < 120 && $diastolic < 80) {
        return ['category' => 'Normal', 'risk_score' => 0.1, 'recommendation' => 'Maintain healthy lifestyle.'];
    } elseif ($systolic >= 120 && $systolic <= 129 && $diastolic < 80) {
        return ['category' => 'Elevated', 'risk_score' => 0.25, 'recommendation' => 'Lifestyle modifications.'];
    } elseif (($systolic >= 130 && $systolic <= 139) || ($diastolic >= 80 && $diastolic <= 89)) {
        return ['category' => 'Hypertension Stage 1', 'risk_score' => 0.4, 'recommendation' => 'Lifestyle changes and monitoring.'];
    } elseif ($systolic >= 140 || $diastolic >= 90) {
        if ($systolic > 180 || $diastolic > 120) {
            return ['category' => 'Hypertensive Crisis', 'risk_score' => 0.95, 'recommendation' => 'IMMEDIATE medical attention required.'];
        } else {
            return ['category' => 'Hypertension Stage 2', 'risk_score' => 0.7, 'recommendation' => 'Medical evaluation needed.'];
        }
    }
    return ['category' => 'Indeterminate', 'risk_score' => 0.5, 'recommendation' => 'Consult healthcare provider.'];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $userId = $_GET['user_id'] ?? null;
    if (!$userId || !is_numeric($userId)) {
        send_json(["status" => "error", "message" => "Valid user_id is required"], 400);
    }
    $sql = "SELECT bpm, created_at FROM hr WHERE user_id = ? ORDER BY created_at DESC LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) send_json(["status" => "error", "message" => "DB error"], 500);
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $bpm = 72; $data_source = 'baseline_estimation'; $measurement_time = null;
    } else {
        $row = $result->fetch_assoc(); $bpm = (int)$row['bpm']; $data_source = 'latest_measurement'; $measurement_time = $row['created_at'];
    }
    $bpData = manualCalculateBPFromBpm($bpm, $userId);
    $categoryInfo = getBpCategoryDetailed($bpData['systolic'], $bpData['diastolic']);
    send_json([
        "status" => "success",
        "data" => array_merge($bpData, [
            'category' => $categoryInfo['category'],
            'risk_score' => $categoryInfo['risk_score'],
            'recommendation' => $categoryInfo['recommendation'],
            'data_source' => $data_source,
            'measurement_time' => $measurement_time,
            'input_bpm' => $bpm
        ]),
        "disclaimer" => "⚠️ FOR EDUCATIONAL PURPOSES ONLY."
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $userId = intval($input['user_id'] ?? 0);
    
    if ($userId <= 0) {
        send_json(["status" => "error", "message" => "Valid user_id is required"], 400);
    }

    // Frontend might send systolic/diastolic directly OR we might need to calculate from BPM
    $systolic = isset($input['systolic']) ? intval($input['systolic']) : null;
    $diastolic = isset($input['diastolic']) ? intval($input['diastolic']) : null;
    $bpm = isset($input['bpm']) ? intval($input['bpm']) : null;

    if ($systolic !== null && $diastolic !== null) {
        // Direct storage from frontend
        $steps = ["Manual entry from device/frontend"];
    } elseif ($bpm !== null) {
        // Calculation from BPM
        $bpData = manualCalculateBPFromBpm($bpm, $userId);
        $systolic = $bpData['systolic'];
        $diastolic = $bpData['diastolic'];
        $steps = $bpData['calculation_steps'];
    } else {
        send_json(["status" => "error", "message" => "Either (systolic and diastolic) or (bpm) is required"], 400);
    }

    $categoryInfo = getBpCategoryDetailed($systolic, $diastolic);
    
    // Insert into 'bp' table
    $stmt = $conn->prepare("INSERT INTO bp (user_id, systolic, diastolic, category, recorded_at) VALUES (?, ?, ?, ?, NOW())");
    if (!$stmt) {
        send_json(["status" => "error", "message" => "DB Prepare failed: " . $conn->error], 500);
    }
    
    $stmt->bind_param("iiis", $userId, $systolic, $diastolic, $categoryInfo['category']);
    
    if ($stmt->execute()) {
        send_json([
            "status" => "success",
            "message" => "Blood pressure saved successfully",
            "data" => [
                "systolic" => $systolic,
                "diastolic" => $diastolic,
                "category" => $categoryInfo['category'],
                "risk_score" => $categoryInfo['risk_score'],
                "recommendation" => $categoryInfo['recommendation'],
                "recorded_at" => date('Y-m-d H:i:s')
            ]
        ]);
    } else {
        send_json(["status" => "error", "message" => "Failed to save BP: " . $stmt->error], 500);
    }
    $stmt->close();
}

send_json(["status" => "error", "message" => "Method not allowed"], 405);
