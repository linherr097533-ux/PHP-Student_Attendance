<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/layout.php';

$user = require_web_auth($pdo, ['admin', 'teacher', 'student']);
$role = $user['role'];
$id = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $email = nullable_trimmed($_POST['email'] ?? null);
        $phone = nullable_trimmed($_POST['phone'] ?? null);

        if ($fullName === '') {
            set_flash('error', 'Full name cannot be empty.');
        } else {
            if ($role === 'admin') {
                $pdo->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?')->execute([$fullName, $email, $id]);
            } elseif ($role === 'teacher') {
                $dept = nullable_trimmed($_POST['department'] ?? null);
                $pdo->prepare('UPDATE teachers SET full_name = ?, email = ?, phone = ?, department = ? WHERE id = ?')->execute([$fullName, $email, $phone, $dept, $id]);
            } else {
                $address = nullable_trimmed($_POST['address'] ?? null);
                $pdo->prepare('UPDATE students SET full_name = ?, email = ?, phone = ?, address = ? WHERE id = ?')->execute([$fullName, $email, $phone, $address, $id]);
            }
            $_SESSION['auth']['full_name'] = $fullName;
            set_flash('success', 'Profile updated successfully.');
        }
        header('Location: profile.php');
        exit;
    }

    if ($action === 'change_password') {
        $currentPass = (string)($_POST['current_password'] ?? '');
        $newPass = (string)($_POST['new_password'] ?? '');
        $confirmPass = (string)($_POST['confirm_password'] ?? '');

        $table = $role === 'admin' ? 'users' : ($role === 'teacher' ? 'teachers' : 'students');
        $stmt = $pdo->prepare("SELECT password_hash FROM {$table} WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $hash = (string)$stmt->fetchColumn();

        if (!password_verify($currentPass, $hash)) {
            set_flash('error', 'Current password is incorrect.');
        } elseif (strlen($newPass) < 6) {
            set_flash('error', 'New password must be at least 6 characters.');
        } elseif ($newPass !== $confirmPass) {
            set_flash('error', 'New passwords do not match.');
        } else {
            $pdo->prepare("UPDATE {$table} SET password_hash = ? WHERE id = ?")
                ->execute([password_hash($newPass, PASSWORD_DEFAULT), $id]);
            set_flash('success', 'Password changed successfully.');
        }
        header('Location: profile.php');
        exit;
    }
}

$profile = load_actor_by_role($pdo, $role, $id);
$initials = initials_from_name((string)$profile['full_name']);
$assignedClasses = [];
if ($role === 'student') {
    $cStmt = $pdo->prepare('SELECT c.class_name, c.subject_name, c.schedule_info FROM class_students cs INNER JOIN classes c ON c.id = cs.class_id WHERE cs.student_id = ? ORDER BY c.class_name ASC');
    $cStmt->execute([$id]);
    $assignedClasses = $cStmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($role === 'teacher') {
    $cStmt = $pdo->prepare('SELECT class_name, subject_name, schedule_info FROM classes WHERE teacher_id = ? ORDER BY class_name ASC');
    $cStmt->execute([$id]);
    $assignedClasses = $cStmt->fetchAll(PDO::FETCH_ASSOC);
}

render_header('ព័ត៌មានផ្ទាល់ខ្លួន · Profile & Settings', $user, 'profile', 'green', 'Manage personal information and account password');
?>

<!-- Android StudentProfileActivity Hero Card -->
<section class="card-hero" style="text-align:center;">
    <div style="display:flex; flex-direction:column; align-items:center; gap:10px;">
        <div class="avatar-circle avatar-circle--lg"><?= e($initials) ?></div>
        <h2 style="margin:4px 0 0; font-size:22px; color:var(--color-primary);"><?= e($profile['full_name']) ?></h2>
        <div class="muted">ID: <strong><?= e($profile['code']) ?></strong> · Role: <strong><?= e(ucfirst($role)) ?></strong></div>

        <?php if (!empty($assignedClasses)): ?>
            <div style="display:flex; flex-wrap:wrap; gap:8px; justify-content:center; margin-top:8px;">
                <?php foreach ($assignedClasses as $ac): ?>
                    <span class="badge badge-present"><?= e($ac['class_name']) ?><?= !empty($ac['subject_name']) ? ' · ' . e($ac['subject_name']) : '' ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<div class="grid-2">
    <section class="card">
        <h2 class="card-title">Personal Information</h2>
        <form method="post" action="profile.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">

            <div class="form-group">
                <label>ID / Username</label>
                <input type="text" value="<?= e($profile['code']) ?>" disabled>
            </div>
            <div class="form-group">
                <label>Role</label>
                <input type="text" value="<?= e(ucfirst($role)) ?>" disabled>
            </div>
            <div class="form-group">
                <label>Full Name *</label>
                <input type="text" name="full_name" value="<?= e($profile['full_name']) ?>" required>
            </div>
            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" value="<?= e($profile['email'] ?? '') ?>">
            </div>
            <?php if ($role !== 'admin'): ?>
                <div class="form-group">
                    <label>Phone</label>
                    <input type="text" name="phone" value="<?= e($profile['phone'] ?? '') ?>">
                </div>
            <?php endif; ?>
            <?php if ($role === 'teacher'): ?>
                <div class="form-group">
                    <label>Department</label>
                    <input type="text" name="department" value="<?= e($profile['department'] ?? '') ?>">
                </div>
            <?php elseif ($role === 'student'): ?>
                <div class="form-group">
                    <label>Address</label>
                    <input type="text" name="address" value="<?= e($profile['address'] ?? '') ?>">
                </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary">Save Profile</button>
        </form>
    </section>

    <section class="card">
        <h2 class="card-title">Change Password</h2>
        <form method="post" action="profile.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">
            <div class="form-group">
                <label>Current Password *</label>
                <div class="input-wrap">
                    <input type="password" id="currentPassword" name="current_password" required>
                    <?= password_toggle_button('currentPassword') ?>
                </div>
            </div>
            <div class="form-group">
                <label>New Password * (min 6 chars)</label>
                <div class="input-wrap">
                    <input type="password" id="newPassword" name="new_password" minlength="6" required>
                    <?= password_toggle_button('newPassword') ?>
                </div>
            </div>
            <div class="form-group">
                <label>Confirm New Password *</label>
                <div class="input-wrap">
                    <input type="password" id="confirmPassword" name="confirm_password" minlength="6" required>
                    <?= password_toggle_button('confirmPassword') ?>
                </div>
            </div>
            <button type="submit" class="btn btn-teal">Update Password</button>
        </form>
    </section>
</div>

<?php render_footer($user, 'profile'); ?>
