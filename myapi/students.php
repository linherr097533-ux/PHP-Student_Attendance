<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$actor = require_auth($pdo, ['admin']);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT id, student_id, full_name, email, phone, gender, date_of_birth, address, class_id, created_at FROM students WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$student) {
            json_response(false, 'Student not found', null, 404);
        }
        $student['id'] = (int)$student['id'];
        $student['class_id'] = $student['class_id'] !== null ? (int)$student['class_id'] : null;

        $clsStmt = $pdo->prepare('SELECT c.id, c.class_name, c.subject_name FROM class_students cs INNER JOIN classes c ON c.id = cs.class_id WHERE cs.student_id = ? ORDER BY c.class_name ASC');
        $clsStmt->execute([$id]);
        $student['classes'] = $clsStmt->fetchAll(PDO::FETCH_ASSOC);

        json_response(true, 'Student retrieved successfully', $student, 200);
    }

    $search = trim((string)($_GET['search'] ?? ''));
    $classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 20)));
    $offset = ($page - 1) * $perPage;

    $where = ['1=1'];
    $params = [];

    if ($search !== '') {
        $where[] = '(s.student_id LIKE ? OR s.full_name LIKE ? OR COALESCE(s.email, "") LIKE ? OR COALESCE(s.phone, "") LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
    }
    if ($classId > 0) {
        $where[] = 'EXISTS (SELECT 1 FROM class_students cs2 WHERE cs2.student_id = s.id AND cs2.class_id = ?)';
        $params[] = $classId;
    }

    $whereSql = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM students s WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $listSql = "
        SELECT
            s.id,
            s.student_id,
            s.full_name,
            s.email,
            s.phone,
            s.gender,
            s.date_of_birth,
            s.address,
            s.class_id,
            s.created_at,
            GROUP_CONCAT(DISTINCT c.class_name ORDER BY c.class_name SEPARATOR ', ') AS class_names
        FROM students s
        LEFT JOIN class_students cs ON cs.student_id = s.id
        LEFT JOIN classes c ON c.id = cs.class_id
        WHERE {$whereSql}
        GROUP BY s.id, s.student_id, s.full_name, s.email, s.phone, s.gender, s.date_of_birth, s.address, s.class_id, s.created_at
        ORDER BY s.id DESC
        LIMIT {$perPage} OFFSET {$offset}
    ";
    $stmt = $pdo->prepare($listSql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['class_id'] = $r['class_id'] !== null ? (int)$r['class_id'] : null;
    }
    unset($r);

    json_response(true, 'Students retrieved successfully', $rows, 200, [
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => (int)ceil($total / $perPage),
        ],
    ]);
}

if ($method === 'POST') {
    require_once __DIR__ . '/add_student.php';
    exit;
}

if ($method === 'PUT' || $method === 'PATCH') {
    $data = get_input_data();
    $id = (int)($data['id'] ?? ($_GET['id'] ?? 0));
    if ($id <= 0) {
        json_response(false, 'Valid student id is required', null, 400);
    }

    $existingStmt = $pdo->prepare('SELECT * FROM students WHERE id = ? LIMIT 1');
    $existingStmt->execute([$id]);
    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        json_response(false, 'Student not found', null, 404);
    }

    $studentId = trim((string)($data['student_id'] ?? $existing['student_id']));
    $fullName = trim((string)($data['full_name'] ?? $existing['full_name']));
    $email = array_key_exists('email', $data) ? nullable_trimmed($data['email']) : $existing['email'];
    $phone = array_key_exists('phone', $data) ? nullable_trimmed($data['phone']) : $existing['phone'];
    $gender = array_key_exists('gender', $data) ? nullable_trimmed($data['gender']) : $existing['gender'];
    $dob = array_key_exists('date_of_birth', $data) ? nullable_trimmed($data['date_of_birth']) : $existing['date_of_birth'];
    $address = array_key_exists('address', $data) ? nullable_trimmed($data['address']) : $existing['address'];
    $newPassword = (string)($data['password'] ?? '');

    if ($studentId === '' || $fullName === '') {
        json_response(false, 'student_id and full_name are required', null, 400);
    }
    if ($dob !== null && !is_valid_date($dob)) {
        json_response(false, 'Invalid date_of_birth (expected YYYY-MM-DD)', null, 400);
    }
    if ($newPassword !== '' && strlen($newPassword) < 6) {
        json_response(false, 'Password must be at least 6 characters', null, 400);
    }

    try {
        $passwordHash = $newPassword !== '' ? password_hash($newPassword, PASSWORD_DEFAULT) : $existing['password_hash'];
        $stmt = $pdo->prepare('
            UPDATE students
            SET student_id = ?, full_name = ?, email = ?, phone = ?, gender = ?, date_of_birth = ?, address = ?, password_hash = ?
            WHERE id = ?
        ');
        $stmt->execute([$studentId, $fullName, $email, $phone, $gender, $dob, $address, $passwordHash, $id]);

        $updated = load_actor_by_role($pdo, 'student', $id);
        json_response(true, 'Student updated successfully', $updated, 200);
    } catch (PDOException $e) {
        if ((string)$e->getCode() === '23000') {
            json_response(false, 'Student ID already exists', null, 409);
        }
        error_log('students PUT failed: ' . $e->getMessage());
        json_response(false, 'Database error', null, 500);
    }
}

if ($method === 'DELETE') {
    $data = get_input_data();
    $id = (int)($data['id'] ?? ($_GET['id'] ?? 0));
    if ($id <= 0) {
        json_response(false, 'Valid student id is required', null, 400);
    }

    $stmt = $pdo->prepare('DELETE FROM students WHERE id = ?');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) {
        json_response(false, 'Student not found', null, 404);
    }

    $tokDel = $pdo->prepare("DELETE FROM api_tokens WHERE role = 'student' AND user_id = ?");
    $tokDel->execute([$id]);

    json_response(true, 'Student deleted successfully', ['id' => $id], 200);
}

json_response(false, 'Method not allowed', null, 405);
