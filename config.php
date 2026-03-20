<?php
// config.php
$servername = "127.0.0.1"; // Use 127.0.0.1 instead of localhost to force TCP connection
$username = "root";         // Default XAMPP username
$password = "";             // Default XAMPP password is empty
$dbname = "corecare";       // Make sure this database exists
$port = 3306;               // MySQL default port (was incorrectly set to 80)

// Start output buffering to catch any accidental whitespace or warnings
ob_start();

// Disable mysqli theoretical exceptions - we'll handle errors manually
mysqli_report(MYSQLI_REPORT_OFF);

// Helper function to send clean JSON response
function send_json($data, $code = 200) {
    if (ob_get_length()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Create connection with port specification
$conn = new mysqli($servername, $username, $password, $dbname, $port);

// Check connection
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    send_json([
        "status" => "error", 
        "message" => "Database connection failed: " . $conn->connect_error
    ], 500);
}

// Set charset to handle UTF-8 characters properly
$conn->set_charset("utf8mb4");

// Disable direct error display to prevent breaking JSON output
// Errors will still be recorded in the PHP error log
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Log successful connection for debugging
error_log("Database connection successful");
