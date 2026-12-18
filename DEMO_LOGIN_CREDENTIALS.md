# System Demonstration Credentials

This document provides verified login credentials for the Student Attendance Management System.
These accounts are provisioned in the local development/demo database.

| Role | Username | Password | Login Platform |
| --- | --- | --- | --- |
| Admin | `admin` | `AdminPassword123!` | Web + Android |
| Teacher | `teacher_demo` | `TeacherPassword123!` | Web + Android |
| Student | `student_demo` | `StudentPassword123!` | Web + Android |

## Notes
- Do not use these passwords in a production environment.
- The passwords use bcrypt hashing in the database and are not hardcoded in the Android source code.
- Ensure the backend API and Web server are running when attempting to log in.
