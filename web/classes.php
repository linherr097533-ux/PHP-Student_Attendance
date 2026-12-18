<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_web_auth($pdo, ['admin', 'teacher', 'student']);
$role = $user['role'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($role !== 'admin') {
        http_response_code(403);
        render_error_page('403 Forbidden', 'Only administrators can create, edit, or delete classes.');
        exit;
    }
    require_valid_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create' || $action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $classCode = nullable_trimmed($_POST['class_code'] ?? null);
        $className = trim((string)($_POST['class_name'] ?? ''));
        $subjectName = nullable_trimmed($_POST['subject_name'] ?? null);
        $academicYear = nullable_trimmed($_POST['academic_year'] ?? null);
        $scheduleInfo = nullable_trimmed($_POST['schedule_info'] ?? null);
        $teacherId = (int)($_POST['teacher_id'] ?? 0);

        if ($className === '' || $teacherId <= 0) {
            set_flash('error', 'Class Name and Assigned Teacher are required.');
        } else {
            if ($action === 'create') {
                $stmt = $pdo->prepare('INSERT INTO classes (class_code, class_name, subject_name, academic_year, schedule_info, teacher_id) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute([$classCode, $className, $subjectName, $academicYear, $scheduleInfo, $teacherId]);
                set_flash('success', "Class {$className} created.");
            } else {
                $stmt = $pdo->prepare('UPDATE classes SET class_code=?, class_name=?, subject_name=?, academic_year=?, schedule_info=?, teacher_id=? WHERE id=?');
                $stmt->execute([$classCode, $className, $subjectName, $academicYear, $scheduleInfo, $teacherId, $id]);
                set_flash('success', "Class {$className} updated.");
            }
        }
        header('Location: classes.php');
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE FROM class_students WHERE class_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM classes WHERE id = ?')->execute([$id]);
                $pdo->commit();
                set_flash('success', 'Class deleted.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                set_flash('error', 'Failed to delete class.');
            }
        }
        header('Location: classes.php');
        exit;
    }
}

$search = trim((string)($_GET['search'] ?? ''));
$editId = ($role === 'admin' && isset($_GET['edit'])) ? (int)$_GET['edit'] : 0;

$editClass = null;
if ($editId > 0) {
    $eStmt = $pdo->prepare('SELECT * FROM classes WHERE id = ? LIMIT 1');
    $eStmt->execute([$editId]);
    $editClass = $eStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$teachers = $role === 'admin' ? $pdo->query('SELECT id, teacher_id, full_name FROM teachers ORDER BY full_name ASC')->fetchAll(PDO::FETCH_ASSOC) : [];

$where = ['1=1'];
$params = [];
if ($role === 'teacher') {
    $where[] = 'c.teacher_id = ?';
    $params[] = (int)$user['id'];
} elseif ($role === 'student') {
    $where[] = 'EXISTS (SELECT 1 FROM class_students cs_stu WHERE cs_stu.class_id = c.id AND cs_stu.student_id = ?)';
    $params[] = (int)$user['id'];
}
if ($search !== '') {
    $where[] = '(c.class_name LIKE ? OR COALESCE(c.class_code,"") LIKE ? OR COALESCE(c.subject_name,"") LIKE ? OR COALESCE(t.full_name,"") LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT c.*, t.full_name AS teacher_name, COUNT(DISTINCT cs.student_id) AS student_count
    FROM classes c
    LEFT JOIN teachers t ON t.id = c.teacher_id
    LEFT JOIN class_students cs ON cs.class_id = c.id
    WHERE {$whereSql}
    GROUP BY c.id
    ORDER BY c.class_name ASC
");
$stmt->execute($params);
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$subjects = array_values(array_unique(array_filter(array_map(fn($c) => trim((string)($c['subject_name'] ?? '')), $classes))));

$pageTitle = $role === 'admin' ? 'Classes & Subjects' : 'ជ្រើសរើសថ្នាក់ · My Classes';
render_header($pageTitle, $user, 'classes', 'teal', 'Manage classes, subjects, schedules, and teacher assignments');
?>

<?php if ($role === 'admin'): ?>
    <section class="card-hero">
        <div class="toolbar-between">
            <div class="person-cell">
                <span class="icon-circle icon-circle--sm icon-circle--teal"><?= android_icon('schedule', 22) ?></span>
                <h2 class="card-title card-title--teal" style="margin:0;"><?= $editClass ? 'Edit Class: ' . e($editClass['class_name']) : 'Create New Class / Subject' ?></h2>
            </div>
            <?php if ($editClass): ?><a class="btn btn-sm btn-secondary" href="classes.php">Cancel Edit</a><?php endif; ?>
        </div>

        <form method="post" action="classes.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editClass ? 'update' : 'create' ?>">
            <?php if ($editClass): ?><input type="hidden" name="id" value="<?= (int)$editClass['id'] ?>"><?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label>Class Code</label>
                    <input type="text" name="class_code" value="<?= e($editClass['class_code'] ?? '') ?>" placeholder="e.g. IT-101">
                </div>
                <div class="form-group">
                    <label>Class Name *</label>
                    <input type="text" name="class_name" value="<?= e($editClass['class_name'] ?? '') ?>" placeholder="e.g. IT Year 1" required>
                </div>
                <div class="form-group">
                    <label>Subject / Course</label>
                    <input type="text" name="subject_name" value="<?= e($editClass['subject_name'] ?? '') ?>" placeholder="e.g. Web Development">
                </div>
                <div class="form-group">
                    <label>Academic Year</label>
                    <input type="text" name="academic_year" value="<?= e($editClass['academic_year'] ?? '') ?>" placeholder="e.g. 2026-2027">
                </div>
                <div class="form-group">
                    <label>Schedule</label>
                    <input type="text" name="schedule_info" value="<?= e($editClass['schedule_info'] ?? '') ?>" placeholder="e.g. Mon/Wed 08:00-10:00">
                </div>
                <div class="form-group">
                    <label>Assigned Teacher *</label>
                    <select name="teacher_id" required>
                        <option value="">-- Select Teacher --</option>
                        <?php foreach ($teachers as $t): ?>
                            <option value="<?= (int)$t['id'] ?>" <?= (int)($editClass['teacher_id'] ?? 0) === (int)$t['id'] ? 'selected' : '' ?>>
                                <?= e($t['full_name']) ?> (<?= e($t['teacher_id']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div style="margin-top:8px; display:flex; gap:10px;">
                <button type="submit" class="btn btn-primary"><?= $editClass ? 'Save Changes' : 'Create Class' ?></button>
                <?php if ($editClass): ?><a class="btn btn-secondary" href="classes.php">Cancel</a><?php endif; ?>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="card">
    <form method="get" action="classes.php" class="toolbar">
        <div class="form-group" style="margin:0; min-width:240px; flex:1;">
            <label>Search Classes / Subjects</label>
            <input type="text" name="search" value="<?= e($search) ?>" placeholder="Class name, code, subject, teacher">
        </div>
        <button type="submit" class="btn btn-teal"><?= android_icon('search', 16) ?> Search</button>
        <a class="btn btn-secondary" href="classes.php">Reset</a>
    </form>

    <?php if (!empty($subjects)): ?>
        <div style="margin-bottom:16px; display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
            <span class="muted"><strong>Subjects:</strong></span>
            <?php foreach ($subjects as $subj): ?>
                <a class="btn btn-chip btn-sm" href="classes.php?search=<?= e(urlencode($subj)) ?>"><?= e($subj) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (empty($classes)): ?>
        <div class="empty-state">មិនមានថ្នាក់រៀនទេ — No classes found.</div>
    <?php else: ?>
        <div class="class-cards-grid">
            <?php foreach ($classes as $c): ?>
                <article class="class-card">
                    <div>
                        <div class="toolbar-between" style="margin-bottom:10px;">
                            <span class="badge badge-neutral"><?= e($c['class_code'] ?: 'CLASS #' . (int)$c['id']) ?></span>
                            <span class="badge badge-present">សិស្ស <?= (int)$c['student_count'] ?> នាក់</span>
                        </div>
                        <h3 style="margin:0 0 6px; font-size:18px; color:var(--color-teal);"><?= e($c['class_name']) ?></h3>
                        <div class="muted" style="margin-bottom:10px;">
                            <strong>Subject:</strong> <?= e($c['subject_name'] ?: 'General') ?>
                            <?php if (!empty($c['academic_year'])): ?> · <?= e($c['academic_year']) ?><?php endif; ?>
                        </div>
                        <div class="muted" style="margin-bottom:12px;">
                            <strong>Schedule:</strong> <?= e($c['schedule_info'] ?: 'Not specified') ?>
                        </div>
                        <div class="person-cell">
                            <span class="avatar-circle" style="width:32px;height:32px;font-size:11px;"><?= e(initials_from_name((string)($c['teacher_name'] ?? 'T'))) ?></span>
                            <span style="font-size:13px;font-weight:600;"><?= e($c['teacher_name'] ?: 'Unassigned') ?></span>
                        </div>
                    </div>

                    <div style="display:flex; gap:8px; flex-wrap:wrap; padding-top:12px; border-top:1px solid var(--color-divider);">
                        <?php if ($role === 'admin' || $role === 'teacher'): ?>
                            <a class="btn btn-sm btn-primary" href="attendance.php?class_id=<?= (int)$c['id'] ?>">ហៅវត្តមាន</a>
                            <a class="btn btn-sm btn-teal" href="class_students.php?class_id=<?= (int)$c['id'] ?>">Roster</a>
                        <?php endif; ?>
                        <?php if ($role === 'admin'): ?>
                            <a class="btn btn-sm btn-secondary" href="classes.php?edit=<?= (int)$c['id'] ?>">Edit</a>
                            <form method="post" action="classes.php" class="inline-form" onsubmit="return confirm('Delete this class?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($role === 'student'): ?>
                            <a class="btn btn-sm btn-teal" href="attendance_history.php?class_id=<?= (int)$c['id'] ?>">My Attendance</a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php render_footer($user, 'classes'); ?>
