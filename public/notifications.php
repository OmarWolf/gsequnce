<?php
// public/notifications.php
session_start();
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Auth.php';

use SSD\Config\Auth;
use SSD\Config\Database;

$auth = new Auth();
if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'] ?? 0; // Add default value

// Handle notification actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $response = ['success' => false, 'message' => ''];
    
    try {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'mark_read') {
            $notificationId = $_POST['notification_id'] ?? 0;
            
            if ($notificationId) {
                $stmt = $db->prepare("UPDATE notifications SET is_read = TRUE WHERE id = ? AND (user_id = ? OR user_id IS NULL)");
                $stmt->execute([$notificationId, $userId]);
            } else {
                // Mark all as read
                $stmt = $db->prepare("UPDATE notifications SET is_read = TRUE WHERE user_id = ? OR user_id IS NULL");
                $stmt->execute([$userId]);
            }
            
            $response = ['success' => true, 'message' => 'Notification marked as read'];
        }
        elseif ($action === 'delete') {
            $notificationId = $_POST['notification_id'] ?? 0;
            
            if ($notificationId) {
                $stmt = $db->prepare("DELETE FROM notifications WHERE id = ? AND (user_id = ? OR user_id IS NULL)");
                $stmt->execute([$notificationId, $userId]);
            } else {
                // Delete all read notifications
                $stmt = $db->prepare("DELETE FROM notifications WHERE (user_id = ? OR user_id IS NULL) AND is_read = TRUE");
                $stmt->execute([$userId]);
            }
            
            $response = ['success' => true, 'message' => 'Notification deleted'];
        }
    } catch (Exception $e) {
        $response = ['success' => false, 'message' => $e->getMessage()];
    }
    
    echo json_encode($response);
    exit;
}

// Get notifications
$notifications = $db->prepare("
    SELECT n.*, 
           u.first_name as sender_first, u.last_name as sender_last
    FROM notifications n
    LEFT JOIN users u ON n.sender_id = u.id
    WHERE n.user_id = ? OR n.user_id IS NULL
    ORDER BY n.created_at DESC
    LIMIT 100
");
$notifications->execute([$userId]);

// Mark notifications as viewed when page loads
$stmt = $db->prepare("UPDATE notifications SET is_read = TRUE WHERE (user_id = ? OR user_id IS NULL) AND is_read = FALSE");
$stmt->execute([$userId]);

// Get notification counts
$totalNotifications = $db->prepare("SELECT COUNT(*) as total FROM notifications WHERE user_id = ? OR user_id IS NULL");
$totalNotifications->execute([$userId]);
$totalCount = $totalNotifications->fetch()['total'];

$unreadNotifications = $db->prepare("SELECT COUNT(*) as total FROM notifications WHERE (user_id = ? OR user_id IS NULL) AND is_read = FALSE");
$unreadNotifications->execute([$userId]);
$unreadCount = $unreadNotifications->fetch()['total'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - SSD Enterprise</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <?php include 'partials/navbar.php'; ?>
</head>
<body class="bg-gray-50">
    <?php include 'partials/sidebar.php'; ?>
    
    <div class="main-content ml-64 p-6">
        <!-- Header -->
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">Notifications</h1>
                <p class="text-gray-600 mt-1">Stay updated with system activities</p>
            </div>
            
            <div class="mt-4 md:mt-0 flex space-x-3">
                <button onclick="markAllAsRead()" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                    <i class="fas fa-check-double mr-2"></i> Mark All as Read
                </button>
                <button onclick="clearAllRead()" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                    <i class="fas fa-trash mr-2"></i> Clear Read
                </button>
            </div>
        </div>
        
        <!-- Stats -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
            <div class="bg-white rounded-lg p-4 shadow">
                <div class="flex items-center">
                    <div class="p-2 rounded-lg bg-blue-500 text-white mr-3">
                        <i class="fas fa-bell"></i>
                    </div>
                    <div class="flex-1">
                        <p class="text-sm text-gray-500">Total Notifications</p>
                        <p class="text-xl font-bold text-gray-900"><?= $totalCount ?></p>
                    </div>
                </div>
            </div>
            
            <div class="bg-white rounded-lg p-4 shadow">
                <div class="flex items-center">
                    <div class="p-2 rounded-lg bg-red-500 text-white mr-3">
                        <i class="fas fa-bell-slash"></i>
                    </div>
                    <div class="flex-1">
                        <p class="text-sm text-gray-500">Unread</p>
                        <p class="text-xl font-bold text-gray-900"><?= $unreadCount ?></p>
                    </div>
                </div>
            </div>
            
            <div class="bg-white rounded-lg p-4 shadow">
                <div class="flex items-center">
                    <div class="p-2 rounded-lg bg-green-500 text-white mr-3">
                        <i class="fas fa-exclamation-circle"></i>
                    </div>
                    <div class="flex-1">
                        <p class="text-sm text-gray-500">Alerts</p>
                        <p class="text-xl font-bold text-gray-900">
                            <?php 
                            $alertCount = $db->query("SELECT COUNT(*) as count FROM notifications WHERE type = 'ALERT'")->fetch();
                            echo $alertCount['count'] ?? 0;
                            ?>
                        </p>
                    </div>
                </div>
            </div>
            
            <div class="bg-white rounded-lg p-4 shadow">
                <div class="flex items-center">
                    <div class="p-2 rounded-lg bg-yellow-500 text-white mr-3">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="flex-1">
                        <p class="text-sm text-gray-500">Warnings</p>
                        <p class="text-xl font-bold text-gray-900">
                            <?php 
                            $warningCount = $db->query("SELECT COUNT(*) as count FROM notifications WHERE type = 'WARNING'")->fetch();
                            echo $warningCount['count'] ?? 0;
                            ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Filter Tabs -->
        <div class="bg-white rounded-xl shadow mb-6">
            <div class="border-b border-gray-200">
                <nav class="flex -mb-px">
                    <button id="allTab" data-filter="all" 
                            class="tab-btn py-4 px-6 border-b-2 font-medium text-sm border-blue-500 text-blue-600">
                        <i class="fas fa-list mr-2"></i> All
                    </button>
                    <button id="unreadTab" data-filter="unread" 
                            class="tab-btn py-4 px-6 border-b-2 font-medium text-sm border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300">
                        <i class="fas fa-envelope mr-2"></i> Unread
                    </button>
                    <button id="alertsTab" data-filter="alerts" 
                            class="tab-btn py-4 px-6 border-b-2 font-medium text-sm border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300">
                        <i class="fas fa-exclamation-circle mr-2"></i> Alerts
                    </button>
                    <button id="systemTab" data-filter="system" 
                            class="tab-btn py-4 px-6 border-b-2 font-medium text-sm border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300">
                        <i class="fas fa-cog mr-2"></i> System
                    </button>
                </nav>
            </div>
            
            <!-- Notifications List -->
            <div class="p-4">
                <div id="notificationsList" class="space-y-4">
                    <?php if ($notifications->rowCount() > 0): ?>
                        <?php while ($notification = $notifications->fetch()): 
                            $typeColors = [
                                'SYSTEM' => 'bg-blue-100 text-blue-800',
                                'ALERT' => 'bg-red-100 text-red-800',
                                'WARNING' => 'bg-yellow-100 text-yellow-800',
                                'SUCCESS' => 'bg-green-100 text-green-800',
                                'INFO' => 'bg-gray-100 text-gray-800'
                            ];
                            
                            $iconMap = [
                                'SYSTEM' => 'fa-cog',
                                'ALERT' => 'fa-exclamation-circle',
                                'WARNING' => 'fa-exclamation-triangle',
                                'SUCCESS' => 'fa-check-circle',
                                'INFO' => 'fa-info-circle'
                            ];
                            
                            $timeAgo = time_elapsed_string($notification['created_at']);
                            $senderName = $notification['sender_first'] 
                                ? $notification['sender_first'] . ' ' . $notification['sender_last'] 
                                : 'System';
                        ?>
                        <div class="notification-item border border-gray-200 rounded-lg p-4 hover:border-blue-300 transition-colors <?= $notification['is_read'] ? 'bg-white' : 'bg-blue-50' ?>" 
                             data-id="<?= $notification['id'] ?>" 
                             data-type="<?= $notification['type'] ?>" 
                             data-read="<?= $notification['is_read'] ? 'true' : 'false' ?>">
                            <div class="flex items-start">
                                <div class="flex-shrink-0 pt-1">
                                    <div class="h-10 w-10 rounded-full <?= $typeColors[$notification['type']] ?? 'bg-gray-100' ?> flex items-center justify-center">
                                        <i class="fas <?= $iconMap[$notification['type']] ?? 'fa-bell' ?>"></i>
                                    </div>
                                </div>
                                <div class="ml-4 flex-1">
                                    <div class="flex justify-between items-start">
                                        <div>
                                            <h4 class="font-medium text-gray-900"><?= htmlspecialchars($notification['title']) ?></h4>
                                            <p class="text-sm text-gray-600 mt-1"><?= htmlspecialchars($notification['message']) ?></p>
                                        </div>
                                        <div class="flex space-x-2">
                                            <?php if (!$notification['is_read']): ?>
                                            <button onclick="markAsRead(<?= $notification['id'] ?>)" 
                                                    class="text-blue-600 hover:text-blue-800"
                                                    title="Mark as read">
                                                <i class="fas fa-check"></i>
                                            </button>
                                            <?php endif; ?>
                                            <button onclick="deleteNotification(<?= $notification['id'] ?>)" 
                                                    class="text-red-600 hover:text-red-800"
                                                    title="Delete">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="mt-2 flex items-center text-sm text-gray-500">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $typeColors[$notification['type']] ?? 'bg-gray-100' ?>">
                                            <i class="fas <?= $iconMap[$notification['type']] ?? 'fa-bell' ?> mr-1"></i>
                                            <?= htmlspecialchars($notification['type']) ?>
                                        </span>
                                        <span class="mx-2">•</span>
                                        <span><i class="fas fa-user mr-1"></i> <?= htmlspecialchars($senderName) ?></span>
                                        <span class="mx-2">•</span>
                                        <span><i class="far fa-clock mr-1"></i> <?= $timeAgo ?></span>
                                        <?php if ($notification['action_url']): ?>
                                        <span class="mx-2">•</span>
                                        <a href="<?= htmlspecialchars($notification['action_url']) ?>" 
                                           class="text-blue-600 hover:text-blue-800 font-medium">
                                            View <i class="fas fa-arrow-right ml-1"></i>
                                        </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                    <div class="text-center py-12">
                        <div class="inline-flex flex-col items-center">
                            <i class="fas fa-bell-slash text-4xl mb-4 text-gray-300"></i>
                            <p class="text-lg font-medium text-gray-900 mb-2">No notifications</p>
                            <p class="text-gray-600">You're all caught up!</p>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <?php
    function time_elapsed_string($datetime, $full = false) {
        $now = new DateTime();
        $ago = new DateTime($datetime);
        $diff = $now->diff($ago);
        
        $string = [
            'y' => 'year',
            'm' => 'month',
            'd' => 'day',
            'h' => 'hour',
            'i' => 'minute',
            's' => 'second',
        ];
        
        foreach ($string as $k => &$v) {
            if ($diff->$k) {
                $v = $diff->$k . ' ' . $v . ($diff->$k > 1 ? 's' : '');
            } else {
                unset($string[$k]);
            }
        }
        
        if (!$full) {
            $string = array_slice($string, 0, 1);
        }
        
        return $string ? implode(', ', $string) . ' ago' : 'just now';
    }
    ?>
    
    <script>
    // Tab filtering
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const filter = btn.dataset.filter;
            
            // Update tabs
            document.querySelectorAll('.tab-btn').forEach(b => {
                b.classList.remove('border-blue-500', 'text-blue-600');
                b.classList.add('border-transparent', 'text-gray-500');
            });
            btn.classList.remove('border-transparent', 'text-gray-500');
            btn.classList.add('border-blue-500', 'text-blue-600');
            
            // Filter notifications
            const items = document.querySelectorAll('.notification-item');
            items.forEach(item => {
                let show = true;
                
                if (filter === 'unread') {
                    if (item.dataset.read === 'true') show = false;
                } else if (filter === 'alerts') {
                    if (item.dataset.type !== 'ALERT') show = false;
                } else if (filter === 'system') {
                    if (item.dataset.type !== 'SYSTEM') show = false;
                }
                // 'all' shows everything
                
                item.style.display = show ? '' : 'none';
            });
        });
    });
    
    async function markAsRead(notificationId) {
        const formData = new FormData();
        formData.append('action', 'mark_read');
        formData.append('notification_id', notificationId);
        
        const response = await fetch('public/notifications.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        if (result.success) {
            location.reload();
        }
    }
    
    async function markAllAsRead() {
        if (confirm('Mark all notifications as read?')) {
            const formData = new FormData();
            formData.append('action', 'mark_read');
            
            const response = await fetch('public/notifications.php', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            if (result.success) {
                location.reload();
            }
        }
    }
    
    async function deleteNotification(notificationId) {
        if (confirm('Delete this notification?')) {
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('notification_id', notificationId);
            
            const response = await fetch('public/notifications.php', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            if (result.success) {
                location.reload();
            }
        }
    }
    
    async function clearAllRead() {
        if (confirm('Clear all read notifications?')) {
            const formData = new FormData();
            formData.append('action', 'delete');
            
            const response = await fetch('public/notifications.php', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            if (result.success) {
                location.reload();
            }
        }
    }
    </script>
</body>
</html>