<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_web_auth($pdo, ['admin', 'teacher', 'student']);
$role = $user['role'];

$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo = trim((string)($_GET['date_to'] ?? ''));
$classId = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$search = trim((string)($_GET['search'] ?? ''));

if ($dateFrom !== '' && !is_valid_date($dateFrom)) $dateFrom = '';
if ($dateTo !== '' && !is_valid_date($dateTo)) $dateTo = '';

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
if ($classId > 0) {
    $where[] = 'a.class_id = ?';
    $params[] = $classId;
}
if ($dateFrom !== '') {
    $where[] = 'a.att_date >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'a.att_date <= ?';
    $params[] = $dateTo;
}
if ($search !== '') {
    $where[] = '(s.student_id LIKE ? OR s.full_name LIKE ? OR c.class_name LIKE ? OR COALESCE(c.subject_name,"") LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);
$baseJoin = 'FROM attendance a INNER JOIN students s ON s.id = a.student_id INNER JOIN classes c ON c.id = a.class_id LEFT JOIN teachers t ON t.id = c.teacher_id';

$ovStmt = $pdo->prepare("
    SELECT
        SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present,
        SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) AS late,
        SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
        SUM(CASE WHEN a.status='permission' THEN 1 ELSE 0 END) AS permission
    {$baseJoin} WHERE {$whereSql}
");
$ovStmt->execute($params);
$overview = calculate_attendance_summary($ovStmt->fetch(PDO::FETCH_ASSOC) ?: []);

$stuStmt = $pdo->prepare("
    SELECT s.id, s.student_id AS student_code, s.full_name AS student_name,
        SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present,
        SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) AS late,
        SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
        SUM(CASE WHEN a.status='permission' THEN 1 ELSE 0 END) AS permission
    {$baseJoin} WHERE {$whereSql}
    GROUP BY s.id, s.student_id, s.full_name
    ORDER BY s.full_name ASC
");
$stuStmt->execute($params);
$studentSummaries = $stuStmt->fetchAll(PDO::FETCH_ASSOC);

$clsStmt = $pdo->prepare("
    SELECT c.id, c.class_name, c.subject_name, t.full_name AS teacher_name,
        SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present,
        SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) AS late,
        SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
        SUM(CASE WHEN a.status='permission' THEN 1 ELSE 0 END) AS permission
    {$baseJoin} WHERE {$whereSql}
    GROUP BY c.id, c.class_name, c.subject_name, t.full_name
    ORDER BY c.class_name ASC
");
$clsStmt->execute($params);
$classSummaries = $clsStmt->fetchAll(PDO::FETCH_ASSOC);

$monStmt = $pdo->prepare("
    SELECT DATE_FORMAT(a.att_date, '%Y-%m') AS month,
        SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present,
        SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) AS late,
        SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
        SUM(CASE WHEN a.status='permission' THEN 1 ELSE 0 END) AS permission
    {$baseJoin} WHERE {$whereSql}
    GROUP BY DATE_FORMAT(a.att_date, '%Y-%m')
    ORDER BY month DESC
");
$monStmt->execute($params);
$monthlySummaries = $monStmt->fetchAll(PDO::FETCH_ASSOC);

$exportBase = array_filter([
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
    'class_id' => $classId > 0 ? $classId : null,
    'search' => $search,
], fn($v) => $v !== null && $v !== '');

render_header('Attendance Reports & Charts', $user, 'reports', 'teal', 'Interactive analytics, percentages, and formula-safe CSV exports');
?>

<section class="card-hero">
    <form method="get" action="reports.php" id="reportsFilterForm" class="toolbar" style="margin-bottom:0;">
        <div class="form-group" style="margin:0;">
            <label>From Date</label>
            <input type="date" name="date_from" value="<?= e($dateFrom) ?>">
        </div>
        <div class="form-group" style="margin:0;">
            <label>To Date</label>
            <input type="date" name="date_to" value="<?= e($dateTo) ?>">
        </div>
        <div class="form-group" style="margin:0; min-width:190px;">
            <label>Class</label>
            <select name="class_id">
                <option value="0">All Classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $classId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['class_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin:0; min-width:180px; flex:1;">
            <label>Search</label>
            <input type="text" name="search" value="<?= e($search) ?>" placeholder="Student or class">
        </div>
        <button type="submit" class="btn btn-teal"><?= android_icon('search', 16) ?> Generate</button>
        <a class="btn btn-secondary" href="reports.php">Reset</a>
    </form>
</section>

<section class="grid-4">
    <div class="stat-card">
        <div class="stat-label">Total Records</div>
        <div class="stat-value"><?= $overview['total'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Present / Late</div>
        <div class="stat-value" style="color:var(--color-present);"><?= $overview['present'] ?> / <?= $overview['late'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Absent / Permission</div>
        <div class="stat-value" style="color:var(--color-absent);"><?= $overview['absent'] ?> / <?= $overview['permission'] ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Overall Attendance Rate</div>
        <div class="stat-value"><?= number_format($overview['attendance_rate'], 1) ?>%</div>
    </div>
</section>

<!-- Real-Data Interactive Charts Panel (fetched live from ../myapi/reports.php) -->
<section class="card">
    <h2 class="card-title card-title--teal">Visual Attendance Analytics</h2>
    <div class="charts-grid" style="margin-bottom:0;">
        <div>
            <div class="chart-host" id="chartDonut"></div>
        </div>
        <div style="display:grid; gap:20px;">
            <div>
                <h3 style="margin:0 0 10px; font-size:15px;">By Class</h3>
                <div id="chartClassBars"></div>
            </div>
            <div>
                <div class="toolbar-between" style="margin-bottom:10px;">
                    <h3 style="margin:0; font-size:15px;" id="reportTrendHeading">Attendance Trend</h3>
                    <select id="reportPeriodGranularity" aria-label="Attendance trend granularity" style="width:auto; min-width:130px; padding:6px 10px;">
                        <option value="monthly" selected>Monthly</option>
                        <option value="weekly">Weekly</option>
                        <option value="daily">Daily</option>
                    </select>
                </div>
                <div id="chartMonthlyBars"></div>
            </div>
        </div>
    </div>
</section>

<section class="card">
    <div class="toolbar-between">
        <h2 class="card-title card-title--teal" style="margin:0;">Student Attendance Report</h2>
        <a class="btn btn-sm btn-primary" href="export.php?<?= e(http_build_query(array_merge(['type' => 'students'], $exportBase))) ?>">
            <?= android_icon('download', 16) ?> Export Students CSV
        </a>
    </div>
    <?php if (empty($studentSummaries)): ?>
        <div class="empty-state">No records in selected filter.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Student</th>
                    <th>Present</th>
                    <th>Late</th>
                    <th>Absent</th>
                    <th>Permission</th>
                    <th>Total</th>
                    <th>Attendance %</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($studentSummaries as $row): ?>
                    <?php $s = calculate_attendance_summary($row); ?>
                    <tr>
                        <td>
                            <div class="person-cell">
                                <span class="avatar-circle"><?= e(initials_from_name((string)$row['student_name'])) ?></span>
                                <div>
                                    <div><strong><?= e($row['student_name']) ?></strong></div>
                                    <div class="muted"><?= e($row['student_code']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><span class="badge badge-present"><?= $s['present'] ?></span></td>
                        <td><span class="badge badge-late"><?= $s['late'] ?></span></td>
                        <td><span class="badge badge-absent"><?= $s['absent'] ?></span></td>
                        <td><span class="badge badge-permission"><?= $s['permission'] ?></span></td>
                        <td><?= $s['total'] ?></td>
                        <td><strong><?= number_format($s['attendance_rate'], 1) ?>%</strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="grid-2">
    <section class="card">
        <div class="toolbar-between">
            <h2 class="card-title card-title--teal" style="margin:0;">Class Summary Report</h2>
            <a class="btn btn-sm btn-primary" href="export.php?<?= e(http_build_query(array_merge(['type' => 'classes'], $exportBase))) ?>">
                <?= android_icon('download', 16) ?> Export CSV
            </a>
        </div>
        <?php if (empty($classSummaries)): ?>
            <div class="empty-state">No class attendance data.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Class</th>
                        <th>Teacher</th>
                        <th>P / L / A / E</th>
                        <th>Rate</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($classSummaries as $row): ?>
                        <?php $cs = calculate_attendance_summary($row); ?>
                        <tr>
                            <td><strong><?= e($row['class_name']) ?></strong></td>
                            <td><?= e($row['teacher_name'] ?? '-') ?></td>
                            <td><?= $cs['present'] ?> / <?= $cs['late'] ?> / <?= $cs['absent'] ?> / <?= $cs['permission'] ?></td>
                            <td><strong><?= number_format($cs['attendance_rate'], 1) ?>%</strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="toolbar-between">
            <h2 class="card-title card-title--teal" style="margin:0;">Monthly Statistics</h2>
            <a class="btn btn-sm btn-primary" href="export.php?<?= e(http_build_query(array_merge(['type' => 'monthly'], $exportBase))) ?>">
                <?= android_icon('download', 16) ?> Export CSV
            </a>
        </div>
        <?php if (empty($monthlySummaries)): ?>
            <div class="empty-state">No monthly attendance data.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Month</th>
                        <th>P / L / A / E</th>
                        <th>Total</th>
                        <th>Rate</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($monthlySummaries as $row): ?>
                        <?php $ms = calculate_attendance_summary($row); ?>
                        <tr>
                            <td><strong><?= e($row['month']) ?></strong></td>
                            <td><?= $ms['present'] ?> / <?= $ms['late'] ?> / <?= $ms['absent'] ?> / <?= $ms['permission'] ?></td>
                            <td><?= $ms['total'] ?></td>
                            <td><strong><?= number_format($ms['attendance_rate'], 1) ?>%</strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php render_footer($user, 'reports'); ?>
