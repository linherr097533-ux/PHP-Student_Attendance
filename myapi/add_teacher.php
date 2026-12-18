<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Only POST method is allowed', null, 405);
}

require_auth($pdo, ['admin'], true);

$data = get_input_data();
$teacherId = trim((string)($data['teacher_id'] ?? ''));
$fullName = trim((string)($data['full_name'] ?? ''));
$password = (string)($data['password'] ?? '');
$email = nullable_trimmed($data['email'] ?? null);
$phone = nullable_trimmed($data['phone'] ?? null);
$department = nullable_trimmed($data['department'] ?? null);

if ($teacherId === '' || $fullName === '' || strlen($password) < 6) {
    json_response(false, 'សូមបំពេញឲ្យគ្រប់ (password យ៉ាងតិច 6 តួ)', null, 400);
}

try {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('INSERT INTO teachers (teacher_id, full_name, email, phone, department, password_hash) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$teacherId, $fullName, $email, $phone, $department, $hash]);
    $newId = (int)$pdo->lastInsertId();

    $created = [
        'id' => $newId,
        'teacher_id' => $teacherId,
        'full_name' => $fullName,
        'email' => $email,
        'phone' => $phone,
        'department' => $department,
    ];

    json_response(true, 'បន្ថែមជោគជ័យ', $created, 201, ['id' => $newId]);
} catch (PDOException $e) {
    if ((string)$e->getCode() === '23000') {
        json_response(false, 'អត្តលេខនេះមានរួចហើយ', null, 409);
    }
    error_log('add_teacher failed: ' . $e->getMessage());
    json_response(false, 'Database error', null, 500);
}
