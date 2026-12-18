<?php
define('WEB_CONTEXT', true);

require_once __DIR__ . '/../../myapi/db.php';
require_once __DIR__ . '/../../myapi/auth.php';
require_once __DIR__ . '/../../myapi/attendance_stats.php';
require_once __DIR__ . '/icons.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_path' => '/',
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

function e($val): string
{
    return htmlspecialchars((string)($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function initials_from_name(string $name): string
{
    $trimmed = trim($name);
    if ($trimmed === '') {
        return '?';
    }
    $parts = preg_split('/\s+/u', $trimmed) ?: [];
    $first = mb_substr((string)($parts[0] ?? ''), 0, 1, 'UTF-8');
    $last = count($parts) > 1 ? mb_substr((string)$parts[count($parts) - 1], 0, 1, 'UTF-8') : '';
    return mb_strtoupper($first . $last, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $token = (string)($_POST['csrf_token'] ?? '');
    $sessionToken = (string)($_SESSION['csrf_token'] ?? '');
    return $token !== '' && $sessionToken !== '' && hash_equals($sessionToken, $token);
}

function require_valid_csrf(): void
{
    if (!verify_csrf()) {
        http_response_code(403);
        render_error_page('403 Forbidden', 'Invalid or missing CSRF security token. Please reload the page and try again.');
        exit;
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function current_user(PDO $pdo): ?array
{
    if (!isset($_SESSION['auth']) || !is_array($_SESSION['auth'])) {
        return null;
    }
    $role = (string)($_SESSION['auth']['role'] ?? '');
    $id = (int)($_SESSION['auth']['id'] ?? 0);
    if ($role === '' || $id <= 0) {
        return null;
    }
    $actor = load_actor_by_role($pdo, $role, $id);
    if (!$actor) {
        unset($_SESSION['auth']);
        return null;
    }
    return $actor;
}

function render_error_page(string $title, string $message): void
{
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>' . e($title) . '</title>';
    echo '<link rel="stylesheet" href="assets/style.css"></head><body class="auth-page">';
    echo '<div class="auth-hero"><img src="assets/logo_usea.jpg" alt="School Logo" class="auth-logo"><h1 class="auth-school-km">' . e($title) . '</h1></div>';
    echo '<main class="auth-main"><div class="card-hero"><p style="margin-top:0;">' . e($message) . '</p>';
    echo '<div style="display:flex; gap:10px; flex-wrap:wrap;"><a class="btn btn-primary" href="dashboard.php">Back to Dashboard</a> ';
    echo '<a class="btn btn-secondary" href="login.php">Login</a></div></div></main></body></html>';
}

function require_web_auth(PDO $pdo, array $roles = []): array
{
    $user = current_user($pdo);
    if (!$user) {
        header('Location: login.php');
        exit;
    }
    if (!empty($roles) && !in_array($user['role'], $roles, true)) {
        http_response_code(403);
        render_error_page('403 Forbidden', 'You do not have permission to access this page.');
        exit;
    }
    return $user;
}

function status_badge_html(string $status): string
{
    $map = [
        'present' => ['badge-present', 'Present'],
        'late' => ['badge-late', 'Late'],
        'absent' => ['badge-absent', 'Absent'],
        'permission' => ['badge-permission', 'Permission'],
    ];
    $info = $map[$status] ?? ['badge-neutral', ucfirst($status)];
    return '<span class="badge ' . $info[0] . '">' . e($info[1]) . '</span>';
}

function attendance_tiles_html(string $activeStatus): string
{
    $defs = [
        'present' => ['P', 'att-tile--p', 'Present'],
        'late' => ['L', 'att-tile--l', 'Late'],
        'absent' => ['A', 'att-tile--a', 'Absent'],
        'permission' => ['E', 'att-tile--e', 'Permission'],
    ];
    $html = '<span class="att-tiles" aria-label="Status ' . e(ucfirst($activeStatus)) . '">';
    foreach ($defs as $key => [$letter, $cls, $title]) {
        $active = $activeStatus === $key ? ' active' : '';
        $html .= '<span class="att-tile ' . $cls . $active . '" title="' . e($title) . '">' . $letter . '</span>';
    }
    $html .= '</span>';
    return $html;
}

function password_toggle_button(string $targetId): string
{
    return '<button type="button" class="btn-eye" data-toggle-password="' . e($targetId) . '" aria-label="Show password">'
        . '<span data-eye="show">' . android_icon('eye', 18) . '</span>'
        . '<span data-eye="hide" style="display:none;">' . android_icon('eye_off', 18) . '</span>'
        . '</button>';
}

function render_pagination(int $page, int $totalPages, array $params = []): string
{
    if ($totalPages <= 1) {
        return '';
    }
    $html = '<div class="pagination">';
    for ($p = 1; $p <= $totalPages; $p++) {
        $q = array_merge($params, ['page' => $p]);
        $url = '?' . http_build_query($q);
        $active = $p === $page ? ' active' : '';
        $html .= '<a class="page-link' . $active . '" href="' . e($url) . '">' . $p . '</a>';
    }
    $html .= '</div>';
    return $html;
}
