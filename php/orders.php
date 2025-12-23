<?php
// php/orders.php

// 1. CREATE RAZORPAY ORDER
if ($method === 'POST' && $id === 'create-payment') {
    $data = getJsonInput();
    
    // --- FIX: FORCE INTEGER FOR RAZORPAY ---
    // 1. Multiply by 100 to get paise
    // 2. Round it to ensure no floating point weirdness (e.g. 1249.9999)
    // 3. Cast to (int) to make it a strict integer
    $amountInPaise = (int)(round($data['amount'] * 100)); 
    // ---------------------------------------

    $receiptId = "rcpt_" . time();
    $orderData = [
        'receipt'         => $receiptId,
        'amount'          => $amountInPaise,
        'currency'        => 'INR',
        'payment_capture' => 1
    ];

    try {
        $razorpayOrder = $api->order->create($orderData);
        echo json_encode([
            'order_id' => $razorpayOrder['id'],
            'amount'   => $razorpayOrder['amount'],
            'currency' => $razorpayOrder['currency'],
            'keyId'    => $keyId
        ]);
    } catch (\Exception $e) {
        http_response_code(500);
        // Clean up error message
        echo json_encode(["error" => "Razorpay Failed: " . $e->getMessage()]);
    }
    exit();
}

// 2. VERIFY RAZORPAY PAYMENT
if ($method === 'POST' && $id === 'verify-payment') {
    $data = getJsonInput();
    $expectedSignature = hash_hmac('sha256', $data['razorpay_order_id'] . "|" . $data['razorpay_payment_id'], $keySecret);
    $internal_order_id_field = $data['unique_order_id'] ?? $data['internal_order_id'] ?? null;

    if ($expectedSignature === $data['razorpay_signature']) {
        $stmt = $conn->prepare("UPDATE orders SET payment_id = ?, status = 'Paid' WHERE unique_order_id = ?");
        $stmt->bind_param("ss", $data['razorpay_payment_id'], $internal_order_id_field);
        $stmt->execute();

        // Trigger Shiprocket for Paid Order
        $stmt2 = $conn->prepare("SELECT * FROM orders WHERE unique_order_id = ? LIMIT 1");
        $stmt2->bind_param("s", $internal_order_id_field);
        $stmt2->execute();
        $orderRow = $stmt2->get_result()->fetch_assoc();

        if ($orderRow) {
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
                'unique_order_id' => $orderRow['unique_order_id'] ?? $internal_order_id_field,
                'payment_method' => 'Prepaid'
            ];

            // Product Dimension Lookup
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
                    $shipData['sku'] = $prow['sku'] ?? null;
                    $shipData['length'] = $prow['length'];
                    $shipData['breadth'] = $prow['breadth'];
                    $shipData['height'] = $prow['height'];
                    $shipData['weight'] = $prow['weight'];
                }
            }

            $shipResp = shiprocket_create_order($shipData);
            if ($shipResp) save_shiprocket_response_to_db($conn, $orderRow['id'], $shipResp);
        }
        echo json_encode(["success" => true, "message" => "Verified"]);
    } else {
        $stmt = $conn->prepare("UPDATE orders SET payment_id = ?, status = 'Failed' WHERE unique_order_id = ?");
        $stmt->bind_param("ss", $data['razorpay_payment_id'], $data['unique_order_id']);
        $stmt->execute();
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Verification Failed"]);
    }
    exit();
}

// 3. INTERNAL ORDER (COD OR PRE-PAYMENT)
if ($method === 'POST' && $id === null) {
    $data = getJsonInput();
    
    $customer_name = $data['customer_name'] ?? '';
    $phone = $data['phone'] ?? '';
    $email = $data['email'] ?? '';
    $address = $data['address'] ?? '';
    $city = $data['city'] ?? '';
    $state = $data['state'] ?? '';
    $pincode = $data['pincode'] ?? '';
    $country = $data['country'] ?? 'India';
    $product_name = $data['product_name'] ?? '';
    $total_price = $data['total_price'] ?? 0;
    $unique_order_id = $data['unique_order_id'] ?? '';
    $status = $data['status'] ?? 'Pending';
    $order_sku = $data['sku'] ?? null;
    $coupon_code = $data['coupon_code'] ?? null;

    $stmt = $conn->prepare("INSERT INTO orders (customer_name, phone, email, address, city, state, pincode, country, product_name, total_price, unique_order_id, status, sku, coupon_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssssssssdssss", $customer_name, $phone, $email, $address, $city, $state, $pincode, $country, $product_name, $total_price, $unique_order_id, $status, $order_sku, $coupon_code);

    if($stmt->execute()) {
        $insert_id = $conn->insert_id;
        
        // Shiprocket Logic (Only if configured AND method is COD)
        // If Prepaid, we wait for payment verification (above) before sending to Shiprocket
        if (strtolower($data['payment_method'] ?? '') === 'cod') {
            $shipData = [
                'customer_name' => $customer_name,
                'phone' => $phone, 'address' => $address, 'city' => $city, 'state' => $state, 'pincode' => $pincode, 'country' => $country, 'email' => $email,
                'product_name' => $product_name, 'total_price' => $total_price, 'unique_order_id' => $unique_order_id,
                'payment_method' => 'COD',
                'sku' => $order_sku
            ];

            // Fetch dims
            $found = false;
            if (!empty($order_sku)) {
                $pstmt = $conn->prepare("SELECT sku, length, breadth, height, weight FROM products WHERE sku = ? LIMIT 1");
                $pstmt->bind_param("s", $order_sku);
                $pstmt->execute();
                if ($prow = $pstmt->get_result()->fetch_assoc()) {
                    $shipData['length'] = $prow['length']; $shipData['breadth'] = $prow['breadth']; $shipData['height'] = $prow['height']; $shipData['weight'] = $prow['weight'];
                    $found = true;
                }
            }
            if (!$found && !empty($product_name)) {
                $pstmt = $conn->prepare("SELECT sku, length, breadth, height, weight FROM products WHERE name = ? LIMIT 1");
                $pstmt->bind_param("s", $product_name);
                $pstmt->execute();
                if ($prow = $pstmt->get_result()->fetch_assoc()) {
                    $shipData['sku'] = $prow['sku']; $shipData['length'] = $prow['length']; $shipData['breadth'] = $prow['breadth']; $shipData['height'] = $prow['height']; $shipData['weight'] = $prow['weight'];
                }
            }

            if (defined('SHIPROCKET_EMAIL') && SHIPROCKET_EMAIL !== '') {
                $shipResp = shiprocket_create_order($shipData);
                if ($shipResp) save_shiprocket_response_to_db($conn, $insert_id, $shipResp);
            }
        }

        echo json_encode(["message" => "Order Saved", "id" => $insert_id]);
    } else {
        echo json_encode(["error" => $stmt->error]);
    }
    exit();
}

// GET ORDERS
if ($method === 'GET') {
    $result = $conn->query("SELECT * FROM orders ORDER BY id DESC");
    $out = [];
    while($row = $result->fetch_assoc()) $out[] = $row;
    echo json_encode($out);
    exit();
}

// UPDATE STATUS
if ($method === 'PUT' && $id) {
    $data = getJsonInput();
    $stmt = $conn->prepare("UPDATE orders SET status=? WHERE id=?");
    $stmt->bind_param("si", $data['status'], $id);
    if($stmt->execute()) echo json_encode(["message" => "Status Updated"]);
    exit();
}
?>