<?php
// php/auth.php

if ($route === 'login') {
    $data = getJsonInput();
    $stmt = $conn->prepare("SELECT * FROM admin_users WHERE username=? AND password=?");
    $stmt->bind_param("ss", $data['username'], $data['password']);
    $stmt->execute();
    $res = $stmt->get_result();
    if($res->num_rows > 0) echo json_encode(["success" => true]);
    else echo json_encode(["success" => false]);
    exit();
}

if ($route === 'password') {
    $data = getJsonInput();
    $stmt = $conn->prepare("UPDATE admin_users SET password=? WHERE username='admin'");
    $stmt->bind_param("s", $data['newPassword']);
    if($stmt->execute()) echo json_encode(["success" => true]);
    exit();
}
?>