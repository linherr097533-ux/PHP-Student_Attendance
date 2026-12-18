<?php
require_once __DIR__ . '/includes/session.php';

if (current_user($pdo)) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$selectedRole = $_POST['role'] ?? 'admin';
if (!in_array($selectedRole, ['admin', 'teacher', 'student'], true)) {
    $selectedRole = 'admin';
}
$identifier = trim((string)($_POST['identifier'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $password = (string)($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        $error = 'សូមបំពេញព័ត៌មានឲ្យគ្រប់ — Please enter your ID/username and password.';
    } else {
        $userRow = null;
        if ($selectedRole === 'admin') {
            $stmt = $pdo->prepare("SELECT id, username AS code, COALESCE(full_name, username) AS full_name, password_hash, is_active FROM users WHERE username = ? AND role = 'admin' LIMIT 1");
            $stmt->execute([$identifier]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && (int)$row['is_active'] === 1 && password_verify($password, (string)$row['password_hash'])) {
                $userRow = $row;
            }
        } elseif ($selectedRole === 'teacher') {
            $stmt = $pdo->prepare('SELECT id, teacher_id AS code, full_name, password_hash FROM teachers WHERE teacher_id = ? LIMIT 1');
            $stmt->execute([$identifier]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && password_verify($password, (string)$row['password_hash'])) {
                $userRow = $row;
            }
        } elseif ($selectedRole === 'student') {
            $stmt = $pdo->prepare('SELECT id, student_id AS code, full_name, password_hash FROM students WHERE student_id = ? LIMIT 1');
            $stmt->execute([$identifier]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && password_verify($password, (string)$row['password_hash'])) {
                $userRow = $row;
            }
        }

        if ($userRow) {
            session_regenerate_id(true);
            $_SESSION['auth'] = [
                'role' => $selectedRole,
                'id' => (int)$userRow['id'],
                'code' => $userRow['code'],
                'full_name' => $userRow['full_name'],
            ];
            set_flash('success', 'សូមស្វាគមន៍ ' . $userRow['full_name'] . '!');
            header('Location: dashboard.php');
            exit;
        }
        $error = 'អត្តលេខ ឬពាក្យសម្ងាត់មិនត្រឹមត្រូវ — Invalid credentials for the selected role.';
    }
}

$labelMap = [
    'admin' => ['Admin Username', 'e.g. admin'],
    'teacher' => ['Teacher ID (អត្តលេខគ្រូបង្រៀន)', 'e.g. Teacher'],
    'student' => ['Student ID (អត្តលេខនិស្សិត)', 'e.g. sala2'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Student Attendance Management System</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-page">

<header class="auth-hero">
    <img src="assets/logo_usea.jpg" alt="USEA IT School Logo" class="auth-logo">
    <h1 class="auth-school-km">សាលាបង្រៀន ព័ត៌មានវីទ្យា</h1>
    <p class="auth-school-en">Information Technology School · Student Attendance</p>
</header>

<main class="auth-main">
    <!-- Android LoginChioceActivity overlapping Role Cards -->
    <div class="role-cards" role="radiogroup" aria-label="Select account role">
        <div class="role-card<?= $selectedRole === 'admin' ? ' active' : '' ?>" data-role-card="admin" tabindex="0">
            <div class="icon-circle" style="width:48px;height:48px;margin:0 auto 8px;">
                <?= android_icon('school', 24) ?>
            </div>
            <div class="role-card-title">គណនីអ្នកគ្រប់គ្រង</div>
            <div class="role-card-sub">Administrator</div>
        </div>
        <div class="role-card<?= $selectedRole === 'teacher' ? ' active' : '' ?>" data-role-card="teacher" tabindex="0">
            <div class="icon-circle" style="width:48px;height:48px;margin:0 auto 8px;">
                <?= android_icon('group', 24) ?>
            </div>
            <div class="role-card-title">គណនីគ្រូបង្រៀន</div>
            <div class="role-card-sub">Teacher</div>
        </div>
        <div class="role-card<?= $selectedRole === 'student' ? ' active' : '' ?>" data-role-card="student" tabindex="0">
            <div class="icon-circle" style="width:48px;height:48px;margin:0 auto 8px;">
                <?= android_icon('person', 24) ?>
            </div>
            <div class="role-card-title">គណនីនិស្សិត</div>
            <div class="role-card-sub">Student</div>
        </div>
    </div>

    <div class="card-hero">
        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="login.php">
            <?= csrf_field() ?>
            <input type="hidden" name="role" id="roleInput" value="<?= e($selectedRole) ?>">

            <div class="form-group">
                <label for="identifier" id="identifierLabel"><?= e($labelMap[$selectedRole][0]) ?></label>
                <input type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" placeholder="<?= e($labelMap[$selectedRole][1]) ?>" required autocomplete="username">
            </div>

            <div class="form-group">
                <label for="password">ពាក្យសម្ងាត់ · Password</label>
                <div class="input-wrap">
                    <input type="password" id="password" name="password" placeholder="បញ្ចូលពាក្យសម្ងាត់ / Enter password" required autocomplete="current-password">
                    <?= password_toggle_button('password') ?>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block" style="margin-top:10px; min-height:50px; font-size:15px;">
                ចូលប្រព័ន្ធ (Sign In)
            </button>
        </form>
    </div>
</main>

<script src="assets/app.js"></script>
</body>
</html>
