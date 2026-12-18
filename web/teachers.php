<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_web_auth($pdo, ['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $teacherCode = trim((string)($_POST['teacher_id'] ?? ''));
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $email = nullable_trimmed($_POST['email'] ?? null);
        $phone = nullable_trimmed($_POST['phone'] ?? null);
        $department = nullable_trimmed($_POST['department'] ?? null);

        if ($teacherCode === '' || $fullName === '' || strlen($password) < 6) {
            set_flash('error', 'Teacher ID, Full Name, and Password (min 6 chars) are required.');
        } else {
            try {
                $stmt = $pdo->prepare('INSERT INTO teachers (teacher_id, full_name, email, phone, department, password_hash) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute([$teacherCode, $fullName, $email, $phone, $department, password_hash($password, PASSWORD_DEFAULT)]);
                set_flash('success', "Teacher {$fullName} created successfully.");
            } catch (PDOException $ex) {
                set_flash('error', (string)$ex->getCode() === '23000' ? 'Teacher ID already exists.' : 'Failed to create teacher.');
            }
        }
        header('Location: teachers.php');
        exit;
    }

    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $teacherCode = trim((string)($_POST['teacher_id'] ?? ''));
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $email = nullable_trimmed($_POST['email'] ?? null);
        $phone = nullable_trimmed($_POST['phone'] ?? null);
        $department = nullable_trimmed($_POST['department'] ?? null);
        $newPass = (string)($_POST['password'] ?? '');

        if ($id <= 0 || $teacherCode === '' || $fullName === '') {
            set_flash('error', 'Valid ID, Teacher ID, and Full Name are required.');
        } elseif ($newPass !== '' && strlen($newPass) < 6) {
            set_flash('error', 'New password must be at least 6 characters.');
        } else {
            try {
                if ($newPass !== '') {
                    $stmt = $pdo->prepare('UPDATE teachers SET teacher_id=?, full_name=?, email=?, phone=?, department=?, password_hash=? WHERE id=?');
                    $stmt->execute([$teacherCode, $fullName, $email, $phone, $department, password_hash($newPass, PASSWORD_DEFAULT), $id]);
                } else {
                    $stmt = $pdo->prepare('UPDATE teachers SET teacher_id=?, full_name=?, email=?, phone=?, department=? WHERE id=?');
                    $stmt->execute([$teacherCode, $fullName, $email, $phone, $department, $id]);
                }
                set_flash('success', 'Teacher updated successfully.');
            } catch (PDOException $ex) {
                set_flash('error', (string)$ex->getCode() === '23000' ? 'Teacher ID already exists.' : 'Failed to update teacher.');
            }
        }
        header('Location: teachers.php');
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM classes WHERE teacher_id = ?');
            $cntStmt->execute([$id]);
            if ((int)$cntStmt->fetchColumn() > 0) {
                set_flash('error', 'Cannot delete teacher while classes are assigned to them. Reassign classes first.');
            } else {
                $pdo->prepare('DELETE FROM teachers WHERE id = ?')->execute([$id]);
                $pdo->prepare("DELETE FROM api_tokens WHERE role = 'teacher' AND user_id = ?")->execute([$id]);
                set_flash('success', 'Teacher deleted.');
            }
        }
        header('Location: teachers.php');
        exit;
    }
}

$search = trim((string)($_GET['search'] ?? ''));
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$editTeacher = null;
if ($editId > 0) {
    $eStmt = $pdo->prepare('SELECT * FROM teachers WHERE id = ? LIMIT 1');
    $eStmt->execute([$editId]);
    $editTeacher = $eStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$where = ['1=1'];
$params = [];
if ($search !== '') {
    $where[] = '(t.teacher_id LIKE ? OR t.full_name LIKE ? OR COALESCE(t.email,"") LIKE ? OR COALESCE(t.department,"") LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM teachers t WHERE {$whereSql}");
$cntStmt->execute($params);
$totalRows = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$listStmt = $pdo->prepare("
    SELECT t.*,
        GROUP_CONCAT(DISTINCT c.class_name ORDER BY c.class_name SEPARATOR ', ') AS assigned_classes,
        GROUP_CONCAT(DISTINCT NULLIF(c.subject_name, '') ORDER BY c.subject_name SEPARATOR ', ') AS assigned_subjects,
        COUNT(c.id) AS class_count
    FROM teachers t
    LEFT JOIN classes c ON c.teacher_id = t.id
    WHERE {$whereSql}
    GROUP BY t.id
    ORDER BY t.id DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$listStmt->execute($params);
$teachers = $listStmt->fetchAll(PDO::FETCH_ASSOC);

render_header('Teacher Management', $user, 'teachers', 'green', 'គ្រប់គ្រងគណនីគ្រូបង្រៀន · Manage faculty, subjects, and class assignments');
?>

<section class="card-hero">
    <div class="toolbar-between">
        <div class="person-cell">
            <span class="icon-circle icon-circle--sm"><?= android_icon('group', 22) ?></span>
            <h2 class="card-title" style="margin:0;"><?= $editTeacher ? 'Edit Teacher: ' . e($editTeacher['full_name']) : 'Add New Teacher' ?></h2>
        </div>
        <?php if ($editTeacher): ?>
            <a class="btn btn-sm btn-secondary" href="teachers.php">Cancel Edit</a>
        <?php endif; ?>
    </div>

    <form method="post" action="teachers.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editTeacher ? 'update' : 'create' ?>">
        <?php if ($editTeacher): ?>
            <input type="hidden" name="id" value="<?= (int)$editTeacher['id'] ?>">
        <?php endif; ?>

        <div class="form-grid">
            <div class="form-group">
                <label>Teacher ID *</label>
                <input type="text" name="teacher_id" value="<?= e($editTeacher['teacher_id'] ?? '') ?>" placeholder="e.g. Teacher3" required>
            </div>
            <div class="form-group">
                <label>Full Name *</label>
                <input type="text" name="full_name" value="<?= e($editTeacher['full_name'] ?? '') ?>" placeholder="Full Name" required>
            </div>
            <div class="form-group">
                <label><?= $editTeacher ? 'New Password (optional)' : 'Password * (min 6 chars)' ?></label>
                <div class="input-wrap">
                    <input type="password" id="teacherPassword" name="password" <?= $editTeacher ? '' : 'required' ?> minlength="6" placeholder="••••••">
                    <?= password_toggle_button('teacherPassword') ?>
                </div>
            </div>
            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" value="<?= e($editTeacher['email'] ?? '') ?>" placeholder="teacher@school.edu">
            </div>
            <div class="form-group">
                <label>Phone</label>
                <input type="text" name="phone" value="<?= e($editTeacher['phone'] ?? '') ?>" placeholder="012 345 678">
            </div>
            <div class="form-group">
                <label>Department</label>
                <input type="text" name="department" value="<?= e($editTeacher['department'] ?? '') ?>" placeholder="Information Technology">
            </div>
        </div>

        <div style="margin-top:8px; display:flex; gap:10px;">
            <button type="submit" class="btn btn-primary"><?= $editTeacher ? 'Save Changes' : 'Create Teacher' ?></button>
            <?php if ($editTeacher): ?>
                <a class="btn btn-secondary" href="teachers.php">Cancel</a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section class="card">
    <div class="toolbar-between">
        <h2 class="card-title" style="margin:0;">Teacher Directory (<?= $totalRows ?>)</h2>
    </div>

    <form method="get" action="teachers.php" class="toolbar">
        <div class="form-group" style="margin:0; min-width:240px; flex:1;">
            <label>Search</label>
            <input type="text" name="search" value="<?= e($search) ?>" placeholder="Teacher ID, name, department">
        </div>
        <button type="submit" class="btn btn-teal"><?= android_icon('search', 16) ?> Search</button>
        <a class="btn btn-secondary" href="teachers.php">Reset</a>
    </form>

    <?php if (empty($teachers)): ?>
        <div class="empty-state">No teachers found matching your search.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Teacher</th>
                    <th>Department & Contact</th>
                    <th>Assigned Classes & Subjects</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($teachers as $t): ?>
                    <tr>
                        <td>
                            <div class="person-cell">
                                <span class="avatar-circle"><?= e(initials_from_name((string)$t['full_name'])) ?></span>
                                <div>
                                    <div><strong><?= e($t['full_name']) ?></strong></div>
                                    <div class="muted">ID: <?= e($t['teacher_id']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div><?= e($t['department'] ?: '-') ?></div>
                            <div class="muted"><?= e($t['email'] ?: '') ?> <?= e($t['phone'] ?: '') ?></div>
                        </td>
                        <td>
                            <div><strong><?= (int)$t['class_count'] ?></strong> class(es): <?= e($t['assigned_classes'] ?: 'None') ?></div>
                            <?php if (!empty($t['assigned_subjects'])): ?>
                                <div class="muted">Subjects: <?= e($t['assigned_subjects']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                <button type="button" class="btn btn-sm btn-outline" data-teacher-detail="<?= (int)$t['id'] ?>">Details</button>
                                <a class="btn btn-sm btn-secondary" href="teachers.php?edit=<?= (int)$t['id'] ?>">Edit</a>
                                <form method="post" action="teachers.php" class="inline-form" onsubmit="return confirm('Delete this teacher?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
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

    <?= render_pagination($page, $totalPages, ['search' => $search]) ?>
</section>

<?php render_footer($user, 'teachers'); ?>
