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

$stmt = $pdo->prepare('SELECT id, username, COALESCE(full_name, username) AS full_name, email, role, is_active, password_hash FROM users WHERE username = ? LIMIT 1');
$stmt->execute([$username]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user || (int)$user['is_active'] !== 1 || !password_verify($password, (string)$user['password_hash'])) {
    json_response(false, 'ព័ត៌មាន login មិនត្រឹមត្រូវ', null, 401);
}

$role = (string)$user['role'];
$token = issue_api_token($pdo, $role, (int)$user['id']);
$profile = [
    'id' => (int)$user['id'],
    'userId' => (int)$user['id'],
    'username' => $user['username'],
    'full_name' => $user['full_name'],
    'email' => $user['email'],
    'role' => $role,
    'token' => $token,
];

json_response(true, 'Login successful', $profile, 200, [
    'userId' => (int)$user['id'],
    'id' => (int)$user['id'],
    'username' => $user['username'],
    'full_name' => $user['full_name'],
    'role' => $role,
    'token' => $token,
]);
