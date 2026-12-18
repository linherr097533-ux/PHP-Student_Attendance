<?php
/**
 * Single source of truth for attendance statistics calculations and CSV formula-safety.
 * Shared by both REST API (myapi/) and PHP Web Application (web/).
 */

if (!function_exists('calculate_attendance_summary')) {
    function calculate_attendance_summary(array $counts): array
    {
        $present = (int)($counts['present'] ?? 0);
        $late = (int)($counts['late'] ?? 0);
        $absent = (int)($counts['absent'] ?? 0);
        $permission = (int)($counts['permission'] ?? 0);

        $total = $present + $late + $absent + $permission;
        $attended = $present + $late;

        $attendanceRate = $total > 0 ? round(($attended / $total) * 100, 1) : 0.0;
        $presentRate = $total > 0 ? round(($present / $total) * 100, 1) : 0.0;
        $lateRate = $total > 0 ? round(($late / $total) * 100, 1) : 0.0;
        $absentRate = $total > 0 ? round(($absent / $total) * 100, 1) : 0.0;
        $permissionRate = $total > 0 ? round(($permission / $total) * 100, 1) : 0.0;

        return [
            'total' => $total,
            'attended' => $attended,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'permission' => $permission,
            'attendance_rate' => $attendanceRate,
            'present_rate' => $presentRate,
            'late_rate' => $lateRate,
            'absent_rate' => $absentRate,
            'permission_rate' => $permissionRate,
        ];
    }
}

if (!function_exists('get_student_attendance_summary')) {
    function get_student_attendance_summary(
        PDO $pdo,
        int $studentId,
        ?int $classId = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?int $restrictTeacherId = null
    ): array {
        $where = ['a.student_id = ?'];
        $params = [$studentId];

        if ($classId !== null && $classId > 0) {
            $where[] = 'a.class_id = ?';
            $params[] = $classId;
        }
        if ($dateFrom !== null && $dateFrom !== '') {
            $where[] = 'a.att_date >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== null && $dateTo !== '') {
            $where[] = 'a.att_date <= ?';
            $params[] = $dateTo;
        }
        if ($restrictTeacherId !== null && $restrictTeacherId > 0) {
            $where[] = 'c.teacher_id = ?';
            $params[] = $restrictTeacherId;
        }

        $sql = "
            SELECT
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late,
                SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent,
                SUM(CASE WHEN a.status = 'permission' THEN 1 ELSE 0 END) AS permission
            FROM attendance a
            INNER JOIN classes c ON c.id = a.class_id
            WHERE " . implode(' AND ', $where);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return calculate_attendance_summary($row);
    }
}

if (!function_exists('get_class_attendance_summary')) {
    function get_class_attendance_summary(
        PDO $pdo,
        int $classId,
        ?string $dateFrom = null,
        ?string $dateTo = null
    ): array {
        $where = ['a.class_id = ?'];
        $params = [$classId];

        if ($dateFrom !== null && $dateFrom !== '') {
            $where[] = 'a.att_date >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== null && $dateTo !== '') {
            $where[] = 'a.att_date <= ?';
            $params[] = $dateTo;
        }

        $sql = "
            SELECT
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) AS late,
                SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) AS absent,
                SUM(CASE WHEN a.status = 'permission' THEN 1 ELSE 0 END) AS permission
            FROM attendance a
            INNER JOIN classes c ON c.id = a.class_id
            WHERE " . implode(' AND ', $where);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return calculate_attendance_summary($row);
    }
}

if (!function_exists('csv_safe')) {
    function csv_safe($val): string
    {
        $str = (string)($val ?? '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
            return "'" . $str;
        }
        return $str;
    }
}
