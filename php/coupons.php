<?php
// php/coupons.php

// 1. LIST ALL COUPONS
if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'list') {
    $result = $conn->query("SELECT * FROM coupons ORDER BY id DESC");
    if (!$result) {
        echo json_encode([]); // Return empty list on error
    } else {
        $out = [];
        while($row = $result->fetch_assoc()) $out[] = $row;
        echo json_encode($out);
    }
    exit();
}

// 2. ADD COUPON
if ($method === 'POST') {
    // Ensure helper function exists
    if (!function_exists('getJsonInput')) {
        echo json_encode(["error" => "Server Error: getJsonInput function missing in config.php"]);
        exit();
    }

    $data = getJsonInput();
    
    $code = strtoupper($data['code'] ?? '');
    $type = $data['type'] ?? 'flat';
    $value = $data['value'] ?? 0;
    $min_order = $data['min_order_amount'] ?? 0;

    if(empty($code) || empty($value)) {
        http_response_code(400);
        echo json_encode(["error" => "Code and Value are required"]);
        exit();
    }

    // Check if code exists
    $check = $conn->prepare("SELECT id FROM coupons WHERE code = ?");
    if (!$check) {
        // *** THIS IS LIKELY WHERE IT FAILS IF TABLE IS MISSING ***
        echo json_encode(["error" => "Database Error (Check): " . $conn->error]);
        exit();
    }
    
    $check->bind_param("s", $code);
    $check->execute();
    if($check->get_result()->num_rows > 0) {
        echo json_encode(["error" => "Coupon code already exists"]);
        exit();
    }

    // Insert new coupon
    $stmt = $conn->prepare("INSERT INTO coupons (code, type, value, min_order_amount, status) VALUES (?, ?, ?, ?, 'active')");
    
    if (!$stmt) {
        // *** OR HERE ***
        echo json_encode(["error" => "Database Error (Insert): " . $conn->error]);
        exit();
    }

    $stmt->bind_param("ssdd", $code, $type, $value, $min_order);

    if($stmt->execute()) echo json_encode(["message" => "Coupon Created"]);
    else echo json_encode(["error" => "Save Failed: " . $stmt->error]);
    exit();
}

// 3. DELETE COUPON
if ($method === 'DELETE' && $id) {
    $stmt = $conn->prepare("DELETE FROM coupons WHERE id = ?");
    if (!$stmt) {
        echo json_encode(["error" => "Database Error (Delete): " . $conn->error]);
        exit();
    }
    $stmt->bind_param("i", $id);
    if($stmt->execute()) echo json_encode(["message" => "Deleted"]);
    else echo json_encode(["error" => "Delete Failed: " . $stmt->error]);
    exit();
}

// 4. VERIFY COUPON (Checkout)
if ($method === 'GET' && isset($_GET['code'])) {
    $code = $_GET['code'] ?? '';
    $cartValue = $_GET['amount'] ?? 0;

    if (empty($code)) {
        http_response_code(400);
        echo json_encode(["valid" => false, "message" => "No code provided"]);
        exit();
    }

    $stmt = $conn->prepare("SELECT * FROM coupons WHERE code = ? AND status = 'active' LIMIT 1");
    if (!$stmt) {
        echo json_encode(["valid" => false, "message" => "System Error: " . $conn->error]);
        exit();
    }

    $stmt->bind_param("s", $code);
    $stmt->execute();
    $result = $stmt->get_result();
    $coupon = $result->fetch_assoc();

    if (!$coupon) {
        echo json_encode(["valid" => false, "message" => "Invalid coupon code"]);
        exit();
    }

    if ($cartValue < $coupon['min_order_amount']) {
        echo json_encode(["valid" => false, "message" => "Min order ₹" . $coupon['min_order_amount'] . " required"]);
        exit();
    }

    $discount = 0;
    if ($coupon['type'] === 'percent') {
        $discount = ($cartValue * $coupon['value']) / 100;
    } else {
        $discount = $coupon['value'];
    }
    if ($discount > $cartValue) $discount = $cartValue;

    echo json_encode([
        "valid" => true,
        "code" => $coupon['code'],
        "discount" => (float)$discount,
        "new_total" => (float)($cartValue - $discount),
        "message" => "Coupon Applied!"
    ]);
    exit();

}

// ... inside php/coupons.php

// 5. GET AVAILABLE COUPONS (Public Storefront)
// Add this block at the end of the file
if ($method === 'GET' && isset($_GET['action']) && $_GET['action'] === 'available') {
    $result = $conn->query("SELECT code, type, value, min_order_amount FROM coupons WHERE status = 'active' ORDER BY value DESC");
    $out = [];
    if ($result) {
        while($row = $result->fetch_assoc()) $out[] = $row;
    }
    echo json_encode($out);
    exit();
}
?>
?>