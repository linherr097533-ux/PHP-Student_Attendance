<?php
require 'db.php';
$teacherId = (int)($_POST['teacher_id'] ?? 0);

$stmt = $pdo->prepare("SELECT id, class_name FROM classes WHERE teacher_id = ?");
$stmt->execute([$teacherId]);
echo json_encode(['success' => true, 'classes' => $stmt->fetchAll()]);