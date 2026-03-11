<?php
// public/partials/sidebar.php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    return;
}

// Include database and auth if needed for sidebar
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../config/Auth.php';

use SSD\Config\Auth;
use SSD\Config\Database;

$auth = new Auth();
if (!$auth->isLoggedIn()) {
    return;
}

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];

// Get unread notification count
$unreadCount = $db->prepare("
    SELECT COUNT(*) as count FROM notifications 
    WHERE (user_id = ? OR user_id IS NULL) AND is_read = FALSE
");
$unreadCount->execute([$userId]);
$notificationCount = $unreadCount->fetch()['count'];
?>
<!-- Navigation Sidebar -->
<div class="sidebar fixed left-0 top-0 h-full bg-gray-900 text-white w-64 z-50 shadow-xl">
    <div class="p-6 border-b border-gray-800">
        <div class="flex items-center space-x-3">
            <div class="bg-blue-600 p-2 rounded-lg">
                <i class="fas fa-industry text-xl"></i>
            </div>
            <div>
                <h2 class="text-xl font-bold logo-text">SSD Enterprise</h2>
                <p class="text-gray-400 text-sm logo-text">Production System</p>
            </div>
        </div>
    </div>
    
    <!-- User Profile -->
    <div class="p-6 border-b border-gray-800 user-info">
        <div class="flex items-center space-x-3">
            <div class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center">
                <?php 
                $initials = 'U';
                if (isset($_SESSION['user_name'])) {
                    $nameParts = explode(' ', $_SESSION['user_name']);
                    $initials = strtoupper(
                        substr($nameParts[0] ?? 'U', 0, 1) . 
                        substr($nameParts[1] ?? '', 0, 1)
                    );
                }
                echo $initials;
                ?>
            </div>
            <div class="flex-1">
                <p class="font-medium"><?= htmlspecialchars($_SESSION['user_name'] ?? 'User') ?></p>
                <p class="text-gray-400 text-sm"><?= htmlspecialchars($_SESSION['user_role'] ?? 'Role') ?></p>
            </div>
            <a href="my-profile.php" class="text-gray-400 hover:text-white">
                <i class="fas fa-cog"></i>
            </a>
        </div>
    </div>
    
    <!-- Navigation Menu -->
    <div class="p-4">
        <ul class="space-y-2">
            <li>
                <a href="dashboard.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                    <i class="fas fa-tachometer-alt w-6"></i>
                    <span class="nav-text">Dashboard</span>
                </a>
            </li>
            <li>
                <a href="sequences.php" class="flex items-center space-x-3 p-3 rounded-lg <?= basename($_SERVER['PHP_SELF']) === 'sequences.php' ? 'bg-blue-900 hover:bg-blue-800' : 'hover:bg-gray-800' ?> transition-colors">
                    <i class="fas fa-list-ol w-6"></i>
                    <span class="nav-text">Production Sequences</span>
                </a>
            </li>
            <li>
                <a href="clients.php" class="flex items-center space-x-3 p-3 rounded-lg <?= basename($_SERVER['PHP_SELF']) === 'clients.php' ? 'bg-blue-900 hover:bg-blue-800' : 'hover:bg-gray-800' ?> transition-colors">
                    <i class="fas fa-users w-6"></i>
                    <span class="nav-text">Clients</span>
                </a>
            </li>
            <li>
                <a href="reports.php" class="flex items-center space-x-3 p-3 rounded-lg <?= basename($_SERVER['PHP_SELF']) === 'reports.php' ? 'bg-blue-900 hover:bg-blue-800' : 'hover:bg-gray-800' ?> transition-colors">
                    <i class="fas fa-chart-line w-6"></i>
                    <span class="nav-text">Reports & Analytics</span>
                </a>
            </li>
            <?php if ($auth->hasPermission('USER_READ')): ?>
            <li>
                <a href="user-management.php" class="flex items-center space-x-3 p-3 rounded-lg <?= basename($_SERVER['PHP_SELF']) === 'user-management.php' ? 'bg-blue-900 hover:bg-blue-800' : 'hover:bg-gray-800' ?> transition-colors">
                    <i class="fas fa-user-cog w-6"></i>
                    <span class="nav-text">User Management</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if ($auth->hasPermission('SYSTEM_CONFIG')): ?>
            <li>
                <a href="system-settings.php" class="flex items-center space-x-3 p-3 rounded-lg <?= basename($_SERVER['PHP_SELF']) === 'system-settings.php' ? 'bg-blue-900 hover:bg-blue-800' : 'hover:bg-gray-800' ?> transition-colors">
                    <i class="fas fa-sliders-h w-6"></i>
                    <span class="nav-text">System Settings</span>
                </a>
            </li>
            <?php endif; ?>
            <li>
                <a href="my-profile.php" class="flex items-center space-x-3 p-3 rounded-lg <?= basename($_SERVER['PHP_SELF']) === 'my-profile.php' ? 'bg-blue-900 hover:bg-blue-800' : 'hover:bg-gray-800' ?> transition-colors">
                    <i class="fas fa-user-circle w-6"></i>
                    <span class="nav-text">My Profile</span>
                </a>
            </li>
            <li>
                <a href="notifications.php" class="flex items-center space-x-3 p-3 rounded-lg <?= basename($_SERVER['PHP_SELF']) === 'notifications.php' ? 'bg-blue-900 hover:bg-blue-800' : 'hover:bg-gray-800' ?> transition-colors">
                    <i class="fas fa-bell w-6"></i>
                    <span class="nav-text">Notifications</span>
                    <?php if ($notificationCount > 0): ?>
                    <span class="ml-auto bg-red-500 text-white text-xs px-2 py-1 rounded-full nav-text">
                        <?= $notificationCount ?>
                    </span>
                    <?php endif; ?>
                </a>
            </li>
        </ul>
        
        <!-- Divider -->
        <div class="my-6 border-t border-gray-800"></div>
        
        <!-- Quick Actions -->
        <div class="p-3">
            <h3 class="text-gray-400 text-sm font-medium mb-3 nav-text">Quick Actions</h3>
            <ul class="space-y-2">
                <?php if ($auth->hasPermission('SEQUENCE_CREATE')): ?>
                <li>
                    <a href="new-sequence.php" class="flex items-center space-x-3 p-2 rounded-lg hover:bg-gray-800 transition-colors text-sm">
                        <i class="fas fa-plus-circle text-green-400 w-5"></i>
                        <span class="nav-text">New Sequence</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($auth->hasPermission('STOP_ANALYZE')): ?>
                <li>
                    <a href="stop_analysis.php" class="flex items-center space-x-3 p-2 rounded-lg hover:bg-gray-800 transition-colors text-sm">
                        <i class="fas fa-chart-bar text-yellow-400 w-5"></i>
                        <span class="nav-text">Stop Analysis</span>
                    </a>
                </li>
                <?php endif; ?>
                <li>
                    <a href="logout.php" class="flex items-center space-x-3 p-2 rounded-lg hover:bg-red-900 transition-colors text-sm">
                        <i class="fas fa-sign-out-alt text-red-400 w-5"></i>
                        <span class="nav-text">Logout</span>
                    </a>
                </li>
            </ul>
        </div>
    </div>
    
    <!-- Collapse Toggle -->
    <div class="absolute -right-3 top-6">
        <button id="sidebarToggle" class="bg-gray-800 text-white p-2 rounded-full shadow-lg hover:bg-gray-700">
            <i class="fas fa-chevron-left text-sm"></i>
        </button>
    </div>
</div>