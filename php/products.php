<?php
// php/products.php

// GET ALL
if ($method === 'GET' && !$id) {
    $result = $conn->query("SELECT * FROM products ORDER BY id DESC");
    $out = [];
    while($row = $result->fetch_assoc()) $out[] = $row;
    echo json_encode($out);
    exit();
}

// GET ONE
if ($method === 'GET' && $id) {
    $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $data = $res->fetch_assoc();
    echo json_encode($data ?: ["error" => "Product not found"]);
    exit();
}

// DELETE
if ($method === 'DELETE' && $id) {
    $stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
    $stmt->bind_param("i", $id);
    if($stmt->execute()) echo json_encode(["message" => "Deleted"]);
    exit();
}

// POST (CREATE/UPDATE)
if ($method === 'POST') {
    // Determine Create vs Update
    $isUpdate = !empty($id);
    
    $existing = [];
    if($isUpdate) {
        $cur = $conn->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
        $cur->bind_param("i", $id);
        $cur->execute();
        $existing = $cur->get_result()->fetch_assoc() ?: [];
    }

    $name = $_POST['name'] ?? ($existing['name'] ?? '');
    $type = $_POST['type'] ?? ($existing['type'] ?? '');
    $price = isset($_POST['price']) && $_POST['price'] !== '' ? (float)$_POST['price'] : (isset($existing['price']) ? (float)$existing['price'] : 0.0);
    $old_price = isset($_POST['old_price']) && $_POST['old_price'] !== '' ? (float)$_POST['old_price'] : ($existing['old_price'] ?? NULL);
    $stock = isset($_POST['stock']) ? (int)$_POST['stock'] : ($existing['stock'] ?? 0);
    $desc = $_POST['description'] ?? ($existing['description'] ?? '');

    // Dimensions
    $sku = isset($_POST['sku']) && $_POST['sku'] !== '' ? trim($_POST['sku']) : ($existing['sku'] ?? NULL);
    $length = isset($_POST['length']) && $_POST['length'] !== '' ? (float)$_POST['length'] : (isset($existing['length']) ? (float)$existing['length'] : NULL);
    $breadth = isset($_POST['breadth']) && $_POST['breadth'] !== '' ? (float)$_POST['breadth'] : (isset($existing['breadth']) ? (float)$existing['breadth'] : NULL);
    $height = isset($_POST['height']) && $_POST['height'] !== '' ? (float)$_POST['height'] : (isset($existing['height']) ? (float)$existing['height'] : NULL);
    $weight = isset($_POST['weight']) && $_POST['weight'] !== '' ? (float)$_POST['weight'] : (isset($existing['weight']) ? (float)$existing['weight'] : NULL);

    // Images
    $mainImage = $existing['image_url'] ?? "";
    $gallery = !empty($existing['gallery']) ? json_decode($existing['gallery'], true) : [];
    if (!file_exists('uploads')) mkdir('uploads', 0777, true);

    if (!empty($_FILES['images']['name'][0])) {
        $newGallery = [];
        $total = count($_FILES['images']['name']);
        for($i=0; $i < $total; $i++) {
            $tmp = $_FILES['images']['tmp_name'][$i];
            $new_name = time() . "_" . $i . "_" . basename($_FILES['images']['name'][$i]);
            if(move_uploaded_file($tmp, "uploads/" . $new_name)){
                $path = "uploads/" . $new_name;
                $newGallery[] = $path;
            }
        }
        if($isUpdate) {
            if(!empty($newGallery)) { $gallery = $newGallery; $mainImage = $gallery[0] ?? $mainImage; }
        } else {
             $gallery = $newGallery; $mainImage = $gallery[0] ?? "";
        }
    }
    $galleryJson = json_encode($gallery);

    $bind_old_price = $old_price === NULL ? NULL : $old_price;
    $bind_length = $length === null ? NULL : $length;
    $bind_breadth = $breadth === null ? NULL : $breadth;
    $bind_height = $height === null ? NULL : $height;
    $bind_weight = $weight === null ? NULL : $weight;
    $bind_sku = $sku === null ? NULL : $sku;

    if ($isUpdate) {
        $stmt = $conn->prepare("UPDATE products SET name=?, type=?, price=?, old_price=?, stock=?, description=?, image_url=?, gallery=?, sku=?, length=?, breadth=?, height=?, weight=? WHERE id=?");
        $stmt->bind_param("ssddissssddddi", $name, $type, $price, $bind_old_price, $stock, $desc, $mainImage, $galleryJson, $bind_sku, $bind_length, $bind_breadth, $bind_height, $bind_weight, $id);
        if($stmt->execute()) echo json_encode(["message" => "Updated"]);
        else echo json_encode(["error" => $stmt->error]);
    } else {
        $stmt = $conn->prepare("INSERT INTO products (name, type, price, old_price, stock, description, image_url, gallery, sku, length, breadth, height, weight) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssddissssdddd", $name, $type, $price, $bind_old_price, $stock, $desc, $mainImage, $galleryJson, $bind_sku, $bind_length, $bind_breadth, $bind_height, $bind_weight);
        if($stmt->execute()) echo json_encode(["message" => "Saved"]);
        else echo json_encode(["error" => $stmt->error]);
    }
    exit();
}
?>