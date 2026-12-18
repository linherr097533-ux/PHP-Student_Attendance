<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$actor = require_auth($pdo, ['teacher', 'admin']);
$input = array_merge($_GET, get_input_data());

$where = [];
$params = [];

if ($actor['role'] === 'teacher') {
    $where[] = 'c.teacher_id = ?';
    $params[] = (int)$actor['id'];
} elseif (!empty($input['teacher_id']) && (int)$input['teacher_id'] > 0) {
    $where[] = 'c.teacher_id = ?';
    $params[] = (int)$input['teacher_id'];
}

$sql = "
    SELECT
        c.id,
        c.class_code,
        c.class_name,
        c.subject_name,
        c.academic_year,
        c.schedule_info,
        c.teacher_id,
        t.full_name AS teacher_name,
        COUNT(DISTINCT cs.student_id) AS student_count
    FROM classes c
    LEFT JOIN teachers t ON t.id = c.teacher_id
    LEFT JOIN class_students cs ON cs.class_id = c.id
";

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' GROUP BY c.id, c.class_code, c.class_name, c.subject_name, c.academic_year, c.schedule_info, c.teacher_id, t.full_name ORDER BY c.class_name ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($classes as &$c) {
    $c['id'] = (int)$c['id'];
    $c['teacher_id'] = (int)$c['teacher_id'];
    $c['student_count'] = (int)$c['student_count'];
}
unset($c);

json_response(true, 'Classes retrieved successfully', $classes, 200, [
    'classes' => $classes,
]);
