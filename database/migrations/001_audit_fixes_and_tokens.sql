-- Reference Non-Destructive Migration 001: InnoDB, API Tokens, Profile/Class Metadata, Indexes & Safe FKs
-- Executed idempotently via database/migrate.php

ALTER TABLE `users` ENGINE=InnoDB;
ALTER TABLE `students` ENGINE=InnoDB;
ALTER TABLE `teachers` ENGINE=InnoDB;
ALTER TABLE `classes` ENGINE=InnoDB;
ALTER TABLE `class_students` ENGINE=InnoDB;
ALTER TABLE `attendance` ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `api_tokens` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Additional non-destructive columns (checked via INFORMATION_SCHEMA in migrate.php):
-- users: full_name, email, role, is_active
-- students: email, phone, gender, date_of_birth, address, created_at
-- teachers: email, phone, department, created_at
-- classes: class_code, subject_name, academic_year, schedule_info, created_at
-- class_students: enrolled_at
-- attendance: marked_by, note, created_at, updated_at
--
-- Indexes:
-- classes(teacher_id), class_students(student_id), attendance(class_id, att_date), attendance(student_id, att_date)
--
-- Foreign Keys (verified orphan-free):
-- fk_classes_teacher: classes.teacher_id -> teachers.id (ON DELETE RESTRICT ON UPDATE CASCADE)
-- fk_cs_student: class_students.student_id -> students.id (ON DELETE CASCADE ON UPDATE CASCADE)
-- fk_att_student: attendance.student_id -> students.id (ON DELETE CASCADE ON UPDATE CASCADE)
-- fk_att_class: attendance.class_id -> classes.id (ON DELETE CASCADE ON UPDATE CASCADE)
-- Note: class_students.class_id FK omitted intentionally to preserve 6 legacy rows referencing class_id=7.
