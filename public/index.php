<?php
// Simple autoloader
spl_autoload_register(function ($class) {
    $prefix = 'SSD\\';
    $base_dir = __DIR__ . '/../src/';
    
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    
    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
    
    if (file_exists($file)) {
        require $file;
    }
});

// Include config classes
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Auth.php';

use SSD\Config\Auth;
use SSD\Config\Database;

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$auth = new Auth();
$isLoggedIn = $auth->isLoggedIn();
$user = $auth->getUser();

// Get database connection for dynamic data
$db = null;
$pendingCount = 0;
$recentUpdates = [];
$unreadNotifications = 0;
$quickStats = [];

if ($isLoggedIn) {
    try {
        $db = Database::getInstance()->getConnection();
        
        // Get user's role level
        $levelStmt = $db->prepare("
            SELECT COALESCE(MAX(r.level), 0) as level
            FROM user_roles ur
            JOIN roles r ON ur.role_id = r.id
            WHERE ur.user_id = ?
        ");
        $levelStmt->execute([$_SESSION['user_id']]);
        $levelResult = $levelStmt->fetch();
        $userLevel = $levelResult['level'] ?? 0;
        $isAdmin = $userLevel >= 80;
        
        // Get pending approvals count
        if ($isAdmin) {
            $pendingStmt = $db->query("
                SELECT COUNT(*) as count 
                FROM sequence_approval_queue 
                WHERE status = 'PENDING'
            ");
            $pendingResult = $pendingStmt->fetch();
            $pendingCount = $pendingResult['count'] ?? 0;
        } else {
            $pendingStmt = $db->prepare("
                SELECT COUNT(*) as count 
                FROM sequence_approval_queue 
                WHERE requester_id = ? AND status = 'PENDING'
            ");
            $pendingStmt->execute([$_SESSION['user_id']]);
            $pendingResult = $pendingStmt->fetch();
            $pendingCount = $pendingResult['count'] ?? 0;
        }
        
        // Get quick stats
        $statsStmt = $db->query("
            SELECT 
                (SELECT COUNT(*) FROM production_sequences WHERE DATE(created_at) = CURDATE()) as today_sequences,
                (SELECT COUNT(*) FROM production_sequences WHERE encours_fabrication = 1) as active_sequences,
                (SELECT COUNT(*) FROM production_sequences WHERE sequence_arret = 1) as stopped_sequences,
                (SELECT COUNT(*) FROM clients WHERE status = 'ACTIVE') as active_clients
        ");
        $quickStats = $statsStmt->fetch();
        
        // Get recent notifications
        $notifStmt = $db->prepare("
            SELECT * FROM (
                SELECT 'sequence' as type, 
                       CONCAT('Sequence ', code_sequence, ' modifiée') as message,
                       updated_at as created_at,
                       sequence_id as reference_id
                FROM production_sequences 
                WHERE updated_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                UNION ALL
                SELECT 'approval' as type,
                       CONCAT('Demande de modification pour sequence ', code_sequence) as message,
                       sq.created_at,
                       sq.sequence_id as reference_id
                FROM sequence_approval_queue sq
                JOIN production_sequences ps ON JSON_EXTRACT(sq.sequence_data, '$.sequence_id') = ps.sequence_id
                WHERE sq.status = 'PENDING'
                ORDER BY created_at DESC
                LIMIT 5
            ) as notifications
        ");
        $notifStmt->execute();
        $recentUpdates = $notifStmt->fetchAll();
        
        // Get unread notifications count
        $unreadStmt = $db->prepare("
            SELECT COUNT(*) as count 
            FROM notifications 
            WHERE user_id = ? AND is_read = 0
        ");
        $unreadStmt->execute([$_SESSION['user_id']]);
        $unreadResult = $unreadStmt->fetch();
        $unreadNotifications = $unreadResult['count'] ?? 0;
        
    } catch (Exception $e) {
        error_log("Dashboard error: " . $e->getMessage());
    }
}

// Get current page for active menu
$currentPage = basename($_SERVER['PHP_SELF']);

// Define navigation structure
$navigation = [
    'dashboard' => [
        'title' => 'Tableau de Bord',
        'icon' => 'fa-tachometer-alt',
        'url' => '/public/index.php',
        'permission' => null,
        'badge' => null
    ],
    'production' => [
        'title' => 'Production',
        'icon' => 'fa-industry',
        'url' => '#',
        'permission' => null,
        'children' => [
            [
                'title' => 'Séquences de Production',
                'icon' => 'fa-list-ol',
                'url' => '/public/sequences.php',
                'permission' => 'SEQUENCE_READ'
            ],
            [
                'title' => 'Créer une Séquence',
                'icon' => 'fa-plus-circle',
                'url' => '/public/create-sequence.php',
                'permission' => 'SEQUENCE_CREATE'
            ],
            [
                'title' => 'Approbations',
                'icon' => 'fa-check-circle',
                'url' => '/public/approvals.php',
                'permission' => null,
                'badge' => $pendingCount > 0 ? $pendingCount : null
            ]
        ]
    ],
    'clients' => [
        'title' => 'Clients',
        'icon' => 'fa-users',
        'url' => '/public/clients.php',
        'permission' => 'CLIENT_READ',
        'badge' => $quickStats['active_clients'] ?? 0
    ],
    'sites' => [
        'title' => 'Sites',
        'icon' => 'fa-building',
        'url' => '/public/sites.php',
        'permission' => 'SITE_READ'
    ],
    'decortiqueurs' => [
        'title' => 'Décortiqueurs',
        'icon' => 'fa-hard-hat',
        'url' => '/public/decortiqueurs.php',
        'permission' => 'DECORTIQUEUR_READ'
    ],
    'administration' => [
        'title' => 'Administration',
        'icon' => 'fa-cog',
        'url' => '#',
        'permission' => 'USER_READ',
        'children' => [
            [
                'title' => 'Utilisateurs',
                'icon' => 'fa-user-cog',
                'url' => '/public/user-management.php',
                'permission' => 'USER_READ'
            ],
            [
                'title' => 'Rôles & Permissions',
                'icon' => 'fa-shield-alt',
                'url' => '/public/roles.php',
                'permission' => 'ROLE_MANAGE'
            ],
            [
                'title' => 'Paramètres Système',
                'icon' => 'fa-sliders-h',
                'url' => '/public/system-settings.php',
                'permission' => 'SYSTEM_CONFIG'
            ],
            [
                'title' => 'Journal d\'Activité',
                'icon' => 'fa-history',
                'url' => '/public/audit-log.php',
                'permission' => 'AUDIT_VIEW'
            ]
        ]
    ],
    'reports' => [
        'title' => 'Rapports',
        'icon' => 'fa-chart-bar',
        'url' => '#',
        'permission' => null,
        'children' => [
            [
                'title' => 'Rapport de Production',
                'icon' => 'fa-file-alt',
                'url' => '/public/reports/production.php'
            ],
            [
                'title' => 'Rapport d\'Arrêts',
                'icon' => 'fa-exclamation-triangle',
                'url' => '/public/reports/stops.php'
            ],
            [
                'title' => 'Performance',
                'icon' => 'fa-chart-line',
                'url' => '/public/reports/performance.php'
            ]
        ]
    ],
    'help' => [
        'title' => 'Aide & Support',
        'icon' => 'fa-question-circle',
        'url' => '#',
        'permission' => null,
        'children' => [
            [
                'title' => 'Documentation',
                'icon' => 'fa-book',
                'url' => '/public/help/documentation.php'
            ],
            [
                'title' => 'FAQ',
                'icon' => 'fa-question',
                'url' => '/public/help/faq.php'
            ],
            [
                'title' => 'Contacter le Support',
                'icon' => 'fa-envelope',
                'url' => '/public/help/contact.php'
            ]
        ]
    ]
];

// Function to check if user has permission
function hasPermission($permission) {
    global $auth;
    if (!$permission) return true;
    return $auth->hasPermission($permission);
}

// Function to check if menu item is active
function isActive($url) {
    global $currentPage;
    if ($url === '#') return false;
    $pageName = basename($url);
    return $currentPage === $pageName || strpos($currentPage, $pageName) !== false;
}

// Function to check if any child is active
function hasActiveChild($children) {
    global $currentPage;
    foreach ($children as $child) {
        if (isset($child['url']) && basename($child['url']) === $currentPage) {
            return true;
        }
    }
    return false;
}

// Redirect if not logged in
if (!$isLoggedIn && !in_array($currentPage, ['login.php', 'register.php', 'reset-password.php'])) {
    header('Location: login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SSD Enterprise System</title>
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        /* Sidebar Styles */
        .sidebar {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 4px 0 10px rgba(0, 0, 0, 0.1);
            width: 260px;
        }
        
        .sidebar.collapsed {
            width: 80px;
        }
        
        .sidebar.collapsed .menu-text,
        .sidebar.collapsed .menu-badge,
        .sidebar.collapsed .user-info,
        .sidebar.collapsed .quick-stats,
        .sidebar.collapsed .bottom-text {
            display: none;
        }
        
        .sidebar.collapsed .menu-icon {
            margin-right: 0;
            font-size: 1.25rem;
        }
        
        .sidebar.collapsed .logo-text {
            display: none;
        }
        
        .sidebar.collapsed .logo-icon {
            margin-right: 0;
        }
        
        .sidebar.collapsed .nav-item {
            justify-content: center;
            padding: 0.75rem 0;
        }
        
        .sidebar.collapsed .submenu {
            display: none;
        }
        
        /* Toggle Button in Sidebar */
        .sidebar-toggle-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #1e293b, #0f172a);
            border: none;
            color: #94a3b8;
            cursor: pointer;
            transition: all 0.3s ease;
            border-radius: 8px;
            margin: 8px 0;
        }
        
        .sidebar-toggle-btn:hover {
            background: linear-gradient(135deg, #334155, #1e293b);
            color: #3b82f6;
        }
        
        .sidebar-toggle-btn i {
            font-size: 1.2rem;
            transition: transform 0.3s ease;
        }
        
        .sidebar-toggle-btn.collapsed i {
            transform: rotate(180deg);
        }
        
        .sidebar.collapsed .sidebar-toggle-btn {
            padding: 12px 0;
        }
        
        .sidebar.collapsed .sidebar-toggle-btn span {
            display: none;
        }
        
        .sidebar.collapsed .sidebar-toggle-btn i {
            margin-right: 0;
        }
        
        /* Menu Item Styles */
        .menu-item {
            transition: all 0.2s ease;
            border-left: 3px solid transparent;
        }
        
        .menu-item:hover {
            background-color: #1e293b;
            border-left-color: #3b82f6;
        }
        
        .menu-item.active {
            background-color: #1e40af;
            border-left-color: #fbbf24;
        }
        
        .menu-item.active .menu-icon {
            color: #fbbf24;
        }
        
        .submenu {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease-out;
        }
        
        .submenu.open {
            max-height: 500px;
            transition: max-height 0.5s ease-in;
        }
        
        .submenu-item {
            transition: all 0.2s ease;
            border-left: 2px solid transparent;
        }
        
        .submenu-item:hover {
            background-color: #2d3748;
            border-left-color: #3b82f6;
            padding-left: 1.5rem;
        }
        
        .submenu-item.active {
            background-color: #2d3748;
            border-left-color: #fbbf24;
        }
        
        /* Notification Styles */
        .notification {
            position: fixed;
            top: 80px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
            max-width: 500px;
            animation: slideIn 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        @keyframes slideIn {
            from { transform: translateX(100%) translateY(-10px); opacity: 0; }
            to { transform: translateX(0) translateY(0); opacity: 1; }
        }
        
        .fade-out {
            animation: fadeOut 0.5s ease-out forwards;
        }
        
        @keyframes fadeOut {
            from { opacity: 1; transform: translateX(0); }
            to { opacity: 0; transform: translateX(20px); }
        }
        
        /* Badge Animations */
        .badge-pulse {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }
        
        /* Dropdown Animations */
        .dropdown-menu {
            transform-origin: top right;
            animation: dropdown 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        @keyframes dropdown {
            from { transform: scale(0.95) translateY(-10px); opacity: 0; }
            to { transform: scale(1) translateY(0); opacity: 1; }
        }
        
        /* Loading Spinner */
        .spinner {
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        
        /* Quick Stats */
        .stat-card {
            transition: all 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }
        
        /* Scrollbar Styling */
        .sidebar-scroll {
            scrollbar-width: thin;
            scrollbar-color: #4a5568 #2d3748;
        }
        
        .sidebar-scroll::-webkit-scrollbar {
            width: 6px;
        }
        
        .sidebar-scroll::-webkit-scrollbar-track {
            background: #2d3748;
        }
        
        .sidebar-scroll::-webkit-scrollbar-thumb {
            background-color: #4a5568;
            border-radius: 3px;
        }
        
        .sidebar-scroll::-webkit-scrollbar-thumb:hover {
            background-color: #718096;
        }
        
        /* Main content shift when sidebar collapses */
        .main-content {
            transition: margin-left 0.3s ease;
            margin-left: 260px;
        }
        
        .main-content.expanded {
            margin-left: 80px;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                position: fixed;
                z-index: 50;
                width: 260px !important;
            }
            .sidebar.active {
                transform: translateX(0);
            }
            .sidebar.collapsed {
                width: 260px !important;
            }
            .sidebar.collapsed .menu-text,
            .sidebar.collapsed .user-info,
            .sidebar.collapsed .quick-stats {
                display: block;
            }
            .main-content {
                margin-left: 0 !important;
            }
            .sidebar-toggle-btn {
                display: none; /* Hide toggle button on mobile */
            }
        }
    </style>
</head>
<body class="bg-gray-50 h-full overflow-hidden">
    <?php if ($isLoggedIn): ?>
    <!-- Global Notification Container -->
    <div id="notificationContainer" class="notification"></div>
    
    <div class="flex h-screen overflow-hidden">
        <!-- Sidebar -->
        <aside id="sidebar" class="sidebar fixed inset-y-0 left-0 z-40 bg-gray-900 text-white lg:static lg:inset-auto flex flex-col sidebar-scroll">
            <!-- Logo Area -->
            <div class="p-4 border-b border-gray-800 flex items-center">
                <div class="logo-icon h-10 w-10 bg-blue-600 rounded-lg flex items-center justify-center">
                    <i class="fas fa-building text-white text-xl"></i>
                </div>
                <div class="logo-text ml-3">
                    <h2 class="text-xl font-bold">SSD</h2>
                    <p class="text-gray-400 text-xs">Enterprise System</p>
                </div>
            </div>
            
            <!-- User Info Quick View -->
            <div class="p-4 border-b border-gray-800 bg-gray-800 bg-opacity-50">
                <div class="flex items-center">
                    <div class="relative">
                        <div class="h-10 w-10 bg-blue-500 rounded-full flex items-center justify-center">
                            <i class="fas fa-user text-white"></i>
                        </div>
                        <span class="absolute bottom-0 right-0 h-3 w-3 bg-green-500 rounded-full border-2 border-gray-900"></span>
                    </div>
                    <div class="user-info ml-3 flex-1">
                        <p class="text-sm font-semibold"><?= htmlspecialchars($user['display_name'] ?? $user['username'] ?? 'Utilisateur') ?></p>
                        <p class="text-xs text-gray-400"><?= htmlspecialchars($user['role_name'] ?? 'Utilisateur') ?></p>
                    </div>
                    <button onclick="toggleUserMenu()" class="text-gray-400 hover:text-white">
                        <i class="fas fa-chevron-down"></i>
                    </button>
                </div>
            </div>
            
            <!-- Quick Stats Mini -->
            <div class="quick-stats grid grid-cols-3 gap-1 p-2 border-b border-gray-800">
                <div class="text-center p-1">
                    <span class="text-xs text-gray-400">Aujourd'hui</span>
                    <p class="font-bold text-blue-400"><?= $quickStats['today_sequences'] ?? 0 ?></p>
                </div>
                <div class="text-center p-1 border-l border-r border-gray-800">
                    <span class="text-xs text-gray-400">Actives</span>
                    <p class="font-bold text-green-400"><?= $quickStats['active_sequences'] ?? 0 ?></p>
                </div>
                <div class="text-center p-1">
                    <span class="text-xs text-gray-400">Arrêts</span>
                    <p class="font-bold text-red-400"><?= $quickStats['stopped_sequences'] ?? 0 ?></p>
                </div>
            </div>
            
            <!-- Toggle Button in Sidebar -->
            <button onclick="toggleSidebarCollapse()" class="sidebar-toggle-btn" id="sidebarToggle">
                <i class="fas fa-chevron-left mr-3" id="toggleIcon"></i>
                <span class="text-sm font-medium">Réduire le menu</span>
            </button>
            
            <!-- Navigation -->
            <nav class="flex-1 overflow-y-auto p-4 sidebar-scroll">
                <ul class="space-y-1">
                    <?php foreach ($navigation as $key => $item): ?>
                        <?php if (isset($item['permission']) && !hasPermission($item['permission'])) continue; ?>
                        
                        <?php if (!isset($item['children'])): ?>
                            <!-- Single Menu Item -->
                            <li>
                                <a href="<?= $item['url'] ?>" 
                                   class="menu-item flex items-center p-3 rounded-lg <?= isActive($item['url']) ? 'active' : 'hover:bg-gray-800' ?>">
                                    <i class="fas <?= $item['icon'] ?> w-6 menu-icon <?= isActive($item['url']) ? 'text-yellow-400' : 'text-gray-400' ?>"></i>
                                    <span class="menu-text ml-3 flex-1"><?= $item['title'] ?></span>
                                    <?php if (isset($item['badge']) && $item['badge'] > 0): ?>
                                        <span class="menu-badge bg-red-500 text-white text-xs rounded-full px-2 py-0.5 badge-pulse">
                                            <?= $item['badge'] ?>
                                        </span>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php else: ?>
                            <!-- Menu Item with Children -->
                            <li>
                                <button onclick="toggleSubmenu('<?= $key ?>')" 
                                        class="menu-item w-full flex items-center p-3 rounded-lg <?= hasActiveChild($item['children']) ? 'active' : 'hover:bg-gray-800' ?>">
                                    <i class="fas <?= $item['icon'] ?> w-6 menu-icon <?= hasActiveChild($item['children']) ? 'text-yellow-400' : 'text-gray-400' ?>"></i>
                                    <span class="menu-text ml-3 flex-1 text-left"><?= $item['title'] ?></span>
                                    <i class="fas fa-chevron-right text-xs transition-transform duration-200" 
                                       id="chevron-<?= $key ?>" 
                                       style="transform: <?= hasActiveChild($item['children']) ? 'rotate(90deg)' : 'rotate(0)' ?>"></i>
                                </button>
                                <ul id="submenu-<?= $key ?>" 
                                    class="submenu ml-4 mt-1 space-y-1 <?= hasActiveChild($item['children']) ? 'open' : '' ?>"
                                    style="<?= hasActiveChild($item['children']) ? 'max-height: 500px;' : '' ?>">
                                    <?php foreach ($item['children'] as $child): ?>
                                        <?php if (isset($child['permission']) && !hasPermission($child['permission'])) continue; ?>
                                        <li>
                                            <a href="<?= $child['url'] ?>" 
                                               class="submenu-item flex items-center p-2 pl-4 rounded-lg <?= isActive($child['url']) ? 'active' : 'hover:bg-gray-800' ?>">
                                                <i class="fas <?= $child['icon'] ?> w-6 text-sm <?= isActive($child['url']) ? 'text-yellow-400' : 'text-gray-500' ?>"></i>
                                                <span class="menu-text ml-2 text-sm"><?= $child['title'] ?></span>
                                                <?php if (isset($child['badge']) && $child['badge'] > 0): ?>
                                                    <span class="menu-badge ml-auto bg-red-500 text-white text-xs rounded-full px-2 py-0.5">
                                                        <?= $child['badge'] ?>
                                                    </span>
                                                <?php endif; ?>
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>
            </nav>
            
            <!-- Bottom Actions -->
            <div class="p-4 border-t border-gray-800">
                <button onclick="toggleDarkMode()" class="w-full flex items-center p-2 rounded-lg hover:bg-gray-800 text-gray-400 hover:text-white">
                    <i class="fas fa-moon w-6"></i>
                    <span class="menu-text ml-3">Mode Sombre</span>
                </button>
                <a href="./logout.php" class="mt-2 w-full flex items-center p-2 rounded-lg hover:bg-gray-800 text-red-400 hover:text-red-300">
                    <i class="fas fa-sign-out-alt w-6"></i>
                    <span class="menu-text ml-3">Déconnexion</span>
                </a>
                <p class="bottom-text text-xs text-gray-600 mt-4 text-center">
                    Version 2.0.0
                </p>
            </div>
        </aside>
        
        <!-- Main Content Area -->
        <div class="flex-1 flex flex-col overflow-hidden main-content" id="mainContent">
            <!-- Top Navigation -->
            <nav class="bg-white shadow-lg sticky top-0 z-30">
                <div class="px-4 sm:px-6 lg:px-8">
                    <div class="flex justify-between h-16">
                        <!-- Left side -->
                        <div class="flex items-center">
                            <!-- Mobile menu button -->
                            <button onclick="toggleMobileSidebar()" class="lg:hidden p-2 rounded-md text-gray-700 hover:bg-gray-100 mr-2">
                                <i class="fas fa-bars"></i>
                            </button>
                            
                            <div class="flex items-center space-x-4">
                                <!-- Page Title -->
                                <h1 class="text-xl font-semibold text-gray-800" id="pageTitle">
                                    <?php
                                    foreach ($navigation as $item) {
                                        if (isset($item['children'])) {
                                            foreach ($item['children'] as $child) {
                                                if (isActive($child['url'])) {
                                                    echo htmlspecialchars($child['title']);
                                                    break 2;
                                                }
                                            }
                                        } elseif (isActive($item['url'])) {
                                            echo htmlspecialchars($item['title']);
                                            break;
                                        }
                                    }
                                    ?>
                                </h1>
                                
                                <!-- Breadcrumb -->
                                <nav class="hidden md:flex" aria-label="Breadcrumb">
                                    <ol class="flex items-center space-x-2 text-sm text-gray-500">
                                        <li><a href="/public/index.php" class="hover:text-blue-600">Accueil</a></li>
                                        <li><i class="fas fa-chevron-right text-xs"></i></li>
                                        <li class="text-gray-700 font-medium" id="breadcrumbCurrent"></li>
                                    </ol>
                                </nav>
                            </div>
                        </div>
                        
                        <!-- Right side actions -->
                        <div class="flex items-center space-x-4">
                            <!-- Search -->
                            <div class="relative hidden md:block">
                                <input type="text" 
                                       placeholder="Rechercher..." 
                                       class="pl-10 pr-4 py-2 border rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 w-64"
                                       id="globalSearch"
                                       onkeyup="handleSearch(this.value)">
                                <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                                <div id="searchResults" class="absolute top-full left-0 w-full bg-white shadow-lg rounded-lg mt-1 hidden max-h-96 overflow-y-auto"></div>
                            </div>
                            
                            <!-- Quick Actions -->
                            <div class="flex items-center space-x-2">
                                <!-- Notifications -->
                                <div class="relative">
                                    <button onclick="toggleNotifications()" class="p-2 hover:bg-gray-100 rounded-lg relative">
                                        <i class="fas fa-bell text-gray-600"></i>
                                        <?php if ($unreadNotifications > 0): ?>
                                        <span class="absolute top-0 right-0 bg-red-500 text-white text-xs rounded-full w-4 h-4 flex items-center justify-center badge-pulse">
                                            <?= min($unreadNotifications, 9) ?>
                                        </span>
                                        <?php endif; ?>
                                    </button>
                                    <div id="notificationsMenu" class="absolute right-0 mt-2 w-80 bg-white rounded-lg shadow-lg z-50 hidden dropdown-menu">
                                        <div class="p-3 border-b border-gray-200 flex justify-between items-center">
                                            <h3 class="font-semibold">Notifications</h3>
                                            <span class="text-xs text-gray-500"><?= count($recentUpdates) ?> nouvelles</span>
                                        </div>
                                        <div class="max-h-96 overflow-y-auto">
                                            <?php if (empty($recentUpdates)): ?>
                                            <div class="p-4 text-center text-gray-500">
                                                <i class="fas fa-bell-slash text-3xl mb-2"></i>
                                                <p>Aucune notification</p>
                                            </div>
                                            <?php else: ?>
                                                <?php foreach ($recentUpdates as $update): ?>
                                                <div class="p-3 hover:bg-gray-50 border-b border-gray-100">
                                                    <div class="flex items-start">
                                                        <i class="fas fa-<?= $update['type'] == 'sequence' ? 'list-alt' : 'clock' ?> text-<?= $update['type'] == 'sequence' ? 'blue' : 'yellow' ?>-500 mr-2 mt-1"></i>
                                                        <div class="flex-1">
                                                            <p class="text-sm"><?= htmlspecialchars($update['message']) ?></p>
                                                            <p class="text-xs text-gray-500 mt-1">
                                                                <i class="far fa-clock mr-1"></i>
                                                                <?= date('H:i', strtotime($update['created_at'])) ?>
                                                            </p>
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>
                                        <div class="p-2 border-t border-gray-200">
                                            <a href="/public/notifications.php" class="block text-center text-sm text-blue-600 hover:text-blue-800">
                                                Voir toutes les notifications
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Help -->
                                <button onclick="toggleHelp()" class="p-2 hover:bg-gray-100 rounded-lg">
                                    <i class="fas fa-question-circle text-gray-600"></i>
                                </button>
                                
                                <!-- Fullscreen -->
                                <button onclick="toggleFullscreen()" class="p-2 hover:bg-gray-100 rounded-lg hidden md:block">
                                    <i class="fas fa-expand text-gray-600"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </nav>
            
            <!-- Main Content with Dynamic Loading -->
            <main class="flex-1 overflow-y-auto p-6 bg-gray-50" id="mainContent">
                <!-- Quick Stats Cards -->
                <?php if ($currentPage === 'index.php'): ?>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
                    <div class="stat-card bg-gradient-to-br from-blue-500 to-blue-600 rounded-lg p-6 text-white">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-blue-100 text-sm">Séquences Aujourd'hui</p>
                                <p class="text-3xl font-bold"><?= $quickStats['today_sequences'] ?? 0 ?></p>
                            </div>
                            <div class="bg-blue-400 bg-opacity-30 p-3 rounded-lg">
                                <i class="fas fa-calendar-day text-2xl"></i>
                            </div>
                        </div>
                        <div class="mt-4 text-blue-100 text-sm">
                            <i class="fas fa-arrow-up mr-1"></i> +12% vs hier
                        </div>
                    </div>
                    
                    <div class="stat-card bg-gradient-to-br from-green-500 to-green-600 rounded-lg p-6 text-white">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-green-100 text-sm">Séquences Actives</p>
                                <p class="text-3xl font-bold"><?= $quickStats['active_sequences'] ?? 0 ?></p>
                            </div>
                            <div class="bg-green-400 bg-opacity-30 p-3 rounded-lg">
                                <i class="fas fa-play-circle text-2xl"></i>
                            </div>
                        </div>
                        <div class="mt-4 text-green-100 text-sm">
                            <i class="fas fa-clock mr-1"></i> En cours de production
                        </div>
                    </div>
                    
                    <div class="stat-card bg-gradient-to-br from-yellow-500 to-yellow-600 rounded-lg p-6 text-white">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-yellow-100 text-sm">En Attente</p>
                                <p class="text-3xl font-bold"><?= $pendingCount ?></p>
                            </div>
                            <div class="bg-yellow-400 bg-opacity-30 p-3 rounded-lg">
                                <i class="fas fa-clock text-2xl"></i>
                            </div>
                        </div>
                        <div class="mt-4 text-yellow-100 text-sm">
                            <i class="fas fa-hourglass-half mr-1"></i> Approbations requises
                        </div>
                    </div>
                    
                    <div class="stat-card bg-gradient-to-br from-purple-500 to-purple-600 rounded-lg p-6 text-white">
                        <div class="flex justify-between items-start">
                            <div>
                                <p class="text-purple-100 text-sm">Clients Actifs</p>
                                <p class="text-3xl font-bold"><?= $quickStats['active_clients'] ?? 0 ?></p>
                            </div>
                            <div class="bg-purple-400 bg-opacity-30 p-3 rounded-lg">
                                <i class="fas fa-users text-2xl"></i>
                            </div>
                        </div>
                        <div class="mt-4 text-purple-100 text-sm">
                            <i class="fas fa-chart-line mr-1"></i> +5 ce mois
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Page Content -->
                <?php 
                $page = basename($_SERVER['PHP_SELF']);
                if ($page === 'index.php') {
                    include 'dashboard.php';
                } else if (file_exists($page)) {
                    include $page;
                } else {
                    echo '<div class="bg-white rounded-lg shadow-lg p-12 text-center">
                        <i class="fas fa-rocket text-6xl text-blue-500 mb-4"></i>
                        <h2 class="text-2xl font-bold text-gray-900 mb-2">Bienvenue sur SSD Enterprise</h2>
                        <p class="text-gray-600 mb-6">Sélectionnez une option dans le menu latéral pour commencer</p>
                    </div>';
                }
                ?>
            </main>
        </div>
    </div>
    
    <!-- Mobile Sidebar Overlay -->
    <div id="sidebarOverlay" class="overlay fixed inset-0 z-30 bg-black bg-opacity-50 lg:hidden hidden" onclick="toggleMobileSidebar()"></div>
    
    <!-- Help Modal -->
    <div id="helpModal" class="fixed inset-0 z-50 hidden">
        <div class="absolute inset-0 bg-black bg-opacity-50" onclick="toggleHelp()"></div>
        <div class="absolute top-1/2 left-1/2 transform -translate-x-1/2 -translate-y-1/2 bg-white rounded-lg shadow-xl w-96">
            <div class="p-4 border-b border-gray-200 flex justify-between items-center">
                <h3 class="text-lg font-semibold">Aide & Support</h3>
                <button onclick="toggleHelp()" class="text-gray-500 hover:text-gray-700">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="p-4">
                <p class="text-gray-600 mb-4">Comment pouvons-nous vous aider?</p>
                <div class="space-y-2">
                    <a href="/public/help/documentation.php" class="block p-2 hover:bg-gray-50 rounded">
                        <i class="fas fa-book text-blue-500 mr-2"></i> Documentation
                    </a>
                    <a href="/public/help/faq.php" class="block p-2 hover:bg-gray-50 rounded">
                        <i class="fas fa-question-circle text-green-500 mr-2"></i> FAQ
                    </a>
                    <a href="/public/help/contact.php" class="block p-2 hover:bg-gray-50 rounded">
                        <i class="fas fa-envelope text-purple-500 mr-2"></i> Contacter le Support
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <?php else: ?>
    <!-- Public content -->
    <main class="min-h-screen bg-gray-50">
        <?php 
        $publicPages = ['login.php', 'register.php', 'reset-password.php'];
        if (in_array($currentPage, $publicPages)) {
            include $currentPage;
        } else {
            header('Location: login.php');
            exit;
        }
        ?>
    </main>
    <?php endif; ?>
    
    <script>
    // Global notification function
    function showNotification(message, type = 'success', duration = 5000) {
        const container = document.getElementById('notificationContainer');
        if (!container) return;
        
        const notificationId = 'notif-' + Date.now() + '-' + Math.random().toString(36).substr(2, 9);
        
        let bgColor, borderColor, textColor, icon;
        switch(type) {
            case 'success':
                bgColor = 'bg-green-100';
                borderColor = 'border-green-500';
                textColor = 'text-green-800';
                icon = 'check-circle';
                break;
            case 'warning':
                bgColor = 'bg-yellow-100';
                borderColor = 'border-yellow-500';
                textColor = 'text-yellow-800';
                icon = 'exclamation-triangle';
                break;
            case 'error':
                bgColor = 'bg-red-100';
                borderColor = 'border-red-500';
                textColor = 'text-red-800';
                icon = 'exclamation-circle';
                break;
            case 'info':
                bgColor = 'bg-blue-100';
                borderColor = 'border-blue-500';
                textColor = 'text-blue-800';
                icon = 'info-circle';
                break;
        }
        
        const notification = document.createElement('div');
        notification.id = notificationId;
        notification.className = `mb-4 p-4 rounded-lg shadow-lg border-l-4 ${borderColor} ${bgColor} ${textColor}`;
        notification.innerHTML = `
            <div class="flex items-start">
                <i class="fas fa-${icon} mr-3 mt-0.5"></i>
                <div class="flex-1">
                    <p class="font-medium">${message}</p>
                </div>
                <button onclick="document.getElementById('${notificationId}').remove()" 
                        class="ml-3 text-gray-500 hover:text-gray-700">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        `;
        
        container.insertBefore(notification, container.firstChild);
        
        if (duration > 0) {
            setTimeout(() => {
                const elem = document.getElementById(notificationId);
                if (elem) {
                    elem.classList.add('fade-out');
                    setTimeout(() => {
                        if (elem && elem.parentNode) elem.remove();
                    }, 500);
                }
            }, duration);
        }
        
        return notificationId;
    }

    // Sidebar collapse state
    let sidebarCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
    
    function toggleSidebarCollapse() {
        const sidebar = document.getElementById('sidebar');
        const mainContent = document.getElementById('mainContent');
        const toggleIcon = document.getElementById('toggleIcon');
        const sidebarToggle = document.getElementById('sidebarToggle');
        const toggleText = sidebarToggle.querySelector('span');
        
        sidebarCollapsed = !sidebarCollapsed;
        localStorage.setItem('sidebarCollapsed', sidebarCollapsed);
        
        if (sidebarCollapsed) {
            sidebar.classList.add('collapsed');
            mainContent.classList.add('expanded');
            toggleIcon.classList.remove('fa-chevron-left');
            toggleIcon.classList.add('fa-chevron-right');
            toggleText.textContent = 'Développer';
            sidebarToggle.classList.add('collapsed');
        } else {
            sidebar.classList.remove('collapsed');
            mainContent.classList.remove('expanded');
            toggleIcon.classList.remove('fa-chevron-right');
            toggleIcon.classList.add('fa-chevron-left');
            toggleText.textContent = 'Réduire le menu';
            sidebarToggle.classList.remove('collapsed');
        }
    }
    
    // Initialize sidebar state
    if (sidebarCollapsed) {
        document.getElementById('sidebar')?.classList.add('collapsed');
        document.getElementById('mainContent')?.classList.add('expanded');
        const toggleIcon = document.getElementById('toggleIcon');
        const sidebarToggle = document.getElementById('sidebarToggle');
        const toggleText = sidebarToggle.querySelector('span');
        
        if (toggleIcon) {
            toggleIcon.classList.remove('fa-chevron-left');
            toggleIcon.classList.add('fa-chevron-right');
        }
        if (toggleText) {
            toggleText.textContent = 'Développer';
        }
        if (sidebarToggle) {
            sidebarToggle.classList.add('collapsed');
        }
    }
    
    // Toggle mobile sidebar
    function toggleMobileSidebar() {
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        sidebar.classList.toggle('active');
        overlay.classList.toggle('hidden');
    }
    
    // Toggle submenu
    function toggleSubmenu(key) {
        // Don't toggle if sidebar is collapsed
        if (sidebarCollapsed) return;
        
        const submenu = document.getElementById(`submenu-${key}`);
        const chevron = document.getElementById(`chevron-${key}`);
        
        if (submenu.classList.contains('open')) {
            submenu.classList.remove('open');
            submenu.style.maxHeight = null;
            chevron.style.transform = 'rotate(0deg)';
        } else {
            submenu.classList.add('open');
            submenu.style.maxHeight = submenu.scrollHeight + 'px';
            chevron.style.transform = 'rotate(90deg)';
        }
    }
    
    // Toggle user menu
    function toggleUserMenu() {
        const menu = document.getElementById('userMenu');
        if (menu) {
            menu.classList.toggle('hidden');
        } else {
            createUserMenu();
        }
    }
    
    function createUserMenu() {
        const menu = document.createElement('div');
        menu.id = 'userMenu';
        menu.className = 'absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg z-50 dropdown-menu';
        menu.innerHTML = `
            <a href="/public/my-profile.php" class="block px-4 py-2 hover:bg-gray-100">
                <i class="fas fa-user mr-2"></i> Mon Profil
            </a>
            <a href="/public/notifications.php" class="block px-4 py-2 hover:bg-gray-100">
                <i class="fas fa-bell mr-2"></i> Notifications
                <?php if ($unreadNotifications > 0): ?>
                <span class="float-right bg-red-500 text-white text-xs rounded-full px-2 py-0.5">
                    <?= $unreadNotifications ?>
                </span>
                <?php endif; ?>
            </a>
            <a href="/public/system-settings.php" class="block px-4 py-2 hover:bg-gray-100">
                <i class="fas fa-cog mr-2"></i> Paramètres
            </a>
            <hr class="my-1">
            <a href="/logout.php" class="block px-4 py-2 text-red-600 hover:bg-gray-100">
                <i class="fas fa-sign-out-alt mr-2"></i> Déconnexion
            </a>
        `;
        
        document.querySelector('.relative').appendChild(menu);
    }
    
    // Toggle notifications menu
    function toggleNotifications() {
        const menu = document.getElementById('notificationsMenu');
        menu.classList.toggle('hidden');
    }
    
    // Toggle help modal
    function toggleHelp() {
        const modal = document.getElementById('helpModal');
        modal.classList.toggle('hidden');
    }
    
    // Toggle fullscreen
    function toggleFullscreen() {
        if (!document.fullscreenElement) {
            document.documentElement.requestFullscreen();
        } else {
            if (document.exitFullscreen) {
                document.exitFullscreen();
            }
        }
    }
    
    // Toggle dark mode
    function toggleDarkMode() {
        showNotification('Mode sombre disponible dans la version pro', 'info');
    }
    
    // Global search handler
    let searchTimeout;
    function handleSearch(query) {
        clearTimeout(searchTimeout);
        const resultsDiv = document.getElementById('searchResults');
        
        if (query.length < 2) {
            resultsDiv.classList.add('hidden');
            return;
        }
        
        searchTimeout = setTimeout(() => {
            resultsDiv.innerHTML = '<div class="p-2 text-center"><i class="fas fa-spinner spinner mr-2"></i>Recherche...</div>';
            resultsDiv.classList.remove('hidden');
            
            setTimeout(() => {
                resultsDiv.innerHTML = `
                    <div class="p-2 border-b hover:bg-gray-50 cursor-pointer">
                        <p class="text-sm font-medium">Sequence PROD-2024-001</p>
                        <p class="text-xs text-gray-500">Client: ABC Corp</p>
                    </div>
                    <div class="p-2 border-b hover:bg-gray-50 cursor-pointer">
                        <p class="text-sm font-medium">Client: XYZ Industries</p>
                        <p class="text-xs text-gray-500">Site: Paris</p>
                    </div>
                    <div class="p-2 hover:bg-gray-50 cursor-pointer">
                        <p class="text-sm font-medium">Décortiqueur: Jean Dupont</p>
                        <p class="text-xs text-gray-500">Code: JD001</p>
                    </div>
                `;
            }, 500);
        }, 300);
    }
    
    // Close menus when clicking outside
    document.addEventListener('click', function(event) {
        const userMenu = document.getElementById('userMenu');
        const userButton = document.querySelector('[onclick="toggleUserMenu()"]');
        
        if (userMenu && userButton && !userMenu.contains(event.target) && !userButton.contains(event.target)) {
            userMenu.classList.add('hidden');
        }
        
        const notifMenu = document.getElementById('notificationsMenu');
        const notifButton = document.querySelector('[onclick="toggleNotifications()"]');
        
        if (notifMenu && notifButton && !notifMenu.contains(event.target) && !notifButton.contains(event.target)) {
            notifMenu.classList.add('hidden');
        }
    });
    
    // Handle escape key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            document.getElementById('userMenu')?.classList.add('hidden');
            document.getElementById('notificationsMenu')?.classList.add('hidden');
            document.getElementById('helpModal')?.classList.add('hidden');
            
            if (window.innerWidth <= 768) {
                document.getElementById('sidebar')?.classList.remove('active');
                document.getElementById('sidebarOverlay')?.classList.add('hidden');
            }
        }
    });
    
    // Handle window resize
    window.addEventListener('resize', function() {
        if (window.innerWidth > 768) {
            document.getElementById('sidebar')?.classList.remove('active');
            document.getElementById('sidebarOverlay')?.classList.add('hidden');
        } else {
            // On mobile, remove collapsed class for better UX
            if (sidebarCollapsed) {
                document.getElementById('sidebar')?.classList.remove('collapsed');
                document.getElementById('mainContent')?.classList.remove('expanded');
            }
        }
    });
    
    // Check for URL parameters on page load
    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        
        if (urlParams.get('updated')) {
            showNotification('✓ Mise à jour effectuée avec succès!', 'success');
        }
        if (urlParams.get('created')) {
            showNotification('✓ Création effectuée avec succès!', 'success');
        }
        if (urlParams.get('deleted')) {
            showNotification('✓ Suppression effectuée avec succès!', 'success');
        }
        if (urlParams.get('approved')) {
            showNotification('✓ Demande approuvée avec succès!', 'success');
        }
        if (urlParams.get('rejected')) {
            showNotification('✗ Demande rejetée', 'error');
        }
        if (urlParams.get('error')) {
            showNotification('✗ ' + decodeURIComponent(urlParams.get('error')), 'error');
        }
        
        // Update breadcrumb
        updateBreadcrumb();
    });
    
    // Update breadcrumb based on current page
    function updateBreadcrumb() {
        const breadcrumb = document.getElementById('breadcrumbCurrent');
        const pageTitle = document.getElementById('pageTitle');
        if (breadcrumb && pageTitle) {
            breadcrumb.textContent = pageTitle.textContent;
        }
    }
    
    // Periodic notification check
    setInterval(() => {
        console.log('Checking for new notifications...');
    }, 30000);
    </script>
</body>
</html>