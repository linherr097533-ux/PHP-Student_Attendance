<?php
/**
 * Shared authentication, authorization, validation, and JSON response helpers for myapi/.
 */

if (!function_exists('json_response')) {
    function json_response(bool $success, string $message, $data = null, int $status = 200, array $extra = []): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        $payload = array_merge([
            'success' => $success,
            'message' => $message,
            'data' => $data,
        ], $extra);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (!function_exists('get_input_data')) {
    function get_input_data(): array
    {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        if (!empty($_POST)) {
            return $_POST;
        }
        return [];
    }
}

if (!function_exists('is_valid_date')) {
    function is_valid_date(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        return $dt instanceof DateTime && $dt->format('Y-m-d') === $date;
    }
}

if (!function_exists('nullable_trimmed')) {
    function nullable_trimmed($value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string)$value);
        return $trimmed === '' ? null : $trimmed;
    }
}

if (!function_exists('get_admin_api_key')) {
    function get_admin_api_key(): string
    {
        return getenv('ADMIN_API_KEY') ?: 'my-secret-key-123';
    }
}

if (!function_exists('has_valid_admin_api_key')) {
    function has_valid_admin_api_key(): bool
    {
        $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
        if ($apiKey === '') {
            return false;
        }
        return hash_equals(get_admin_api_key(), $apiKey);
    }
}

if (!function_exists('issue_api_token')) {
    function issue_api_token(PDO $pdo, string $role, int $userId, int $days = 30): string
    {
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = (new DateTimeImmutable('+' . max(1, $days) . ' days'))->format('Y-m-d H:i:s');

        $stmt = $pdo->prepare('INSERT INTO api_tokens (token_hash, role, user_id, expires_at) VALUES (?, ?, ?, ?)');
        $stmt->execute([$tokenHash, $role, $userId, $expiresAt]);

        // Opportunistic cleanup of expired tokens
        $pdo->exec('DELETE FROM api_tokens WHERE expires_at < NOW()');

        return $rawToken;
    }
}

if (!function_exists('get_bearer_or_header_token')) {
    function get_bearer_or_header_token(): string
    {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if ($authHeader === '' && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            if (is_array($headers)) {
                foreach ($headers as $k => $v) {
                    if (strcasecmp((string)$k, 'Authorization') === 0) {
                        $authHeader = (string)$v;
                        break;
                    }
                }
            }
        }

        if ($authHeader !== '' && preg_match('/^\s*Bearer\s+(.+)$/i', $authHeader, $m)) {
            return trim($m[1]);
        }

        $xToken = trim((string)($_SERVER['HTTP_X_AUTH_TOKEN'] ?? ''));
        if ($xToken !== '') {
            return $xToken;
        }

        return '';
    }
}

if (!function_exists('load_actor_by_role')) {
    function load_actor_by_role(PDO $pdo, string $role, int $userId): ?array
    {
        if ($role === 'admin') {
            $stmt = $pdo->prepare("SELECT id, username AS code, COALESCE(full_name, username) AS full_name, email, role, is_active FROM users WHERE id = ? AND role = 'admin' AND is_active = 1");
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return [
                    'role' => 'admin',
                    'id' => (int)$row['id'],
                    'code' => $row['code'],
                    'full_name' => $row['full_name'],
                    'email' => $row['email'],
                ];
            }
        } elseif ($role === 'teacher') {
            $stmt = $pdo->prepare('SELECT id, teacher_id AS code, full_name, email, phone, department FROM teachers WHERE id = ?');
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return [
                    'role' => 'teacher',
                    'id' => (int)$row['id'],
                    'code' => $row['code'],
                    'full_name' => $row['full_name'],
                    'email' => $row['email'],
                    'phone' => $row['phone'],
                    'department' => $row['department'],
                ];
            }
        } elseif ($role === 'student') {
            $stmt = $pdo->prepare('SELECT id, student_id AS code, full_name, email, phone, gender, date_of_birth, address FROM students WHERE id = ?');
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return [
                    'role' => 'student',
                    'id' => (int)$row['id'],
                    'code' => $row['code'],
                    'full_name' => $row['full_name'],
                    'email' => $row['email'],
                    'phone' => $row['phone'],
                    'gender' => $row['gender'],
                    'date_of_birth' => $row['date_of_birth'],
                    'address' => $row['address'],
                ];
            }
        }
        return null;
    }
}

if (!function_exists('authenticate_request')) {
    function authenticate_request(PDO $pdo, bool $allowApiKey = false): ?array
    {
        $rawToken = get_bearer_or_header_token();
        if ($rawToken !== '') {
            $hash = hash('sha256', $rawToken);
            $stmt = $pdo->prepare('SELECT id, role, user_id FROM api_tokens WHERE token_hash = ? AND expires_at >= NOW() LIMIT 1');
            $stmt->execute([$hash]);
            $tok = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$tok) {
                return null;
            }
            $actor = load_actor_by_role($pdo, (string)$tok['role'], (int)$tok['user_id']);
            if (!$actor) {
                return null;
            }
            $upd = $pdo->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?');
            $upd->execute([(int)$tok['id']]);
            $actor['token_id'] = (int)$tok['id'];
            $actor['auth_via'] = 'token';
            return $actor;
        }

        // Check active PHP Web session if cookie present
        if (session_status() === PHP_SESSION_NONE && isset($_COOKIE[session_name()])) {
            session_start([
                'cookie_httponly' => true,
                'cookie_samesite' => 'Lax',
            ]);
        }
        if (isset($_SESSION['auth']) && is_array($_SESSION['auth'])) {
            $sessRole = (string)($_SESSION['auth']['role'] ?? '');
            $sessId = (int)($_SESSION['auth']['id'] ?? 0);
            if ($sessRole !== '' && $sessId > 0) {
                $actor = load_actor_by_role($pdo, $sessRole, $sessId);
                if ($actor) {
                    $actor['token_id'] = null;
                    $actor['auth_via'] = 'session';
                    return $actor;
                }
            }
        }

        // Optional legacy X-API-Key for server-to-server admin endpoints
        if ($allowApiKey && has_valid_admin_api_key()) {
            return [
                'role' => 'admin',
                'id' => 0,
                'code' => 'api_key_admin',
                'full_name' => 'API Key Admin',
                'token_id' => null,
                'auth_via' => 'api_key',
            ];
        }

        return null;
    }
}

if (!function_exists('require_auth')) {
    function require_auth(PDO $pdo, array $roles = [], bool $allowApiKey = false): array
    {
        $actor = authenticate_request($pdo, $allowApiKey);
        if ($actor === null) {
            json_response(false, 'Unauthorized. Please log in.', null, 401);
        }
        if (!empty($roles) && !in_array($actor['role'], $roles, true)) {
            json_response(false, 'Forbidden. Insufficient permissions.', null, 403);
        }
        return $actor;
    }
}

if (!function_exists('revoke_api_token')) {
    function revoke_api_token(PDO $pdo, string $rawToken): void
    {
        if ($rawToken === '') {
            return;
        }
        $hash = hash('sha256', $rawToken);
        $stmt = $pdo->prepare('DELETE FROM api_tokens WHERE token_hash = ?');
        $stmt->execute([$hash]);
    }
}

if (!function_exists('teacher_owns_class')) {
    function teacher_owns_class(PDO $pdo, int $teacherId, int $classId): bool
    {
        $stmt = $pdo->prepare('SELECT 1 FROM classes WHERE id = ? AND teacher_id = ? LIMIT 1');
        $stmt->execute([$classId, $teacherId]);
        return (bool)$stmt->fetchColumn();
    }
}
