<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(false, 'Only POST method is allowed', null, 405);
}

$actor = require_auth($pdo, ['teacher', 'admin']);
$data = get_input_data();

$classId = (int)($data['class_id'] ?? 0);
$date = trim((string)($data['date'] ?? ''));
$records = $data['records'] ?? null;

if ($classId <= 0 || !is_valid_date($date) || !is_array($records) || count($records) === 0) {
    json_response(false, 'Valid class_id, date (YYYY-MM-DD), and non-empty records array are required', null, 400);
}

$clsStmt = $pdo->prepare('SELECT id, teacher_id FROM classes WHERE id = ? LIMIT 1');
$clsStmt->execute([$classId]);
$cls = $clsStmt->fetch(PDO::FETCH_ASSOC);
if (!$cls) {
    json_response(false, 'Class not found', null, 404);
}

if ($actor['role'] === 'teacher' && (int)$cls['teacher_id'] !== (int)$actor['id']) {
    json_response(false, 'Forbidden. You can only record attendance for your assigned classes.', null, 403);
}

$allowedStatuses = ['present', 'absent', 'late', 'permission'];

// Load enrolled student IDs for this class
$enrStmt = $pdo->prepare('SELECT student_id FROM class_students WHERE class_id = ?');
$enrStmt->execute([$classId]);
$enrolledSet = array_flip(array_map('intval', $enrStmt->fetchAll(PDO::FETCH_COLUMN)));

$normalized = [];
foreach ($records as $r) {
    if (!is_array($r)) {
        json_response(false, 'Each record must be an object', null, 400);
    }
    $sid = (int)($r['student_id'] ?? 0);
    $status = strtolower(trim((string)($r['status'] ?? '')));
    $note = nullable_trimmed($r['note'] ?? null);

    if ($sid <= 0 || !in_array($status, $allowedStatuses, true)) {
        json_response(false, 'Invalid student_id or status (allowed: present, absent, late, permission)', null, 400);
    }
    if (!isset($enrolledSet[$sid])) {
        json_response(false, "Student ID {$sid} is not enrolled in class {$classId}", null, 400);
    }
    $normalized[$sid] = ['student_id' => $sid, 'status' => $status, 'note' => $note];
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("
        INSERT INTO attendance (class_id, student_id, att_date, status, marked_by, note)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            status = VALUES(status),
            marked_by = VALUES(marked_by),
            note = VALUES(note)
    ");

    $markedBy = (int)$actor['id'] > 0 ? (int)$actor['id'] : null;
    foreach ($normalized as $rec) {
        $stmt->execute([
            $classId,
            $rec['student_id'],
            $date,
            $rec['status'],
            $markedBy,
            $rec['note'],
        ]);
    }
    $pdo->commit();

    json_response(true, 'Attendance saved successfully', [
        'class_id' => $classId,
        'date' => $date,
        'saved_count' => count($normalized),
    ], 200);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('save_attendance failed: ' . $e->getMessage());
    json_response(false, 'Failed to save attendance', null, 500);
}
