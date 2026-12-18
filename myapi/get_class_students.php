<?php
header('Content-Type: application/json; charset=UTF-8');
require_once 'db.php';

$classId = (int)($_POST['class_id'] ?? 0);
$date    = $_POST['date'] ?? date('Y-m-d');

try {
    $stmt = $pdo->prepare("
        SELECT s.id, s.student_id, s.full_name, a.status
        FROM class_students cs
        JOIN students s ON s.id = cs.student_id
        LEFT JOIN attendance a
               ON a.student_id = s.id AND a.class_id = cs.class_id AND a.att_date = ?
        WHERE cs.class_id = ?
        ORDER BY s.full_name");
    $stmt->execute([$date, $classId]);

    echo json_encode([
        'success'  => true,
        'students' => $stmt->fetchAll(PDO::FETCH_ASSOC)
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error']);
}