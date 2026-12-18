<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

require_auth($pdo, ['admin']);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT id, teacher_id, full_name, email, phone, department, created_at FROM teachers WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $teacher = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$teacher) {
            json_response(false, 'Teacher not found', null, 404);
        }
        $teacher['id'] = (int)$teacher['id'];

        $clsStmt = $pdo->prepare('SELECT id, class_name, subject_name FROM classes WHERE teacher_id = ? ORDER BY class_name ASC');
        $clsStmt->execute([$id]);
        $teacher['classes'] = $clsStmt->fetchAll(PDO::FETCH_ASSOC);

        json_response(true, 'Teacher retrieved successfully', $teacher, 200);
    }

    $search = trim((string)($_GET['search'] ?? ''));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 20)));
    $offset = ($page - 1) * $perPage;

    $where = ['1=1'];
    $params = [];
    if ($search !== '') {
        $where[] = '(t.teacher_id LIKE ? OR t.full_name LIKE ? OR COALESCE(t.email, "") LIKE ? OR COALESCE(t.department, "") LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
    }
    $whereSql = implode(' AND ', $where);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM teachers t WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT
            t.id,
            t.teacher_id,
            t.full_name,
            t.email,
            t.phone,
            t.department,
            t.created_at,
            COUNT(c.id) AS class_count
        FROM teachers t
        LEFT JOIN classes c ON c.teacher_id = t.id
        WHERE {$whereSql}
        GROUP BY t.id, t.teacher_id, t.full_name, t.email, t.phone, t.department, t.created_at
        ORDER BY t.id DESC
        LIMIT {$perPage} OFFSET {$offset}
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['class_count'] = (int)$r['class_count'];
    }
    unset($r);

    json_response(true, 'Teachers retrieved successfully', $rows, 200, [
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => (int)ceil($total / $perPage),
        ],
    ]);
}

if ($method === 'POST') {
    require_once __DIR__ . '/add_teacher.php';
    exit;
}

if ($method === 'PUT' || $method === 'PATCH') {
    $data = get_input_data();
    $id = (int)($data['id'] ?? ($_GET['id'] ?? 0));
    if ($id <= 0) {
        json_response(false, 'Valid teacher id is required', null, 400);
    }

    $existingStmt = $pdo->prepare('SELECT * FROM teachers WHERE id = ? LIMIT 1');
    $existingStmt->execute([$id]);
    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        json_response(false, 'Teacher not found', null, 404);
    }

    $teacherId = trim((string)($data['teacher_id'] ?? $existing['teacher_id']));
    $fullName = trim((string)($data['full_name'] ?? $existing['full_name']));
    $email = array_key_exists('email', $data) ? nullable_trimmed($data['email']) : $existing['email'];
    $phone = array_key_exists('phone', $data) ? nullable_trimmed($data['phone']) : $existing['phone'];
    $department = array_key_exists('department', $data) ? nullable_trimmed($data['department']) : $existing['department'];
    $newPassword = (string)($data['password'] ?? '');

    if ($teacherId === '' || $fullName === '') {
        json_response(false, 'teacher_id and full_name are required', null, 400);
    }
    if ($newPassword !== '' && strlen($newPassword) < 6) {
        json_response(false, 'Password must be at least 6 characters', null, 400);
    }

    try {
        $passwordHash = $newPassword !== '' ? password_hash($newPassword, PASSWORD_DEFAULT) : $existing['password_hash'];
        $stmt = $pdo->prepare('
            UPDATE teachers
            SET teacher_id = ?, full_name = ?, email = ?, phone = ?, department = ?, password_hash = ?
            WHERE id = ?
        ');
        $stmt->execute([$teacherId, $fullName, $email, $phone, $department, $passwordHash, $id]);

        $updated = load_actor_by_role($pdo, 'teacher', $id);
        json_response(true, 'Teacher updated successfully', $updated, 200);
    } catch (PDOException $e) {
        if ((string)$e->getCode() === '23000') {
            json_response(false, 'Teacher ID already exists', null, 409);
        }
        error_log('teachers PUT failed: ' . $e->getMessage());
        json_response(false, 'Database error', null, 500);
    }
}

if ($method === 'DELETE') {
    $data = get_input_data();
    $id = (int)($data['id'] ?? ($_GET['id'] ?? 0));
    if ($id <= 0) {
        json_response(false, 'Valid teacher id is required', null, 400);
    }

    $clsCntStmt = $pdo->prepare('SELECT COUNT(*) FROM classes WHERE teacher_id = ?');
    $clsCntStmt->execute([$id]);
    if ((int)$clsCntStmt->fetchColumn() > 0) {
        json_response(false, 'Cannot delete teacher who still has assigned classes. Reassign classes first.', null, 409);
    }

    $stmt = $pdo->prepare('DELETE FROM teachers WHERE id = ?');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) {
        json_response(false, 'Teacher not found', null, 404);
    }

    $tokDel = $pdo->prepare("DELETE FROM api_tokens WHERE role = 'teacher' AND user_id = ?");
    $tokDel->execute([$id]);

    json_response(true, 'Teacher deleted successfully', ['id' => $id], 200);
}

json_response(false, 'Method not allowed', null, 405);
