<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_web_auth($pdo, ['admin', 'teacher']);
$role = $user['role'];

$classId = (int)($_GET['class_id'] ?? ($_POST['class_id'] ?? 0));
if ($classId <= 0) {
    set_flash('error', 'Please select a class.');
    header('Location: classes.php');
    exit;
}

$clsStmt = $pdo->prepare('SELECT c.*, t.full_name AS teacher_name FROM classes c LEFT JOIN teachers t ON t.id = c.teacher_id WHERE c.id = ? LIMIT 1');
$clsStmt->execute([$classId]);
$cls = $clsStmt->fetch(PDO::FETCH_ASSOC);
if (!$cls) {
    http_response_code(404);
    render_error_page('404 Not Found', 'Class not found.');
    exit;
}

if ($role === 'teacher' && (int)$cls['teacher_id'] !== (int)$user['id']) {
    http_response_code(403);
    render_error_page('403 Forbidden', 'You are not assigned to this class.');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($role !== 'admin') {
        http_response_code(403);
        render_error_page('403 Forbidden', 'Only administrators can modify class rosters.');
        exit;
    }
    require_valid_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'enroll') {
        $studentIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['student_ids'] ?? [])), fn($v) => $v > 0)));
        if (empty($studentIds)) {
            set_flash('error', 'Select at least one student to enroll.');
        } else {
            $ins = $pdo->prepare('INSERT IGNORE INTO class_students (class_id, student_id) VALUES (?, ?)');
            $added = 0;
            foreach ($studentIds as $sid) {
                $ins->execute([$classId, $sid]);
                $added += $ins->rowCount();
            }
            set_flash('success', "Enrolled {$added} student(s) into {$cls['class_name']}.");
        }
    } elseif ($action === 'remove') {
        $sid = (int)($_POST['student_id'] ?? 0);
        if ($sid > 0) {
            $pdo->prepare('DELETE FROM class_students WHERE class_id = ? AND student_id = ?')->execute([$classId, $sid]);
            set_flash('success', 'Student removed from class roster.');
        }
    }
    header('Location: class_students.php?class_id=' . $classId);
    exit;
}

$rosterStmt = $pdo->prepare('
    SELECT s.id, s.student_id, s.full_name, s.email, s.phone, cs.enrolled_at
    FROM class_students cs
    INNER JOIN students s ON s.id = cs.student_id
    WHERE cs.class_id = ?
    ORDER BY s.full_name ASC
');
$rosterStmt->execute([$classId]);
$roster = $rosterStmt->fetchAll(PDO::FETCH_ASSOC);

$availableStudents = [];
if ($role === 'admin') {
    $availStmt = $pdo->prepare('
        SELECT s.id, s.student_id, s.full_name
        FROM students s
        WHERE NOT EXISTS (SELECT 1 FROM class_students cs WHERE cs.class_id = ? AND cs.student_id = s.id)
        ORDER BY s.full_name ASC
    ');
    $availStmt->execute([$classId]);
    $availableStudents = $availStmt->fetchAll(PDO::FETCH_ASSOC);
}

render_header('Class Roster: ' . $cls['class_name'], $user, 'classes', 'teal', 'Teacher: ' . ($cls['teacher_name'] ?? '-') . ' · Enrolled: ' . count($roster));
?>

<section class="card-hero">
    <div class="toolbar-between" style="margin-bottom:0;">
        <div>
            <strong style="font-size:17px; color:var(--color-teal);"><?= e($cls['class_name']) ?></strong>
            <?php if (!empty($cls['subject_name'])): ?> · <span><?= e($cls['subject_name']) ?></span><?php endif; ?>
            <div class="muted">Teacher: <?= e($cls['teacher_name'] ?? '-') ?> · Enrolled Students: <?= count($roster) ?></div>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a class="btn btn-primary btn-sm" href="attendance.php?class_id=<?= $classId ?>">Take Attendance</a>
            <a class="btn btn-secondary btn-sm" href="classes.php">Back to Classes</a>
        </div>
    </div>
</section>

<?php if ($role === 'admin'): ?>
    <section class="card">
        <h2 class="card-title card-title--teal">Enroll Students</h2>
        <?php if (empty($availableStudents)): ?>
            <div class="empty-state">All registered students are already enrolled in this class.</div>
        <?php else: ?>
            <form method="post" action="class_students.php?class_id=<?= $classId ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="enroll">
                <input type="hidden" name="class_id" value="<?= $classId ?>">
                <div class="form-group">
                    <label>Select Students (Ctrl/Shift-click for multiple)</label>
                    <select name="student_ids[]" multiple size="6" required style="border-radius:16px;">
                        <?php foreach ($availableStudents as $st): ?>
                            <option value="<?= (int)$st['id'] ?>"><?= e($st['full_name']) ?> (<?= e($st['student_id']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Enroll Selected Students</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="card">
    <h2 class="card-title card-title--teal">Enrolled Students (<?= count($roster) ?>)</h2>
    <?php if (empty($roster)): ?>
        <div class="empty-state">No students are enrolled in this class yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Student</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <?php if ($role === 'admin'): ?><th>Action</th><?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($roster as $r): ?>
                    <tr>
                        <td>
                            <div class="person-cell">
                                <span class="avatar-circle"><?= e(initials_from_name((string)$r['full_name'])) ?></span>
                                <div>
                                    <div><strong><?= e($r['full_name']) ?></strong></div>
                                    <div class="muted">ID: <?= e($r['student_id']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><?= e($r['email'] ?: '-') ?></td>
                        <td><?= e($r['phone'] ?: '-') ?></td>
                        <?php if ($role === 'admin'): ?>
                            <td>
                                <form method="post" action="class_students.php?class_id=<?= $classId ?>" class="inline-form" onsubmit="return confirm('Remove student from this class?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="class_id" value="<?= $classId ?>">
                                    <input type="hidden" name="student_id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Remove</button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php render_footer($user, 'classes'); ?>
