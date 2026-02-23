<?php
/**
 * Configuration file for MySQL, MongoDB, and Redis connections.
 * 
 * IMPORTANT: Update the credentials below to match your environment.
 */

// ============================================
// CORS Headers (allow frontend AJAX requests)
// ============================================
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// ============================================
// MySQL Configuration
// ============================================
define('MYSQL_HOST', 'localhost');
define('MYSQL_USER', 'root');           // Change to your MySQL username
define('MYSQL_PASS', '');               // Change to your MySQL password
define('MYSQL_DB',   'guvi_app');       // Change to your database name
define('MYSQL_PORT', 3306);

// ============================================
// MongoDB Atlas Configuration
// ============================================
// Replace with your MongoDB Atlas connection string
define('MONGO_URI', 'mongodb+srv://naveenl23bcr_db_user:29aQtXKzjE09P2LQ@cluster0.8mumri1.mongodb.net/?retryWrites=true&w=majority&appName=Cluster0');
define('MONGO_DB',  'guvi_app');
define('MONGO_COLLECTION_PROFILES', 'user_profiles');

// ============================================
// Redis Configuration
// ============================================
define('REDIS_HOST', '127.0.0.1');
define('REDIS_PORT', 6379);
define('REDIS_PASSWORD', null);         // Set if your Redis requires authentication
define('SESSION_TTL', 86400);           // Session TTL in seconds (24 hours)

// ============================================
// Autoload Composer dependencies
// ============================================
require_once __DIR__ . '/vendor/autoload.php';

// ============================================
// MySQL Connection (using mysqli)
// ============================================
function getMySQLConnection() {
    $conn = new mysqli(MYSQL_HOST, MYSQL_USER, MYSQL_PASS, MYSQL_DB, MYSQL_PORT);
    if ($conn->connect_error) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'MySQL connection failed: ' . $conn->connect_error]);
        exit();
    }
    $conn->set_charset('utf8mb4');
    return $conn;
}

// ============================================
// MongoDB Connection
// ============================================
function getMongoCollection($collectionName = MONGO_COLLECTION_PROFILES) {
    // Let exceptions propagate so callers can handle gracefully
    $client = new MongoDB\Client(MONGO_URI);
    $db = $client->selectDatabase(MONGO_DB);
    return $db->selectCollection($collectionName);
}

// ============================================
// Redis Connection
// ============================================
function getRedisConnection() {
    try {
        $params = [
            'scheme' => 'tcp',
            'host'   => REDIS_HOST,
            'port'   => REDIS_PORT,
        ];
        if (REDIS_PASSWORD) {
            $params['password'] = REDIS_PASSWORD;
        }
        $redis = new Predis\Client($params);
        $redis->ping(); // Test connection
        return $redis;
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Redis connection failed: ' . $e->getMessage()]);
        exit();
    }
}

// ============================================
// Helper: Get Bearer token from Authorization header
// ============================================
function getBearerToken() {
    $headers = '';
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $headers = $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $headers = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    } elseif (function_exists('apache_request_headers')) {
        $requestHeaders = apache_request_headers();
        if (isset($requestHeaders['Authorization'])) {
            $headers = $requestHeaders['Authorization'];
        }
    }
    if (preg_match('/Bearer\s(\S+)/', $headers, $matches)) {
        return $matches[1];
    }
    return null;
}

// ============================================
// Helper: Validate session token via Redis
// Returns user_id if valid, null otherwise
// ============================================
function validateToken($token) {
    if (!$token) return null;
    $redis = getRedisConnection();
    $userId = $redis->get('session:' . $token);
    return $userId ? $userId : null;
}

// ============================================
// Helper: Send JSON response
// ============================================
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data);
    exit();
}
