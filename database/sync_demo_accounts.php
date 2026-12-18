<?php
/**
 * Idempotent, non-destructive reconciliation of demo teacher & student profiles
 * and demo class enrollment so DEMO_LOGIN_CREDENTIALS.md works across Web & Android.
 * Usage: php database/sync_demo_accounts.php
 */

require_once __DIR__ . '/../config/database.php';

$pdo = get_db_connection();
$actions = [];

$pdo->beginTransaction();
try {
    // 1. Ensure teacher_demo exists in teachers
    $uTeacherStmt = $pdo->prepare('SELECT full_name, email, password_hash FROM users WHERE username = ? LIMIT 1');
    $uTeacherStmt->execute(['teacher_demo']);
    $uTeacher = $uTeacherStmt->fetch(PDO::FETCH_ASSOC);

    $tStmt = $pdo->prepare('SELECT id, teacher_id, full_name, email, department, password_hash FROM teachers WHERE teacher_id = ? LIMIT 1');
    $tStmt->execute(['teacher_demo']);
    $teacherRow = $tStmt->fetch(PDO::FETCH_ASSOC);

    if (!$teacherRow) {
        $teacherHash = ($uTeacher && !empty($uTeacher['password_hash']))
            ? $uTeacher['password_hash']
            : password_hash('TeacherPassword123!', PASSWORD_DEFAULT);
        $teacherName = ($uTeacher && !empty($uTeacher['full_name'])) ? $uTeacher['full_name'] : 'Demo Teacher';
        $teacherEmail = ($uTeacher && !empty($uTeacher['email'])) ? $uTeacher['email'] : 'teacher_demo@school.local';

        $insT = $pdo->prepare('INSERT INTO teachers (teacher_id, full_name, email, department, password_hash) VALUES (?, ?, ?, ?, ?)');
        $insT->execute(['teacher_demo', $teacherName, $teacherEmail, 'Information Technology', $teacherHash]);
        $teacherId = (int)$pdo->lastInsertId();
        $actions[] = "Inserted teachers row for teacher_demo (id={$teacherId})";

        $tStmt->execute(['teacher_demo']);
        $teacherRow = $tStmt->fetch(PDO::FETCH_ASSOC);
    } else {
        $teacherId = (int)$teacherRow['id'];
        $actions[] = "teachers row for teacher_demo already exists (id={$teacherId})";
    }

    // 2. Ensure student_demo exists in students
    $uStudentStmt = $pdo->prepare('SELECT full_name, email, password_hash FROM users WHERE username = ? LIMIT 1');
    $uStudentStmt->execute(['student_demo']);
    $uStudent = $uStudentStmt->fetch(PDO::FETCH_ASSOC);

    $sStmt = $pdo->prepare('SELECT id, student_id, full_name, email, password_hash FROM students WHERE student_id = ? LIMIT 1');
    $sStmt->execute(['student_demo']);
    $studentRow = $sStmt->fetch(PDO::FETCH_ASSOC);

    if (!$studentRow) {
        $studentHash = ($uStudent && !empty($uStudent['password_hash']))
            ? $uStudent['password_hash']
            : password_hash('StudentPassword123!', PASSWORD_DEFAULT);
        $studentName = ($uStudent && !empty($uStudent['full_name'])) ? $uStudent['full_name'] : 'Demo Student';
        $studentEmail = ($uStudent && !empty($uStudent['email'])) ? $uStudent['email'] : 'student_demo@school.local';

        $insS = $pdo->prepare('INSERT INTO students (student_id, full_name, email, password_hash) VALUES (?, ?, ?, ?)');
        $insS->execute(['student_demo', $studentName, $studentEmail, $studentHash]);
        $studentId = (int)$pdo->lastInsertId();
        $actions[] = "Inserted students row for student_demo (id={$studentId})";

        $sStmt->execute(['student_demo']);
        $studentRow = $sStmt->fetch(PDO::FETCH_ASSOC);
    } else {
        $studentId = (int)$studentRow['id'];
        $actions[] = "students row for student_demo already exists (id={$studentId})";
    }

    // 3. Ensure teacher_demo has at least one assigned class
    $cStmt = $pdo->prepare('SELECT id, class_code, class_name FROM classes WHERE teacher_id = ? ORDER BY id ASC LIMIT 1');
    $cStmt->execute([$teacherId]);
    $classRow = $cStmt->fetch(PDO::FETCH_ASSOC);

    if (!$classRow) {
        $insC = $pdo->prepare('INSERT INTO classes (class_code, class_name, subject_name, academic_year, schedule_info, teacher_id) VALUES (?, ?, ?, ?, ?, ?)');
        $insC->execute(['IT-DEMO-101', 'IT Demo Class', 'Software Engineering', '2026-2027', 'Mon/Wed 08:00-10:00', $teacherId]);
        $classId = (int)$pdo->lastInsertId();
        $actions[] = "Inserted demo class IT Demo Class (id={$classId}, teacher_id={$teacherId})";
    } else {
        $classId = (int)$classRow['id'];
        $actions[] = "teacher_demo already assigned class (id={$classId}, name={$classRow['class_name']})";
    }

    // 4. Enroll student_demo (and sala2, sala3 if present) into teacher_demo's class
    $enrollTargetIds = [$studentId];
    $extraStmt = $pdo->prepare("SELECT id, student_id FROM students WHERE student_id IN ('sala2', 'sala3')");
    $extraStmt->execute();
    foreach ($extraStmt->fetchAll(PDO::FETCH_ASSOC) as $ex) {
        $enrollTargetIds[] = (int)$ex['id'];
    }
    $enrollTargetIds = array_values(array_unique($enrollTargetIds));

    $insEnr = $pdo->prepare('INSERT IGNORE INTO class_students (class_id, student_id) VALUES (?, ?)');
    $newlyEnrolled = 0;
    foreach ($enrollTargetIds as $sid) {
        $insEnr->execute([$classId, $sid]);
        $newlyEnrolled += $insEnr->rowCount();
    }
    $actions[] = "Enrolled student IDs [" . implode(',', $enrollTargetIds) . "] into class_id={$classId} (newly_inserted={$newlyEnrolled})";

    $pdo->commit();

    // 5. Verify password hashes for all 3 demo accounts
    $adminStmt = $pdo->prepare("SELECT id, username, role, is_active, password_hash FROM users WHERE username = 'admin' LIMIT 1");
    $adminStmt->execute();
    $adminRow = $adminStmt->fetch(PDO::FETCH_ASSOC);

    $summary = [
        'success' => true,
        'actions' => $actions,
        'accounts' => [
            'admin' => [
                'id' => $adminRow ? (int)$adminRow['id'] : null,
                'role' => $adminRow['role'] ?? null,
                'is_active' => $adminRow ? (int)$adminRow['is_active'] : null,
                'password_ok' => $adminRow ? password_verify('AdminPassword123!', (string)$adminRow['password_hash']) : false,
            ],
            'teacher_demo' => [
                'id' => $teacherId,
                'teacher_id' => $teacherRow['teacher_id'],
                'class_id' => $classId,
                'password_ok' => password_verify('TeacherPassword123!', (string)$teacherRow['password_hash']),
            ],
            'student_demo' => [
                'id' => $studentId,
                'student_id' => $studentRow['student_id'],
                'enrolled_class_id' => $classId,
                'password_ok' => password_verify('StudentPassword123!', (string)$studentRow['password_hash']),
            ],
        ],
    ];

    echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
