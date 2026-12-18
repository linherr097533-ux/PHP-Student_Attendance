<?php
header('Content-Type: application/json; charset=UTF-8');
require_once 'db.php';

$studentId = (int)($_POST['student_id'] ?? 0);

if ($studentId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid student']);
    exit;
}

$stmt = $pdo->prepare(
    "SELECT att_date, status FROM attendance
     WHERE student_id = ? ORDER BY att_date DESC"
);
$stmt->execute([$studentId]);

echo json_encode([
    'success' => true,
    'records' => $stmt->fetchAll(PDO::FETCH_ASSOC)
], JSON_UNESCAPED_UNICODE);