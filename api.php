<?php
// api.php - Traffic Controller

// 1. Load Config & Helpers from the new folder
// These paths work because api.php is in the root, so it looks into 'php/'
require_once 'php/config.php';
require_once 'php/shiprocket_func.php';

// 2. Get Request Params
$route = $_GET['route'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$id = $_GET['id'] ?? null;

// 3. Route Traffic to the correct file
switch ($route) {
    case 'products':
        require 'php/products.php';
        break;
        
    case 'orders':
        require 'php/orders.php';
        break;
        
    case 'hero':
    case 'videos':
        require 'php/content.php';
        break;
        
    case 'login':
    case 'password':
        require 'php/auth.php';
        break;
        
    case 'shiprocket':
        require 'php/shiprocket_api.php';
        break;


    case 'coupons':
        require 'php/coupons.php';
        break;
        
    default:
        // If the route isn't found, return an error
        echo json_encode(["error" => "Invalid Route"]);
        break;
}

// Close the connection established in config.php
$conn->close();
?>