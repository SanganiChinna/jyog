<?php
// php/content.php

// HERO SECTIONS
if ($route === 'hero') {
    if ($method === 'GET') {
        $result = $conn->query("SELECT * FROM hero_sections");
        $out = [];
        while($row = $result->fetch_assoc()) $out[] = $row;
        echo json_encode($out);
        exit();
    }
    if ($method === 'POST' && $id) {
        $title = $_POST['title'] ?? '';
        $subtitle = $_POST['subtitle'] ?? '';
        $image_url = $_POST['currentImage'] ?? '';

        if (!empty($_FILES['image']['name'])) {
            $new_name = time() . "_" . basename($_FILES['image']['name']);
            move_uploaded_file($_FILES['image']['tmp_name'], "uploads/" . $new_name);
            $image_url = "uploads/" . $new_name;
        }

        $stmt = $conn->prepare("UPDATE hero_sections SET title=?, subtitle=?, image_url=? WHERE id=?");
        $stmt->bind_param("sssi", $title, $subtitle, $image_url, $id);
        if($stmt->execute()) echo json_encode(["message" => "Updated", "newImage" => $image_url]);
        exit();
    }
}

// VIDEO GALLERY
if ($route === 'videos') {
    if ($method === 'GET') {
        $result = $conn->query("SELECT * FROM videos ORDER BY id DESC");
        $out = [];
        while($row = $result->fetch_assoc()) $out[] = $row;
        echo json_encode($out);
        exit();
    }
    if ($method === 'POST') {
        $data = getJsonInput();
        $stmt = $conn->prepare("INSERT INTO videos (title, description, video_url) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $data['title'], $data['description'], $data['video_url']);
        if($stmt->execute()) echo json_encode(["message" => "Video Added"]);
        else echo json_encode(["error" => $stmt->error]);
        exit();
    }
    if ($method === 'DELETE' && $id) {
        $stmt = $conn->prepare("DELETE FROM videos WHERE id = ?");
        $stmt->bind_param("i", $id);
        if($stmt->execute()) echo json_encode(["message" => "Deleted"]);
        exit();
    }
}
?>