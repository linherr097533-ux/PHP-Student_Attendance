<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_web_auth($pdo, ['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $studentCode = trim((string)($_POST['student_id'] ?? ''));
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $email = nullable_trimmed($_POST['email'] ?? null);
        $phone = nullable_trimmed($_POST['phone'] ?? null);
        $gender = nullable_trimmed($_POST['gender'] ?? null);
        $dob = nullable_trimmed($_POST['date_of_birth'] ?? null);
        $address = nullable_trimmed($_POST['address'] ?? null);
        $classId = isset($_POST['class_id']) && (int)$_POST['class_id'] > 0 ? (int)$_POST['class_id'] : null;

        if ($studentCode === '' || $fullName === '' || strlen($password) < 6) {
            set_flash('error', 'Student ID, Full Name, and Password (min 6 chars) are required.');
        } elseif ($dob !== null && !is_valid_date($dob)) {
            set_flash('error', 'Invalid Date of Birth format.');
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('INSERT INTO students (student_id, full_name, email, phone, gender, date_of_birth, address, password_hash, class_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$studentCode, $fullName, $email, $phone, $gender, $dob, $address, password_hash($password, PASSWORD_DEFAULT), $classId]);
                $newId = (int)$pdo->lastInsertId();
                if ($classId !== null) {
                    $pdo->prepare('INSERT IGNORE INTO class_students (class_id, student_id) VALUES (?, ?)')->execute([$classId, $newId]);
                }
                $pdo->commit();
                set_flash('success', "Student {$fullName} ({$studentCode}) created successfully.");
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('error', (string)$ex->getCode() === '23000' ? 'Student ID already exists.' : 'Failed to create student.');
            }
        }
        header('Location: students.php');
        exit;
    }

    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $studentCode = trim((string)($_POST['student_id'] ?? ''));
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $email = nullable_trimmed($_POST['email'] ?? null);
        $phone = nullable_trimmed($_POST['phone'] ?? null);
        $gender = nullable_trimmed($_POST['gender'] ?? null);
        $dob = nullable_trimmed($_POST['date_of_birth'] ?? null);
        $address = nullable_trimmed($_POST['address'] ?? null);
        $newPass = (string)($_POST['password'] ?? '');

        if ($id <= 0 || $studentCode === '' || $fullName === '') {
            set_flash('error', 'Valid ID, Student ID, and Full Name are required.');
        } elseif ($dob !== null && !is_valid_date($dob)) {
            set_flash('error', 'Invalid Date of Birth format.');
        } elseif ($newPass !== '' && strlen($newPass) < 6) {
            set_flash('error', 'New password must be at least 6 characters.');
        } else {
            try {
                if ($newPass !== '') {
                    $stmt = $pdo->prepare('UPDATE students SET student_id=?, full_name=?, email=?, phone=?, gender=?, date_of_birth=?, address=?, password_hash=? WHERE id=?');
                    $stmt->execute([$studentCode, $fullName, $email, $phone, $gender, $dob, $address, password_hash($newPass, PASSWORD_DEFAULT), $id]);
                } else {
                    $stmt = $pdo->prepare('UPDATE students SET student_id=?, full_name=?, email=?, phone=?, gender=?, date_of_birth=?, address=? WHERE id=?');
                    $stmt->execute([$studentCode, $fullName, $email, $phone, $gender, $dob, $address, $id]);
                }
                set_flash('success', 'Student updated successfully.');
            } catch (PDOException $ex) {
                set_flash('error', (string)$ex->getCode() === '23000' ? 'Student ID already exists.' : 'Failed to update student.');
            }
        }
        header('Location: students.php');
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('DELETE FROM students WHERE id = ?')->execute([$id]);
            $pdo->prepare("DELETE FROM api_tokens WHERE role = 'student' AND user_id = ?")->execute([$id]);
            set_flash('success', 'Student deleted.');
        }
        header('Location: students.php');
        exit;
    }
}

$search = trim((string)($_GET['search'] ?? ''));
$classFilter = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$classes = $pdo->query('SELECT id, class_name FROM classes ORDER BY class_name ASC')->fetchAll(PDO::FETCH_ASSOC);

$editStudent = null;
if ($editId > 0) {
    $eStmt = $pdo->prepare('SELECT * FROM students WHERE id = ? LIMIT 1');
    $eStmt->execute([$editId]);
    $editStudent = $eStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$where = ['1=1'];
$params = [];
if ($search !== '') {
    $where[] = '(s.student_id LIKE ? OR s.full_name LIKE ? OR COALESCE(s.email,"") LIKE ? OR COALESCE(s.phone,"") LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($classFilter > 0) {
    $where[] = 'EXISTS (SELECT 1 FROM class_students cs2 WHERE cs2.student_id = s.id AND cs2.class_id = ?)';
    $params[] = $classFilter;
}
$whereSql = implode(' AND ', $where);

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM students s WHERE {$whereSql}");
$cntStmt->execute($params);
$totalRows = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$listStmt = $pdo->prepare("
    SELECT s.*, GROUP_CONCAT(DISTINCT c.class_name ORDER BY c.class_name SEPARATOR ', ') AS enrolled_classes
    FROM students s
    LEFT JOIN class_students cs ON cs.student_id = s.id
    LEFT JOIN classes c ON c.id = cs.class_id
    WHERE {$whereSql}
    GROUP BY s.id
    ORDER BY s.id DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$listStmt->execute($params);
$students = $listStmt->fetchAll(PDO::FETCH_ASSOC);

render_header('Student Management', $user, 'students', 'green', 'គ្រប់គ្រងគណនីនិស្សិត · Create, view details, edit, and enroll students');
?>

<section class="card-hero">
    <div class="toolbar-between">
        <div class="person-cell">
            <span class="icon-circle icon-circle--sm"><?= android_icon('person', 22) ?></span>
            <h2 class="card-title" style="margin:0;"><?= $editStudent ? 'Edit Student: ' . e($editStudent['full_name']) : 'Add New Student' ?></h2>
        </div>
        <?php if ($editStudent): ?>
            <a class="btn btn-sm btn-secondary" href="students.php">Cancel Edit</a>
        <?php endif; ?>
    </div>

    <form method="post" action="students.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editStudent ? 'update' : 'create' ?>">
        <?php if ($editStudent): ?>
            <input type="hidden" name="id" value="<?= (int)$editStudent['id'] ?>">
        <?php endif; ?>

        <div class="form-grid">
            <div class="form-group">
                <label>Student ID *</label>
                <input type="text" name="student_id" value="<?= e($editStudent['student_id'] ?? '') ?>" placeholder="e.g. sala10" required>
            </div>
            <div class="form-group">
                <label>Full Name *</label>
                <input type="text" name="full_name" value="<?= e($editStudent['full_name'] ?? '') ?>" placeholder="Full Name" required>
            </div>
            <div class="form-group">
                <label><?= $editStudent ? 'New Password (optional)' : 'Password * (min 6 chars)' ?></label>
                <div class="input-wrap">
                    <input type="password" id="studentPassword" name="password" <?= $editStudent ? '' : 'required' ?> minlength="6" placeholder="••••••">
                    <?= password_toggle_button('studentPassword') ?>
                </div>
            </div>
            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" value="<?= e($editStudent['email'] ?? '') ?>" placeholder="student@school.edu">
            </div>
            <div class="form-group">
                <label>Phone</label>
                <input type="text" name="phone" value="<?= e($editStudent['phone'] ?? '') ?>" placeholder="012 345 678">
            </div>
            <div class="form-group">
                <label>Gender</label>
                <select name="gender">
                    <option value="">-- Select --</option>
                    <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                        <option value="<?= $g ?>" <?= ($editStudent['gender'] ?? '') === $g ? 'selected' : '' ?>><?= $g ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Date of Birth</label>
                <input type="date" name="date_of_birth" value="<?= e($editStudent['date_of_birth'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Address</label>
                <input type="text" name="address" value="<?= e($editStudent['address'] ?? '') ?>" placeholder="Province / City">
            </div>
            <?php if (!$editStudent): ?>
                <div class="form-group">
                    <label>Enroll in Class (optional)</label>
                    <select name="class_id">
                        <option value="">-- None --</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= e($c['class_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
        </div>

        <div style="margin-top:8px; display:flex; gap:10px;">
            <button type="submit" class="btn btn-primary"><?= $editStudent ? 'Save Changes' : 'Create Student' ?></button>
            <?php if ($editStudent): ?>
                <a class="btn btn-secondary" href="students.php">Cancel</a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section class="card">
    <div class="toolbar-between">
        <h2 class="card-title" style="margin:0;">Student Directory (<?= $totalRows ?>)</h2>
    </div>

    <form method="get" action="students.php" class="toolbar">
        <div class="form-group" style="margin:0; min-width:220px; flex:1;">
            <label>Search</label>
            <input type="text" name="search" value="<?= e($search) ?>" placeholder="ID, name, email, phone">
        </div>
        <div class="form-group" style="margin:0; min-width:200px;">
            <label>Class Filter</label>
            <select name="class_id">
                <option value="0">All Classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $classFilter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['class_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-teal"><?= android_icon('search', 16) ?> Filter</button>
        <a class="btn btn-secondary" href="students.php">Reset</a>
    </form>

    <?php if (empty($students)): ?>
        <div class="empty-state">No students matched your search criteria.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Student</th>
                    <th>Contact</th>
                    <th>Enrolled Classes</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($students as $s): ?>
                    <tr>
                        <td>
                            <div class="person-cell">
                                <span class="avatar-circle"><?= e(initials_from_name((string)$s['full_name'])) ?></span>
                                <div>
                                    <div><strong><?= e($s['full_name']) ?></strong></div>
                                    <div class="muted">ID: <?= e($s['student_id']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div><?= e($s['email'] ?: '-') ?></div>
                            <div class="muted"><?= e($s['phone'] ?: '') ?></div>
                        </td>
                        <td><?= e($s['enrolled_classes'] ?: 'Unassigned') ?></td>
                        <td>
                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                <button type="button" class="btn btn-sm btn-outline" data-student-detail="<?= (int)$s['id'] ?>">Details</button>
                                <a class="btn btn-sm btn-secondary" href="students.php?edit=<?= (int)$s['id'] ?>">Edit</a>
                                <a class="btn btn-sm btn-teal" href="attendance_history.php?student_id=<?= (int)$s['id'] ?>">History</a>
                                <form method="post" action="students.php" class="inline-form" onsubmit="return confirm('Delete this student and all their attendance records?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?= render_pagination($page, $totalPages, ['search' => $search, 'class_id' => $classFilter]) ?>
</section>

<?php render_footer($user, 'students'); ?>
