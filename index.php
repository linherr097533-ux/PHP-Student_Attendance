<?php
require_once __DIR__ . '/web/includes/session.php';

$user = current_user($pdo);
if ($user) {
    header('Location: web/dashboard.php');
} else {
    header('Location: web/login.php');
}
exit;
