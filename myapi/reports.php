<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/attendance_stats.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(false, 'Only GET method is allowed', null, 405);
}

$actor = require_auth($pdo, ['admin', 'teacher', 'student']);

$type = trim((string)($_GET['type'] ?? 'overview'));
$classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo = trim((string)($_GET['date_to'] ?? ''));
$search = trim((string)($_GET['search'] ?? ''));
$export = strtolower(trim((string)($_GET['export'] ?? '')));

if ($dateFrom !== '' && !is_valid_date($dateFrom)) {
    json_response(false, 'Invalid date_from (expected YYYY-MM-DD)', null, 400);
}
if ($dateTo !== '' && !is_valid_date($dateTo)) {
    json_response(false, 'Invalid date_to (expected YYYY-MM-DD)', null, 400);
}

$where = ['1=1'];
$params = [];

if ($actor['role'] === 'student') {
    if ($studentId > 0 && $studentId !== (int)$actor['id']) {
        json_response(false, 'Forbidden. Students can only access their own attendance records.', null, 403);
    }
    $where[] = 'a.student_id = ?';
    $params[] = (int)$actor['id'];
} elseif ($actor['role'] === 'teacher') {
    $where[] = 'c.teacher_id = ?';
    $params[] = (int)$actor['id'];
}

if ($classId > 0) {
    $where[] = 'a.class_id = ?';
    $params[] = $classId;
}
if ($studentId > 0 && $actor['role'] !== 'student') {
    $where[] = 'a.student_id = ?';
    $params[] = $studentId;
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
    $where[] = '(s.student_id LIKE ? OR s.full_name LIKE ? OR c.class_name LIKE ? OR COALESCE(c.subject_name, "") LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}

$whereSql = implode(' AND ', $where);
$baseJoin = "
    FROM attendance a
    INNER JOIN students s ON s.id = a.student_id
    INNER JOIN classes c ON c.id = a.class_id
";

// Overall summary
$ovStmt = $pdo->prepare("
    SELECT
        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present,
        SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late,
        SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent,
        SUM(CASE WHEN a.status = 'permission' THEN 1 ELSE 0 END) AS permission
    {$baseJoin}
    WHERE {$whereSql}
");
$ovStmt->execute($params);
$overview = calculate_attendance_summary($ovStmt->fetch(PDO::FETCH_ASSOC) ?: []);

// Per-student summary
$stuStmt = $pdo->prepare("
    SELECT
        s.id AS student_id,
        s.student_id AS student_code,
        s.full_name AS student_name,
        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present,
        SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late,
        SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent,
        SUM(CASE WHEN a.status = 'permission' THEN 1 ELSE 0 END) AS permission
    {$baseJoin}
    WHERE {$whereSql}
    GROUP BY s.id, s.student_id, s.full_name
    ORDER BY s.full_name ASC
");
$stuStmt->execute($params);
$studentRows = [];
foreach ($stuStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $studentRows[] = array_merge([
        'student_id' => (int)$row['student_id'],
        'student_code' => $row['student_code'],
        'student_name' => $row['student_name'],
    ], calculate_attendance_summary($row));
}

// Per-class summary
$clsStmt = $pdo->prepare("
    SELECT
        c.id AS class_id,
        c.class_name,
        c.subject_name,
        t.full_name AS teacher_name,
        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present,
        SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late,
        SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent,
        SUM(CASE WHEN a.status = 'permission' THEN 1 ELSE 0 END) AS permission
    FROM attendance a
    INNER JOIN students s ON s.id = a.student_id
    INNER JOIN classes c ON c.id = a.class_id
    LEFT JOIN teachers t ON t.id = c.teacher_id
    WHERE {$whereSql}
    GROUP BY c.id, c.class_name, c.subject_name, t.full_name
    ORDER BY c.class_name ASC
");
$clsStmt->execute($params);
$classRows = [];
foreach ($clsStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $classRows[] = array_merge([
        'class_id' => (int)$row['class_id'],
        'class_name' => $row['class_name'],
        'subject_name' => $row['subject_name'],
        'teacher_name' => $row['teacher_name'],
    ], calculate_attendance_summary($row));
}

// Daily, weekly, and monthly period summaries using a single parameterized template
$periodSpecs = [
    'daily' => ['key' => 'day', 'expr' => "DATE_FORMAT(a.att_date, '%Y-%m-%d')"],
    'weekly' => ['key' => 'week', 'expr' => "CONCAT(YEAR(a.att_date), '-W', LPAD(WEEK(a.att_date, 1), 2, '0'))"],
    'monthly' => ['key' => 'month', 'expr' => "DATE_FORMAT(a.att_date, '%Y-%m')"],
];
$periodData = [];
foreach ($periodSpecs as $bucket => $spec) {
    $pStmt = $pdo->prepare("
        SELECT
            {$spec['expr']} AS period_label,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late,
            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent,
            SUM(CASE WHEN a.status = 'permission' THEN 1 ELSE 0 END) AS permission
        {$baseJoin}
        WHERE {$whereSql}
        GROUP BY {$spec['expr']}
        ORDER BY period_label DESC
    ");
    $pStmt->execute($params);
    $periodData[$bucket] = [];
    foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $periodData[$bucket][] = array_merge([
            $spec['key'] => $row['period_label'],
        ], calculate_attendance_summary($row));
    }
}
$dailyRows = $periodData['daily'];
$weeklyRows = $periodData['weekly'];
$monthlyRows = $periodData['monthly'];

if ($export === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="attendance_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    if ($type === 'classes') {
        fputcsv($out, ['Class ID', 'Class Name', 'Subject', 'Teacher', 'Present', 'Late', 'Absent', 'Permission', 'Total', 'Attendance %']);
        foreach ($classRows as $r) {
            fputcsv($out, [
                $r['class_id'],
                csv_safe($r['class_name']),
                csv_safe($r['subject_name']),
                csv_safe($r['teacher_name']),
                $r['present'],
                $r['late'],
                $r['absent'],
                $r['permission'],
                $r['total'],
                $r['attendance_rate'] . '%',
            ]);
        }
    } elseif ($type === 'monthly') {
        fputcsv($out, ['Month', 'Present', 'Late', 'Absent', 'Permission', 'Total', 'Attendance %']);
        foreach ($monthlyRows as $r) {
            fputcsv($out, [
                csv_safe($r['month']),
                $r['present'],
                $r['late'],
                $r['absent'],
                $r['permission'],
                $r['total'],
                $r['attendance_rate'] . '%',
            ]);
        }
    } else {
        fputcsv($out, ['Student Code', 'Full Name', 'Present', 'Late', 'Absent', 'Permission', 'Total', 'Attendance %']);
        foreach ($studentRows as $r) {
            fputcsv($out, [
                csv_safe($r['student_code']),
                csv_safe($r['student_name']),
                $r['present'],
                $r['late'],
                $r['absent'],
                $r['permission'],
                $r['total'],
                $r['attendance_rate'] . '%',
            ]);
        }
    }
    fclose($out);
    exit;
}

$dataPayload = [
    'overview' => $overview,
    'students' => $studentRows,
    'classes' => $classRows,
    'daily' => $dailyRows,
    'weekly' => $weeklyRows,
    'monthly' => $monthlyRows,
];

json_response(true, 'Attendance report generated successfully', $dataPayload, 200);
