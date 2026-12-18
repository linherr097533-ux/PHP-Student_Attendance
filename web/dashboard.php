<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_web_auth($pdo, ['admin', 'teacher', 'student']);
$role = $user['role'];
$today = date('Y-m-d');

$kpis = [];
$summary = [];
$todaySummary = [];
$recentRecords = [];
$classesForFilter = [];

if ($role === 'admin') {
    $kpis['students'] = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
    $kpis['teachers'] = (int)$pdo->query('SELECT COUNT(*) FROM teachers')->fetchColumn();
    $kpis['classes'] = (int)$pdo->query('SELECT COUNT(*) FROM classes')->fetchColumn();
    $kpis['subjects'] = (int)$pdo->query("SELECT COUNT(DISTINCT NULLIF(TRIM(subject_name), '')) FROM classes")->fetchColumn();

    $sumRow = $pdo->query("
        SELECT
            SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) AS late,
            SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
            SUM(CASE WHEN a.status='permission' THEN 1 ELSE 0 END) AS permission
        FROM attendance a INNER JOIN classes c ON c.id = a.class_id
    ")->fetch(PDO::FETCH_ASSOC) ?: [];
    $summary = calculate_attendance_summary($sumRow);

    $tStmt = $pdo->prepare("
        SELECT
            SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) AS late,
            SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
            SUM(CASE WHEN a.status='permission' THEN 1 ELSE 0 END) AS permission
        FROM attendance a INNER JOIN classes c ON c.id = a.class_id WHERE a.att_date = ?
    ");
    $tStmt->execute([$today]);
    $todaySummary = calculate_attendance_summary($tStmt->fetch(PDO::FETCH_ASSOC) ?: []);

    $classesForFilter = $pdo->query('SELECT id, class_name FROM classes ORDER BY class_name ASC')->fetchAll(PDO::FETCH_ASSOC);

    $recentRecords = $pdo->query("
        SELECT a.att_date, a.status, s.student_id AS student_code, s.full_name AS student_name, c.class_name, c.subject_name
        FROM attendance a
        INNER JOIN students s ON s.id = a.student_id
        INNER JOIN classes c ON c.id = a.class_id
        ORDER BY a.att_date DESC, a.id DESC
        LIMIT 8
    ")->fetchAll(PDO::FETCH_ASSOC);
} elseif ($role === 'teacher') {
    $tid = (int)$user['id'];
    $cStmt = $pdo->prepare('
        SELECT c.id, c.class_name, c.subject_name, COUNT(cs.student_id) AS student_count
        FROM classes c
        LEFT JOIN class_students cs ON cs.class_id = c.id
        WHERE c.teacher_id = ?
        GROUP BY c.id, c.class_name, c.subject_name
        ORDER BY c.class_name ASC
    ');
    $cStmt->execute([$tid]);
    $classesForFilter = $cStmt->fetchAll(PDO::FETCH_ASSOC);
    $kpis['classes'] = count($classesForFilter);
    $subjectSet = [];
    foreach ($classesForFilter as $cfRow) {
        $sub = trim((string)($cfRow['subject_name'] ?? ''));
        if ($sub !== '') {
            $subjectSet[$sub] = true;
        }
    }
    $kpis['subjects'] = count($subjectSet);

    $sStmt = $pdo->prepare('SELECT COUNT(DISTINCT cs.student_id) FROM class_students cs INNER JOIN classes c ON c.id = cs.class_id WHERE c.teacher_id = ?');
    $sStmt->execute([$tid]);
    $kpis['students'] = (int)$sStmt->fetchColumn();

    $sumStmt = $pdo->prepare("
        SELECT
            SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) AS late,
            SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
            SUM(CASE WHEN a.status='permission' THEN 1 ELSE 0 END) AS permission
        FROM attendance a INNER JOIN classes c ON c.id = a.class_id WHERE c.teacher_id = ?
    ");
    $sumStmt->execute([$tid]);
    $summary = calculate_attendance_summary($sumStmt->fetch(PDO::FETCH_ASSOC) ?: []);

    $tStmt = $pdo->prepare("
        SELECT
            SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) AS late,
            SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) AS absent,
            SUM(CASE WHEN a.status='permission' THEN 1 ELSE 0 END) AS permission
        FROM attendance a INNER JOIN classes c ON c.id = a.class_id WHERE c.teacher_id = ? AND a.att_date = ?
    ");
    $tStmt->execute([$tid, $today]);
    $todaySummary = calculate_attendance_summary($tStmt->fetch(PDO::FETCH_ASSOC) ?: []);

    $recStmt = $pdo->prepare("
        SELECT a.att_date, a.status, s.student_id AS student_code, s.full_name AS student_name, c.class_name, c.subject_name
        FROM attendance a
        INNER JOIN students s ON s.id = a.student_id
        INNER JOIN classes c ON c.id = a.class_id
        WHERE c.teacher_id = ?
        ORDER BY a.att_date DESC, a.id DESC
        LIMIT 8
    ");
    $recStmt->execute([$tid]);
    $recentRecords = $recStmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $sid = (int)$user['id'];
    $profStmt = $pdo->prepare('SELECT student_id, full_name, email, phone, gender, date_of_birth, address FROM students WHERE id = ? LIMIT 1');
    $profStmt->execute([$sid]);
    $studentProfile = $profStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $cStmt = $pdo->prepare("
        SELECT c.id, c.class_name, c.subject_name, t.full_name AS teacher_name
        FROM class_students cs
        INNER JOIN classes c ON c.id = cs.class_id
        LEFT JOIN teachers t ON t.id = c.teacher_id
        WHERE cs.student_id = ?
        ORDER BY c.class_name ASC
    ");
    $cStmt->execute([$sid]);
    $classesForFilter = $cStmt->fetchAll(PDO::FETCH_ASSOC);
    $kpis['classes'] = count($classesForFilter);

    $summary = get_student_attendance_summary($pdo, $sid);
    $todaySummary = get_student_attendance_summary($pdo, $sid, null, $today, $today);

    $recStmt = $pdo->prepare("
        SELECT a.att_date, a.status, s.student_id AS student_code, s.full_name AS student_name, c.class_name, c.subject_name
        FROM attendance a
        INNER JOIN students s ON s.id = a.student_id
        INNER JOIN classes c ON c.id = a.class_id
        WHERE a.student_id = ?
        ORDER BY a.att_date DESC, a.id DESC
        LIMIT 8
    ");
    $recStmt->execute([$sid]);
    $recentRecords = $recStmt->fetchAll(PDO::FETCH_ASSOC);
}

$ringCircumference = 2 * M_PI * 58; // ~364.42
$ringOffset = $ringCircumference * (1 - min(100, max(0, (float)$summary['attendance_rate'])) / 100);

render_header('សូមស្វាគមន៍ ' . $user['full_name'], $user, 'dashboard', 'green', 'សាលាបង្រៀន ព័ត៌មានវីទ្យា · Information Technology School');
?>

<!-- Android MainActivity Hero Progress Card -->
<section class="card-hero">
    <div class="hero-progress-wrap">
        <div class="ring-box">
            <svg width="154" height="154" viewBox="0 0 154 154" role="img" aria-label="Attendance progress ring">
                <circle cx="77" cy="77" r="58" fill="none" stroke="#E6E9F0" stroke-width="18"></circle>
                <circle cx="77" cy="77" r="58" fill="none" stroke="#276F27" stroke-width="18" stroke-linecap="round"
                        stroke-dasharray="<?= number_format($ringCircumference, 2, '.', '') ?>"
                        stroke-dashoffset="<?= number_format($ringOffset, 2, '.', '') ?>"
                        transform="rotate(-90 77 77)"></circle>
            </svg>
            <div class="ring-center">
                <div class="ring-pct"><?= number_format($summary['attendance_rate'], 1) ?>%</div>
                <div class="ring-caption">Attendance</div>
            </div>
        </div>

        <div>
            <h2 class="card-title" style="margin-bottom:6px;">
                <?= $role === 'student' ? 'ដំណើរការវត្តមានរបស់ខ្ញុំ (My Attendance Overview)' : 'ស្ថិតិវត្តមានសរុប (Attendance Overview)' ?>
            </h2>
            <p class="muted" style="margin:0 0 12px;">
                <?php if ((int)$summary['total'] === 0): ?>
                    No attendance records recorded yet in MySQL (0 sessions).
                <?php else: ?>
                    Calculated directly from <?= (int)$summary['total'] ?> verified attendance record(s) in MySQL.
                <?php endif; ?>
            </p>
            <div class="legend-row">
                <span class="legend-item"><span class="legend-dot" style="background:var(--color-present);"></span>Present: <?= (int)$summary['present'] ?></span>
                <span class="legend-item"><span class="legend-dot" style="background:var(--color-late);"></span>Late: <?= (int)$summary['late'] ?></span>
                <span class="legend-item"><span class="legend-dot" style="background:var(--color-absent);"></span>Absent: <?= (int)$summary['absent'] ?></span>
                <span class="legend-item"><span class="legend-dot" style="background:var(--color-permission);"></span>Permission: <?= (int)$summary['permission'] ?></span>
            </div>
            <div class="legend-row" style="margin-top:14px; padding-top:12px; border-top:1px solid var(--color-divider);">
                <span class="badge badge-present">Present Today (<?= e($today) ?>): <?= (int)$todaySummary['present'] ?></span>
                <span class="badge badge-late">Late Today: <?= (int)$todaySummary['late'] ?></span>
                <span class="badge badge-absent">Absent Today: <?= (int)$todaySummary['absent'] ?></span>
                <span class="badge badge-permission">Permission Today: <?= (int)$todaySummary['permission'] ?></span>
            </div>
        </div>
    </div>
</section>

<!-- Role KPIs -->
<section class="<?= ($role === 'admin' || $role === 'teacher') ? 'grid-5' : 'grid-4' ?>">
    <?php if ($role === 'admin'): ?>
        <div class="stat-card">
            <div class="stat-label">Total Students</div>
            <div class="stat-value"><?= $kpis['students'] ?></div>
            <div class="stat-sub">Registered student accounts</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total Teachers</div>
            <div class="stat-value"><?= $kpis['teachers'] ?></div>
            <div class="stat-sub">Active faculty members</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total Classes</div>
            <div class="stat-value"><?= $kpis['classes'] ?></div>
            <div class="stat-sub">Active course sections</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total Subjects</div>
            <div class="stat-value"><?= $kpis['subjects'] ?></div>
            <div class="stat-sub">Distinct subjects taught</div>
        </div>
    <?php elseif ($role === 'teacher'): ?>
        <div class="stat-card">
            <div class="stat-label">Assigned Classes</div>
            <div class="stat-value"><?= $kpis['classes'] ?></div>
            <div class="stat-sub">Classes you teach</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Assigned Subjects</div>
            <div class="stat-value"><?= $kpis['subjects'] ?></div>
            <div class="stat-sub">Distinct assigned subjects</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Enrolled Students</div>
            <div class="stat-value"><?= $kpis['students'] ?></div>
            <div class="stat-sub">Across your assigned classes</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Recorded Sessions</div>
            <div class="stat-value"><?= (int)$summary['total'] ?></div>
            <div class="stat-sub">All attendance entries</div>
        </div>
    <?php else: ?>
        <div class="stat-card">
            <div class="stat-label">Enrolled Classes</div>
            <div class="stat-value"><?= $kpis['classes'] ?></div>
            <div class="stat-sub">Current subjects</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total Sessions</div>
            <div class="stat-value"><?= (int)$summary['total'] ?></div>
            <div class="stat-sub">Recorded classes</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Attended (P + L)</div>
            <div class="stat-value"><?= (int)$summary['attended'] ?></div>
            <div class="stat-sub">Present + Late count</div>
        </div>
    <?php endif; ?>
    <div class="stat-card">
        <div class="stat-label">Attendance Percentage</div>
        <div class="stat-value"><?= number_format($summary['attendance_rate'], 1) ?>%</div>
        <div class="stat-sub">Today: <?= (int)$todaySummary['total'] ?> record(s)</div>
    </div>
</section>

<!-- Android Quick-Action Feature Cards (activity_main.xml & activity_teacher_main.xml) -->
<section class="feature-grid">
    <?php if ($role === 'admin'): ?>
        <a class="feature-card" href="attendance.php">
            <span class="icon-circle"><?= android_icon('attendance', 28) ?></span>
            <span class="feature-label">ហៅវត្តមាន</span>
            <span class="feature-sub">Take Attendance</span>
        </a>
        <a class="feature-card" href="students.php">
            <span class="icon-circle"><?= android_icon('person', 28) ?></span>
            <span class="feature-label">គ្រប់គ្រងនិស្សិត</span>
            <span class="feature-sub">Student Directory</span>
        </a>
        <a class="feature-card" href="classes.php">
            <span class="icon-circle"><?= android_icon('schedule', 28) ?></span>
            <span class="feature-label">ថ្នាក់ និងមុខវិជ្ជា</span>
            <span class="feature-sub">Classes & Subjects</span>
        </a>
        <a class="feature-card" href="reports.php">
            <span class="icon-circle"><?= android_icon('progress', 28) ?></span>
            <span class="feature-label">របាយការណ៍</span>
            <span class="feature-sub">Reports & Export</span>
        </a>
    <?php elseif ($role === 'teacher'): ?>
        <a class="feature-card" href="attendance.php">
            <span class="icon-circle"><?= android_icon('attendance', 28) ?></span>
            <span class="feature-label">ហៅវត្តមាន</span>
            <span class="feature-sub">Take Attendance</span>
        </a>
        <a class="feature-card" href="classes.php">
            <span class="icon-circle"><?= android_icon('schedule', 28) ?></span>
            <span class="feature-label">ថ្នាក់របស់ខ្ញុំ</span>
            <span class="feature-sub">Assigned Classes</span>
        </a>
        <a class="feature-card" href="attendance_history.php">
            <span class="icon-circle"><?= android_icon('calendar', 28) ?></span>
            <span class="feature-label">ប្រវត្តិវត្តមាន</span>
            <span class="feature-sub">Attendance History</span>
        </a>
        <a class="feature-card" href="reports.php">
            <span class="icon-circle"><?= android_icon('progress', 28) ?></span>
            <span class="feature-label">របាយការណ៍</span>
            <span class="feature-sub">Class Reports</span>
        </a>
    <?php else: ?>
        <a class="feature-card" href="classes.php">
            <span class="icon-circle"><?= android_icon('schedule', 28) ?></span>
            <span class="feature-label">កាលវិភាគ</span>
            <span class="feature-sub">My Classes & Schedule</span>
        </a>
        <a class="feature-card" href="reports.php">
            <span class="icon-circle"><?= android_icon('progress', 28) ?></span>
            <span class="feature-label">ដំណើរការសិក្សា</span>
            <span class="feature-sub">Attendance Progress</span>
        </a>
        <a class="feature-card" href="attendance_history.php">
            <span class="icon-circle"><?= android_icon('attendance', 28) ?></span>
            <span class="feature-label">វត្តមាន</span>
            <span class="feature-sub">My Attendance</span>
        </a>
        <a class="feature-card" href="profile.php">
            <span class="icon-circle"><?= android_icon('person', 28) ?></span>
            <span class="feature-label">គណនីរបស់ខ្ញុំ</span>
            <span class="feature-sub">Student Profile</span>
        </a>
    <?php endif; ?>
</section>

<!-- Real-Data Interactive Charts (connected to ../myapi/reports.php) -->
<section class="card">
    <div class="toolbar-between">
        <div>
            <h2 class="card-title" style="margin:0;">Attendance Analytics</h2>
            <div class="muted">Live data from Backend API (filter by class)</div>
        </div>
        <div class="form-group" style="margin:0; min-width:210px;">
            <select id="dashboardClassFilter" aria-label="Filter charts by class">
                <option value="0">All Permitted Classes</option>
                <?php foreach ($classesForFilter as $cf): ?>
                    <option value="<?= (int)$cf['id'] ?>"><?= e($cf['class_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="charts-grid" style="margin-bottom:0;">
        <div>
            <div class="chart-host" id="chartDonut"></div>
        </div>
        <div>
            <h3 style="margin:0 0 12px; font-size:15px; color:var(--color-text-strong);">Monthly Attendance Trend</h3>
            <div id="chartMonthlyBars"></div>
        </div>
    </div>
</section>

<?php if ($role === 'teacher'): ?>
<section class="card">
    <div class="toolbar-between">
        <h2 class="card-title" style="margin:0;">My Assigned Classes &amp; Subjects</h2>
        <a class="btn btn-sm btn-secondary" href="classes.php">Open Classes</a>
    </div>
    <?php if (empty($classesForFilter)): ?>
        <div class="empty-state">No classes assigned to your account yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Class</th>
                    <th>Subject</th>
                    <th>Enrolled Students</th>
                    <th>Action</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($classesForFilter as $tc): ?>
                    <tr>
                        <td><strong><?= e($tc['class_name']) ?></strong></td>
                        <td><?= e($tc['subject_name'] ?: '-') ?></td>
                        <td><?= (int)$tc['student_count'] ?></td>
                        <td>
                            <a class="btn btn-sm btn-primary" href="attendance.php?class_id=<?= (int)$tc['id'] ?>">Take Attendance</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php elseif ($role === 'student'): ?>
<section class="grid-2">
    <div class="card" style="margin-bottom:0;">
        <div class="toolbar-between">
            <h2 class="card-title" style="margin:0;">My Student Profile</h2>
            <a class="btn btn-sm btn-secondary" href="profile.php">Edit Profile</a>
        </div>
        <?php if (empty($studentProfile)): ?>
            <div class="empty-state">Student profile record unavailable.</div>
        <?php else: ?>
            <div class="grid-2" style="gap:12px; margin-bottom:0;">
                <div><span class="muted">Student ID</span><div><strong><?= e($studentProfile['student_id'] ?? '-') ?></strong></div></div>
                <div><span class="muted">Full Name</span><div><strong><?= e($studentProfile['full_name'] ?? '-') ?></strong></div></div>
                <div><span class="muted">Gender</span><div><?= e($studentProfile['gender'] ?: '-') ?></div></div>
                <div><span class="muted">Date of Birth</span><div><?= e($studentProfile['date_of_birth'] ?: '-') ?></div></div>
                <div><span class="muted">Email</span><div><?= e($studentProfile['email'] ?: '-') ?></div></div>
                <div><span class="muted">Phone</span><div><?= e($studentProfile['phone'] ?: '-') ?></div></div>
                <div style="grid-column: 1 / -1;"><span class="muted">Address</span><div><?= e($studentProfile['address'] ?: '-') ?></div></div>
            </div>
        <?php endif; ?>
    </div>
    <div class="card" style="margin-bottom:0;">
        <div class="toolbar-between">
            <h2 class="card-title" style="margin:0;">My Enrolled Classes</h2>
            <a class="btn btn-sm btn-secondary" href="classes.php">View All</a>
        </div>
        <?php if (empty($classesForFilter)): ?>
            <div class="empty-state">You are not enrolled in any classes yet.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Class</th>
                        <th>Subject</th>
                        <th>Teacher</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($classesForFilter as $sc): ?>
                        <tr>
                            <td><strong><?= e($sc['class_name']) ?></strong></td>
                            <td><?= e($sc['subject_name'] ?: '-') ?></td>
                            <td><?= e($sc['teacher_name'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<!-- Recent Attendance Records with Android Initials & P/L/A/E Tiles -->
<section class="card">
    <div class="toolbar-between">
        <h2 class="card-title" style="margin:0;">Recent Attendance Activity</h2>
        <a class="btn btn-sm btn-secondary" href="attendance_history.php">View Full History</a>
    </div>
    <?php if (empty($recentRecords)): ?>
        <div class="empty-state">No attendance records recorded yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Date</th>
                    <?php if ($role !== 'student'): ?><th>Student</th><?php endif; ?>
                    <th>Class / Subject</th>
                    <th>Status (P · L · A · E)</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($recentRecords as $r): ?>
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
                            <?= e($r['class_name']) ?>
                            <?= !empty($r['subject_name']) ? '<div class="muted">' . e($r['subject_name']) . '</div>' : '' ?>
                        </td>
                        <td><?= attendance_tiles_html($r['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php render_footer($user, 'dashboard'); ?>
