
<?php

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key');


require_once 'db.php';

// API Key (គួររក្សាទុកក្នុង Environment Variable)
$ADMIN_KEY = getenv('ADMIN_API_KEY') ?: 'my-secret-key-123';

// ពិនិត្យ HTTP Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Only POST method is allowed'
    ]);
    exit;
}

// ពិនិត្យ API Key
$apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';

if (!hash_equals($ADMIN_KEY, $apiKey)) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized'
    ]);
    exit;
}

// ទទួលទិន្នន័យ JSON
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// ពិនិត្យ JSON
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid JSON data'
    ]);
    exit;
}

// ទទួលទិន្នន័យ
$studentId = trim($data['student_id'] ?? '');
$fullName  = trim($data['full_name'] ?? '');
$password  = $data['password'] ?? '';

// Validate
if ($studentId === '' || $fullName === '' || !is_string($password) || strlen($password) < 6) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'សូមបំពេញព័ត៌មានឱ្យបានត្រឹមត្រូវ។ Password ត្រូវមានយ៉ាងតិច 6 តួ។'
    ]);
    exit;
}

try {

    // Hash Password
    $hash = password_hash($password, PASSWORD_DEFAULT);

    // Insert Student
    $stmt = $pdo->prepare("
        INSERT INTO students
        (student_id, full_name, password_hash)
        VALUES (:student_id, :full_name, :password_hash)
    ");

    $stmt->execute([
        ':student_id' => $studentId,
        ':full_name' => $fullName,
        ':password_hash' => $hash
    ]);

    http_response_code(201);

    echo json_encode([
        'success' => true,
        'message' => 'បន្ថែមនិស្សិតបានជោគជ័យ',
        'id' => (int) $pdo->lastInsertId()
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {

    // Duplicate student_id
    if ($e->getCode() === '23000') {
        http_response_code(409);

        echo json_encode([
            'success' => false,
            'message' => 'អត្តលេខនិស្សិតនេះមានរួចហើយ'
        ], JSON_UNESCAPED_UNICODE);

    } else {

        http_response_code(500);

        echo json_encode([
            'success' => false,
            'message' => 'មានបញ្ហាក្នុង Server'
        ], JSON_UNESCAPED_UNICODE);

        error_log($e->getMessage());
    }
}
