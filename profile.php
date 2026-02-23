<?php
/**
 * Profile API Endpoint
 * 
 * GET  - Fetch user profile (MySQL user data + MongoDB profile data)
 * POST - Update profile (MongoDB) or logout (delete Redis session)
 * 
 * All requests must include Authorization: Bearer <token> header.
 * Token is validated against Redis.
 */

require_once __DIR__ . '/config.php';

// ============================================
// Authenticate via token
// ============================================
$token = getBearerToken();
if (!$token) {
    jsonResponse(['success' => false, 'message' => 'Authorization token required.', 'code' => 'INVALID_TOKEN'], 401);
}

$userId = validateToken($token);
if (!$userId) {
    jsonResponse(['success' => false, 'message' => 'Invalid or expired session.', 'code' => 'INVALID_TOKEN'], 401);
}

// ============================================
// Handle GET - Fetch profile
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Fetch user from MySQL (Prepared Statement)
    $conn = getMySQLConnection();
    $stmt = $conn->prepare("SELECT id, name, email FROM users WHERE id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        $stmt->close();
        $conn->close();
        jsonResponse(['success' => false, 'message' => 'User not found.'], 404);
    }

    $user = $result->fetch_assoc();
    $stmt->close();
    $conn->close();

    // Fetch profile from MongoDB (graceful failure if not configured)
    $profileData = null;
    try {
        $collection = getMongoCollection();
        $profile = $collection->findOne(['user_id' => (int) $userId]);

        if ($profile) {
            $profileData = [
                'age'     => isset($profile['age'])     ? $profile['age']     : '',
                'dob'     => isset($profile['dob'])     ? $profile['dob']     : '',
                'contact' => isset($profile['contact']) ? $profile['contact'] : '',
                'gender'  => isset($profile['gender'])  ? $profile['gender']  : '',
                'address' => isset($profile['address']) ? $profile['address'] : '',
            ];
        }
    } catch (Exception $e) {
        // MongoDB not configured or unavailable — continue with null profile
        $profileData = null;
    }

    jsonResponse([
        'success' => true,
        'data'    => [
            'name'    => $user['name'],
            'email'   => $user['email'],
            'profile' => $profileData
        ]
    ]);
}

// ============================================
// Handle POST - Update profile or Logout
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);

    // Check if this is a logout request
    if (isset($input['action']) && $input['action'] === 'logout') {
        // Delete session from Redis
        $redis = getRedisConnection();
        $redis->del('session:' . $token);
        jsonResponse(['success' => true, 'message' => 'Logged out successfully.']);
    }

    // Otherwise, update profile in MongoDB
    $age     = isset($input['age'])     ? $input['age']              : '';
    $dob     = isset($input['dob'])     ? trim($input['dob'])        : '';
    $contact = isset($input['contact']) ? trim($input['contact'])    : '';
    $gender  = isset($input['gender'])  ? trim($input['gender'])     : '';
    $address = isset($input['address']) ? trim($input['address'])    : '';

    try {
        $collection = getMongoCollection();

        // Upsert: update if exists, insert if not
        $updateResult = $collection->updateOne(
            ['user_id' => (int) $userId],
            [
                '$set' => [
                    'user_id'    => (int) $userId,
                    'age'        => $age,
                    'dob'        => $dob,
                    'contact'    => $contact,
                    'gender'     => $gender,
                    'address'    => $address,
                    'updated_at' => date('Y-m-d H:i:s')
                ]
            ],
            ['upsert' => true]
        );

        jsonResponse(['success' => true, 'message' => 'Profile updated successfully.']);
    } catch (Exception $e) {
        jsonResponse(['success' => false, 'message' => 'MongoDB not configured. Please update MONGO_URI in config.php. Error: ' . $e->getMessage()], 500);
    }
}

// Other methods not allowed
jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
