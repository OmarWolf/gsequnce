<?php
/**
 * SSD Enterprise Sidebar Component
 * Version: 2.1.0
 */

if (!defined('SSD_ACCESS')) {
    define('SSD_ACCESS', true);
}

// Get current page for active state
$currentUri = $_SERVER['REQUEST_URI'];
$currentPage = basename(parse_url($currentUri, PHP_URL_PATH));

// Define navigation items with permissions
$navItems = [
    'dashboard.php' => [
        'title' => 'Dashboard',
        'icon' => 'fa-tachometer-alt',
        'url' => 'dashboard.php',
        'permission' => null
    ],
    'sequences.php' => [
        'title' => 'Production Sequences',
        'icon' => 'fa-list-ol',
        'url' => 'sequences.php',
        'permission' => null
    ],
    'clients.php' => [
        'title' => 'Clients',
        'icon' => 'fa-users',
        'url' => 'clients.php',
        'permission' => null
    ],
    'reports.php' => [
        'title' => 'Reports & Analytics',
        'icon' => 'fa-chart-line',
        'url' => 'reports.php',
        'permission' => null
    ],
    'user-management.php' => [
        'title' => 'User Management',
        'icon' => 'fa-user-cog',
        'url' => 'user-management.php',
        'permission' => 'USER_READ'
    ],
    'system-settings.php' => [
        'title' => 'System Settings',
        'icon' => 'fa-sliders-h',
        'url' => 'system-settings.php',
        'permission' => 'SYSTEM_CONFIG'
    ],
    'my-profile.php' => [
        'title' => 'My Profile',
        'icon' => 'fa-user-circle',
        'url' => 'my-profile.php',
        'permission' => null
    ],
    'notifications.php' => [
        'title' => 'Notifications',
        'icon' => 'fa-bell',
        'url' => 'notifications.php',
        'permission' => null,
        'badge' => $notificationCount ?? 0
    ]
];

// Quick actions
$quickActions = [
    'new-sequence.php' => [
        'title' => 'New Sequence',
        'icon' => 'fa-plus-circle',
        'iconColor' => 'text-green-400',
        'url' => 'new-sequence.php',
        'permission' => 'SEQUENCE_CREATE'
    ],
    'stop_analysis.php' => [
        'title' => 'Stop Analysis',
        'icon' => 'fa-chart-bar',
        'iconColor' => 'text-yellow-400',
        'url' => 'stop_analysis.php',
        'permission' => 'STOP_ANALYZE'
    ]
];

// Get user info
$userName = $_SESSION['user_name'] ?? 'User';
$userRole = $_SESSION['user_role'] ?? 'Role';
$userEmail = $_SESSION['user_email'] ?? '';
$lastLogin = $_SESSION['last_login'] ?? null;

// CSRF token for logout
$csrfToken = $_SESSION['csrf_token'] ?? '';
?>

<!-- Navigation Sidebar -->
<aside class="sidebar fixed left-0 top-0 h-full bg-gradient-to-b from-gray-900 to-gray-800 text-white z-50 shadow-xl" 
       id="sidebar"
       aria-label="Main navigation">
    
    <!-- Logo Section -->
    <div class="p-6 border-b border-gray-800">
        <a href="dashboard.php" class="flex items-center space-x-3 focus:outline-none focus:ring-2 focus:ring-blue-500 rounded-lg" aria-label="SSD Enterprise Home">
            <div class="bg-gradient-to-br from-blue-600 to-blue-700 p-2 rounded-lg shadow-lg flex-shrink-0">
                <i class="fas fa-industry text-xl" aria-hidden="true"></i>
            </div>
            <div class="logo-text transition-opacity duration-300">
                <h2 class="text-xl font-bold tracking-tight">SSD Enterprise</h2>
                <p class="text-gray-400 text-sm">Production System</p>
            </div>
        </a>
    </div>
    
    <!-- User Profile Section -->
    <div class="p-6 border-b border-gray-800 user-info transition-opacity duration-300">
        <div class="flex items-center space-x-3">
            <div class="w-10 h-10 bg-gradient-to-br from-blue-500 to-blue-600 rounded-full flex items-center justify-center shadow-lg flex-shrink-0" 
                 aria-hidden="true">
                <i class="fas fa-user text-white"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="font-medium truncate" title="<?= htmlspecialchars($userName) ?>">
                    <?= htmlspecialchars($userName) ?>
                </p>
                <p class="text-gray-400 text-sm truncate" title="<?= htmlspecialchars($userRole) ?>">
                    <?= htmlspecialchars($userRole) ?>
                </p>
            </div>
            <a href="my-profile.php" 
               class="text-gray-400 hover:text-white transition-colors focus:outline-none focus:ring-2 focus:ring-blue-500 rounded-lg p-1" 
               aria-label="Profile Settings">
                <i class="fas fa-cog" aria-hidden="true"></i>
            </a>
        </div>
        
        <?php if ($lastLogin): ?>
        <p class="text-xs text-gray-500 mt-2">
            Last login: <?= date('M j, Y H:i', strtotime($lastLogin)) ?>
        </p>
        <?php endif; ?>
    </div>
    
    <!-- Main Navigation Menu -->
    <nav class="p-4 overflow-y-auto" style="max-height: calc(100vh - 200px);" aria-label="Main menu">
        <ul class="space-y-1">
            <?php foreach ($navItems as $key => $item): ?>
                <?php 
                // Check permission (simplified - in production use proper auth class)
                $hasPermission = true;
                if (!empty($item['permission']) && isset($auth)) {
                    $hasPermission = $auth->hasPermission($item['permission']);
                }
                
                if (!$hasPermission) continue;
                
                $isActive = ($currentPage == $item['url']);
                $activeClass = $isActive ? 'bg-blue-900' : 'hover:bg-gray-800';
                $iconClass = $isActive ? 'text-blue-300' : 'group-hover:text-blue-400';
                ?>
                <li>
                    <a href="<?= htmlspecialchars($item['url']) ?>" 
                       class="flex items-center space-x-3 p-3 rounded-lg transition-all group <?= $activeClass ?> focus:outline-none focus:ring-2 focus:ring-blue-500"
                       <?= $isActive ? 'aria-current="page"' : '' ?>>
                        <i class="fas <?= $item['icon'] ?> w-6 <?= $iconClass ?>" aria-hidden="true"></i>
                        <span class="nav-text transition-opacity duration-300"><?= htmlspecialchars($item['title']) ?></span>
                        
                        <?php if (!empty($item['badge']) && $item['badge'] > 0): ?>
                            <span class="ml-auto bg-red-500 text-white text-xs px-2 py-1 rounded-full nav-text animate-pulse" 
                                  aria-label="<?= $item['badge'] ?> unread notifications">
                                <?= $item['badge'] ?>
                            </span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        
        <hr class="my-6 border-t border-gray-800" aria-hidden="true">
        
        <!-- Quick Actions Section -->
        <section aria-labelledby="quick-actions-heading">
            <h3 id="quick-actions-heading" class="text-gray-400 text-xs font-semibold uppercase tracking-wider mb-3 nav-text transition-opacity duration-300">
                Quick Actions
            </h3>
            <ul class="space-y-1">
                <?php foreach ($quickActions as $action): ?>
                    <?php 
                    $hasPermission = true;
                    if (!empty($action['permission']) && isset($auth)) {
                        $hasPermission = $auth->hasPermission($action['permission']);
                    }
                    
                    if (!$hasPermission) continue;
                    ?>
                    <li>
                        <a href="<?= htmlspecialchars($action['url']) ?>" 
                           class="flex items-center space-x-3 p-2 rounded-lg hover:bg-gray-800 transition-all group text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <i class="fas <?= $action['icon'] ?> <?= $action['iconColor'] ?> w-5 group-hover:opacity-80" aria-hidden="true"></i>
                            <span class="nav-text transition-opacity duration-300"><?= htmlspecialchars($action['title']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
                
                <!-- Logout -->
                <li>
                    <a href="public/index.php"
                       class="flex items-center space-x-3 p-2 rounded-lg hover:bg-red-900/50 transition-all group text-sm focus:outline-none focus:ring-2 focus:ring-red-500"
                       title="Logout">
                        <i class="fas fa-sign-out-alt text-red-400 w-5 group-hover:text-red-300" aria-hidden="true"></i>
                        <span class="nav-text transition-opacity duration-300">Logout</span>
                    </a>
                </li>
            </ul>
        </section>
    </nav>
    
    <!-- Sidebar Footer -->
    <footer class="absolute bottom-0 left-0 right-0 p-4 border-t border-gray-800 bg-gray-900">
        <div class="flex items-center justify-between">
            <span class="text-xs text-gray-500 nav-text transition-opacity duration-300">v2.1.0</span>
            
            <div class="flex items-center space-x-2">
                <!-- System Status Indicator -->
                <div class="flex items-center space-x-1" title="System Status">
                    <span class="w-2 h-2 bg-green-500 rounded-full animate-pulse"></span>
                    <span class="text-xs text-gray-500 nav-text hidden md:inline">Online</span>
                </div>
                
                <!-- Dark Mode Toggle -->
                <button id="darkModeToggle" 
                        class="text-gray-400 hover:text-white transition-colors p-2 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500" 
                        aria-label="Toggle dark mode">
                    <i class="fas fa-moon" aria-hidden="true"></i>
                </button>
            </div>
        </div>
    </footer>
    
    <!-- Sidebar Collapse Toggle -->
    <button id="sidebarToggle" 
            class="absolute -right-3 top-6 bg-gray-800 text-white p-2 rounded-full shadow-lg hover:bg-gray-700 transition-all hover:scale-110 focus:outline-none focus:ring-2 focus:ring-blue-500"
            aria-label="Toggle sidebar"
            aria-expanded="true"
            aria-controls="sidebar">
        <i class="fas fa-chevron-left text-sm" aria-hidden="true"></i>
    </button>
</aside>

