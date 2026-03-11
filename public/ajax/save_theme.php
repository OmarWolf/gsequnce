<?php
// public/ajax/save_theme.php
namespace SSD\Public;

use SSD\Config\Auth;
use SSD\Config\Database;

session_start();

require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../config/Auth.php';

$auth = new Auth();
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

// Verify CSRF token
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid CSRF token']);
    exit;
}

$theme = $_POST['theme'] ?? 'light';
$userId = $_SESSION['user_id'] ?? 0;

if (!in_array($theme, ['light', 'dark'])) {
    $theme = 'light';
}

try {
    $db = Database::getInstance()->getConnection();
    
    // Update or insert user preference
    $stmt = $db->prepare("
        INSERT INTO user_preferences (user_id, preferences, updated_at) 
        VALUES (?, JSON_OBJECT('theme', ?), NOW())
        ON DUPLICATE KEY UPDATE 
        preferences = JSON_SET(preferences, '$.theme', ?),
        updated_at = NOW()
    ");
    
    $result = $stmt->execute([$userId, $theme, $theme]);
    
    if ($result) {
        $_SESSION['user_preferences']['theme'] = $theme;
        echo json_encode(['success' => true, 'theme' => $theme]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Could not save preference']);
    }
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}