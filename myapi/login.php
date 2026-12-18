<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Only POST method is allowed', null, 405);
}

$data = get_input_data();
$username = trim((string)($data['username'] ?? ''));
$password = (string)($data['password'] ?? '');

if ($username === '' || $password === '') {
    json_response(false, 'Username and password are required', null, 400);
}

$actor = null;

// 1. Check Admin accounts in users table
$stmt = $pdo->prepare("SELECT id, username, COALESCE(full_name, username) AS full_name, email, role, is_active, password_hash FROM users WHERE username = ? AND role = 'admin' LIMIT 1");
$stmt->execute([$username]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($user && (int)$user['is_active'] === 1 && password_verify($password, (string)$user['password_hash'])) {
    $actor = [
        'role' => 'admin',
        'id' => (int)$user['id'],
        'username' => $user['username'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
    ];
}

// 2. Check Teacher accounts in teachers table
if ($actor === null) {
    $tStmt = $pdo->prepare('SELECT id, teacher_id, full_name, email, password_hash FROM teachers WHERE teacher_id = ? LIMIT 1');
    $tStmt->execute([$username]);
    $teacher = $tStmt->fetch(PDO::FETCH_ASSOC);
    if ($teacher && password_verify($password, (string)$teacher['password_hash'])) {
        $actor = [
            'role' => 'teacher',
            'id' => (int)$teacher['id'],
            'username' => $teacher['teacher_id'],
            'teacher_id' => $teacher['teacher_id'],
            'full_name' => $teacher['full_name'],
            'email' => $teacher['email'],
        ];
    }
}

// 3. Check Student accounts in students table
if ($actor === null) {
    $sStmt = $pdo->prepare('SELECT id, student_id, full_name, email, password_hash FROM students WHERE student_id = ? LIMIT 1');
    $sStmt->execute([$username]);
    $student = $sStmt->fetch(PDO::FETCH_ASSOC);
    if ($student && password_verify($password, (string)$student['password_hash'])) {
        $actor = [
            'role' => 'student',
            'id' => (int)$student['id'],
            'username' => $student['student_id'],
            'student_id' => $student['student_id'],
            'full_name' => $student['full_name'],
            'email' => $student['email'],
        ];
    }
}

if ($actor === null) {
    json_response(false, 'ព័ត៌មាន login មិនត្រឹមត្រូវ', null, 401);
}

$role = $actor['role'];
$token = issue_api_token($pdo, $role, (int)$actor['id']);
$profile = array_merge($actor, [
    'userId' => (int)$actor['id'],
    'token' => $token,
]);

$extra = [
    'userId' => (int)$actor['id'],
    'id' => (int)$actor['id'],
    'username' => $actor['username'],
    'full_name' => $actor['full_name'],
    'role' => $role,
    'token' => $token,
];
if (isset($actor['teacher_id'])) {
    $extra['teacher_id'] = $actor['teacher_id'];
}
if (isset($actor['student_id'])) {
    $extra['student_id'] = $actor['student_id'];
}

json_response(true, 'Login successful', $profile, 200, $extra);
