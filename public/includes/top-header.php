<?php
/**
 * SSD Enterprise Top Header Component
 * Version: 2.1.0
 */

if (!defined('SSD_ACCESS')) {
    define('SSD_ACCESS', true);
}

// Generate breadcrumb trail
$breadcrumbs = [];
if (isset($pageTitle) && $pageTitle !== 'Dashboard') {
    $breadcrumbs[] = ['title' => 'Dashboard', 'url' => 'dashboard.php'];
    $breadcrumbs[] = ['title' => $pageTitle, 'url' => null];
} else {
    $breadcrumbs[] = ['title' => 'Dashboard', 'url' => null];
}

// Get current time for greeting
$hour = date('H');
if ($hour < 12) {
    $greeting = 'Good morning';
} elseif ($hour < 18) {
    $greeting = 'Good afternoon';
} else {
    $greeting = 'Good evening';
}

// User info
$userName = $_SESSION['user_name'] ?? 'User';
$userEmail = $_SESSION['user_email'] ?? '';
$userRole = $_SESSION['user_role'] ?? 'Role';
$userDepartment = $_SESSION['user_department'] ?? '';
$csrfToken = $_SESSION['csrf_token'] ?? '';

// Session ID (first 8 chars)
$sessionId = substr(session_id(), 0, 8);
?>

<!-- Main Content Wrapper -->
<main class="main-content ml-64 p-6 transition-all duration-300" id="mainContent">
    
    <!-- Top Header Bar -->
    <header class="flex flex-col md:flex-row md:items-center justify-between mb-6 gap-4" id="main-content" tabindex="-1">
        
        <!-- Page Title and Breadcrumb -->
        <div>
            <!-- Breadcrumb Navigation -->
            <nav class="flex items-center space-x-2 text-sm text-gray-500 mb-2" 
                 aria-label="Breadcrumb">
                <?php foreach ($breadcrumbs as $index => $crumb): ?>
                    <?php if ($index > 0): ?>
                        <i class="fas fa-chevron-right text-xs text-gray-400" aria-hidden="true"></i>
                    <?php endif; ?>
                    
                    <?php if ($crumb['url']): ?>
                        <a href="<?= htmlspecialchars($crumb['url']) ?>" 
                           class="hover:text-gray-700 transition-colors focus:outline-none focus:ring-2 focus:ring-blue-500 rounded px-1">
                            <?= htmlspecialchars($crumb['title']) ?>
                        </a>
                    <?php else: ?>
                        <span class="text-gray-700 font-medium">
                            <?= htmlspecialchars($crumb['title']) ?>
                        </span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>
            
            <!-- Page Title -->
            <h1 class="text-2xl font-bold text-gray-900">
                <?= htmlspecialchars($pageTitle ?? 'Page Title') ?>
            </h1>
            
            <?php if (isset($pageDescription)): ?>
                <p class="text-gray-600 mt-1"><?= htmlspecialchars($pageDescription) ?></p>
            <?php endif; ?>
            
            <!-- Personalized greeting -->
            <p class="text-sm text-gray-500 mt-2">
                <?= $greeting ?>, <?= htmlspecialchars($userName) ?>!
            </p>
        </div>
        
        <!-- Top Right Actions -->
        <div class="flex items-center space-x-3">
            <!-- Search Bar -->
            <div class="hidden md:block relative">
                <label for="global-search" class="sr-only">Search</label>
                <div class="relative">
                    <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400 text-sm"></i>
                    <input type="search" 
                           id="global-search"
                           placeholder="Search..." 
                           class="pl-9 pr-4 py-2 bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 w-64"
                           aria-label="Search">
                </div>
            </div>
            
            <!-- Quick Actions Dropdown -->
            <div class="relative" x-data="{ open: false }" x-cloak>
                <button @click="open = !open" 
                        @keydown.escape="open = false"
                        class="hidden md:flex items-center space-x-2 px-3 py-2 bg-white rounded-lg border border-gray-300 hover:bg-gray-50 transition-colors text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                        aria-label="Quick Actions"
                        aria-haspopup="true"
                        :aria-expanded="open">
                    <i class="fas fa-plus-circle text-green-500" aria-hidden="true"></i>
                    <span class="text-gray-700">Quick Actions</span>
                    <i class="fas fa-chevron-down text-gray-500 text-xs" aria-hidden="true"></i>
                </button>
                
                <!-- Quick Actions Dropdown Menu -->
                <div x-show="open" 
                     @click.away="open = false"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 -translate-y-2"
                     x-transition:enter-end="opacity-100 translate-y-0"
                     class="absolute right-0 mt-2 w-56 bg-white rounded-lg shadow-xl z-50 py-2 border border-gray-200"
                     style="display: none;"
                     role="menu">
                    
                    <a href="new-sequence.php" 
                       class="flex items-center px-4 py-2 hover:bg-gray-100 focus:outline-none focus:bg-gray-100"
                       role="menuitem">
                        <i class="fas fa-plus-circle text-green-500 w-5" aria-hidden="true"></i>
                        <span class="ml-2 text-sm">New Sequence</span>
                    </a>
                    
                    <a href="reports.php?generate=1" 
                       class="flex items-center px-4 py-2 hover:bg-gray-100 focus:outline-none focus:bg-gray-100"
                       role="menuitem">
                        <i class="fas fa-chart-bar text-blue-500 w-5" aria-hidden="true"></i>
                        <span class="ml-2 text-sm">Generate Report</span>
                    </a>
                    
                    <hr class="my-2 border-gray-200">
                    
                    <a href="help.php" 
                       class="flex items-center px-4 py-2 hover:bg-gray-100 focus:outline-none focus:bg-gray-100"
                       role="menuitem">
                        <i class="fas fa-question-circle text-gray-500 w-5" aria-hidden="true"></i>
                        <span class="ml-2 text-sm">Help & Support</span>
                    </a>
                </div>
            </div>
            
            <!-- Notifications Bell -->
            <a href="notifications.php" 
               class="relative text-gray-600 hover:text-gray-900 p-2 rounded-lg hover:bg-gray-100 transition-colors focus:outline-none focus:ring-2 focus:ring-blue-500"
               aria-label="Notifications">
                <i class="fas fa-bell text-xl" aria-hidden="true"></i>
                <?php if (isset($notificationCount) && $notificationCount > 0): ?>
                <span class="absolute top-1 right-1 bg-red-500 text-white text-xs w-5 h-5 rounded-full flex items-center justify-center animate-pulse" 
                      aria-label="<?= $notificationCount ?> unread notifications">
                    <?= $notificationCount ?>
                </span>
                <?php endif; ?>
            </a>
            
            <!-- User Menu Dropdown -->
            <div class="relative" x-data="{ open: false }" x-cloak>
                <button @click="open = !open" 
                        @keydown.escape="open = false"
                        class="flex items-center space-x-3 focus:outline-none p-2 rounded-lg hover:bg-gray-100 transition-colors focus:ring-2 focus:ring-blue-500"
                        aria-label="User menu"
                        :aria-expanded="open"
                        aria-haspopup="true">
                    <div class="w-8 h-8 bg-gradient-to-br from-blue-500 to-blue-600 rounded-full flex items-center justify-center text-white shadow-md flex-shrink-0" 
                         aria-hidden="true">
                        <?= strtoupper(substr($userName, 0, 1)) ?>
                    </div>
                    <span class="hidden md:inline text-gray-700 font-medium">
                        <?= htmlspecialchars($userName) ?>
                    </span>
                    <i class="fas fa-chevron-down text-gray-500 text-sm" aria-hidden="true"></i>
                </button>
                
                <!-- User Dropdown Menu -->
                <div x-show="open" 
                     @click.away="open = false"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 -translate-y-2"
                     x-transition:enter-end="opacity-100 translate-y-0"
                     class="absolute right-0 mt-2 w-72 bg-white rounded-xl shadow-xl z-50 overflow-hidden border border-gray-200"
                     style="display: none;"
                     role="menu">
                    
                    <!-- User Info Header -->
                    <div class="p-4 border-b bg-gradient-to-r from-gray-50 to-white">
                        <p class="font-medium text-gray-900"><?= htmlspecialchars($userName) ?></p>
                        <p class="text-sm text-gray-500"><?= htmlspecialchars($userEmail) ?></p>
                        
                        <div class="flex items-center space-x-2 mt-2">
                            <span class="px-2 py-1 bg-blue-100 text-blue-800 text-xs rounded-full">
                                <?= htmlspecialchars($userRole) ?>
                            </span>
                            <?php if ($userDepartment): ?>
                            <span class="px-2 py-1 bg-gray-100 text-gray-600 text-xs rounded-full">
                                <?= htmlspecialchars($userDepartment) ?>
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Menu Items -->
                    <div class="p-2">
                        <a href="my-profile.php" 
                           class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-100 transition-colors focus:outline-none focus:bg-gray-100"
                           role="menuitem">
                            <i class="fas fa-user-circle text-gray-500 w-5" aria-hidden="true"></i>
                            <span class="text-sm">My Profile</span>
                        </a>
                        
                        <a href="system-settings.php" 
                           class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-100 transition-colors focus:outline-none focus:bg-gray-100"
                           role="menuitem">
                            <i class="fas fa-cog text-gray-500 w-5" aria-hidden="true"></i>
                            <span class="text-sm">Settings</span>
                        </a>
                        
                        <hr class="my-2 border-gray-200">
                        

                        <!-- Logout -->
                        <a href="public/index.php"
                           class="flex items-center space-x-3 p-3 rounded-lg hover:bg-red-50 text-red-600 transition-colors focus:outline-none focus:bg-red-50"
                           role="menuitem">
                            <i class="fas fa-sign-out-alt w-5" aria-hidden="true"></i>
                            <span class="text-sm">Logout</span>
                        </a>
                    </div>
                    
                    <!-- Session Info Footer -->
                    <div class="p-3 bg-gray-50 text-xs text-gray-500 border-t border-gray-200">
                        <div class="flex justify-between">
                            <span>Session: <?= htmlspecialchars($sessionId) ?>...</span>
                            <span>IP: <?= $_SERVER['REMOTE_ADDR'] ?? 'Unknown' ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>
    
    <!-- Main Content Area -->
    <div id="pageContent">

