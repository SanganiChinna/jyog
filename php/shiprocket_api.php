<?php
// php/shiprocket_api.php

$action = $_GET['action'] ?? '';

if ($action === 'test-auth') {
    $token = shiprocket_get_token();
    if ($token) echo json_encode(['ok' => true, 'token_preview' => substr($token, 0, 8) . '...']);
    else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Auth failed']);
    }
    exit();
}

if ($action === 'retry' && !empty($id)) {
    $stmt = $conn->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $orderRow = $stmt->get_result()->fetch_assoc();
    if (!$orderRow) {
        http_response_code(404);
        echo json_encode(['ok'=>false,'error'=>'Order not found']);
        exit();
    }

    $shipData = [
        'customer_name' => $orderRow['customer_name'] ?? '',
        'phone' => $orderRow['phone'] ?? '',
        'address' => $orderRow['address'] ?? '',
        'city' => $orderRow['city'] ?? '',
        'state' => $orderRow['state'] ?? '',
        'pincode' => $orderRow['pincode'] ?? '',
        'country' => $orderRow['country'] ?? 'India',
        'email' => $orderRow['email'] ?? '',
        'product_name' => $orderRow['product_name'] ?? '',
        'total_price' => $orderRow['total_price'] ?? 0,
        'unique_order_id' => $orderRow['unique_order_id'] ?? ('ORD-Retry-' . time()),
        'payment_method' => (isset($orderRow['status']) && strtolower($orderRow['status']) === 'paid') ? 'Prepaid' : 'COD'
    ];

    $found = false;
    if (!empty($orderRow['sku'])) {
        $pstmt = $conn->prepare("SELECT sku, length, breadth, height, weight FROM products WHERE sku = ? LIMIT 1");
        $pstmt->bind_param("s", $orderRow['sku']);
        $pstmt->execute();
        if ($prow = $pstmt->get_result()->fetch_assoc()) {
            $shipData['sku'] = $prow['sku'];
            $shipData['length'] = $prow['length'];
            $shipData['breadth'] = $prow['breadth'];
            $shipData['height'] = $prow['height'];
            $shipData['weight'] = $prow['weight'];
            $found = true;
        }
    }
    if (!$found && !empty($orderRow['product_name'])) {
        $pstmt = $conn->prepare("SELECT sku, length, breadth, height, weight FROM products WHERE name = ? LIMIT 1");
        $pstmt->bind_param("s", $orderRow['product_name']);
        $pstmt->execute();
        if ($prow = $pstmt->get_result()->fetch_assoc()) {
            $shipData['sku'] = $prow['sku']; $shipData['length'] = $prow['length']; $shipData['breadth'] = $prow['breadth']; $shipData['height'] = $prow['height']; $shipData['weight'] = $prow['weight'];
        }
    }

    $shipResp = shiprocket_create_order($shipData);

    if ($shipResp) {
        $ok = save_shiprocket_response_to_db($conn, $orderRow['id'], $shipResp);
        echo json_encode(['ok'=>true, 'saved_to_db' => (bool)$ok, 'shiprocket_response' => $shipResp]);
    } else {
        http_response_code(500);
        echo json_encode(['ok'=>false, 'error'=>'Shiprocket create returned null']);
    }
    exit();
}
?>