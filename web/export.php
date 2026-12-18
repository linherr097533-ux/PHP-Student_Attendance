<?php
require_once __DIR__ . '/includes/session.php';

$user = require_web_auth($pdo, ['admin', 'teacher', 'student']);
$role = $user['role'];

$type = trim((string)($_GET['type'] ?? 'students'));
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo = trim((string)($_GET['date_to'] ?? ''));
$classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$status = strtolower(trim((string)($_GET['status'] ?? '')));
$subject = trim((string)($_GET['subject'] ?? ''));
$search = trim((string)($_GET['search'] ?? ''));

$where = ['1=1'];
$params = [];

if ($role === 'student') {
    $where[] = 'a.student_id = ?';
    $params[] = (int)$user['id'];
} elseif ($role === 'teacher') {
    $where[] = 'c.teacher_id = ?';
    $params[] = (int)$user['id'];
}
if ($studentId > 0 && $role !== 'student') {
    $where[] = 'a.student_id = ?';
    $params[] = $studentId;
}
if ($classId > 0) {
    $where[] = 'a.class_id = ?';
    $params[] = $classId;
}
if ($status !== '' && in_array($status, ['present', 'late', 'absent', 'permission'], true)) {
    $where[] = 'a.status = ?';
    $params[] = $status;
}
if ($dateFrom !== '' && is_valid_date($dateFrom)) {
    $where[] = 'a.att_date >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '' && is_valid_date($dateTo)) {
    $where[] = 'a.att_date <= ?';
    $params[] = $dateTo;
}
if ($subject !== '') {
    $where[] = 'COALESCE(c.subject_name, "") LIKE ?';
    $params[] = '%' . $subject . '%';
}
if ($search !== '') {
    $where[] = '(s.student_id LIKE ? OR s.full_name LIKE ? OR c.class_name LIKE ? OR COALESCE(c.subject_name,"") LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);
$baseJoin = 'FROM attendance a INNER JOIN students s ON s.id = a.student_id INNER JOIN classes c ON c.id = a.class_id LEFT JOIN teachers t ON t.id = c.teacher_id';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="attendance_' . preg_replace('/[^a-z]/i', '', $type) . '_' . date('Ymd_His') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");

if ($type === 'history') {
    fputcsv($out, ['Date', 'Student ID', 'Student Name', 'Class', 'Subject', 'Status', 'Note']);
    $stmt = $pdo->prepare("SELECT a.att_date, s.student_id AS student_code, s.full_name AS student_name, c.class_name, c.subject_name, a.status, a.note {$baseJoin} WHERE {$whereSql} ORDER BY a.att_date DESC, c.class_name ASC, s.full_name ASC");
    $stmt->execute($params);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        fputcsv($out, [
            csv_safe($r['att_date']),
            csv_safe($r['student_code']),
            csv_safe($r['student_name']),
            csv_safe($r['class_name']),
            csv_safe($r['subject_name']),
            csv_safe($r['status']),
            csv_safe($r['note']),
        ]);
    }
} elseif ($type === 'classes') {
    fputcsv($out, ['Class Name', 'Subject', 'Teacher', 'Present', 'Late', 'Absent', 'Permission', 'Total', 'Attendance %']);
    $stmt = $pdo->prepare("
        SELECT c.class_name, c.subject_name, t.full_name AS teacher_name,
            SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) AS late,
            SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
            SUM(CASE WHEN a.status='permission' THEN 1 ELSE 0 END) AS permission
        {$baseJoin} WHERE {$whereSql}
        GROUP BY c.id, c.class_name, c.subject_name, t.full_name
        ORDER BY c.class_name ASC
    ");
    $stmt->execute($params);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $cs = calculate_attendance_summary($r);
        fputcsv($out, [
            csv_safe($r['class_name']),
            csv_safe($r['subject_name']),
            csv_safe($r['teacher_name']),
            $cs['present'], $cs['late'], $cs['absent'], $cs['permission'], $cs['total'], $cs['attendance_rate'] . '%',
        ]);
    }
} elseif ($type === 'monthly') {
    fputcsv($out, ['Month', 'Present', 'Late', 'Absent', 'Permission', 'Total', 'Attendance %']);
    $stmt = $pdo->prepare("
        SELECT DATE_FORMAT(a.att_date, '%Y-%m') AS month,
            SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) AS late,
            SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
            SUM(CASE WHEN a.status='permission' THEN 1 ELSE 0 END) AS permission
        {$baseJoin} WHERE {$whereSql}
        GROUP BY DATE_FORMAT(a.att_date, '%Y-%m')
        ORDER BY month DESC
    ");
    $stmt->execute($params);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $ms = calculate_attendance_summary($r);
        fputcsv($out, [
            csv_safe($r['month']),
            $ms['present'], $ms['late'], $ms['absent'], $ms['permission'], $ms['total'], $ms['attendance_rate'] . '%',
        ]);
    }
} else {
    fputcsv($out, ['Student ID', 'Full Name', 'Present', 'Late', 'Absent', 'Permission', 'Total', 'Attendance %']);
    $stmt = $pdo->prepare("
        SELECT s.student_id AS student_code, s.full_name AS student_name,
            SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) AS late,
            SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
            SUM(CASE WHEN a.status='permission' THEN 1 ELSE 0 END) AS permission
        {$baseJoin} WHERE {$whereSql}
        GROUP BY s.id, s.student_id, s.full_name
        ORDER BY s.full_name ASC
    ");
    $stmt->execute($params);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $s = calculate_attendance_summary($r);
        fputcsv($out, [
            csv_safe($r['student_code']),
            csv_safe($r['student_name']),
            $s['present'], $s['late'], $s['absent'], $s['permission'], $s['total'], $s['attendance_rate'] . '%',
        ]);
    }
}

fclose($out);
exit;
