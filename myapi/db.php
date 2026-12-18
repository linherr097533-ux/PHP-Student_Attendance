<?php
require_once __DIR__ . '/../config/database.php';

if (!defined('WEB_CONTEXT')) {
    header('Content-Type: application/json; charset=UTF-8');
}

try {
    $pdo = get_db_connection();
} catch (Throwable $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    if (!defined('WEB_CONTEXT')) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Database connection failed',
            'data' => null,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    throw $e;
}
