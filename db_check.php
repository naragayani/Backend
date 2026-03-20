<?php
require 'config.php';

$tables = ['users', 'hr', 'bp', 'bmi'];
$report = [];

foreach ($tables as $table) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    if ($result->num_rows > 0) {
        $columns = [];
        $colResult = $conn->query("DESCRIBE $table");
        while ($col = $colResult->fetch_assoc()) {
            $columns[] = $col['Field'] . " (" . $col['Type'] . ")";
        }
        $report[$table] = [
            "exists" => true,
            "columns" => $columns
        ];
    } else {
        $report[$table] = [
            "exists" => false
        ];
    }
}

send_json([
    "status" => "success",
    "database" => $dbname,
    "report" => $report
]);
