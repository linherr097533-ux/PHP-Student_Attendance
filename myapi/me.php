<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/attendance_stats.php';

$actor = require_auth($pdo, ['admin', 'teacher', 'student']);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $classes = [];
    $summary = null;

    if ($actor['role'] === 'student') {
        $stmt = $pdo->prepare("
            SELECT
                c.id,
                c.class_code,
                c.class_name,
                c.subject_name,
                c.academic_year,
                c.schedule_info,
                c.teacher_id,
                t.full_name AS teacher_name,
                (SELECT COUNT(*) FROM class_students cs2 WHERE cs2.class_id = c.id) AS student_count
            FROM class_students cs
            INNER JOIN classes c ON c.id = cs.class_id
            LEFT JOIN teachers t ON t.id = c.teacher_id
            WHERE cs.student_id = ?
            ORDER BY c.class_name ASC
        ");
        $stmt->execute([(int)$actor['id']]);
        $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $summary = get_student_attendance_summary($pdo, (int)$actor['id']);
    } elseif ($actor['role'] === 'teacher') {
        $stmt = $pdo->prepare("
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
            WHERE c.teacher_id = ?
            GROUP BY c.id, c.class_code, c.class_name, c.subject_name, c.academic_year, c.schedule_info, c.teacher_id, t.full_name
            ORDER BY c.class_name ASC
        ");
        $stmt->execute([(int)$actor['id']]);
        $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $sumStmt = $pdo->prepare("
            SELECT
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late,
                SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent,
                SUM(CASE WHEN a.status = 'permission' THEN 1 ELSE 0 END) AS permission
            FROM attendance a
            INNER JOIN classes c ON c.id = a.class_id
            WHERE c.teacher_id = ?
        ");
        $sumStmt->execute([(int)$actor['id']]);
        $summary = calculate_attendance_summary($sumStmt->fetch(PDO::FETCH_ASSOC) ?: []);
    } else {
        $sumRow = $pdo->query("
            SELECT
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late,
                SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent,
                SUM(CASE WHEN a.status = 'permission' THEN 1 ELSE 0 END) AS permission
            FROM attendance a
            INNER JOIN classes c ON c.id = a.class_id
        ")->fetch(PDO::FETCH_ASSOC) ?: [];
        $summary = calculate_attendance_summary($sumRow);
    }

    foreach ($classes as &$c) {
        $c['id'] = (int)$c['id'];
        $c['teacher_id'] = (int)$c['teacher_id'];
        $c['student_count'] = (int)$c['student_count'];
    }
    unset($c);

    $payload = array_merge($actor, [
        'classes' => $classes,
        'summary' => $summary,
    ]);
    unset($payload['token_id'], $payload['auth_via']);

    json_response(true, 'Profile retrieved successfully', $payload, 200, [
        'role' => $actor['role'],
        'id' => $actor['id'],
        'code' => $actor['code'],
        'full_name' => $actor['full_name'],
        'email' => $actor['email'] ?? null,
        'phone' => $actor['phone'] ?? null,
        'gender' => $actor['gender'] ?? null,
        'date_of_birth' => $actor['date_of_birth'] ?? null,
        'address' => $actor['address'] ?? null,
        'classes' => $classes,
        'summary' => $summary,
    ]);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $data = get_input_data();
    $email = nullable_trimmed($data['email'] ?? null);
    $phone = nullable_trimmed($data['phone'] ?? null);

    if ($actor['role'] === 'student') {
        $address = nullable_trimmed($data['address'] ?? null);
        $stmt = $pdo->prepare('UPDATE students SET email = ?, phone = ?, address = ? WHERE id = ?');
        $stmt->execute([$email, $phone, $address, (int)$actor['id']]);
    } elseif ($actor['role'] === 'teacher') {
        $stmt = $pdo->prepare('UPDATE teachers SET email = ?, phone = ? WHERE id = ?');
        $stmt->execute([$email, $phone, (int)$actor['id']]);
    } else {
        $fullName = nullable_trimmed($data['full_name'] ?? null) ?? $actor['full_name'];
        $stmt = $pdo->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?');
        $stmt->execute([$fullName, $email, (int)$actor['id']]);
    }

    $updated = load_actor_by_role($pdo, $actor['role'], (int)$actor['id']);
    json_response(true, 'Profile updated successfully', $updated, 200);
}

json_response(false, 'Method not allowed', null, 405);
