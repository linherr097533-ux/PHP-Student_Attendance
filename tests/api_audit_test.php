<?php
/**
 * Comprehensive API, Web, RBAC, and MySQL Cross-Platform Audit Test Suite.
 * Usage: php tests/api_audit_test.php
 */

require_once __DIR__ . '/../config/database.php';

$apiBase = 'http://192.168.1.115/myapi/';
$webBase = 'http://192.168.1.115/student-attendance/web/';
$pdo = get_db_connection();

$passed = 0;
$failed = 0;

function assert_true(bool $cond, string $label, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

function http_req(string $method, string $url, $body = null, array $headers = [], array $cookies = []): array
{
    $hdrs = $headers;
    if (!empty($cookies)) {
        $pairs = [];
        foreach ($cookies as $k => $v) {
            $pairs[] = "{$k}={$v}";
        }
        $hdrs[] = 'Cookie: ' . implode('; ', $pairs);
    }

    $content = '';
    if (is_array($body)) {
        $hasJson = false;
        foreach ($hdrs as $h) {
            if (stripos($h, 'application/json') !== false) {
                $hasJson = true;
                break;
            }
        }
        if ($hasJson) {
            $content = json_encode($body);
        } else {
            $content = http_build_query($body);
            $hdrs[] = 'Content-Type: application/x-www-form-urlencoded';
        }
    } elseif (is_string($body)) {
        $content = $body;
    }

    $opts = [
        'http' => [
            'method' => strtoupper($method),
            'header' => implode("\r\n", $hdrs),
            'content' => $content,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 10,
        ],
    ];
    $ctx = stream_context_create($opts);
    $raw = @file_get_contents($url, false, $ctx);
    $respHeaders = $http_response_header ?? [];

    $status = 0;
    $location = '';
    $setCookies = [];
    foreach ($respHeaders as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) {
            $status = (int)$m[1];
        } elseif (stripos($h, 'Location:') === 0) {
            $location = trim(substr($h, 9));
        } elseif (stripos($h, 'Set-Cookie:') === 0) {
            $cookiePart = trim(substr($h, 11));
            $kv = explode(';', $cookiePart)[0];
            if (strpos($kv, '=') !== false) {
                [$ck, $cv] = explode('=', $kv, 2);
                $setCookies[trim($ck)] = trim($cv);
            }
        }
    }

    $json = is_string($raw) ? json_decode($raw, true) : null;
    return [
        'status' => $status,
        'body' => $raw === false ? '' : $raw,
        'json' => is_array($json) ? $json : null,
        'location' => $location,
        'cookies' => array_merge($cookies, $setCookies),
    ];
}

// Fetch canonical IDs from MySQL
$teacherRow = $pdo->query("SELECT id, teacher_id, full_name FROM teachers WHERE teacher_id = 'teacher_demo'")->fetch(PDO::FETCH_ASSOC);
$studentRow = $pdo->query("SELECT id, student_id, full_name FROM students WHERE student_id = 'student_demo'")->fetch(PDO::FETCH_ASSOC);
$adminRow = $pdo->query("SELECT id, username FROM users WHERE username = 'admin' AND role = 'admin'")->fetch(PDO::FETCH_ASSOC);

assert_true((bool)$teacherRow, 'DB: teacher_demo exists in teachers');
assert_true((bool)$studentRow, 'DB: student_demo exists in students');
assert_true((bool)$adminRow, 'DB: admin exists in users with role=admin');

$teacherDbId = (int)$teacherRow['id'];
$studentDbId = (int)$studentRow['id'];
$adminDbId = (int)$adminRow['id'];

// 1. Teacher Login - Success
$tLogin = http_req('POST', $apiBase . 'teacher_login.php', [
    'teacher_id' => 'teacher_demo',
    'password' => 'TeacherPassword123!',
]);
assert_true($tLogin['status'] === 200, 'API: teacher_login.php HTTP 200', "got {$tLogin['status']}: {$tLogin['body']}");
assert_true(($tLogin['json']['success'] ?? false) === true, 'API: teacher_login.php success=true');
assert_true(($tLogin['json']['role'] ?? '') === 'teacher', 'API: teacher_login.php role=teacher');
assert_true((int)($tLogin['json']['id'] ?? 0) === $teacherDbId, 'API: teacher_login.php id matches teachers.id');
$teacherToken = (string)($tLogin['json']['token'] ?? '');
assert_true(strlen($teacherToken) >= 32, 'API: teacher_login.php returned token');

// 2. Teacher Login - Wrong Password
$tWrong = http_req('POST', $apiBase . 'teacher_login.php', [
    'teacher_id' => 'teacher_demo',
    'password' => 'WrongPass123!',
]);
assert_true($tWrong['status'] === 401, 'API: teacher_login.php wrong password -> HTTP 401');
assert_true(($tWrong['json']['success'] ?? true) === false, 'API: teacher_login.php wrong password -> success=false');

// 3. Student Login - Success
$sLogin = http_req('POST', $apiBase . 'student_login.php', [
    'student_id' => 'student_demo',
    'password' => 'StudentPassword123!',
]);
assert_true($sLogin['status'] === 200, 'API: student_login.php HTTP 200');
assert_true(($sLogin['json']['role'] ?? '') === 'student', 'API: student_login.php role=student');
assert_true((int)($sLogin['json']['id'] ?? 0) === $studentDbId, 'API: student_login.php id matches students.id');
$studentToken = (string)($sLogin['json']['token'] ?? '');
assert_true(strlen($studentToken) >= 32, 'API: student_login.php returned token');

// 4. Admin Login - Success
$aLogin = http_req('POST', $apiBase . 'login.php', [
    'username' => 'admin',
    'password' => 'AdminPassword123!',
]);
assert_true($aLogin['status'] === 200, 'API: login.php admin HTTP 200');
assert_true(($aLogin['json']['role'] ?? '') === 'admin', 'API: login.php admin role=admin');
assert_true((int)($aLogin['json']['id'] ?? 0) === $adminDbId, 'API: login.php admin id matches users.id');
$adminToken = (string)($aLogin['json']['token'] ?? '');
assert_true(strlen($adminToken) >= 32, 'API: login.php admin returned token');

// 5. Unified login.php for teacher_demo and student_demo (must match teachers.id / students.id, not users.id!)
$uTeacherLogin = http_req('POST', $apiBase . 'login.php', [
    'username' => 'teacher_demo',
    'password' => 'TeacherPassword123!',
]);
assert_true($uTeacherLogin['status'] === 200 && (int)($uTeacherLogin['json']['id'] ?? 0) === $teacherDbId && ($uTeacherLogin['json']['role'] ?? '') === 'teacher',
    'API: login.php teacher_demo maps to teachers.id without users.id collision',
    $uTeacherLogin['body']);

$uStudentLogin = http_req('POST', $apiBase . 'login.php', [
    'username' => 'student_demo',
    'password' => 'StudentPassword123!',
]);
assert_true($uStudentLogin['status'] === 200 && (int)($uStudentLogin['json']['id'] ?? 0) === $studentDbId && ($uStudentLogin['json']['role'] ?? '') === 'student',
    'API: login.php student_demo maps to students.id without users.id collision',
    $uStudentLogin['body']);

// 6. Authorization: Bearer header ONLY (no X-Auth-Token) -> me.php
$meBearer = http_req('GET', $apiBase . 'me.php', null, [
    'Authorization: Bearer ' . $teacherToken,
]);
assert_true($meBearer['status'] === 200 && ($meBearer['json']['role'] ?? '') === 'teacher' && (int)($meBearer['json']['id'] ?? 0) === $teacherDbId,
    'API: me.php accepts Authorization: Bearer header only (Apache .htaccess pass-through)',
    $meBearer['body']);

// Unauthenticated me.php -> 401
$meUnauth = http_req('GET', $apiBase . 'me.php');
assert_true($meUnauth['status'] === 401, 'API: me.php without token -> HTTP 401');

// 7. Teacher assigned classes only
$tClasses = http_req('POST', $apiBase . 'get_classes.php', ['teacher_id' => $teacherDbId], [
    'Authorization: Bearer ' . $teacherToken,
]);
assert_true($tClasses['status'] === 200 && ($tClasses['json']['success'] ?? false) === true, 'API: get_classes.php HTTP 200');
$classIds = array_map(fn($c) => (int)$c['id'], $tClasses['json']['classes'] ?? []);
assert_true(count($classIds) >= 1 && !in_array(1, $classIds, true), 'API: teacher_demo sees only assigned classes (not class_id=1)');
$demoClassId = $classIds[0];

// 8. Teacher class students + unauthorized class block
$tStudentsOk = http_req('POST', $apiBase . 'get_class_students.php', [
    'class_id' => $demoClassId,
    'date' => date('Y-m-d'),
], ['Authorization: Bearer ' . $teacherToken]);
assert_true($tStudentsOk['status'] === 200 && ($tStudentsOk['json']['success'] ?? false) === true, 'API: get_class_students.php assigned class -> HTTP 200');
$enrolledIds = array_map(fn($s) => (int)$s['id'], $tStudentsOk['json']['students'] ?? []);
assert_true(in_array($studentDbId, $enrolledIds, true), 'API: student_demo is in assigned class roster');

$tStudentsForbidden = http_req('POST', $apiBase . 'get_class_students.php', [
    'class_id' => 1,
    'date' => date('Y-m-d'),
], ['Authorization: Bearer ' . $teacherToken]);
assert_true($tStudentsForbidden['status'] === 403, 'API: get_class_students.php unassigned class_id=1 -> HTTP 403');

// 9. Attendance save & update (present -> absent, plus late & permission) + validation/authz checks
$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));
$twoDaysAgo = date('Y-m-d', strtotime('-2 days'));

$savePresent = http_req('POST', $apiBase . 'save_attendance.php', [
    'class_id' => $demoClassId,
    'date' => $today,
    'records' => [
        ['student_id' => $studentDbId, 'status' => 'present'],
    ],
], [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $teacherToken,
]);
assert_true($savePresent['status'] === 200 && ($savePresent['json']['success'] ?? false) === true, 'API: save_attendance.php present -> HTTP 200', $savePresent['body']);

// Edit same date to absent
$saveAbsent = http_req('POST', $apiBase . 'save_attendance.php', [
    'class_id' => $demoClassId,
    'date' => $today,
    'records' => [
        ['student_id' => $studentDbId, 'status' => 'absent'],
    ],
], [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $teacherToken,
]);
assert_true($saveAbsent['status'] === 200 && ($saveAbsent['json']['success'] ?? false) === true, 'API: save_attendance.php edit to absent -> HTTP 200');

// Also save late and permission on prior dates so all 4 statuses & summary math are exercised
$saveOther = http_req('POST', $apiBase . 'save_attendance.php', [
    'class_id' => $demoClassId,
    'date' => $yesterday,
    'records' => [
        ['student_id' => $studentDbId, 'status' => 'late'],
    ],
], [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $teacherToken,
]);
assert_true($saveOther['status'] === 200, 'API: save_attendance.php late -> HTTP 200');

$savePerm = http_req('POST', $apiBase . 'save_attendance.php', [
    'class_id' => $demoClassId,
    'date' => $twoDaysAgo,
    'records' => [
        ['student_id' => $studentDbId, 'status' => 'permission'],
    ],
], [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $teacherToken,
]);
assert_true($savePerm['status'] === 200, 'API: save_attendance.php permission -> HTTP 200');

// Verify DB persistence directly
$dbAtt = $pdo->prepare('SELECT status, marked_by FROM attendance WHERE class_id = ? AND student_id = ? AND att_date = ? LIMIT 1');
$dbAtt->execute([$demoClassId, $studentDbId, $today]);
$dbAttRow = $dbAtt->fetch(PDO::FETCH_ASSOC);
assert_true($dbAttRow && $dbAttRow['status'] === 'absent' && (int)$dbAttRow['marked_by'] === $teacherDbId,
    'DB: attendance persisted with status=absent and marked_by=teacher_demo.id');

// Negative tests for save_attendance.php
$saveForbiddenClass = http_req('POST', $apiBase . 'save_attendance.php', [
    'class_id' => 1,
    'date' => $today,
    'records' => [['student_id' => 3, 'status' => 'present']],
], ['Content-Type: application/json', 'Authorization: Bearer ' . $teacherToken]);
assert_true($saveForbiddenClass['status'] === 403, 'API: save_attendance.php unassigned class -> HTTP 403');

$saveUnenrolled = http_req('POST', $apiBase . 'save_attendance.php', [
    'class_id' => $demoClassId,
    'date' => $today,
    'records' => [['student_id' => 10, 'status' => 'present']],
], ['Content-Type: application/json', 'Authorization: Bearer ' . $teacherToken]);
assert_true($saveUnenrolled['status'] === 400, 'API: save_attendance.php unenrolled student -> HTTP 400');

$saveBadStatus = http_req('POST', $apiBase . 'save_attendance.php', [
    'class_id' => $demoClassId,
    'date' => $today,
    'records' => [['student_id' => $studentDbId, 'status' => 'invalid_status']],
], ['Content-Type: application/json', 'Authorization: Bearer ' . $teacherToken]);
assert_true($saveBadStatus['status'] === 400, 'API: save_attendance.php invalid status -> HTTP 400');

// 10. Student Attendance Display & Privacy Enforcement
$stuAtt = http_req('POST', $apiBase . 'get_student_attendance.php', [
    'student_id' => $studentDbId,
], ['Authorization: Bearer ' . $studentToken]);
assert_true($stuAtt['status'] === 200 && ($stuAtt['json']['success'] ?? false) === true, 'API: student get_student_attendance.php -> HTTP 200');
$foundToday = false;
foreach ($stuAtt['json']['records'] ?? [] as $rec) {
    if (($rec['date'] ?? '') === $today && (int)($rec['class_id'] ?? 0) === $demoClassId && ($rec['status'] ?? '') === 'absent') {
        $foundToday = true;
        break;
    }
}
assert_true($foundToday, 'API: student sees latest absent record saved by teacher_demo');

$stuForbiddenOther = http_req('POST', $apiBase . 'get_student_attendance.php', [
    'student_id' => 6,
], ['Authorization: Bearer ' . $studentToken]);
assert_true($stuForbiddenOther['status'] === 403, 'API: student requesting another student via get_student_attendance.php -> HTTP 403');

$histForbidden = http_req('GET', $apiBase . 'attendance_history.php?student_id=6', null, ['Authorization: Bearer ' . $studentToken]);
assert_true($histForbidden['status'] === 403, 'API: student requesting another student via attendance_history.php -> HTTP 403');

$repForbidden = http_req('GET', $apiBase . 'reports.php?student_id=6', null, ['Authorization: Bearer ' . $studentToken]);
assert_true($repForbidden['status'] === 403, 'API: student requesting another student via reports.php -> HTTP 403');

$stuReports = http_req('GET', $apiBase . 'reports.php', null, ['Authorization: Bearer ' . $studentToken]);
assert_true($stuReports['status'] === 200
    && !empty($stuReports['json']['data']['daily'])
    && !empty($stuReports['json']['data']['monthly']),
    'API: student reports.php returns real daily & monthly attendance summaries');

// 11. Web Application Authentication, Privilege Escalation Guard & Cross-Platform Data Consistency
$webLoginGet = http_req('GET', $webBase . 'login.php');
assert_true($webLoginGet['status'] === 200, 'Web: login.php loads HTTP 200');
preg_match('/name="csrf_token"\s+value="([^"]+)"/', $webLoginGet['body'], $csrfM);
$csrf = $csrfM[1] ?? '';
assert_true($csrf !== '', 'Web: login.php renders CSRF token');

// Attempt privilege escalation: teacher_demo & student_demo logging in with role=admin
foreach ([['teacher_demo', 'TeacherPassword123!'], ['student_demo', 'StudentPassword123!']] as [$u, $p]) {
    $escResp = http_req('POST', $webBase . 'login.php', [
        'csrf_token' => $csrf,
        'role' => 'admin',
        'identifier' => $u,
        'password' => $p,
    ], [], $webLoginGet['cookies']);
    assert_true($escResp['status'] === 200 && stripos($escResp['location'], 'dashboard.php') === false,
        "Web RBAC: {$u} rejected when attempting role=admin login");
}

// Valid Web Admin login
$adminWebLogin = http_req('POST', $webBase . 'login.php', [
    'csrf_token' => $csrf,
    'role' => 'admin',
    'identifier' => 'admin',
    'password' => 'AdminPassword123!',
], [], $webLoginGet['cookies']);
assert_true($adminWebLogin['status'] === 302 && strpos($adminWebLogin['location'], 'dashboard.php') !== false,
    'Web: Admin login redirects to dashboard.php');

$webDash = http_req('GET', $webBase . 'dashboard.php', null, [], $adminWebLogin['cookies']);
assert_true($webDash['status'] === 200 && strpos($webDash['body'], 'Demo Student') !== false,
    'Web: Admin dashboard displays attendance record for Demo Student');

$webHist = http_req('GET', $webBase . 'attendance_history.php?class_id=' . $demoClassId . '&date_from=' . $today . '&date_to=' . $today,
    null, [], $adminWebLogin['cookies']);
assert_true($webHist['status'] === 200
    && strpos($webHist['body'], 'student_demo') !== false
    && strpos($webHist['body'], 'IT Demo Class') !== false,
    'Web: Admin attendance_history.php displays teacher_demo attendance record for student_demo');

// 12. Verify existing records preserved
$teacherCount = (int)$pdo->query('SELECT COUNT(*) FROM teachers')->fetchColumn();
$studentCount = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$classCount = (int)$pdo->query('SELECT COUNT(*) FROM classes')->fetchColumn();
assert_true($teacherCount >= 4, "DB Integrity: teachers count >= 4 (actual={$teacherCount})");
assert_true($studentCount >= 9, "DB Integrity: students count >= 9 (actual={$studentCount})");
assert_true($classCount >= 7, "DB Integrity: classes count >= 7 (actual={$classCount})");

// Revoke test tokens created during this run
$delTokStmt = $pdo->prepare('DELETE FROM api_tokens WHERE token_hash = ?');
foreach ([
    $teacherToken,
    $studentToken,
    $adminToken,
    (string)($uTeacherLogin['json']['token'] ?? ''),
    (string)($uStudentLogin['json']['token'] ?? ''),
] as $tok) {
    if ($tok !== '') {
        $delTokStmt->execute([hash('sha256', $tok)]);
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
