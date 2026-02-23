<?php
/**
 * Register API Endpoint
 * 
 * Accepts POST with JSON body: { name, email, password }
 * Stores user in MySQL using prepared statements.
 */

require_once __DIR__ . '/config.php';

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

// Read JSON input
$input = json_decode(file_get_contents('php://input'), true);

$name     = isset($input['name'])     ? trim($input['name'])     : '';
$email    = isset($input['email'])    ? trim($input['email'])    : '';
$password = isset($input['password']) ? $input['password']       : '';

// Validate inputs
if (empty($name) || empty($email) || empty($password)) {
    jsonResponse(['success' => false, 'message' => 'All fields are required.'], 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(['success' => false, 'message' => 'Invalid email format.'], 400);
}

if (strlen($password) < 6) {
    jsonResponse(['success' => false, 'message' => 'Password must be at least 6 characters.'], 400);
}

// Get MySQL connection
$conn = getMySQLConnection();

// Check if email already exists (Prepared Statement)
$stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $stmt->close();
    $conn->close();
    jsonResponse(['success' => false, 'message' => 'Email already registered.'], 409);
}
$stmt->close();

// Hash password
$hashedPassword = password_hash($password, PASSWORD_BCRYPT);

// Insert new user (Prepared Statement)
$stmt = $conn->prepare("INSERT INTO users (name, email, password, created_at) VALUES (?, ?, ?, NOW())");
$stmt->bind_param("sss", $name, $email, $hashedPassword);

if ($stmt->execute()) {
    $stmt->close();
    $conn->close();
    jsonResponse(['success' => true, 'message' => 'Registration successful.'], 201);
} else {
    $stmt->close();
    $conn->close();
    jsonResponse(['success' => false, 'message' => 'Registration failed. Please try again.'], 500);
}
