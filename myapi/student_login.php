<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Only POST method is allowed', null, 405);
}

$data = get_input_data();
$studentId = trim((string)($data['student_id'] ?? ''));
$password = (string)($data['password'] ?? '');

if ($studentId === '' || $password === '') {
    json_response(false, 'សូមបំពេញអត្តលេខ និងពាក្យសម្ងាត់', null, 400);
}

$stmt = $pdo->prepare('SELECT id, student_id, full_name, email, phone, gender, date_of_birth, address, password_hash FROM students WHERE student_id = ? LIMIT 1');
$stmt->execute([$studentId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student || !password_verify($password, (string)$student['password_hash'])) {
    json_response(false, 'អត្តលេខ ឬពាក្យសម្ងាត់មិនត្រឹមត្រូវ', null, 401);
}

$token = issue_api_token($pdo, 'student', (int)$student['id']);
$profile = [
    'id' => (int)$student['id'],
    'student_id' => $student['student_id'],
    'full_name' => $student['full_name'],
    'email' => $student['email'],
    'phone' => $student['phone'],
    'role' => 'student',
    'token' => $token,
];

json_response(true, 'ចូលគណនីបានជោគជ័យ', $profile, 200, [
    'id' => (int)$student['id'],
    'student_id' => $student['student_id'],
    'full_name' => $student['full_name'],
    'role' => 'student',
    'token' => $token,
]);
