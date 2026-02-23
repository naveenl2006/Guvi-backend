<?php
/**
 * Login API Endpoint
 * 
 * Accepts POST with JSON body: { email, password }
 * Verifies credentials against MySQL (prepared statement).
 * Creates session token stored in Redis.
 * Returns token for client to store in localStorage.
 */

require_once __DIR__ . '/config.php';

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

// Read JSON input
$input = json_decode(file_get_contents('php://input'), true);

$email    = isset($input['email'])    ? trim($input['email'])    : '';
$password = isset($input['password']) ? $input['password']       : '';

// Validate inputs
if (empty($email) || empty($password)) {
    jsonResponse(['success' => false, 'message' => 'Email and password are required.'], 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(['success' => false, 'message' => 'Invalid email format.'], 400);
}

// Get MySQL connection
$conn = getMySQLConnection();

// Fetch user by email (Prepared Statement)
$stmt = $conn->prepare("SELECT id, name, email, password FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    $conn->close();
    jsonResponse(['success' => false, 'message' => 'Invalid email or password.'], 401);
}

$user = $result->fetch_assoc();
$stmt->close();
$conn->close();

// Verify password
if (!password_verify($password, $user['password'])) {
    jsonResponse(['success' => false, 'message' => 'Invalid email or password.'], 401);
}

// Generate unique session token
$token = bin2hex(random_bytes(32));

// Store session in Redis: session:<token> => user_id, with TTL
$redis = getRedisConnection();
$redis->setex('session:' . $token, SESSION_TTL, $user['id']);

// Return success with token
jsonResponse([
    'success'    => true,
    'message'    => 'Login successful.',
    'token'      => $token,
    'user_name'  => $user['name'],
    'user_email' => $user['email']
]);
