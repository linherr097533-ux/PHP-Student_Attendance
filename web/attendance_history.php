<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_web_auth($pdo, ['admin', 'teacher', 'student']);
$role = $user['role'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($role === 'student') {
        http_response_code(403);
        render_error_page('403 Forbidden', 'Students cannot modify attendance records.');
        exit;
    }
    require_valid_csrf();
    $action = (string)($_POST['action'] ?? '');
    $attId = (int)($_POST['att_id'] ?? 0);

    if ($attId > 0) {
        $chk = $pdo->prepare('SELECT a.id, c.teacher_id FROM attendance a INNER JOIN classes c ON c.id = a.class_id WHERE a.id = ? LIMIT 1');
        $chk->execute([$attId]);
        $row = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            set_flash('error', 'Attendance record not found.');
        } elseif ($role === 'teacher' && (int)$row['teacher_id'] !== (int)$user['id']) {
            http_response_code(403);
            render_error_page('403 Forbidden', 'You can only modify attendance for your assigned classes.');
            exit;
        } elseif ($action === 'update') {
            $newStatus = strtolower(trim((string)($_POST['status'] ?? '')));
            $newNote = nullable_trimmed($_POST['note'] ?? null);
            if (!in_array($newStatus, ['present', 'late', 'absent', 'permission'], true)) {
                set_flash('error', 'Invalid status.');
            } else {
                $pdo->prepare('UPDATE attendance SET status = ?, note = ?, marked_by = ? WHERE id = ?')
                    ->execute([$newStatus, $newNote, (int)$user['id'], $attId]);
                set_flash('success', 'Attendance record updated.');
            }
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM attendance WHERE id = ?')->execute([$attId]);
            set_flash('success', 'Attendance record deleted.');
        }
    }
    header('Location: attendance_history.php?' . http_build_query($_GET));
    exit;
}

$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo = trim((string)($_GET['date_to'] ?? ''));
$classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$status = strtolower(trim((string)($_GET['status'] ?? '')));
$subject = trim((string)($_GET['subject'] ?? ''));
$search = trim((string)($_GET['search'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

if ($dateFrom !== '' && !is_valid_date($dateFrom)) $dateFrom = '';
if ($dateTo !== '' && !is_valid_date($dateTo)) $dateTo = '';
if ($status !== '' && !in_array($status, ['present', 'late', 'absent', 'permission'], true)) $status = '';

if ($role === 'teacher') {
    $cStmt = $pdo->prepare('SELECT id, class_name FROM classes WHERE teacher_id = ? ORDER BY class_name ASC');
    $cStmt->execute([(int)$user['id']]);
    $classes = $cStmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($role === 'student') {
    $cStmt = $pdo->prepare('SELECT c.id, c.class_name FROM class_students cs INNER JOIN classes c ON c.id = cs.class_id WHERE cs.student_id = ? ORDER BY c.class_name ASC');
    $cStmt->execute([(int)$user['id']]);
    $classes = $cStmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $classes = $pdo->query('SELECT id, class_name FROM classes ORDER BY class_name ASC')->fetchAll(PDO::FETCH_ASSOC);
}

$where = ['1=1'];
$params = [];
if ($role === 'student') {
    $where[] = 'a.student_id = ?';
    $params[] = (int)$user['id'];
} elseif ($role === 'teacher') {
    $where[] = 'c.teacher_id = ?';
    $params[] = (int)$user['id'];
}
if ($studentId > 0 && $role !== 'student') {
    $where[] = 'a.student_id = ?';
    $params[] = $studentId;
}
if ($classId > 0) {
    $where[] = 'a.class_id = ?';
    $params[] = $classId;
}
if ($status !== '') {
    $where[] = 'a.status = ?';
    $params[] = $status;
}
if ($dateFrom !== '') {
    $where[] = 'a.att_date >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'a.att_date <= ?';
    $params[] = $dateTo;
}
if ($subject !== '') {
    $where[] = 'COALESCE(c.subject_name, "") LIKE ?';
    $params[] = '%' . $subject . '%';
}
if ($search !== '') {
    $where[] = '(s.student_id LIKE ? OR s.full_name LIKE ? OR c.class_name LIKE ? OR COALESCE(c.subject_name,"") LIKE ? OR COALESCE(a.note,"") LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$whereSql = implode(' AND ', $where);
$joinSql = 'FROM attendance a INNER JOIN students s ON s.id = a.student_id INNER JOIN classes c ON c.id = a.class_id LEFT JOIN teachers t ON t.id = c.teacher_id';

$cntStmt = $pdo->prepare("SELECT COUNT(*) {$joinSql} WHERE {$whereSql}");
$cntStmt->execute($params);
$totalRows = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$sumStmt = $pdo->prepare("
    SELECT
        SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present,
        SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) AS late,
        SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
        SUM(CASE WHEN a.status='permission' THEN 1 ELSE 0 END) AS permission
    {$joinSql} WHERE {$whereSql}
");
$sumStmt->execute($params);
$summary = calculate_attendance_summary($sumStmt->fetch(PDO::FETCH_ASSOC) ?: []);

$listStmt = $pdo->prepare("
    SELECT a.id, a.att_date, a.status, a.note, a.class_id, c.class_name, c.subject_name, s.student_id AS student_code, s.full_name AS student_name
    {$joinSql}
    WHERE {$whereSql}
    ORDER BY a.att_date DESC, c.class_name ASC, s.full_name ASC
    LIMIT {$perPage} OFFSET {$offset}
");
$listStmt->execute($params);
$records = $listStmt->fetchAll(PDO::FETCH_ASSOC);

$filterQuery = array_filter([
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
    'class_id' => $classId > 0 ? $classId : null,
    'student_id' => $studentId > 0 ? $studentId : null,
    'status' => $status,
    'subject' => $subject,
    'search' => $search,
], fn($v) => $v !== null && $v !== '');

$pageTitle = $role === 'student' ? 'វត្តមានរបស់ខ្ញុំ · My Attendance' : 'Attendance History';
render_header($pageTitle, $user, 'history', 'teal', 'Search, filter by status/date/class/subject, and export history');
?>

<!-- Android MyAttendanceActivity Summary Banner -->
<section class="card-hero">
    <div class="toolbar-between" style="margin-bottom:10px;">
        <div style="font-size:15px; font-weight:700; color:var(--color-teal);">
            អត្រា <?= number_format($summary['attendance_rate'], 1) ?>% · មក <?= $summary['present'] ?> · យឺត <?= $summary['late'] ?> · អវត្តមាន <?= $summary['absent'] ?> · ច្បាប់ <?= $summary['permission'] ?>
        </div>
        <a class="btn btn-primary btn-sm" href="export.php?<?= e(http_build_query(array_merge(['type' => 'history'], $filterQuery))) ?>">
            <?= android_icon('download', 16) ?> Export CSV
        </a>
    </div>

    <!-- Status Quick Filter Chips (Android MyAttendanceActivity parity) -->
    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px;">
        <?php
        $chips = [
            '' => 'ទាំងអស់ (All)',
            'present' => 'P មក (Present)',
            'late' => 'L យឺត (Late)',
            'absent' => 'A អវត្តមាន (Absent)',
            'permission' => 'E ច្បាប់ (Permission)',
        ];
        foreach ($chips as $stVal => $stLbl):
            $chipQuery = array_merge($filterQuery, ['status' => $stVal]);
            if ($stVal === '') unset($chipQuery['status']);
            ?>
            <a class="btn btn-chip<?= $status === $stVal ? ' active' : '' ?>" href="attendance_history.php?<?= e(http_build_query($chipQuery)) ?>">
                <?= e($stLbl) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <form method="get" action="attendance_history.php" class="toolbar" style="margin-bottom:0;">
        <?php if ($studentId > 0): ?><input type="hidden" name="student_id" value="<?= $studentId ?>"><?php endif; ?>
        <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>

        <div class="form-group" style="margin:0;">
            <label>From Date</label>
            <input type="date" name="date_from" value="<?= e($dateFrom) ?>">
        </div>
        <div class="form-group" style="margin:0;">
            <label>To Date</label>
            <input type="date" name="date_to" value="<?= e($dateTo) ?>">
        </div>
        <div class="form-group" style="margin:0; min-width:170px;">
            <label>Class</label>
            <select name="class_id">
                <option value="0">All Classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $classId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['class_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0; min-width:150px;">
            <label>Subject</label>
            <input type="text" name="subject" value="<?= e($subject) ?>" placeholder="Subject">
        </div>
        <div class="form-group" style="margin:0; min-width:180px; flex:1;">
            <label>Search</label>
            <input type="text" name="search" value="<?= e($search) ?>" placeholder="Student, class, note">
        </div>
        <button type="submit" class="btn btn-teal"><?= android_icon('search', 16) ?> Filter</button>
        <a class="btn btn-secondary" href="attendance_history.php">Reset</a>
    </form>
</section>

<section class="card">
    <?php if (empty($records)): ?>
        <div class="empty-state">មិនទាន់មានកំណត់ត្រាវត្តមានទេ — No matching attendance records found.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Date</th>
                    <?php if ($role !== 'student'): ?><th>Student</th><?php endif; ?>
                    <th>Class / Subject</th>
                    <th>Status (P · L · A · E)</th>
                    <th>Note</th>
                    <?php if ($role !== 'student'): ?><th>Actions</th><?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($records as $r): ?>
                    <tr>
                        <td><strong><?= e($r['att_date']) ?></strong></td>
                        <?php if ($role !== 'student'): ?>
                            <td>
                                <div class="person-cell">
                                    <span class="avatar-circle"><?= e(initials_from_name((string)$r['student_name'])) ?></span>
                                    <div>
                                        <div><strong><?= e($r['student_name']) ?></strong></div>
                                        <div class="muted"><?= e($r['student_code']) ?></div>
                                    </div>
                                </div>
                            </td>
                        <?php endif; ?>
                        <td>
                            <div><strong><?= e($r['class_name']) ?></strong></div>
                            <?php if (!empty($r['subject_name'])): ?><div class="muted"><?= e($r['subject_name']) ?></div><?php endif; ?>
                        </td>
                        <td><?= attendance_tiles_html($r['status']) ?></td>
                        <td><?= e($r['note'] ?: '-') ?></td>
                        <?php if ($role !== 'student'): ?>
                            <td>
                                <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                                    <form method="post" action="attendance_history.php?<?= e(http_build_query($filterQuery)) ?>" class="inline-form" style="display:inline-flex; gap:4px; align-items:center;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="att_id" value="<?= (int)$r['id'] ?>">
                                        <select name="status" style="width:auto; padding:5px 10px; font-size:12px;">
                                            <?php foreach (['present', 'late', 'absent', 'permission'] as $st): ?>
                                                <option value="<?= $st ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="hidden" name="note" value="<?= e($r['note'] ?? '') ?>">
                                        <button type="submit" class="btn btn-sm btn-secondary">Update</button>
                                    </form>
                                    <form method="post" action="attendance_history.php?<?= e(http_build_query($filterQuery)) ?>" class="inline-form" onsubmit="return confirm('Delete this attendance record?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="att_id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                </div>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?= render_pagination($page, $totalPages, $filterQuery) ?>
</section>

<?php render_footer($user, 'history'); ?>
