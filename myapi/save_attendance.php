<?php
header('Content-Type: application/json; charset=UTF-8');
require_once 'db.php';

$data    = json_decode(file_get_contents('php://input'), true);
$classId = (int)($data['class_id'] ?? 0);
$date    = $data['date'] ?? '';
$records = $data['records'] ?? [];

if (!$classId || !$date || !is_array($records)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid data']);
    exit;
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "INSERT INTO attendance (class_id, student_id, att_date, status)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE status = VALUES(status)"
    );
    foreach ($records as $r) {
        $stmt->execute([$classId, (int)$r['student_id'], $date, $r['status']]);
    }
    $pdo->commit();
    echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}