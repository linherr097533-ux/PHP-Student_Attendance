<?php
require 'db.php';

// ត្រូវដូចក្នុង add_student.php (ឬប្តូរថ្មីក៏បាន)
$ADMIN_KEY = 'my-secret-key-123';

if (($_SERVER['HTTP_X_API_KEY'] ?? '') !== $ADMIN_KEY) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// អានបានទាំង JSON និង form
$data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$teacherId = trim($data['teacher_id'] ?? '');
$fullName  = trim($data['full_name'] ?? '');
$password  = $data['password'] ?? '';

if ($teacherId === '' || $fullName === '' || strlen($password) < 6) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'សូមបំពេញឲ្យគ្រប់ (password យ៉ាងតិច 6 តួ)']);
    exit;
}

try {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("INSERT INTO teachers (teacher_id, full_name, password_hash) VALUES (?, ?, ?)");
    $stmt->execute([$teacherId, $fullName, $hash]);
    echo json_encode(['success' => true, 'message' => 'បន្ថែមជោគជ័យ', 'id' => (int)$pdo->lastInsertId()]);
} catch (PDOException $e) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'អត្តលេខនេះមានរួចហើយ']);
}