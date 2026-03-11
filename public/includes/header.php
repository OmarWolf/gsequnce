<?php
/**
 * SSD Enterprise Header Component
 * Version: 2.1.0
 * Last Updated: 2024
 */

// Prevent direct access
if (!defined('SSD_ACCESS')) {
    define('SSD_ACCESS', true);
}

// Load configuration if not already loaded
if (!defined('APP_VERSION')) {
    $configPath = dirname(__DIR__, 2) . '/config/app.php';
    if (file_exists($configPath)) {
        require_once $configPath;
    }
}

// Get notification count with caching
$notificationCount = 0;
$cachedNotifications = $_SESSION['notification_cache'] ?? null;
$cacheTime = $_SESSION['notification_cache_time'] ?? 0;

// Only fetch if database is available and user is logged in
if (isset($db) && isset($userId) && $userId > 0) {
    // Check if cache is still valid (5 minutes)
    if ($cachedNotifications !== null && (time() - $cacheTime) < 300) {
        $notificationCount = $cachedNotifications;
    } else {
        try {
            $stmt = $db->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
            $stmt->execute([$userId]);
            $result = $stmt->fetch();
            $notificationCount = $result['count'] ?? 0;
            
            // Update cache
            $_SESSION['notification_cache'] = $notificationCount;
            $_SESSION['notification_cache_time'] = time();
        } catch (Exception $e) {
            error_log("Notification count error: " . $e->getMessage());
            $notificationCount = 0;
        }
    }
}

// Get current year for copyright
$currentYear = date('Y');

// Define asset version for cache busting
if (!defined('ASSET_VERSION')) {
    define('ASSET_VERSION', '2.1.0');
}

// Page title
$pageTitle = $pageTitle ?? 'Dashboard';
$pageDescription = $pageDescription ?? 'SSD Enterprise Production Management System';
?>
<!DOCTYPE html>
<html lang="fr" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.5">
    <meta name="description" content="<?= htmlspecialchars($pageDescription) ?>">
    <meta name="theme-color" content="#6366F1" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#1F2937" media="(prefers-color-scheme: dark)">
    <meta name="author" content="SSD Enterprise">
    <meta name="robots" content="noindex, nofollow">
    
    <!-- Security Headers -->
    <meta http-equiv="X-Content-Type-Options" content="nosniff">
    <meta http-equiv="X-Frame-Options" content="DENY">
    <meta http-equiv="X-XSS-Protection" content="1; mode=block">
    
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="/public/assets/images/logo.svg?v=<?= ASSET_VERSION ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="/public/assets/images/favicon-32x32.png?v=<?= ASSET_VERSION ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="/public/assets/images/favicon-16x16.png?v=<?= ASSET_VERSION ?>">
    <link rel="apple-touch-icon" href="/public/assets/images/apple-touch-icon.png?v=<?= ASSET_VERSION ?>">
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com" crossorigin>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" 
          integrity="sha512-iecdLmaskl7CVkqkXNQ/ZH/XLlvWZOJyj7Yy7tcenmpD1ypASozpmT/E0iPtmFIB46ZmdtAc9eNBvH0H/ZpiBw==" 
          crossorigin="anonymous" 
          referrerpolicy="no-referrer">
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- Custom Styles -->
    <style>
        :root {
            --primary-500: #3b82f6;
            --primary-600: #2563eb;
            --primary-700: #1d4ed8;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;
            --sidebar-width: 256px;
            --sidebar-collapsed-width: 80px;
            --header-height: 64px;
            --transition-speed: 0.3s;
        }
        
        * {
            font-family: 'Inter', sans-serif;
        }
        
        body {
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        
        .sidebar {
            transition: all var(--transition-speed) cubic-bezier(0.4, 0, 0.2, 1);
            width: var(--sidebar-width);
        }
        
        .sidebar.collapsed {
            width: var(--sidebar-collapsed-width);
        }
        
        .sidebar.collapsed .nav-text,
        .sidebar.collapsed .logo-text,
        .sidebar.collapsed .user-info {
            opacity: 0;
            visibility: hidden;
        }
        
        .main-content {
            transition: margin-left var(--transition-speed) cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        
        ::-webkit-scrollbar-track {
            background: var(--gray-100);
        }
        
        ::-webkit-scrollbar-thumb {
            background: var(--gray-400);
            border-radius: 4px;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: var(--gray-500);
        }
        
        /* Loading spinner */
        .loading-spinner {
            border: 3px solid var(--gray-200);
            border-top: 3px solid var(--primary-500);
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Focus styles */
        *:focus-visible {
            outline: 2px solid var(--primary-500);
            outline-offset: 2px;
        }
        
        /* Reduced motion */
        @media (prefers-reduced-motion: reduce) {
            * {
                animation-duration: 0.01ms !important;
                transition-duration: 0.01ms !important;
            }
        }
        
        /* Dark mode */
        .dark {
            --bg-primary: var(--gray-900);
            --bg-secondary: var(--gray-800);
        }
        
        body.dark {
            background-color: var(--gray-900);
            color: var(--gray-50);
        }
        
        [x-cloak] { display: none !important; }
    </style>
    
    <title><?= htmlspecialchars($pageTitle) ?> - SSD Enterprise</title>
</head>
<body class="bg-gray-50 text-gray-900 antialiased">
    <!-- Skip to main content -->
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 bg-blue-600 text-white px-4 py-2 rounded-lg z-[100]">
        Skip to main content
    </a>

