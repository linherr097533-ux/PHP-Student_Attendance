<?php
/**
 * Idempotent, non-destructive database migration runner for student_project.
 * Usage: php database/migrate.php
 */

require_once __DIR__ . '/../config/database.php';

$pdo = get_db_connection();
$dbName = $pdo->query('SELECT DATABASE()')->fetchColumn();

function tableExists(PDO $pdo, string $db, string $table): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');
    $stmt->execute([$db, $table]);
    return (int)$stmt->fetchColumn() > 0;
}

function getTableEngine(PDO $pdo, string $db, string $table): string
{
    $stmt = $pdo->prepare('SELECT ENGINE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');
    $stmt->execute([$db, $table]);
    return (string)$stmt->fetchColumn();
}

function columnExists(PDO $pdo, string $db, string $table, string $column): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$db, $table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function indexExists(PDO $pdo, string $db, string $table, string $indexName): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $stmt->execute([$db, $table, $indexName]);
    return (int)$stmt->fetchColumn() > 0;
}

function constraintExists(PDO $pdo, string $db, string $table, string $constraintName): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?');
    $stmt->execute([$db, $table, $constraintName]);
    return (int)$stmt->fetchColumn() > 0;
}

$log = [];

// 1. Convert core tables to InnoDB
foreach (['users', 'students', 'teachers', 'classes', 'class_students', 'attendance'] as $tbl) {
    if (tableExists($pdo, $dbName, $tbl)) {
        $engine = strtoupper(getTableEngine($pdo, $dbName, $tbl));
        if ($engine !== 'INNODB') {
            $pdo->exec("ALTER TABLE `{$tbl}` ENGINE=InnoDB");
            $log[] = "Converted {$tbl} from {$engine} to InnoDB";
        }
    }
}

// 2. Create api_tokens table
if (!tableExists($pdo, $dbName, 'api_tokens')) {
    $pdo->exec("
        CREATE TABLE `api_tokens` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `token_hash` CHAR(64) NOT NULL,
            `role` ENUM('admin','teacher','student') NOT NULL,
            `user_id` INT NOT NULL,
            `expires_at` DATETIME NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `last_used_at` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_token_hash` (`token_hash`),
            KEY `idx_tokens_actor` (`role`, `user_id`),
            KEY `idx_tokens_expires` (`expires_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $log[] = 'Created table api_tokens';
}

// 3. Add missing nullable/default columns non-destructively
$columnsToAdd = [
    'users' => [
        'full_name' => "ALTER TABLE `users` ADD COLUMN `full_name` VARCHAR(100) NULL AFTER `username`",
        'email' => "ALTER TABLE `users` ADD COLUMN `email` VARCHAR(120) NULL AFTER `full_name`",
        'role' => "ALTER TABLE `users` ADD COLUMN `role` ENUM('admin','teacher','student') NOT NULL DEFAULT 'admin' AFTER `password_hash`",
        'is_active' => "ALTER TABLE `users` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `role`",
    ],
    'students' => [
        'email' => "ALTER TABLE `students` ADD COLUMN `email` VARCHAR(120) NULL AFTER `full_name`",
        'phone' => "ALTER TABLE `students` ADD COLUMN `phone` VARCHAR(30) NULL AFTER `email`",
        'gender' => "ALTER TABLE `students` ADD COLUMN `gender` VARCHAR(20) NULL AFTER `phone`",
        'date_of_birth' => "ALTER TABLE `students` ADD COLUMN `date_of_birth` DATE NULL AFTER `gender`",
        'address' => "ALTER TABLE `students` ADD COLUMN `address` VARCHAR(255) NULL AFTER `date_of_birth`",
        'created_at' => "ALTER TABLE `students` ADD COLUMN `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP AFTER `class_id`",
    ],
    'teachers' => [
        'email' => "ALTER TABLE `teachers` ADD COLUMN `email` VARCHAR(120) NULL AFTER `full_name`",
        'phone' => "ALTER TABLE `teachers` ADD COLUMN `phone` VARCHAR(30) NULL AFTER `email`",
        'department' => "ALTER TABLE `teachers` ADD COLUMN `department` VARCHAR(100) NULL AFTER `phone`",
        'created_at' => "ALTER TABLE `teachers` ADD COLUMN `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP AFTER `password_hash`",
    ],
    'classes' => [
        'class_code' => "ALTER TABLE `classes` ADD COLUMN `class_code` VARCHAR(30) NULL AFTER `id`",
        'subject_name' => "ALTER TABLE `classes` ADD COLUMN `subject_name` VARCHAR(100) NULL AFTER `class_name`",
        'academic_year' => "ALTER TABLE `classes` ADD COLUMN `academic_year` VARCHAR(20) NULL AFTER `subject_name`",
        'schedule_info' => "ALTER TABLE `classes` ADD COLUMN `schedule_info` VARCHAR(150) NULL AFTER `academic_year`",
        'created_at' => "ALTER TABLE `classes` ADD COLUMN `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP AFTER `teacher_id`",
    ],
    'class_students' => [
        'enrolled_at' => "ALTER TABLE `class_students` ADD COLUMN `enrolled_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP AFTER `student_id`",
    ],
    'attendance' => [
        'marked_by' => "ALTER TABLE `attendance` ADD COLUMN `marked_by` INT NULL AFTER `status`",
        'note' => "ALTER TABLE `attendance` ADD COLUMN `note` VARCHAR(255) NULL AFTER `marked_by`",
        'created_at' => "ALTER TABLE `attendance` ADD COLUMN `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP AFTER `note`",
        'updated_at' => "ALTER TABLE `attendance` ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`",
    ],
];

foreach ($columnsToAdd as $table => $cols) {
    foreach ($cols as $col => $sql) {
        if (!columnExists($pdo, $dbName, $table, $col)) {
            $pdo->exec($sql);
            $log[] = "Added column {$table}.{$col}";
        }
    }
}

// 4. Add indexes if missing
$indexes = [
    ['classes', 'idx_classes_teacher', "ALTER TABLE `classes` ADD INDEX `idx_classes_teacher` (`teacher_id`)"],
    ['class_students', 'idx_cs_student', "ALTER TABLE `class_students` ADD INDEX `idx_cs_student` (`student_id`)"],
    ['attendance', 'idx_att_class_date', "ALTER TABLE `attendance` ADD INDEX `idx_att_class_date` (`class_id`, `att_date`)"],
    ['attendance', 'idx_att_student_date', "ALTER TABLE `attendance` ADD INDEX `idx_att_student_date` (`student_id`, `att_date`)"],
];

foreach ($indexes as [$table, $idxName, $sql]) {
    if (!indexExists($pdo, $dbName, $table, $idxName)) {
        $pdo->exec($sql);
        $log[] = "Added index {$table}.{$idxName}";
    }
}

// 5. Add Foreign Keys on verified orphan-free relationships
$foreignKeys = [
    ['classes', 'fk_classes_teacher', "ALTER TABLE `classes` ADD CONSTRAINT `fk_classes_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE"],
    ['class_students', 'fk_cs_student', "ALTER TABLE `class_students` ADD CONSTRAINT `fk_cs_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE ON UPDATE CASCADE"],
    ['attendance', 'fk_att_student', "ALTER TABLE `attendance` ADD CONSTRAINT `fk_att_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE ON UPDATE CASCADE"],
    ['attendance', 'fk_att_class', "ALTER TABLE `attendance` ADD CONSTRAINT `fk_att_class` FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`) ON DELETE CASCADE ON UPDATE CASCADE"],
];

foreach ($foreignKeys as [$table, $fkName, $sql]) {
    if (!constraintExists($pdo, $dbName, $table, $fkName)) {
        $pdo->exec($sql);
        $log[] = "Added FK {$table}.{$fkName}";
    }
}

// 6. Seed default admin only if no admin exists
$adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
if ($adminCount === 0) {
    $stmt = $pdo->prepare("INSERT INTO users (username, full_name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, 'admin', 1)");
    $stmt->execute([
        'admin',
        'System Administrator',
        'admin@school.local',
        password_hash('admin123', PASSWORD_DEFAULT),
    ]);
    $log[] = 'Seeded default admin user (username: admin)';
}

// 7. Ensure classes AUTO_INCREMENT does not collide with legacy orphaned class_id values in class_students
$maxCsClassId = (int)$pdo->query("SELECT COALESCE(MAX(class_id), 0) FROM class_students")->fetchColumn();
$maxClsId = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM classes")->fetchColumn();
$minNextAuto = max($maxCsClassId, $maxClsId) + 1;
$autoStmt = $pdo->prepare("SELECT AUTO_INCREMENT FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'classes'");
$autoStmt->execute([$dbName]);
$curAuto = (int)$autoStmt->fetchColumn();
if ($curAuto < $minNextAuto) {
    $pdo->exec("ALTER TABLE `classes` AUTO_INCREMENT = {$minNextAuto}");
    $log[] = "Adjusted classes AUTO_INCREMENT from {$curAuto} to {$minNextAuto} to avoid legacy class_id collision";
}

echo json_encode([
    'success' => true,
    'database' => $dbName,
    'changes' => $log,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
