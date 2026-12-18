<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/attendance_stats.php';

$actor = require_auth($pdo, ['admin', 'teacher', 'student']);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $dateFrom = trim((string)($_GET['date_from'] ?? ''));
    $dateTo = trim((string)($_GET['date_to'] ?? ''));
    $classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
    $subject = trim((string)($_GET['subject'] ?? ''));
    $studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
    $status = strtolower(trim((string)($_GET['status'] ?? '')));
    $search = trim((string)($_GET['search'] ?? ''));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 25)));
    $offset = ($page - 1) * $perPage;

    if ($dateFrom !== '' && !is_valid_date($dateFrom)) {
        json_response(false, 'Invalid date_from (expected YYYY-MM-DD)', null, 400);
    }
    if ($dateTo !== '' && !is_valid_date($dateTo)) {
        json_response(false, 'Invalid date_to (expected YYYY-MM-DD)', null, 400);
    }
    if ($status !== '' && !in_array($status, ['present', 'late', 'absent', 'permission'], true)) {
        json_response(false, 'Invalid status filter', null, 400);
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

    if ($studentId > 0 && $actor['role'] !== 'student') {
        $where[] = 'a.student_id = ?';
        $params[] = $studentId;
    }
    if ($classId > 0) {
        $where[] = 'a.class_id = ?';
        $params[] = $classId;
    }
    if ($subject !== '') {
        $where[] = 'COALESCE(c.subject_name, "") LIKE ?';
        $params[] = '%' . $subject . '%';
    }
    if ($dateFrom !== '') {
        $where[] = 'a.att_date >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo !== '') {
        $where[] = 'a.att_date <= ?';
        $params[] = $dateTo;
    }
    if ($status !== '') {
        $where[] = 'a.status = ?';
        $params[] = $status;
    }
    if ($search !== '') {
        $where[] = '(s.student_id LIKE ? OR s.full_name LIKE ? OR c.class_name LIKE ? OR COALESCE(c.subject_name, "") LIKE ? OR COALESCE(a.note, "") LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }

    $whereSql = implode(' AND ', $where);
    $joinSql = "
        FROM attendance a
        INNER JOIN students s ON s.id = a.student_id
        INNER JOIN classes c ON c.id = a.class_id
        LEFT JOIN teachers t ON t.id = c.teacher_id
    ";

    $countStmt = $pdo->prepare("SELECT COUNT(*) {$joinSql} WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sumStmt = $pdo->prepare("
        SELECT
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late,
            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent,
            SUM(CASE WHEN a.status = 'permission' THEN 1 ELSE 0 END) AS permission
        {$joinSql}
        WHERE {$whereSql}
    ");
    $sumStmt->execute($params);
    $summary = calculate_attendance_summary($sumStmt->fetch(PDO::FETCH_ASSOC) ?: []);

    $stmt = $pdo->prepare("
        SELECT
            a.id,
            a.att_date AS date,
            a.att_date,
            a.status,
            a.note,
            a.class_id,
            c.class_name,
            c.subject_name,
            a.student_id,
            s.student_id AS student_code,
            s.full_name AS student_name,
            c.teacher_id,
            t.full_name AS teacher_name
        {$joinSql}
        WHERE {$whereSql}
        ORDER BY a.att_date DESC, c.class_name ASC, s.full_name ASC
        LIMIT {$perPage} OFFSET {$offset}
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['class_id'] = (int)$r['class_id'];
        $r['student_id'] = (int)$r['student_id'];
        $r['teacher_id'] = (int)$r['teacher_id'];
    }
    unset($r);

    json_response(true, 'Attendance history retrieved successfully', $rows, 200, [
        'records' => $rows,
        'summary' => $summary,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => (int)ceil($total / $perPage),
        ],
    ]);
}

if ($actor['role'] === 'student') {
    json_response(false, 'Forbidden. Students cannot modify attendance records.', null, 403);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $data = get_input_data();
    $id = (int)($data['id'] ?? ($_GET['id'] ?? 0));
    $status = strtolower(trim((string)($data['status'] ?? '')));
    $note = array_key_exists('note', $data) ? nullable_trimmed($data['note']) : null;

    if ($id <= 0 || !in_array($status, ['present', 'late', 'absent', 'permission'], true)) {
        json_response(false, 'Valid attendance id and status are required', null, 400);
    }

    $exStmt = $pdo->prepare('SELECT a.id, a.class_id, c.teacher_id FROM attendance a INNER JOIN classes c ON c.id = a.class_id WHERE a.id = ? LIMIT 1');
    $exStmt->execute([$id]);
    $existing = $exStmt->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        json_response(false, 'Attendance record not found', null, 404);
    }
    if ($actor['role'] === 'teacher' && (int)$existing['teacher_id'] !== (int)$actor['id']) {
        json_response(false, 'Forbidden. You can only edit attendance for your assigned classes.', null, 403);
    }

    $upd = $pdo->prepare('UPDATE attendance SET status = ?, note = ?, marked_by = ? WHERE id = ?');
    $upd->execute([$status, $note, (int)$actor['id'] > 0 ? (int)$actor['id'] : null, $id]);

    json_response(true, 'Attendance record updated successfully', ['id' => $id, 'status' => $status, 'note' => $note], 200);
}

if ($method === 'DELETE') {
    $data = get_input_data();
    $id = (int)($data['id'] ?? ($_GET['id'] ?? 0));
    if ($id <= 0) {
        json_response(false, 'Valid attendance id is required', null, 400);
    }

    $exStmt = $pdo->prepare('SELECT a.id, c.teacher_id FROM attendance a INNER JOIN classes c ON c.id = a.class_id WHERE a.id = ? LIMIT 1');
    $exStmt->execute([$id]);
    $existing = $exStmt->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        json_response(false, 'Attendance record not found', null, 404);
    }
    if ($actor['role'] === 'teacher' && (int)$existing['teacher_id'] !== (int)$actor['id']) {
        json_response(false, 'Forbidden. You can only delete attendance for your assigned classes.', null, 403);
    }

    $pdo->prepare('DELETE FROM attendance WHERE id = ?')->execute([$id]);
    json_response(true, 'Attendance record deleted successfully', ['id' => $id], 200);
}

json_response(false, 'Method not allowed', null, 405);
