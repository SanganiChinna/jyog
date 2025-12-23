<?php
// php/config.php

// 1. HEADERS & CORS
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=UTF-8");

// Preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// 2. RAZORPAY CONFIG
// Ensure the 'razorpay-php' folder is in your ROOT directory (one level up from this file)
require_once __DIR__ . '/../razorpay-php/Razorpay.php';
use Razorpay\Api\Api;

$keyId = "rzp_live_RnD6SwVJ1IGm9U";
$keySecret = "laoskH6tIMu1y7s7lceGc90s";
$api = new Api($keyId, $keySecret);

// 3. SHIPROCKET CONFIG
define('SHIPROCKET_EMAIL', 'madihox322@besenica.com');
define('SHIPROCKET_PASSWORD', 'S7BJnSmjlq!hNb7do58YTCo8u#t$Vmwa');
define('SHIPROCKET_BASE', 'https://apiv2.shiprocket.in/v1/external');

// 4. DATABASE CONNECTION
$host = "localhost";
$user = "u494986775_jyothi";
$pass = "Jyothi@199699";
$db   = "u494986775_jyoglam";

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    http_response_code(500);
    die(json_encode(["error" => "Database Connection Failed: " . $conn->connect_error]));
}

// 5. HELPER FUNCTION
function getJsonInput() {
    return json_decode(file_get_contents("php://input"), true);
}
?>