<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$actor = require_auth($pdo, ['teacher', 'admin']);
$input = array_merge($_GET, get_input_data());

$classId = (int)($input['class_id'] ?? 0);
$date = trim((string)($input['date'] ?? date('Y-m-d')));

if ($classId <= 0) {
    json_response(false, 'Valid class_id is required', null, 400);
}
if (!is_valid_date($date)) {
    json_response(false, 'Invalid date format (expected YYYY-MM-DD)', null, 400);
}

$clsStmt = $pdo->prepare('SELECT id, class_name, teacher_id FROM classes WHERE id = ? LIMIT 1');
$clsStmt->execute([$classId]);
$cls = $clsStmt->fetch(PDO::FETCH_ASSOC);
if (!$cls) {
    json_response(false, 'Class not found', null, 404);
}

if ($actor['role'] === 'teacher' && (int)$cls['teacher_id'] !== (int)$actor['id']) {
    json_response(false, 'Forbidden. You are not assigned to this class.', null, 403);
}

$stmt = $pdo->prepare("
    SELECT s.id, s.student_id, s.full_name, s.email, s.phone, a.status, a.note
    FROM class_students cs
    INNER JOIN students s ON s.id = cs.student_id
    LEFT JOIN attendance a
        ON a.student_id = s.id AND a.class_id = cs.class_id AND a.att_date = ?
    WHERE cs.class_id = ?
    ORDER BY s.full_name ASC
");
$stmt->execute([$date, $classId]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($students as &$s) {
    $s['id'] = (int)$s['id'];
}
unset($s);

json_response(true, 'Class students retrieved successfully', $students, 200, [
    'students' => $students,
    'class_id' => $classId,
    'date' => $date,
]);
