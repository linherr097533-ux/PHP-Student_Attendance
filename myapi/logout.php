<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Only POST method is allowed', null, 405);
}

$rawToken = get_bearer_or_header_token();
if ($rawToken !== '') {
    revoke_api_token($pdo, $rawToken);
}

if (session_status() === PHP_SESSION_NONE && isset($_COOKIE[session_name()])) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ]);
}
if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION = [];
    session_destroy();
}

json_response(true, 'Logged out successfully', null, 200);
