# Android-to-Web Design Reference & Audit Report

**Design Reference (Source of Truth):** `D:\Development\AppleApp\Doung-Dorb`  
**Web Implementation Target:** `D:\Development\AppleApp\PHP-Student_Attendance`  
**Date:** 2026-12-18

---

## 1. Android UI/UX Audit (Phases 1–3)

Inspection of `app/src/main/res/` and `app/src/main/java/com/example/my_project/` revealed a cohesive Material 3 + custom Khmer/English academic design system:

### 1.1 Exact Visual Tokens Extracted from Android Source
| Token | Android Source | Exact Value | Usage |
|---|---|---|---|
| Primary Brand (`navy`) | `res/values/colors.xml` | `#276F27` | Main headers (`bg_header`), primary buttons, circular progress arc, active nav icons, card titles |
| Primary Hover / Dark | Derived from `#276F27` | `#1E571E` | Web button hover & active emphasis |
| Secondary Operational (`teal`) | `activity_class_list.xml`, `activity_attendance.xml`, `activity_my_attendance.xml` | `#0B5D5B` | Roll-call, class list, attendance history & report headers |
| Canvas Background (`bg_light`) | `res/values/colors.xml` | `#F3F4F9` | Page background across dashboards & auth forms |
| Card Surface (`white`) | `res/values/colors.xml` | `#FFFFFF` | Elevated cards, sidebars, bottom nav, modals |
| Icon Circle (`icon_circle`) | `bg_icon_circle.xml` | `#EEF0F5` | Circular `48dp`–`64dp` icon containers |
| Avatar Fill | `bg_avatar.xml` | `#DDE5E3` | Initials avatar background |
| Avatar Text | `item_student.xml` | `#2F4F4F` | Bold uppercase initials (`StudentItem.getInitials()`) |
| Progress Track | `activity_main.xml` | `#E6E9F0` | Circular progress background ring |
| Divider / Footer Bar | `item_student.xml`, `activity_attendance.xml` | `#E3E7E7` / `#F8FAFC` | Row dividers and sticky roll-call summary bar |
| Input Border | `activity_student_login.xml` | `#757575` | Material 3 `OutlinedBox` (`24dp` corner radius) |
| Nav Unselected | `nav_item_color.xml` | `#9E9E9E` | Inactive bottom navigation items |
| Text Primary / Muted | `item_student.xml`, `item_my_attendance.xml` | `#111111` / `#1A1A1A`, `#64748B` | Headings, body, captions |
| Status: Present (`P`) | `StudentAdapter.java`, `MyAttendanceActivity.java` | `#1B6B3A` (soft `#DCFCE7`) | Active `P` tile (`8dp` radius) |
| Status: Late (`L`) | `StudentAdapter.java`, `MyAttendanceActivity.java` | `#A04A00` (soft `#FEF3C7`) | Active `L` tile (`8dp` radius) |
| Status: Absent (`A`) | `StudentAdapter.java`, `MyAttendanceActivity.java` | `#C62828` (soft `#FEE2E2`) | Active `A` tile (`8dp` radius) |
| Status: Permission (`E`) | `StudentAdapter.java`, `MyAttendanceActivity.java` | `#1565C0` (soft `#DBEAFE`) | Active `E` tile (`8dp` radius) |
| Status: Unmarked / Inactive | `StudentAdapter.java`, `MyAttendanceActivity.java` | `#EEF1F1` bg / `#444444` text | Unselected `P`/`L`/`A`/`E` tiles |

### 1.2 Shapes, Typography & Components
- **Curved Header (`bg_header.xml`)**: `36px` bottom-left and bottom-right border radius with `#276F27` (or `#0B5D5B` on attendance/class operational pages).
- **Hero & Feature Cards**: `28px` border radius, `0 6px 18px rgba(17, 24, 39, 0.08)` elevation shadow.
- **Data / Form Cards**: `20px`–`24px` border radius, `1px solid #E3E7E7`.
- **Outlined Inputs**: `24px` pill border radius, `1.5px solid #757575`, focus ring `#276F27`, password visibility eye toggle.
- **Buttons**: `16px` border radius, `min-height: 46px`, bold weight.
- **Brand Identity**: `logo_usea.jpg` mascot emblem, Khmer/English header (`សាលាបង្រៀន ព័ត៌មានវីទ្យា` / `Information Technology School`), `Student Attendance Management System`.

### 1.3 Existing Web Frontend Audit (Phase 2)
The existing Web UI (`web/assets/style.css`, `web/includes/layout.php`, `web/*.php`) used a generic gradient sidebar (`#276F27` → `#0B5D5B`), small `8px`–`14px` rectangular cards, plain text status pills, no `logo_usea.jpg` branding, no role-selection cards or password eye toggle on login, no circular progress ring or interactive charts on Dashboard/Reports, no Student/Teacher detail modals, and no Android-style `P`/`L`/`A`/`E` visual attendance tiles or mobile bottom navigation.

---

## 2. Android-to-Web Screen & Component Mapping (Phases 3–4)

| Android Screen | Web Equivalent | Visual & Responsive Adaptation |
|---|---|---|
| `LoginChioceActivity` + `StudentLoginActivity` + `TeacherLoginActivity1` | `web/login.php` | Curved `36px`-bottom `#276F27` header with `logo_usea.jpg`, 3 overlapping `28px`-radius role cards (**Admin / Teacher / Student**) with `#EEF0F5` icon circles, `24px`-radius outlined inputs, working password eye toggle, `#276F27` `16px`-radius Sign In button |
| `MainActivity` & `TeacherMainActivity` | `web/dashboard.php` | Curved `#276F27` greeting banner + avatar link, overlapping `28px`-radius Hero Progress Card (150px SVG circular ring + Today's Present/Late/Absent/Permission + role KPIs), Android `28px`-radius quick-action feature cards with `64px` `#EEF0F5` icon circles, live SVG Charts (`charts.js`), recent records with `#DDE5E3` initials avatars & `P`/`L`/`A`/`E` tiles |
| `StudentProfileActivity` + `StudentList` | `web/students.php` | `#276F27` header, pill search/class filter bar, `24px`-radius Add/Edit Student card with password eye toggle, `#DDE5E3` initials avatars, working **Details Modal** loading live student + attendance summary via `../myapi/students.php` & `../myapi/get_student_attendance.php` |
| Teacher Management | `web/teachers.php` | `#276F27` header, pill search, Add/Edit Teacher card, `#DDE5E3` initials avatars, working **Details Modal** loading assigned classes & subjects via `../myapi/teachers.php` |
| `ClassListActivity` | `web/classes.php` & `web/class_students.php` | Deep Teal `#0B5D5B` curved header, Class & Subject cards grid with class code, subject, schedule, teacher avatar, student count pill, and Subject Overview strip; `class_students.php` with `#DDE5E3` initials avatars |
| `AttendanceActivity` (`item_student.xml`) | `web/attendance.php` | Deep Teal `#0B5D5B` curved header, Class + Date selector, Android roll-call rows (`#DDE5E3` initials avatar, name/ID, interactive `8px`-radius `P`/`L`/`A`/`E` square radio tiles + note), sticky `#F8FAFC` footer bar with live `X/Y marked` counter, Mark All Present, and Submit Roll |
| `MyAttendanceActivity` (`item_my_attendance.xml`) | `web/attendance_history.php` | Deep Teal `#0B5D5B` header, summary banner (`Rate % · P · L · A · E`), status filter chips (`All`, `P`, `L`, `A`, `E`), date/class/subject/search filters, rows showing 4-tile `P`/`L`/`A`/`E` visual bar, CSV Export |
| Reports & Analytics | `web/reports.php` | Deep Teal `#0B5D5B` header, filter bar (`date_from`, `date_to`, `class_id`, `search`), live `fetch('../myapi/reports.php')` interactive SVG charts (Status Donut, Class Comparison Bars, Monthly Trend), Student/Class/Monthly tables + CSV Export |
| `StudentProfileActivity` (`activity_student_profile.xml`) | `web/profile.php` | Curved `#276F27` hero header with centered circular avatar, ID/role badges, personal info + enrolled/assigned classes summary, Edit Profile & Change Password (`24px` pill inputs with password toggles) |
| `BottomNavigationView` + Desktop Navigation | `web/includes/layout.php` | Desktop (`> 860px`): clean `#FFFFFF` Material 3 sidebar with `logo_usea.jpg` & `#EEF0F5`/`#276F27` active pills. Mobile (`<= 860px`): compact top bar + slide-out drawer + fixed Android Bottom Navigation Bar (`#FFFFFF`, `#276F27` active, `#9E9E9E` inactive) |
