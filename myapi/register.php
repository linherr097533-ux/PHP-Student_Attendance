<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Only POST method is allowed', null, 405);
}

require_auth($pdo, ['admin'], true);

$data = get_input_data();
$username = trim((string)($data['username'] ?? ''));
$password = (string)($data['password'] ?? '');
$fullName = nullable_trimmed($data['full_name'] ?? null) ?? $username;
$email = nullable_trimmed($data['email'] ?? null);

if ($username === '' || strlen($password) < 6) {
    json_response(false, 'ព័ត៌មានមិនត្រឹមត្រូវ (password >= 6 chars)', null, 400);
}

try {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("INSERT INTO users (username, full_name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, 'admin', 1)");
    $stmt->execute([$username, $fullName, $email, $hash]);
    $newId = (int)$pdo->lastInsertId();

    json_response(true, 'ចុះឈ្មោះជោគជ័យ', [
        'id' => $newId,
        'username' => $username,
        'full_name' => $fullName,
        'email' => $email,
        'role' => 'admin',
    ], 201);
} catch (PDOException $e) {
    if ((string)$e->getCode() === '23000') {
        json_response(false, 'Username មានរួចហើយ', null, 409);
    }
    error_log('register failed: ' . $e->getMessage());
    json_response(false, 'Server error', null, 500);
}
