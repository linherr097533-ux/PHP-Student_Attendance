<?php
/**
 * Shared MySQL PDO database connection for Web Application and REST API.
 */

if (!function_exists('get_db_connection')) {
    function get_db_connection(): PDO
    {
        static $pdo = null;
        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $timezone = getenv('APP_TIMEZONE') ?: 'Asia/Phnom_Penh';
        if (date_default_timezone_get() !== $timezone) {
            date_default_timezone_set($timezone);
        }

        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $dbname = getenv('DB_NAME') ?: 'student_project';
        $user = getenv('DB_USER') ?: 'root';
        $pass = getenv('DB_PASS');
        if ($pass === false) {
            $pass = '';
        }

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbname);
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        // Align MySQL session time_zone with PHP's offset so CURDATE() matches date('Y-m-d').
        $pdo->exec('SET time_zone = ' . $pdo->quote(date('P')));

        return $pdo;
    }
}
