<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(false, 'Only GET method is allowed', null, 405);
}

$actor = require_auth($pdo, ['admin', 'teacher']);

if ($actor['role'] === 'teacher') {
    $stmt = $pdo->prepare("
        SELECT DISTINCT s.id, s.student_id, s.full_name, s.email, s.phone
        FROM students s
        INNER JOIN class_students cs ON cs.student_id = s.id
        INNER JOIN classes c ON c.id = cs.class_id
        WHERE c.teacher_id = ?
        ORDER BY s.full_name ASC
    ");
    $stmt->execute([(int)$actor['id']]);
} else {
    $stmt = $pdo->query("
        SELECT id, student_id, full_name, email, phone
        FROM students
        ORDER BY full_name ASC
    ");
}

$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($students as &$s) {
    $s['id'] = (int)$s['id'];
}
unset($s);

json_response(true, 'Students retrieved successfully', $students, 200, [
    'students' => $students,
]);
