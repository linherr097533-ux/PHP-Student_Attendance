<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_web_auth($pdo, ['admin', 'teacher']);
$role = $user['role'];

if ($role === 'teacher') {
    $cStmt = $pdo->prepare('SELECT id, class_name, subject_name FROM classes WHERE teacher_id = ? ORDER BY class_name ASC');
    $cStmt->execute([(int)$user['id']]);
} else {
    $cStmt = $pdo->query('SELECT id, class_name, subject_name FROM classes ORDER BY class_name ASC');
}
$classes = $cStmt->fetchAll(PDO::FETCH_ASSOC);

$selectedClassId = (int)($_POST['class_id'] ?? ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0)));
$selectedDate = trim((string)($_POST['att_date'] ?? ($_GET['date'] ?? date('Y-m-d'))));
if (!is_valid_date($selectedDate)) {
    $selectedDate = date('Y-m-d');
}

if ($selectedClassId > 0) {
    $chkStmt = $pdo->prepare('SELECT id, class_name, subject_name, teacher_id FROM classes WHERE id = ? LIMIT 1');
    $chkStmt->execute([$selectedClassId]);
    $selectedClass = $chkStmt->fetch(PDO::FETCH_ASSOC);
    if (!$selectedClass) {
        http_response_code(404);
        render_error_page('404 Not Found', 'Selected class does not exist.');
        exit;
    }
    if ($role === 'teacher' && (int)$selectedClass['teacher_id'] !== (int)$user['id']) {
        http_response_code(403);
        render_error_page('403 Forbidden', 'You can only take attendance for your assigned classes.');
        exit;
    }
} else {
    $selectedClass = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selectedClass) {
    require_valid_csrf();
    $statuses = (array)($_POST['status'] ?? []);
    $notes = (array)($_POST['note'] ?? []);

    $enrStmt = $pdo->prepare('SELECT student_id FROM class_students WHERE class_id = ?');
    $enrStmt->execute([$selectedClassId]);
    $enrolledIds = array_map('intval', $enrStmt->fetchAll(PDO::FETCH_COLUMN));
    $enrolledSet = array_flip($enrolledIds);

    $allowed = ['present', 'late', 'absent', 'permission'];
    $toSave = [];
    foreach ($statuses as $sidRaw => $stRaw) {
        $sid = (int)$sidRaw;
        $st = strtolower(trim((string)$stRaw));
        if ($sid > 0 && isset($enrolledSet[$sid]) && in_array($st, $allowed, true)) {
            $toSave[$sid] = [
                'status' => $st,
                'note' => nullable_trimmed($notes[$sidRaw] ?? null),
            ];
        }
    }

    if (empty($toSave)) {
        set_flash('error', 'Please mark attendance status for at least one enrolled student.');
    } else {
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
            $markedBy = (int)$user['id'];
            foreach ($toSave as $sid => $item) {
                $stmt->execute([$selectedClassId, $sid, $selectedDate, $item['status'], $markedBy, $item['note']]);
            }
            $pdo->commit();
            set_flash('success', "បានរក្សាទុកវត្តមាន — Attendance saved for {$selectedClass['class_name']} on {$selectedDate} (" . count($toSave) . " student(s)).");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Failed to save attendance.');
        }
    }
    header('Location: attendance.php?class_id=' . $selectedClassId . '&date=' . urlencode($selectedDate));
    exit;
}

$roster = [];
if ($selectedClass) {
    $rStmt = $pdo->prepare('
        SELECT s.id, s.student_id, s.full_name, a.status, a.note
        FROM class_students cs
        INNER JOIN students s ON s.id = cs.student_id
        LEFT JOIN attendance a ON a.student_id = s.id AND a.class_id = cs.class_id AND a.att_date = ?
        WHERE cs.class_id = ?
        ORDER BY s.full_name ASC
    ');
    $rStmt->execute([$selectedDate, $selectedClassId]);
    $roster = $rStmt->fetchAll(PDO::FETCH_ASSOC);
}

$title = $selectedClass ? 'ហៅវត្តមាន · ' . $selectedClass['class_name'] : 'ហៅវត្តមាន · Take Attendance';
render_header($title, $user, 'attendance', 'teal', 'P = Present · L = Late · A = Absent · E = Permission');
?>

<section class="card-hero">
    <form method="get" action="attendance.php" class="toolbar" style="margin-bottom:0;">
        <div class="form-group" style="margin:0; min-width:240px; flex:1;">
            <label>Class</label>
            <select name="class_id" onchange="this.form.submit()">
                <?php if (empty($classes)): ?>
                    <option value="0">No classes assigned</option>
                <?php else: ?>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $selectedClassId === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= e($c['class_name']) ?><?= !empty($c['subject_name']) ? ' — ' . e($c['subject_name']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0;">
            <label>Date</label>
            <input type="date" name="date" value="<?= e($selectedDate) ?>">
        </div>
        <button type="submit" class="btn btn-teal">Load Roster</button>
    </form>
</section>

<?php if (!$selectedClass): ?>
    <section class="card"><div class="empty-state">មិនមានថ្នាក់សម្រាប់ហៅវត្តមានទេ — No classes available.</div></section>
<?php elseif (empty($roster)): ?>
    <section class="card"><div class="empty-state">មិនមានសិស្សក្នុងថ្នាក់ <?= e($selectedClass['class_name']) ?> ទេ — No students enrolled.</div></section>
<?php else: ?>
    <section class="card">
        <div class="toolbar-between">
            <div>
                <h2 class="card-title card-title--teal" style="margin:0;"><?= e($selectedClass['class_name']) ?></h2>
                <div class="muted">Date: <strong><?= e($selectedDate) ?></strong> · <?= count($roster) ?> student(s) enrolled</div>
            </div>
            <button type="button" id="btnMarkAllPresent" class="btn btn-secondary btn-sm">Mark All Present (P)</button>
        </div>

        <form method="post" action="attendance.php?class_id=<?= $selectedClassId ?>&date=<?= e($selectedDate) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="class_id" value="<?= $selectedClassId ?>">
            <input type="hidden" name="att_date" value="<?= e($selectedDate) ?>">

            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Student</th>
                        <th>Status (P · L · A · E)</th>
                        <th>Note</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($roster as $st): ?>
                        <?php $cur = $st['status'] ?? ''; ?>
                        <tr data-roll-row>
                            <td>
                                <div class="person-cell">
                                    <span class="avatar-circle"><?= e(initials_from_name((string)$st['full_name'])) ?></span>
                                    <div>
                                        <div><strong><?= e($st['full_name']) ?></strong></div>
                                        <div class="muted"><?= e($st['student_id']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="att-tiles">
                                    <?php
                                    $tileDefs = [
                                        'present' => ['P', 'att-tile--p', 'Present'],
                                        'late' => ['L', 'att-tile--l', 'Late'],
                                        'absent' => ['A', 'att-tile--a', 'Absent'],
                                        'permission' => ['E', 'att-tile--e', 'Permission'],
                                    ];
                                    foreach ($tileDefs as $val => [$letter, $cls, $lbl]): ?>
                                        <label class="att-tile-label" title="<?= e($lbl) ?>">
                                            <input type="radio" name="status[<?= (int)$st['id'] ?>]" value="<?= $val ?>" <?= $cur === $val ? 'checked' : '' ?> required>
                                            <span class="att-tile <?= $cls ?>"><?= $letter ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                            <td>
                                <input type="text" name="note[<?= (int)$st['id'] ?>]" value="<?= e($st['note'] ?? '') ?>" placeholder="Optional note">
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="roll-footer">
                <strong id="rollMarkedCounter" data-date="<?= e($selectedDate) ?>"><?= e($selectedDate) ?> · 0/<?= count($roster) ?> marked</strong>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <a class="btn btn-secondary btn-sm" href="classes.php">Back to Classes</a>
                    <button type="submit" class="btn btn-primary">Submit Roll (Save Attendance)</button>
                </div>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php render_footer($user, 'attendance'); ?>
