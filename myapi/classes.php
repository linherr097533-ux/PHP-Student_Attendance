<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$actor = require_auth($pdo, ['admin', 'teacher', 'student']);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $search = trim((string)($_GET['search'] ?? ''));
    $teacherFilter = isset($_GET['teacher_id']) ? (int)$_GET['teacher_id'] : 0;
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 50)));
    $offset = ($page - 1) * $perPage;

    $where = ['1=1'];
    $params = [];

    if ($actor['role'] === 'teacher') {
        $where[] = 'c.teacher_id = ?';
        $params[] = (int)$actor['id'];
    } elseif ($actor['role'] === 'student') {
        $where[] = 'EXISTS (SELECT 1 FROM class_students cs_stu WHERE cs_stu.class_id = c.id AND cs_stu.student_id = ?)';
        $params[] = (int)$actor['id'];
    } elseif ($teacherFilter > 0) {
        $where[] = 'c.teacher_id = ?';
        $params[] = $teacherFilter;
    }

    if ($search !== '') {
        $where[] = '(c.class_name LIKE ? OR COALESCE(c.class_code, "") LIKE ? OR COALESCE(c.subject_name, "") LIKE ? OR COALESCE(t.full_name, "") LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
    }

    $whereSql = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM classes c LEFT JOIN teachers t ON t.id = c.teacher_id WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT
            c.id,
            c.class_code,
            c.class_name,
            c.subject_name,
            c.academic_year,
            c.schedule_info,
            c.teacher_id,
            t.teacher_id AS teacher_code,
            t.full_name AS teacher_name,
            COUNT(DISTINCT cs.student_id) AS student_count
        FROM classes c
        LEFT JOIN teachers t ON t.id = c.teacher_id
        LEFT JOIN class_students cs ON cs.class_id = c.id
        WHERE {$whereSql}
        GROUP BY c.id, c.class_code, c.class_name, c.subject_name, c.academic_year, c.schedule_info, c.teacher_id, t.teacher_id, t.full_name
        ORDER BY c.class_name ASC
        LIMIT {$perPage} OFFSET {$offset}
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['teacher_id'] = (int)$r['teacher_id'];
        $r['student_count'] = (int)$r['student_count'];
    }
    unset($r);

    json_response(true, 'Classes retrieved successfully', $rows, 200, [
        'classes' => $rows,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => (int)ceil($total / $perPage),
        ],
    ]);
}

// Mutations restricted to Admin
if ($actor['role'] !== 'admin') {
    json_response(false, 'Forbidden. Only administrators can modify classes.', null, 403);
}

if ($method === 'POST') {
    $data = get_input_data();
    $classCode = nullable_trimmed($data['class_code'] ?? null);
    $className = trim((string)($data['class_name'] ?? ''));
    $subjectName = nullable_trimmed($data['subject_name'] ?? null);
    $academicYear = nullable_trimmed($data['academic_year'] ?? null);
    $scheduleInfo = nullable_trimmed($data['schedule_info'] ?? null);
    $teacherId = (int)($data['teacher_id'] ?? 0);

    if ($className === '' || $teacherId <= 0) {
        json_response(false, 'class_name and valid teacher_id are required', null, 400);
    }

    $tChk = $pdo->prepare('SELECT id FROM teachers WHERE id = ? LIMIT 1');
    $tChk->execute([$teacherId]);
    if (!$tChk->fetchColumn()) {
        json_response(false, 'Assigned teacher_id does not exist', null, 400);
    }

    $stmt = $pdo->prepare('INSERT INTO classes (class_code, class_name, subject_name, academic_year, schedule_info, teacher_id) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$classCode, $className, $subjectName, $academicYear, $scheduleInfo, $teacherId]);
    $newId = (int)$pdo->lastInsertId();

    json_response(true, 'Class created successfully', [
        'id' => $newId,
        'class_code' => $classCode,
        'class_name' => $className,
        'subject_name' => $subjectName,
        'academic_year' => $academicYear,
        'schedule_info' => $scheduleInfo,
        'teacher_id' => $teacherId,
    ], 201);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $data = get_input_data();
    $id = (int)($data['id'] ?? ($_GET['id'] ?? 0));
    if ($id <= 0) {
        json_response(false, 'Valid class id is required', null, 400);
    }

    $exStmt = $pdo->prepare('SELECT * FROM classes WHERE id = ? LIMIT 1');
    $exStmt->execute([$id]);
    $existing = $exStmt->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        json_response(false, 'Class not found', null, 404);
    }

    $classCode = array_key_exists('class_code', $data) ? nullable_trimmed($data['class_code']) : $existing['class_code'];
    $className = trim((string)($data['class_name'] ?? $existing['class_name']));
    $subjectName = array_key_exists('subject_name', $data) ? nullable_trimmed($data['subject_name']) : $existing['subject_name'];
    $academicYear = array_key_exists('academic_year', $data) ? nullable_trimmed($data['academic_year']) : $existing['academic_year'];
    $scheduleInfo = array_key_exists('schedule_info', $data) ? nullable_trimmed($data['schedule_info']) : $existing['schedule_info'];
    $teacherId = isset($data['teacher_id']) ? (int)$data['teacher_id'] : (int)$existing['teacher_id'];

    if ($className === '' || $teacherId <= 0) {
        json_response(false, 'class_name and valid teacher_id are required', null, 400);
    }

    $tChk = $pdo->prepare('SELECT id FROM teachers WHERE id = ? LIMIT 1');
    $tChk->execute([$teacherId]);
    if (!$tChk->fetchColumn()) {
        json_response(false, 'Assigned teacher_id does not exist', null, 400);
    }

    $stmt = $pdo->prepare('UPDATE classes SET class_code = ?, class_name = ?, subject_name = ?, academic_year = ?, schedule_info = ?, teacher_id = ? WHERE id = ?');
    $stmt->execute([$classCode, $className, $subjectName, $academicYear, $scheduleInfo, $teacherId, $id]);

    json_response(true, 'Class updated successfully', [
        'id' => $id,
        'class_code' => $classCode,
        'class_name' => $className,
        'subject_name' => $subjectName,
        'academic_year' => $academicYear,
        'schedule_info' => $scheduleInfo,
        'teacher_id' => $teacherId,
    ], 200);
}

if ($method === 'DELETE') {
    $data = get_input_data();
    $id = (int)($data['id'] ?? ($_GET['id'] ?? 0));
    if ($id <= 0) {
        json_response(false, 'Valid class id is required', null, 400);
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM class_students WHERE class_id = ?')->execute([$id]);
        $del = $pdo->prepare('DELETE FROM classes WHERE id = ?');
        $del->execute([$id]);
        if ($del->rowCount() === 0) {
            $pdo->rollBack();
            json_response(false, 'Class not found', null, 404);
        }
        $pdo->commit();
        json_response(true, 'Class deleted successfully', ['id' => $id], 200);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('classes DELETE failed: ' . $e->getMessage());
        json_response(false, 'Failed to delete class', null, 500);
    }
}

json_response(false, 'Method not allowed', null, 405);
