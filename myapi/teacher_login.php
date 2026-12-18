<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Only POST method is allowed', null, 405);
}

$data = get_input_data();
$teacherId = trim((string)($data['teacher_id'] ?? ''));
$password = (string)($data['password'] ?? '');

if ($teacherId === '' || $password === '') {
    json_response(false, 'សូមបំពេញអត្តលេខ និងពាក្យសម្ងាត់', null, 400);
}

$stmt = $pdo->prepare('SELECT id, teacher_id, full_name, email, phone, department, password_hash FROM teachers WHERE teacher_id = ? LIMIT 1');
$stmt->execute([$teacherId]);
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teacher || !password_verify($password, (string)$teacher['password_hash'])) {
    json_response(false, 'គណនីឬពាក្យសម្ងាត់មិនត្រឹមត្រូវ', null, 401);
}

$token = issue_api_token($pdo, 'teacher', (int)$teacher['id']);
$profile = [
    'id' => (int)$teacher['id'],
    'teacher_id' => $teacher['teacher_id'],
    'full_name' => $teacher['full_name'],
    'email' => $teacher['email'],
    'phone' => $teacher['phone'],
    'department' => $teacher['department'],
    'role' => 'teacher',
    'token' => $token,
];

json_response(true, 'ចូលគណនីបានជោគជ័យ', $profile, 200, [
    'id' => (int)$teacher['id'],
    'teacher_id' => $teacher['teacher_id'],
    'full_name' => $teacher['full_name'],
    'role' => 'teacher',
    'token' => $token,
]);
