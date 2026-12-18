<?php
require 'db.php';

$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';

$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
$stmt->execute([$username]);
$user = $stmt->fetch();

if ($user && password_verify($password, $user['password_hash'])) {
    echo json_encode(['success' => true, 'userId' => (int)$user['id']]);
} else {
    echo json_encode(['success' => false, 'message' => 'ព័ត៌មាន login មិនត្រឹមត្រូវ']);
}