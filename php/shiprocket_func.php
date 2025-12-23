<?php
// php/shiprocket_func.php

function shiprocket_log($label, $data) {
    $logfile = __DIR__ . '/../shiprocket.log';
    $line = date('Y-m-d H:i:s') . " [$label] " . (is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    file_put_contents($logfile, $line, FILE_APPEND | LOCK_EX);
}

function shiprocket_get_token() {
    $url = SHIPROCKET_BASE . '/auth/login';
    $payload = json_encode([
        'email' => SHIPROCKET_EMAIL,
        'password' => SHIPROCKET_PASSWORD
    ]);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($err) {
        shiprocket_log('AUTH_CURL_ERR', $err);
        return null;
    }
    $json = json_decode($res, true);
    if (!$json || empty($json['token'])) {
        shiprocket_log('AUTH_NO_TOKEN', $res);
        return null;
    }
    return $json['token'];
}

function shiprocket_create_order($orderData) {
    $token = shiprocket_get_token();
    if (!$token) {
        shiprocket_log('CREATE_NO_TOKEN', ['orderData' => $orderData]);
        return null;
    }

    $url = SHIPROCKET_BASE . '/orders/create/adhoc';
    $order_date = date('Y-m-d H:i:s');

    // Build order items
    $items = [];
    if (!empty($orderData['order_items']) && is_array($orderData['order_items'])) {
        foreach ($orderData['order_items'] as $it) {
            $items[] = [
                'name' => $it['name'] ?? $orderData['product_name'] ?? 'Product',
                'sku' => $it['sku'] ?? ($orderData['sku'] ?? 'SKU-' . substr(md5($orderData['unique_order_id'] ?? time()), 0, 6)),
                'units' => (int)($it['units'] ?? 1),
                'selling_price' => (float)($it['selling_price'] ?? $orderData['total_price'])
            ];
        }
    } else {
        $items[] = [
            'name' => $orderData['product_name'] ?? 'Product',
            'sku' => $orderData['sku'] ?? ('SKU-' . substr(md5($orderData['unique_order_id'] ?? time()), 0, 6)),
            'units' => (int)($orderData['quantity'] ?? 1),
            'selling_price' => (float)($orderData['total_price'] ?? 0)
        ];
    }

    // Extract pincode logic
    $pincode = $orderData['pincode'] ?? null;
    if (empty($pincode) && !empty($orderData['address'])) {
        if (preg_match('/\b(\d{6})\b/', $orderData['address'], $m)) $pincode = $m[1];
    }

    // Name splitting logic
    $fullName = trim($orderData['customer_name'] ?? "");
    $first_name = ""; $last_name = "";
    if (!empty($orderData['first_name']) && !empty($orderData['last_name'])) {
        $first_name = $orderData['first_name']; $last_name = $orderData['last_name'];
    } else {
        $parts = preg_split('/\s+/', $fullName);
        $first_name = $parts[0] ?? "Customer";
        $last_name = implode(" ", array_slice($parts, 1)) ?: "User";
    }

    $length  = isset($orderData['length']) && is_numeric($orderData['length']) ? (float)$orderData['length'] : 10.0;
    $breadth = isset($orderData['breadth']) && is_numeric($orderData['breadth']) ? (float)$orderData['breadth'] : 10.0;
    $height  = isset($orderData['height']) && is_numeric($orderData['height']) ? (float)$orderData['height'] : 10.0;
    $weight  = isset($orderData['weight']) && is_numeric($orderData['weight']) ? (float)$orderData['weight'] : 0.5;

    $payload = [
        "order_id" => $orderData['unique_order_id'] ?? 'ORD-' . time(),
        "order_date" => $order_date,
        "pickup_postcode" => $orderData['pickup_pincode'] ?? "",
        "billing_customer_name" => $fullName,
        "billing_first_name" => $first_name,
        "billing_last_name" => $last_name,
        "billing_address" => $orderData['address'] ?? '',
        "billing_city" => $orderData['city'] ?? '',
        "billing_pincode" => $pincode ?? '',
        "billing_state" => $orderData['state'] ?? '',
        "billing_country" => $orderData['country'] ?? 'India',
        "billing_email" => $orderData['email'] ?? '',
        "billing_phone" => $orderData['phone'] ?? '',
        "shipping_is_billing" => true,
        "shipping_customer_name" => $fullName,
        "shipping_first_name" => $first_name,
        "shipping_last_name" => $last_name,
        "shipping_address" => $orderData['address'] ?? '',
        "shipping_city" => $orderData['city'] ?? '',
        "shipping_pincode" => $pincode ?? '',
        "shipping_state" => $orderData['state'] ?? '',
        "shipping_country" => $orderData['country'] ?? 'India',
        "order_items" => $items,
        "payment_method" => ($orderData['payment_method'] ?? 'Prepaid'),
        "sub_total" => (float)($orderData['total_price'] ?? 0),
        "length" => $length, "breadth" => $breadth, "height" => $height, "weight" => $weight
    ];

    shiprocket_log('CREATE_REQUEST', $payload);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [ 'Content-Type: application/json', "Authorization: Bearer $token" ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $res = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    shiprocket_log('CREATE_RESPONSE_RAW', ['http_code'=>$httpCode,'curl_error'=>$curlErr,'body'=>$res]);

    if ($curlErr) return ['error' => 'curl_error', 'message' => $curlErr];
    return json_decode($res, true);
}

function save_shiprocket_response_to_db($conn, $db_order_id, $ship_resp) {
    if (empty($ship_resp)) return false;
    $sr_id = null;
    if (!empty($ship_resp['tracking_number'])) $sr_id = $ship_resp['tracking_number'];
    if (empty($sr_id) && !empty($ship_resp['order_id'])) $sr_id = $ship_resp['order_id'];
    if (empty($sr_id) && !empty($ship_resp['shipment_id'])) $sr_id = $ship_resp['shipment_id'];

    if ($sr_id) {
        $res = $conn->query("SHOW COLUMNS FROM orders LIKE 'shiprocket_order_id'");
        if ($res && $res->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE orders SET shiprocket_order_id = ?, shiprocket_response = ? WHERE id = ?");
            $sr_json = json_encode($ship_resp);
            $stmt->bind_param("ssi", $sr_id, $sr_json, $db_order_id);
            return $stmt->execute();
        }
    } else {
        $res2 = $conn->query("SHOW COLUMNS FROM orders LIKE 'shiprocket_response'");
        if ($res2 && $res2->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE orders SET shiprocket_response = ? WHERE id = ?");
            $sr_json = json_encode($ship_resp);
            $stmt->bind_param("si", $sr_json, $db_order_id);
            return $stmt->execute();
        }
    }
    return false;
}
?>