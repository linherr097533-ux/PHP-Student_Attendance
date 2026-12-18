<?php
header('Content-Type: application/json; charset=UTF-8');
require_once 'db.php';

$teacherId = trim($_POST['teacher_id'] ?? '');
$password  = $_POST['password'] ?? '';

$stmt = $pdo->prepare("SELECT id, teacher_id, full_name, password_hash FROM teachers WHERE teacher_id = ?");
$stmt->execute([$teacherId]);
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

if ($teacher && password_verify($password, $teacher['password_hash'])) {
    echo json_encode([
        'success'    => true,
        'id'         => (int)$teacher['id'],
        'teacher_id' => $teacher['teacher_id'],
        'full_name'  => $teacher['full_name']
    ], JSON_UNESCAPED_UNICODE);
} else {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'គណនីឬពាក្យសម្ងាត់មិនត្រឹមត្រូវ'], JSON_UNESCAPED_UNICODE);
}