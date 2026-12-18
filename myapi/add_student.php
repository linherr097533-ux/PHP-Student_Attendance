<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Only POST method is allowed', null, 405);
}

require_auth($pdo, ['admin'], true);

$data = get_input_data();
$studentId = trim((string)($data['student_id'] ?? ''));
$fullName = trim((string)($data['full_name'] ?? ''));
$password = (string)($data['password'] ?? '');
$email = nullable_trimmed($data['email'] ?? null);
$phone = nullable_trimmed($data['phone'] ?? null);
$gender = nullable_trimmed($data['gender'] ?? null);
$dob = nullable_trimmed($data['date_of_birth'] ?? null);
$address = nullable_trimmed($data['address'] ?? null);
$classId = isset($data['class_id']) && (int)$data['class_id'] > 0 ? (int)$data['class_id'] : null;

if ($studentId === '' || $fullName === '' || strlen($password) < 6) {
    json_response(false, 'សូមបំពេញព័ត៌មានឱ្យបានត្រឹមត្រូវ។ Password ត្រូវមានយ៉ាងតិច 6 តួ។', null, 400);
}
if ($dob !== null && !is_valid_date($dob)) {
    json_response(false, 'Invalid date_of_birth (expected YYYY-MM-DD)', null, 400);
}
if ($classId !== null) {
    $clsChk = $pdo->prepare('SELECT id FROM classes WHERE id = ? LIMIT 1');
    $clsChk->execute([$classId]);
    if (!$clsChk->fetchColumn()) {
        json_response(false, 'Selected class_id does not exist', null, 400);
    }
}

try {
    $pdo->beginTransaction();
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare('
        INSERT INTO students (student_id, full_name, email, phone, gender, date_of_birth, address, password_hash, class_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([$studentId, $fullName, $email, $phone, $gender, $dob, $address, $hash, $classId]);
    $newId = (int)$pdo->lastInsertId();

    if ($classId !== null) {
        $enr = $pdo->prepare('INSERT IGNORE INTO class_students (class_id, student_id) VALUES (?, ?)');
        $enr->execute([$classId, $newId]);
    }
    $pdo->commit();

    $created = [
        'id' => $newId,
        'student_id' => $studentId,
        'full_name' => $fullName,
        'email' => $email,
        'phone' => $phone,
        'gender' => $gender,
        'date_of_birth' => $dob,
        'address' => $address,
        'class_id' => $classId,
    ];

    json_response(true, 'បន្ថែមនិស្សិតបានជោគជ័យ', $created, 201, ['id' => $newId]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((string)$e->getCode() === '23000') {
        json_response(false, 'អត្តលេខនិស្សិតនេះមានរួចហើយ', null, 409);
    }
    error_log('add_student failed: ' . $e->getMessage());
    json_response(false, 'មានបញ្ហាក្នុង Server', null, 500);
}
