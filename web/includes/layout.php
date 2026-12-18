<?php
function render_header(string $title, array $user, string $activeNav = '', string $bannerTheme = 'green', string $subtitle = ''): void
{
    $role = $user['role'];
    $nav = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'short' => 'Home', 'href' => 'dashboard.php', 'icon' => 'home', 'roles' => ['admin', 'teacher', 'student'], 'bottom' => true],
        ['key' => 'students', 'label' => 'Students', 'short' => 'Students', 'href' => 'students.php', 'icon' => 'person', 'roles' => ['admin'], 'bottom' => false],
        ['key' => 'teachers', 'label' => 'Teachers', 'short' => 'Teachers', 'href' => 'teachers.php', 'icon' => 'group', 'roles' => ['admin'], 'bottom' => false],
        ['key' => 'classes', 'label' => $role === 'admin' ? 'Classes & Subjects' : 'My Classes', 'short' => 'Classes', 'href' => 'classes.php', 'icon' => 'schedule', 'roles' => ['admin', 'teacher', 'student'], 'bottom' => true],
        ['key' => 'attendance', 'label' => 'Take Attendance', 'short' => 'Roll Call', 'href' => 'attendance.php', 'icon' => 'attendance', 'roles' => ['admin', 'teacher'], 'bottom' => true],
        ['key' => 'history', 'label' => 'Attendance History', 'short' => 'History', 'href' => 'attendance_history.php', 'icon' => 'calendar', 'roles' => ['admin', 'teacher', 'student'], 'bottom' => true],
        ['key' => 'reports', 'label' => 'Reports & Charts', 'short' => 'Reports', 'href' => 'reports.php', 'icon' => 'chart', 'roles' => ['admin', 'teacher', 'student'], 'bottom' => true],
        ['key' => 'profile', 'label' => 'Profile & Settings', 'short' => 'Profile', 'href' => 'profile.php', 'icon' => 'person', 'roles' => ['admin', 'teacher', 'student'], 'bottom' => true],
    ];

    $flash = get_flash();
    $isTeal = $bannerTheme === 'teal';
    $initials = initials_from_name((string)($user['full_name'] ?? 'U'));
    $defaultSub = 'សាលាបង្រៀន ព័ត៌មានវីទ្យា · Information Technology School';
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> — Student Attendance Management System</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="drawer-backdrop" id="drawerBackdrop"></div>
<div class="app-shell">
    <aside class="sidebar" id="appSidebar" aria-label="Main navigation">
        <div class="brand">
            <img src="assets/logo_usea.jpg" alt="School Logo" class="brand-logo">
            <div>
                <div class="brand-title-km">សាលាបង្រៀន ព័ត៌មានវីទ្យា</div>
                <div class="brand-sub-en">IT School · Attendance</div>
            </div>
        </div>

        <nav class="nav-list">
            <?php foreach ($nav as $item): ?>
                <?php if (in_array($role, $item['roles'], true)): ?>
                    <a class="nav-item<?= $activeNav === $item['key'] ? ' active' : '' ?>" href="<?= e($item['href']) ?>">
                        <?= android_icon($item['icon'], 20) ?>
                        <span><?= e($item['label']) ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <div class="user-chip">
                <span class="avatar-circle"><?= e($initials) ?></span>
                <div style="min-width:0;">
                    <div class="user-name"><?= e($user['full_name']) ?></div>
                    <div class="user-role"><?= e(strtoupper($role)) ?> · <?= e($user['code']) ?></div>
                </div>
            </div>
            <form method="post" action="logout.php">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline btn-block btn-sm">
                    <?= android_icon('logout', 16) ?>
                    <span>ចាកចេញ (Logout)</span>
                </button>
            </form>
        </div>
    </aside>

    <main class="main-content">
        <div class="mobile-topbar<?= $isTeal ? ' theme-teal' : '' ?>">
            <button type="button" class="icon-btn" id="btnOpenDrawer" aria-label="Open menu">
                <?= android_icon('menu', 22) ?>
            </button>
            <div class="mobile-brand">
                <img src="assets/logo_usea.jpg" alt="Logo">
                <span><?= e($title) ?></span>
            </div>
            <a href="profile.php" class="header-avatar-link" style="width:36px;height:36px;font-size:12px;"><?= e($initials) ?></a>
        </div>

        <header class="hero-banner<?= $isTeal ? ' hero-banner--teal' : '' ?>">
            <div class="hero-banner-inner">
                <div class="hero-title-group">
                    <img src="assets/logo_usea.jpg" alt="School Logo" class="hero-logo-sm">
                    <div>
                        <h1 class="page-title"><?= e($title) ?></h1>
                        <p class="page-subtitle"><?= e($subtitle !== '' ? $subtitle : $defaultSub) ?></p>
                    </div>
                </div>
                <div class="hero-meta">
                    <span class="role-pill"><?= e(ucfirst($role)) ?> · <?= e($user['code']) ?></span>
                    <a href="profile.php" class="header-avatar-link" title="My Profile"><?= e($initials) ?></a>
                </div>
            </div>
        </header>

        <div class="content-body">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>
    <?php
}

function render_footer(?array $user = null, string $activeNav = ''): void
{
    $role = $user['role'] ?? ($_SESSION['auth']['role'] ?? '');
    ?>
        </div>
    </main>
</div>

<!-- Reusable Detail Modal Dialog -->
<div class="modal-backdrop" id="detailModal" role="dialog" aria-modal="true" aria-labelledby="detailModalTitle">
    <div class="modal-card">
        <div class="toolbar-between" style="margin-bottom:14px;">
            <h2 class="card-title" id="detailModalTitle" style="margin:0;">Details</h2>
            <button type="button" class="btn btn-secondary btn-sm" data-close-modal aria-label="Close modal">
                <?= android_icon('close', 16) ?> Close
            </button>
        </div>
        <div id="detailModalBody"></div>
    </div>
</div>

<!-- Mobile Bottom Navigation matching Android BottomNavigationView -->
<?php if ($role !== ''): ?>
<nav class="bottom-nav" aria-label="Mobile navigation">
    <a class="bottom-nav-item<?= $activeNav === 'dashboard' ? ' active' : '' ?>" href="dashboard.php">
        <?= android_icon('home', 22) ?><span>Home</span>
    </a>
    <a class="bottom-nav-item<?= $activeNav === 'classes' ? ' active' : '' ?>" href="classes.php">
        <?= android_icon('schedule', 22) ?><span>Classes</span>
    </a>
    <?php if ($role === 'admin' || $role === 'teacher'): ?>
        <a class="bottom-nav-item<?= $activeNav === 'attendance' ? ' active' : '' ?>" href="attendance.php">
            <?= android_icon('attendance', 22) ?><span>Roll Call</span>
        </a>
    <?php else: ?>
        <a class="bottom-nav-item<?= $activeNav === 'history' ? ' active' : '' ?>" href="attendance_history.php">
            <?= android_icon('calendar', 22) ?><span>History</span>
        </a>
    <?php endif; ?>
    <a class="bottom-nav-item<?= $activeNav === 'reports' ? ' active' : '' ?>" href="reports.php">
        <?= android_icon('chart', 22) ?><span>Reports</span>
    </a>
    <a class="bottom-nav-item<?= $activeNav === 'profile' ? ' active' : '' ?>" href="profile.php">
        <?= android_icon('person', 22) ?><span>Profile</span>
    </a>
</nav>
<?php endif; ?>

<script src="assets/charts.js"></script>
<script src="assets/app.js"></script>
</body>
</html>
    <?php
}
