# Student Attendance Management System — Audit & Migration Plan (Phases 1–3)

**Audit Date:** 2026-12-18  
**Projects Audited:**
- **Android Application:** `D:\Development\AppleApp\Doung-Dorb`
- **PHP Backend API & Web Application:** `D:\Development\AppleApp\PHP-Student_Attendance`
- **Database:** MySQL 8.4.7 (`127.0.0.1:3306`), database `student_project`

---

## 1. Phase 1 — Project Discovery

| Component | Location | Technology / Framework | Current State |
|---|---|---|---|
| Android App | `D:\Development\AppleApp\Doung-Dorb` | Java 11, Gradle 9.4.1, Android SDK 36 (minSdk 24), Material 3, Retrofit 2.9.0 + Gson, SharedPreferences | Partial implementation; broken auth token flow & field mismatches with PHP API |
| Backend REST API | `D:\Development\AppleApp\PHP-Student_Attendance\myapi` | Plain PHP 8.4.15 + PDO | 14 procedural PHP files; incomplete security, validation, and missing endpoints |
| PHP Web App | `D:\Development\AppleApp\PHP-Student_Attendance` | PHP 8.4.15 + MySQL PDO | **Missing completely** (only `myapi/` exists in the repo) |
| Web Server | WAMP Apache 2.4.65 (`localhost:80`) | `DocumentRoot C:\wamp64\www` | `http://localhost/myapi/` returns **404** (no junction/alias wired to `D:\Development\AppleApp\PHP-Student_Attendance`) |
| Database | MySQL 8.4.7 (`127.0.0.1:3306`) | Schema `student_project` | 6 `MyISAM` tables with existing test/production rows |

---

## 2. Phase 2 — System Audit Findings

### 2.1 Backend API (`myapi/`) Issues
1. **Broken Authentication Token Flow:** `student_login.php` and `teacher_login.php` do not issue or return a `token`. Android `MainActivity` checks `sp.contains("token")`, immediately redirecting authenticated students back to `LoginChioceActivity`.
2. **Missing Auth & RBAC on Endpoints:** `get_classes.php`, `get_class_students.php`, `get_student_attendance.php`, `save_attendance.php`, and `student.php` perform zero token or session validation. Any caller can query/modify any teacher's class or any student's records.
3. **JSON Field Mismatch:** `get_student_attendance.php` returns `att_date`, while Android `AttendanceRecord` expects `date`.
4. **Header / Output Bug:** `add_student.php` has a leading blank line before `<?php`, causing "headers already sent" risks.
5. **Duplicate JSON Keys:** `get_classes.php` calls `$stmt->fetchAll()` without `PDO::FETCH_ASSOC`, returning numeric and associative keys.
6. **Transaction & Validation Gaps:** `save_attendance.php` relies on `beginTransaction()` on `MyISAM` tables (ignored by MySQL), does not validate date format, status enum (`present`, `absent`, `late`, `permission`), student enrollment in the target class, or teacher ownership of the class, and leaks `$e->getMessage()` in HTTP 500 output.
7. **Unauthenticated Registration & Debug Endpoints:** `register.php` allows unauthenticated creation of `users` rows; `hash.php` outputs a password hash publicly; `make_teacher.php` is 0 bytes.
8. **Missing Endpoints:** No `logout.php`, `me.php`, `students.php`, `teachers.php`, `classes.php`, `class_roster.php`, `attendance_history.php`, or `reports.php`.

### 2.2 Web Application Issues
- No Web UI exists in `D:\Development\AppleApp\PHP-Student_Attendance` for Admin, Teacher, or Student login, dashboard, student/teacher/class/roster management, attendance recording, attendance history, reports, CSV export, or profile management.

### 2.3 Android Application (`Doung-Dorb`) Issues
1. **`MainActivity`:** Shows hardcoded `0 / 120` credit progress instead of real DB attendance stats; `imgAvatar` is not clickable; `cardSchedule` and `cardProgress` open static empty `InfoActivity`.
2. **`TeacherMainActivity`:** Missing `sp.contains("token")` guard; `cardScore` has no click listener; `btnLogout` has `layout_marginTop="350dp"`, pushing it off-screen on normal phone displays.
3. **`TeacherLoginActivity1`:** Toolbar back arrow unwired; progress bar never toggled; login button not disabled during network call; `teacher_id` not stored in SharedPreferences; API error body ignored.
4. **`StudentLoginActivity`:** Ignores JSON error message on HTTP 400/401.
5. **`AttendanceActivity`:** Leftover debug `Toast` messages; no date picker; lacks `permission` (`E`) status support; ignores `res.body().isSuccess()`; submit button not disabled during request; missing back/empty/retry states.
6. **`MyAttendanceActivity`:** Lacks loading, empty, error/retry, refresh, back navigation, attendance rate %, class name display, `permission` (`E`) badge, and search/status filtering.
7. **`ClassListActivity`:** Lacks teacher auth guard, loading/empty/error states, back navigation, subject/student count display, and `onResume()` refresh.
8. **`RetrofitClient`:** No OkHttp timeouts configured; sends `X-Auth-Token` only (not `Authorization: Bearer`).

---

## 3. Phase 3 — Database Audit & Non-Destructive Migration Strategy

### 3.1 Existing Schema & Row Counts (`student_project`)
| Table | Current Engine | Rows | Primary / Unique Keys | Audit Findings |
|---|---|---|---|---|
| `users` | `MyISAM` | 0 | `PK(id)`, `UNIQUE(username)` | Empty (no admin account); missing `full_name`, `email`, `role`, `is_active` |
| `students` | `MyISAM` | 8 | `PK(id)`, `UNIQUE(student_id)` | Rows `id=3` (`sala`) and `id=4` (`sala1`) have 13-char placeholder `HASH_ត្រង់នេះ`; rows `id=6..11` have valid 60-char bcrypt hashes; missing contact/profile metadata columns |
| `teachers` | `MyISAM` | 3 | `PK(id)`, `UNIQUE(teacher_id)` | All 3 have 60-char bcrypt hashes; missing `email`, `phone`, `department`, `created_at` |
| `classes` | `MyISAM` | 6 | `PK(id)` | Missing index on `teacher_id`, missing `class_code`, `subject_name`, `academic_year`, `schedule_info`, `created_at` |
| `class_students` | `MyISAM` | 36 | `PK(id)`, `UNIQUE(class_id, student_id)` | **6 orphaned rows (`id=31..36`) reference `class_id=7` which does not exist in `classes`** |
| `attendance` | `MyISAM` | 12 | `PK(id)`, `UNIQUE(student_id, class_id, att_date)` | Valid `status` enum `('present','absent','late','permission')`; missing `marked_by`, `note`, `created_at`, `updated_at`, and composite indexes |

### 3.2 Migration Reason, Dependencies & Strategy
- **Reason:**
  1. `MyISAM` ignores transactions (`beginTransaction()` / `commit()` / `rollBack()`), risking partial attendance writes, and cannot enforce Foreign Keys.
  2. Real token authentication requires an `api_tokens` table storing SHA-256 token hashes.
  3. Web & Android integration requires nullable profile/class/attendance metadata columns (`subject_name`, `schedule_info`, `email`, `phone`, `gender`, `date_of_birth`, `address`, `note`, `marked_by`, `role`) and an active Admin user in `users`.
- **Dependencies & Preserved Data:**
  - All existing rows in `students` (8), `teachers` (3), `classes` (6), `class_students` (36), and `attendance` (12) are preserved intact. No `DROP TABLE`, `TRUNCATE`, or `DELETE` is executed.
  - Because `class_students` rows `id=31..36` reference non-existent `class_id=7`, we will **NOT** add a foreign key on `class_students.class_id -> classes.id` (which would fail without deleting rows). Instead, we enforce `INNER JOIN classes` in queries so orphaned enrollments are safely ignored without losing historical rows.
  - Foreign keys WILL be added on verified orphan-free links:
    - `classes.teacher_id -> teachers.id` (`ON DELETE RESTRICT ON UPDATE CASCADE`)
    - `class_students.student_id -> students.id` (`ON DELETE CASCADE ON UPDATE CASCADE`)
    - `attendance.student_id -> students.id` (`ON DELETE CASCADE ON UPDATE CASCADE`)
    - `attendance.class_id -> classes.id` (`ON DELETE CASCADE ON UPDATE CASCADE`)
- **Backup & Rollback Strategy:**
  - Full `mysqldump` snapshot saved to `database/backups/student_project_backup_<timestamp>.sql` before running `database/migrate.php`.
  - Migration runner `database/migrate.php` queries `INFORMATION_SCHEMA` before every `ALTER TABLE` / `CREATE INDEX` / `ADD CONSTRAINT`, making it 100% idempotent and safe to re-run.
  - Rollback can restore the exact pre-migration dump if needed.
