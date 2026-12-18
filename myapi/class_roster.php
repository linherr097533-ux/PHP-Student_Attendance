<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$actor = require_auth($pdo, ['admin', 'teacher']);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $classId = (int)($_GET['class_id'] ?? 0);
    if ($classId <= 0) {
        json_response(false, 'Valid class_id is required', null, 400);
    }

    $clsStmt = $pdo->prepare('SELECT id, class_name, subject_name, teacher_id FROM classes WHERE id = ? LIMIT 1');
    $clsStmt->execute([$classId]);
    $cls = $clsStmt->fetch(PDO::FETCH_ASSOC);
    if (!$cls) {
        json_response(false, 'Class not found', null, 404);
    }

    if ($actor['role'] === 'teacher' && (int)$cls['teacher_id'] !== (int)$actor['id']) {
        json_response(false, 'Forbidden. You are not assigned to this class.', null, 403);
    }

    $stmt = $pdo->prepare("
        SELECT s.id, s.student_id, s.full_name, s.email, s.phone, cs.enrolled_at
        FROM class_students cs
        INNER JOIN students s ON s.id = cs.student_id
        WHERE cs.class_id = ?
        ORDER BY s.full_name ASC
    ");
    $stmt->execute([$classId]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($students as &$s) {
        $s['id'] = (int)$s['id'];
    }
    unset($s);

    json_response(true, 'Class roster retrieved successfully', $students, 200, [
        'class' => $cls,
        'students' => $students,
    ]);
}

if ($actor['role'] !== 'admin') {
    json_response(false, 'Forbidden. Only administrators can modify class rosters.', null, 403);
}

if ($method === 'POST') {
    $data = get_input_data();
    $classId = (int)($data['class_id'] ?? 0);
    $studentIds = [];
    if (isset($data['student_ids']) && is_array($data['student_ids'])) {
        $studentIds = array_map('intval', $data['student_ids']);
    } elseif (isset($data['student_id'])) {
        $studentIds = [(int)$data['student_id']];
    }
    $studentIds = array_values(array_unique(array_filter($studentIds, fn($id) => $id > 0)));

    if ($classId <= 0 || empty($studentIds)) {
        json_response(false, 'Valid class_id and student_id(s) are required', null, 400);
    }

    $clsChk = $pdo->prepare('SELECT id FROM classes WHERE id = ? LIMIT 1');
    $clsChk->execute([$classId]);
    if (!$clsChk->fetchColumn()) {
        json_response(false, 'Class not found', null, 404);
    }

    $pdo->beginTransaction();
    try {
        $stuChk = $pdo->prepare('SELECT id FROM students WHERE id = ? LIMIT 1');
        $ins = $pdo->prepare('INSERT IGNORE INTO class_students (class_id, student_id) VALUES (?, ?)');
        $enrolled = 0;

        foreach ($studentIds as $sid) {
            $stuChk->execute([$sid]);
            if (!$stuChk->fetchColumn()) {
                $pdo->rollBack();
                json_response(false, "Student ID {$sid} not found", null, 404);
            }
            $ins->execute([$classId, $sid]);
            $enrolled += $ins->rowCount();
        }
        $pdo->commit();
        json_response(true, 'Roster updated successfully', [
            'class_id' => $classId,
            'newly_enrolled' => $enrolled,
        ], 200);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('class_roster POST failed: ' . $e->getMessage());
        json_response(false, 'Failed to update roster', null, 500);
    }
}

if ($method === 'DELETE') {
    $data = get_input_data();
    $classId = (int)($data['class_id'] ?? ($_GET['class_id'] ?? 0));
    $studentId = (int)($data['student_id'] ?? ($_GET['student_id'] ?? 0));

    if ($classId <= 0 || $studentId <= 0) {
        json_response(false, 'Valid class_id and student_id are required', null, 400);
    }

    $stmt = $pdo->prepare('DELETE FROM class_students WHERE class_id = ? AND student_id = ?');
    $stmt->execute([$classId, $studentId]);
    if ($stmt->rowCount() === 0) {
        json_response(false, 'Enrollment record not found', null, 404);
    }

    json_response(true, 'Student removed from class', ['class_id' => $classId, 'student_id' => $studentId], 200);
}

json_response(false, 'Method not allowed', null, 405);
