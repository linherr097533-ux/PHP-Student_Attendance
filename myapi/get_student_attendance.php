<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/attendance_stats.php';

$actor = require_auth($pdo, ['student', 'teacher', 'admin']);
$input = array_merge($_GET, get_input_data());

$requestedStudentId = (int)($input['student_id'] ?? 0);

if ($actor['role'] === 'student') {
    if ($requestedStudentId > 0 && $requestedStudentId !== (int)$actor['id']) {
        json_response(false, 'Forbidden. Students can only access their own attendance records.', null, 403);
    }
    $studentId = (int)$actor['id'];
} else {
    $studentId = $requestedStudentId;
    if ($studentId <= 0) {
        json_response(false, 'Valid student_id is required', null, 400);
    }
    $chk = $pdo->prepare('SELECT id FROM students WHERE id = ? LIMIT 1');
    $chk->execute([$studentId]);
    if (!$chk->fetchColumn()) {
        json_response(false, 'Student not found', null, 404);
    }
}

$restrictTeacherId = null;
if ($actor['role'] === 'teacher') {
    $restrictTeacherId = (int)$actor['id'];
    $enrChk = $pdo->prepare('
        SELECT 1
        FROM class_students cs
        INNER JOIN classes c ON c.id = cs.class_id
        WHERE cs.student_id = ? AND c.teacher_id = ?
        LIMIT 1
    ');
    $enrChk->execute([$studentId, $restrictTeacherId]);
    if (!$enrChk->fetchColumn()) {
        json_response(false, 'Forbidden. Student is not enrolled in any of your classes.', null, 403);
    }
}

$classId = isset($input['class_id']) && (int)$input['class_id'] > 0 ? (int)$input['class_id'] : null;
$status = isset($input['status']) ? strtolower(trim((string)$input['status'])) : '';
$dateFrom = trim((string)($input['date_from'] ?? ''));
$dateTo = trim((string)($input['date_to'] ?? ''));
$search = trim((string)($input['search'] ?? ''));

if ($status !== '' && !in_array($status, ['present', 'late', 'absent', 'permission'], true)) {
    json_response(false, 'Invalid status filter', null, 400);
}
if ($dateFrom !== '' && !is_valid_date($dateFrom)) {
    json_response(false, 'Invalid date_from filter', null, 400);
}
if ($dateTo !== '' && !is_valid_date($dateTo)) {
    json_response(false, 'Invalid date_to filter', null, 400);
}

$where = ['a.student_id = ?'];
$params = [$studentId];

if ($restrictTeacherId !== null) {
    $where[] = 'c.teacher_id = ?';
    $params[] = $restrictTeacherId;
}
if ($classId !== null) {
    $where[] = 'a.class_id = ?';
    $params[] = $classId;
}
if ($status !== '') {
    $where[] = 'a.status = ?';
    $params[] = $status;
}
if ($dateFrom !== '') {
    $where[] = 'a.att_date >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'a.att_date <= ?';
    $params[] = $dateTo;
}
if ($search !== '') {
    $where[] = '(c.class_name LIKE ? OR COALESCE(c.subject_name, "") LIKE ? OR a.att_date LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql = "
    SELECT
        a.id,
        a.att_date AS date,
        a.att_date,
        a.status,
        a.note,
        a.class_id,
        c.class_name,
        c.subject_name
    FROM attendance a
    INNER JOIN classes c ON c.id = a.class_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY a.att_date DESC, a.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($records as &$r) {
    $r['id'] = (int)$r['id'];
    $r['class_id'] = (int)$r['class_id'];
}
unset($r);

// Summary reflects full student stats (with class/date/teacher scope, without status filter so totals stay accurate)
$summary = get_student_attendance_summary(
    $pdo,
    $studentId,
    $classId,
    $dateFrom !== '' ? $dateFrom : null,
    $dateTo !== '' ? $dateTo : null,
    $restrictTeacherId
);

json_response(true, 'Attendance retrieved successfully', $records, 200, [
    'records' => $records,
    'summary' => $summary,
]);
