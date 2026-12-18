<?php
require 'db.php';

$studentId = trim($_POST['student_id'] ?? '');
$password  = $_POST['password'] ?? '';

$stmt = $pdo->prepare("SELECT * FROM students WHERE student_id = ?");
$stmt->execute([$studentId]);
$student = $stmt->fetch();

if ($student && password_verify($password, $student['password_hash'])) {
    echo json_encode([
        'success'   => true,
        'id'        => (int)$student['id'],
        'full_name' => $student['full_name']
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'អត្តលេខ ឬពាក្យសម្ងាត់មិនត្រឹមត្រូវ']);
}