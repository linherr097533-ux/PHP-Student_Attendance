<?php
require 'db.php';

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if ($username === '' || strlen($password) < 6) {
    echo json_encode(['success' => false, 'message' => 'ព័ត៌មានមិនត្រឹមត្រូវ']);
    exit;
}

$hash = password_hash($password, PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare("INSERT INTO users (username, password_hash) VALUES (?, ?)");
    $stmt->execute([$username, $hash]);
    echo json_encode(['success' => true, 'message' => 'ចុះឈ្មោះជោគជ័យ']);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Username មានរួចហើយ']);
}