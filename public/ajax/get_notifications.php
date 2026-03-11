<?php
// public/ajax/get_notifications.php
namespace SSD\Public;

use SSD\Config\Auth;
use SSD\Config\Database;

session_start();

require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../config/Auth.php';

$auth = new Auth();
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

header('Content-Type: application/json');

try {
    $db = Database::getInstance()->getConnection();
    $userId = $_SESSION['user_id'] ?? 0;
    
    // Get unread notifications
    $stmt = $db->prepare("
        SELECT notification_id, title, message, type, created_at
        FROM notifications
        WHERE user_id = ? AND is_read = 0
        ORDER BY created_at DESC
        LIMIT 10
    ");
    
    $stmt->execute([$userId]);
    $notifications = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    
    // Format dates
    foreach ($notifications as &$notif) {
        $notif['created_at_formatted'] = date('d/m/Y H:i', strtotime($notif['created_at']));
    }
    
    echo json_encode($notifications);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}