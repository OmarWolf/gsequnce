<?php
// public/stop_analysis.php
// Enhanced Stop Analysis & Reporting System - FIXED VERSION

namespace SSD\Public;

use SSD\Config\Auth;
use SSD\Config\Database;
use SSD\Services\StopAnalysisService;
use SSD\Repositories\StopRepository;
use SSD\Repositories\SiteRepository;
use SSD\Repositories\SequenceRepository;

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

// Debug log function
function debug_log($message, $data = null) {
    $log = date('Y-m-d H:i:s') . " - " . $message;
    if ($data !== null) {
        $log .= ": " . print_r($data, true);
    }
    error_log($log);
    file_put_contents(__DIR__ . '/../debug.log', $log . "\n", FILE_APPEND);
}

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

session_start();

// Check authentication
$auth = new Auth();
if (!$auth->isLoggedIn()) {
    header('Location: login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

// Check permissions
if (!$auth->hasPermission('STOP_ANALYZE')) {
    echo '<div class="p-8 text-center">
        <div class="text-red-600 text-xl mb-4">Access Denied</div>
        <p class="text-gray-600 mb-6">You don\'t have permission to view stop analysis.</p>
        <a href="dashboard.php" class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors inline-flex items-center">
            <i class="fas fa-tachometer-alt mr-2"></i> Return to Dashboard
        </a>
    </div>';
    exit;
}

// Get database connection
try {
    $db = Database::getInstance()->getConnection();
    debug_log("Database connection", "OK");
} catch (\Exception $e) {
    debug_log("Database connection error", $e->getMessage());
    die("Database connection failed: " . $e->getMessage());
}

$userId = $_SESSION['user_id'] ?? 0;

// Initialize repositories and services
$stopRepository = new StopRepository($db);
$siteRepository = new SiteRepository($db);
$sequenceRepository = new SequenceRepository($db);
$stopAnalysisService = new StopAnalysisService($stopRepository);

// Handle AJAX requests
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && 
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    handleAjaxRequest($stopAnalysisService, $auth, $userId);
    exit;
}

// Handle export requests
if (isset($_GET['export'])) {
    handleExportRequest($stopAnalysisService, $auth, $userId);
    exit;
}

// Get filter parameters with validation
$filters = [
    'date_from' => $_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days')),
    'date_to' => $_GET['date_to'] ?? date('Y-m-d'),
    'site_id' => isset($_GET['site_id']) && is_numeric($_GET['site_id']) ? (int)$_GET['site_id'] : null,
    'stop_cause' => $_GET['stop_cause'] ?? null,
    'nature_arret' => $_GET['nature_arret'] ?? null,
    'sequence_id' => isset($_GET['sequence_id']) && is_numeric($_GET['sequence_id']) ? (int)$_GET['sequence_id'] : null,
    'machine_id' => isset($_GET['machine_id']) && is_numeric($_GET['machine_id']) ? (int)$_GET['machine_id'] : null,
    'operator_id' => isset($_GET['operator_id']) && is_numeric($_GET['operator_id']) ? (int)$_GET['operator_id'] : null,
    'duration_min' => isset($_GET['duration_min']) && is_numeric($_GET['duration_min']) ? (float)$_GET['duration_min'] : null,
    'duration_max' => isset($_GET['duration_max']) && is_numeric($_GET['duration_max']) ? (float)$_GET['duration_max'] : null,
    'status' => $_GET['status'] ?? null,
];

debug_log("Filters applied", $filters);

// Get data from service
try {
    $data = $stopAnalysisService->getAnalysisData($filters);
    debug_log("Data retrieved", [
        'summary_keys' => array_keys($data['summary'] ?? []),
        'by_cause_count' => count($data['by_cause'] ?? []),
        'by_nature_count' => count($data['by_nature'] ?? []),
        'detailed_count' => count($data['detailed'] ?? [])
    ]);
} catch (\Exception $e) {
    debug_log("Error getting analysis data", $e->getMessage());
    $data = [
        'summary' => ['total_hours' => 0, 'total_stops' => 0, 'avg_duration' => 0],
        'by_cause' => [],
        'by_nature' => [],
        'by_day' => [],
        'by_site' => [],
        'by_machine' => [],
        'detailed' => []
    ];
}

// Extract data
$summaryStats = $data['summary'] ?? [];
$stopsByCause = $data['by_cause'] ?? [];
$stopsByNature = $data['by_nature'] ?? [];
$stopsByDay = $data['by_day'] ?? [];
$stopsBySite = $data['by_site'] ?? [];
$stopsByMachine = $data['by_machine'] ?? [];
$detailedStops = $data['detailed'] ?? [];

// Get performance metrics and cost impact
try {
    $performanceMetrics = $stopAnalysisService->getPerformanceMetrics($filters);
    $costImpact = $stopAnalysisService->calculateCostImpact($filters);
} catch (\Exception $e) {
    debug_log("Error getting metrics", $e->getMessage());
    $performanceMetrics = ['mtbf' => 0, 'mttr' => 0];
    $costImpact = ['direct_cost' => 0, 'opportunity_cost' => 0, 'total_cost' => 0];
}

// Get sites for filter
$sites = $siteRepository->getAllActive();

// Get unread notification count
$notificationCount = 0;
try {
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$userId]);
    $notificationCount = (int)($stmt->fetch()['count'] ?? 0);
} catch (\Exception $e) {
    $notificationCount = 0;
}

// Get saved filters for user
$savedFilters = getUserSavedFilters($userId, $db);

// Get available machines for selected site
$machines = [];
if ($filters['site_id']) {
    $machines = $siteRepository->getMachines($filters['site_id']);
}

// Stop cause configuration
$stopCauseConfig = [
    'TECHNICAL' => ['label' => 'Problème technique', 'icon' => 'fa-cog', 'color' => 'red', 'priority' => 'high'],
    'MATERIAL' => ['label' => 'Manque de matériel', 'icon' => 'fa-box', 'color' => 'orange', 'priority' => 'high'],
    'HUMAN' => ['label' => 'Erreur humaine', 'icon' => 'fa-user', 'color' => 'yellow', 'priority' => 'medium'],
    'QUALITY' => ['label' => 'Contrôle qualité', 'icon' => 'fa-check-double', 'color' => 'blue', 'priority' => 'medium'],
    'PLANNING' => ['label' => 'Problème de planning', 'icon' => 'fa-calendar', 'color' => 'purple', 'priority' => 'medium'],
    'EXTERNAL' => ['label' => 'Cause externe', 'icon' => 'fa-globe', 'color' => 'indigo', 'priority' => 'low'],
    'SAFETY' => ['label' => 'Sécurité', 'icon' => 'fa-shield', 'color' => 'pink', 'priority' => 'critical'],
    'MAINTENANCE' => ['label' => 'Maintenance', 'icon' => 'fa-tools', 'color' => 'gray', 'priority' => 'low'],
    'ENERGY' => ['label' => 'Coupure énergie', 'icon' => 'fa-bolt', 'color' => 'yellow', 'priority' => 'high'],
    'TOOLING' => ['label' => 'Problème outillage', 'icon' => 'fa-hammer', 'color' => 'cyan', 'priority' => 'medium'],
    'OTHER' => ['label' => 'Autre', 'icon' => 'fa-question-circle', 'color' => 'gray', 'priority' => 'low']
];

// Nature d'arrêt configuration
$natureArretConfig = [
    'MAINTENANCE' => ['label' => 'Maintenance préventive', 'icon' => 'fa-tools', 'color' => 'blue'],
    'BREAKDOWN' => ['label' => 'Panne', 'icon' => 'fa-exclamation-triangle', 'color' => 'red'],
    'SETUP' => ['label' => 'Réglage/Changement de série', 'icon' => 'fa-cog', 'color' => 'yellow'],
    'CLEANING' => ['label' => 'Nettoyage', 'icon' => 'fa-broom', 'color' => 'green'],
    'QUALITY' => ['label' => 'Contrôle qualité', 'icon' => 'fa-check', 'color' => 'blue'],
    'SUPPLY' => ['label' => 'Attente approvisionnement', 'icon' => 'fa-truck', 'color' => 'orange'],
    'OPERATOR' => ['label' => 'Absence opérateur', 'icon' => 'fa-user-slash', 'color' => 'purple'],
    'MEETING' => ['label' => 'Réunion', 'icon' => 'fa-users', 'color' => 'indigo'],
    'BREAK' => ['label' => 'Pause', 'icon' => 'fa-coffee', 'color' => 'teal'],
    'TRAINING' => ['label' => 'Formation', 'icon' => 'fa-graduation-cap', 'color' => 'pink'],
    'OTHER' => ['label' => 'Autre', 'icon' => 'fa-question-circle', 'color' => 'gray']
];

/**
 * Handle AJAX Requests
 */
function handleAjaxRequest($service, $auth, $userId) {
    header('Content-Type: application/json');
    
    try {
        $action = $_POST['action'] ?? $_GET['action'] ?? '';
        
        switch ($action) {
            case 'get_stop_details':
                $stopId = (int)($_POST['stop_id'] ?? 0);
                if (!$stopId) {
                    throw new \Exception('Invalid stop ID');
                }
                $data = $service->getStopDetails($stopId);
                echo json_encode(['success' => true, 'data' => $data]);
                break;
                
            case 'resolve_stop':
                if (!$auth->hasPermission('STOP_RESOLVE')) {
                    throw new \Exception('Permission denied');
                }
                $stopId = (int)($_POST['stop_id'] ?? 0);
                $resolution = $_POST['resolution'] ?? '';
                
                if (!$stopId || !$resolution) {
                    throw new \Exception('Missing required fields');
                }
                
                $result = $service->resolveStop($stopId, $resolution, $userId);
                echo json_encode([
                    'success' => $result,
                    'message' => $result ? 'Stop resolved successfully' : 'Failed to resolve stop'
                ]);
                break;
                
            case 'save_filter':
                $filterName = $_POST['filter_name'] ?? '';
                $filterData = $_POST['filters'] ?? '';
                
                if (!$filterName || !$filterData) {
                    throw new \Exception('Missing filter information');
                }
                
                $result = saveUserFilter($userId, $filterName, json_decode($filterData, true));
                echo json_encode(['success' => $result]);
                break;
                
            case 'export_chart':
                $chartType = $_POST['chart_type'] ?? '';
                $format = $_POST['format'] ?? 'png';
                echo json_encode(['success' => true, 'message' => 'Export started']);
                break;
                
            default:
                throw new \Exception('Invalid action');
        }
    } catch (\Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

/**
 * Handle Export Requests
 */
function handleExportRequest($service, $auth, $userId) {
    try {
        if (!$auth->hasPermission('EXPORT_DATA')) {
            throw new \Exception('Export permission denied');
        }
        
        $type = $_GET['export'] ?? '';
        $format = $_GET['format'] ?? 'csv';
        
        // Build filters from request
        $filters = [
            'date_from' => $_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days')),
            'date_to' => $_GET['date_to'] ?? date('Y-m-d'),
            'site_id' => $_GET['site_id'] ?? null,
            'stop_cause' => $_GET['stop_cause'] ?? null,
            'nature_arret' => $_GET['nature_arret'] ?? null,
        ];
        
        switch ($type) {
            case 'stops':
                $data = $service->getDetailedStops($filters, null, 10000, 0);
                exportToCSV($data, 'production_stops_' . date('Y-m-d'));
                break;
                
            case 'analysis':
                $data = $service->getAnalysisData($filters);
                exportToJSON($data, 'stop_analysis_' . date('Y-m-d'));
                break;
                
            default:
                throw new \Exception('Invalid export type');
        }
    } catch (\Exception $e) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit;
}

/**
 * Export data to CSV
 */
function exportToCSV($data, $filename) {
    if (empty($data)) {
        $data = [['message' => 'No data available']];
    }
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // Add UTF-8 BOM for Excel
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // Add headers
    fputcsv($output, array_keys($data[0]));
    
    // Add data
    foreach ($data as $row) {
        fputcsv($output, $row);
    }
    
    fclose($output);
    exit;
}

/**
 * Export data to JSON
 */
function exportToJSON($data, $filename) {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.json"');
    
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Get user preferences
 */
function getUserPreferences($userId, $db) {
    try {
        $stmt = $db->prepare("SELECT preferences FROM user_preferences WHERE user_id = ?");
        $stmt->execute([$userId]);
        $preferences = $stmt->fetchColumn();
        
        if ($preferences) {
            return json_decode($preferences, true);
        }
    } catch (\Exception $e) {
        debug_log("Error getting user preferences", $e->getMessage());
    }
    
    // Store preferences in session as fallback
    if (isset($_SESSION['user_preferences'])) {
        return $_SESSION['user_preferences'];
    }
    
    return [
        'theme' => 'light',
        'default_date_range' => '30d',
        'items_per_page' => 20,
        'chart_type' => 'pie'
    ];
}

/**
 * Save user filter
 */
function saveUserFilter($userId, $filterName, $filterData) {
    global $db;
    
    try {
        $stmt = $db->prepare("
            INSERT INTO saved_filters (user_id, filter_name, filter_data, created_at)
            VALUES (?, ?, ?, NOW())
        ");
        return $stmt->execute([$userId, $filterName, json_encode($filterData)]);
    } catch (\Exception $e) {
        debug_log("Error saving filter", $e->getMessage());
        return false;
    }
}

/**
 * Get user saved filters
 */
function getUserSavedFilters($userId, $db) {
    try {
        $stmt = $db->prepare("
            SELECT filter_id, filter_name, filter_data, created_at
            FROM saved_filters
            WHERE user_id = ?
            ORDER BY created_at DESC
            LIMIT 10
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\Exception $e) {
        debug_log("Error getting saved filters", $e->getMessage());
        return [];
    }
}

// Generate CSRF token if not exists
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// Get user preferences
$userPreferences = getUserPreferences($userId, $db);
$theme = $userPreferences['theme'] ?? 'light';
?>
<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($theme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.5, user-scalable=yes">
    <meta name="description" content="Analyse des arrêts de production - SSD Enterprise">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken) ?>">
    
    <title>Stop Analysis - SSD Enterprise</title>
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    
    <!-- Moment.js -->
    <script src="https://cdn.jsdelivr.net/npm/moment@2.29.4/moment.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/moment@2.29.4/locale/fr.js"></script>
    
    <!-- Flatpickr for date picker -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/fr.js"></script>
    
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <style>
        /* Custom styles */
        .sidebar {
            transition: all 0.3s ease;
        }
        .sidebar.collapsed {
            width: 80px;
        }
        .sidebar.collapsed .nav-text,
        .sidebar.collapsed .logo-text,
        .sidebar.collapsed .user-info {
            display: none;
        }
        .main-content {
            transition: margin-left 0.3s ease;
        }
        
        /* Dark mode */
        [data-theme="dark"] body {
            background-color: #111827;
            color: #f3f4f6;
        }
        
        /* Animations */
        @keyframes slideIn {
            from { transform: translateY(20px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .animate-slide-in {
            animation: slideIn 0.3s ease-out;
        }
        
        /* KPI Card hover */
        .kpi-card {
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(0,0,0,0.1);
        }
        
        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        ::-webkit-scrollbar-track {
            background: #f1f1f1;
        }
        ::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 4px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: #555;
        }
        
        /* Mobile optimizations */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                position: fixed;
                z-index: 50;
            }
            .sidebar.mobile-open {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0 !important;
            }
        }
        
        /* Print styles */
        @media print {
            .no-print, .sidebar, .filter-bar, .btn {
                display: none !important;
            }
            .main-content {
                margin-left: 0 !important;
                padding: 0 !important;
            }
        }
        
        /* Chart containers */
        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
        }
    </style>
</head>
<body class="bg-gray-50 dark:bg-gray-900 <?= $theme === 'dark' ? 'dark' : '' ?> transition-colors duration-200">
    
    <!-- Loading Overlay -->
    <div id="loading-overlay" class="fixed inset-0 bg-black bg-opacity-50 z-[9999] hidden items-center justify-center">
        <div class="bg-white dark:bg-gray-800 p-8 rounded-2xl shadow-2xl text-center">
            <div class="inline-block animate-spin rounded-full h-12 w-12 border-4 border-blue-500 border-t-transparent"></div>
            <p class="mt-4 text-gray-700 dark:text-gray-300">Chargement...</p>
        </div>
    </div>
    
    <!-- Toast Container -->
    <div id="toast-container" class="fixed top-4 right-4 z-[9999] space-y-4"></div>
    
    <!-- Mobile Menu Overlay -->
    <div id="mobile-menu-overlay" class="fixed inset-0 bg-black bg-opacity-50 z-40 hidden"></div>
    
    <!-- Enhanced Sidebar - Keep your existing sidebar structure -->
    <div class="sidebar fixed left-0 top-0 h-full bg-gradient-to-b from-gray-900 to-gray-800 text-white w-72 z-50 shadow-2xl overflow-y-auto" id="mainSidebar">
        <!-- Your existing sidebar content here -->
        <div class="p-6 border-b border-gray-800">
            <div class="flex items-center space-x-4">
                <div class="bg-blue-600 p-3 rounded-xl">
                    <i class="fas fa-industry text-2xl"></i>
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
                <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-purple-600 rounded-full flex items-center justify-center">
                    <span class="text-white font-bold text-xl"><?= strtoupper(substr($_SESSION['user_name'] ?? 'U', 0, 1)) ?></span>
                </div>
                <div class="flex-1">
                    <p class="font-medium"><?= htmlspecialchars($_SESSION['user_name'] ?? 'User') ?></p>
                    <p class="text-gray-400 text-sm"><?= htmlspecialchars($_SESSION['user_role'] ?? 'Role') ?></p>
                </div>
                <div class="flex space-x-2">
                    <button id="theme-toggle" class="p-2 hover:bg-gray-700 rounded-lg transition-colors" title="Toggle theme">
                        <i class="fas <?= $theme === 'dark' ? 'fa-sun' : 'fa-moon' ?>"></i>
                    </button>
                    <a href="my-profile.php" class="p-2 hover:bg-gray-700 rounded-lg transition-colors">
                        <i class="fas fa-cog"></i>
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Navigation Menu - Simplified to essential links -->
        <div class="p-4">
            <ul class="space-y-2">
                <li>
                    <a href="dashboard.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-tachometer-alt w-6"></i>
                        <span class="nav-text">Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="sequences.php" class="flex items-center space-x-3 p-3 rounded-lg bg-blue-900 hover:bg-blue-800 transition-colors">
                        <i class="fas fa-list-ol w-6"></i>
                        <span class="nav-text">Production Sequences</span>
                    </a>
                </li>
                <li>
                    <a href="clients.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-users w-6"></i>
                        <span class="nav-text">Clients</span>
                    </a>
                </li>
                <li>
                    <a href="reports.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-chart-line w-6"></i>
                        <span class="nav-text">Reports & Analytics</span>
                    </a>
                </li>
                <?php if ($auth->hasPermission('USER_READ')): ?>
                <li>
                    <a href="user-management.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-user-cog w-6"></i>
                        <span class="nav-text">User Management</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($auth->hasPermission('SYSTEM_CONFIG')): ?>
                <li>
                    <a href="system-settings.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-sliders-h w-6"></i>
                        <span class="nav-text">System Settings</span>
                    </a>
                </li>
                <?php endif; ?>
                <li>
                    <a href="my-profile.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-user-circle w-6"></i>
                        <span class="nav-text">My Profile</span>
                    </a>
                </li>
                <li>
                    <a href="notifications.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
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
        <!-- Sidebar Toggle -->
        <div class="absolute -right-3 top-20 hidden md:block">
            <button id="sidebarToggle" class="bg-blue-600 text-white p-2 rounded-full shadow-lg hover:bg-blue-700 transition-all">
                <i class="fas fa-chevron-left text-sm"></i>
            </button>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content ml-72 p-6 transition-all duration-300" id="mainContent">
        
        <!-- Header -->
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-8">
            <div class="flex items-center mb-4 md:mb-0">
                <button id="mobileMenuButton" class="md:hidden mr-4 p-2 bg-white dark:bg-gray-800 rounded-lg shadow">
                    <i class="fas fa-bars text-gray-700 dark:text-gray-300"></i>
                </button>
                <div>
                    <h1 class="text-3xl font-bold text-gray-900 dark:text-white">Stop Analysis</h1>
                    <p class="text-gray-600 dark:text-gray-400 mt-1">Analyse des arrêts de production</p>
                </div>
            </div>
            
            <div class="flex items-center space-x-3">
                <div class="relative">
                    <button id="notificationBell" class="relative p-2 bg-white dark:bg-gray-800 rounded-lg shadow hover:shadow-md transition-all">
                        <i class="fas fa-bell text-xl text-gray-700 dark:text-gray-300"></i>
                        <?php if ($notificationCount > 0): ?>
                        <span class="absolute -top-1 -right-1 bg-red-500 text-white text-xs w-5 h-5 rounded-full flex items-center justify-center animate-pulse">
                            <?= min($notificationCount, 99) ?>
                        </span>
                        <?php endif; ?>
                    </button>
                </div>
                
                <button onclick="showExportModal()" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-all flex items-center">
                    <i class="fas fa-download mr-2"></i>
                    <span class="hidden sm:inline">Exporter</span>
                </button>
            </div>
        </div>
        
        <!-- Enhanced Filter Bar -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl p-6 mb-8 filter-bar">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white flex items-center mb-3 lg:mb-0">
                    <i class="fas fa-filter mr-2 text-blue-600"></i>
                    Filtres
                    <span class="ml-3 px-2 py-1 bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400 text-xs rounded-full">
                        <?= count(array_filter($filters)) ?> actif(s)
                    </span>
                </h2>
                
                <!-- Saved Filters -->
                <?php if (!empty($savedFilters)): ?>
                <div class="flex items-center space-x-2">
                    <select id="savedFilterSelect" class="px-4 py-2 border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 rounded-lg text-sm" onchange="loadSavedFilter(this.value)">
                        <option value="">Filtres sauvegardés</option>
                        <?php foreach ($savedFilters as $filter): ?>
                        <option value="<?= htmlspecialchars($filter['filter_data']) ?>">
                            <?= htmlspecialchars($filter['filter_name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <button onclick="showSaveFilterModal()" class="p-2 text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg" title="Sauvegarder ce filtre">
                        <i class="fas fa-bookmark"></i>
                    </button>
                </div>
                <?php endif; ?>
            </div>
            
            <form id="filterForm" method="GET" action="stop_analysis.php" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <!-- Date Range -->
                    <div class="col-span-1 md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Période
                        </label>
                        <div class="flex items-center space-x-2">
                            <div class="relative flex-1">
                                <input type="text" id="date_from" name="date_from" 
                                       value="<?= htmlspecialchars($filters['date_from']) ?>" 
                                       class="w-full px-4 py-2.5 border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 rounded-lg focus:ring-2 focus:ring-blue-500"
                                       placeholder="Date début"
                                       readonly>
                                <i class="fas fa-calendar absolute right-3 top-3 text-gray-400"></i>
                            </div>
                            <span class="text-gray-400">-</span>
                            <div class="relative flex-1">
                                <input type="text" id="date_to" name="date_to" 
                                       value="<?= htmlspecialchars($filters['date_to']) ?>" 
                                       class="w-full px-4 py-2.5 border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 rounded-lg focus:ring-2 focus:ring-blue-500"
                                       placeholder="Date fin"
                                       readonly>
                                <i class="fas fa-calendar absolute right-3 top-3 text-gray-400"></i>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Site Filter -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Site
                        </label>
                        <select name="site_id" id="siteSelect" class="w-full px-4 py-2.5 border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <option value="">Tous les sites</option>
                            <?php foreach ($sites as $site): ?>
                            <option value="<?= $site['site_id'] ?>" <?= $filters['site_id'] == $site['site_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($site['nom']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Machine Filter (shown if site selected) -->
                    <?php if ($filters['site_id'] && !empty($machines)): ?>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Machine
                        </label>
                        <select name="machine_id" class="w-full px-4 py-2.5 border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 rounded-lg">
                            <option value="">Toutes les machines</option>
                            <?php foreach ($machines as $machine): ?>
                            <option value="<?= $machine['id'] ?>" <?= ($filters['machine_id'] ?? '') == $machine['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($machine['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Stop Cause -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Cause
                        </label>
                        <select name="stop_cause" class="w-full px-4 py-2.5 border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 rounded-lg">
                            <option value="">Toutes les causes</option>
                            <?php foreach ($stopCauseConfig as $value => $config): ?>
                            <option value="<?= $value ?>" <?= ($filters['stop_cause'] ?? '') == $value ? 'selected' : '' ?>>
                                <?= htmlspecialchars($config['label']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Nature -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Nature
                        </label>
                        <select name="nature_arret" class="w-full px-4 py-2.5 border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 rounded-lg">
                            <option value="">Toutes les natures</option>
                            <?php foreach ($natureArretConfig as $value => $config): ?>
                            <option value="<?= $value ?>" <?= ($filters['nature_arret'] ?? '') == $value ? 'selected' : '' ?>>
                                <?= htmlspecialchars($config['label']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <!-- Status -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Statut
                        </label>
                        <select name="status" class="w-full px-4 py-2.5 border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 rounded-lg">
                            <option value="">Tous</option>
                            <option value="active" <?= ($filters['status'] ?? '') == 'active' ? 'selected' : '' ?>>Actifs</option>
                            <option value="resolved" <?= ($filters['status'] ?? '') == 'resolved' ? 'selected' : '' ?>>Résolus</option>
                        </select>
                    </div>
                </div>
                
                <!-- Quick Date Presets -->
                <div class="flex flex-wrap gap-2 pt-2">
                    <span class="text-sm text-gray-500 dark:text-gray-400 py-2">Périodes rapides:</span>
                    <button type="button" onclick="setDateRange('today')" class="px-3 py-1.5 text-sm bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 rounded-lg transition-colors">
                        Aujourd'hui
                    </button>
                    <button type="button" onclick="setDateRange('yesterday')" class="px-3 py-1.5 text-sm bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 rounded-lg transition-colors">
                        Hier
                    </button>
                    <button type="button" onclick="setDateRange('7d')" class="px-3 py-1.5 text-sm bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 rounded-lg transition-colors">
                        7 jours
                    </button>
                    <button type="button" onclick="setDateRange('30d')" class="px-3 py-1.5 text-sm bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 rounded-lg transition-colors">
                        30 jours
                    </button>
                    <button type="button" onclick="setDateRange('90d')" class="px-3 py-1.5 text-sm bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 rounded-lg transition-colors">
                        90 jours
                    </button>
                    <button type="button" onclick="setDateRange('thisMonth')" class="px-3 py-1.5 text-sm bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 rounded-lg transition-colors">
                        Ce mois
                    </button>
                </div>
                
                <!-- Filter Actions -->
                <div class="flex justify-between items-center pt-4 border-t border-gray-200 dark:border-gray-700">
                    <div class="flex space-x-2">
                        <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors flex items-center">
                            <i class="fas fa-search mr-2"></i> Appliquer
                        </button>
                        <a href="stop_analysis.php" class="px-6 py-2.5 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors flex items-center">
                            <i class="fas fa-undo mr-2"></i> Réinitialiser
                        </a>
                    </div>
                    
                    <?php if (empty($savedFilters)): ?>
                    <button type="button" onclick="showSaveFilterModal()" class="px-4 py-2.5 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition-colors flex items-center">
                        <i class="fas fa-save mr-2"></i> Sauvegarder ce filtre
                    </button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        
        <!-- KPI Cards - Enhanced with gradient backgrounds -->
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
            <div class="bg-gradient-to-br from-blue-50 to-blue-100 dark:from-blue-900 dark:to-blue-800 rounded-2xl p-6 shadow-lg kpi-card">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-sm font-medium text-blue-800 dark:text-blue-200">Total Heures</p>
                        <p class="text-2xl font-bold text-gray-900 dark:text-white mt-2">
                            <?= number_format($summaryStats['total_hours'] ?? 0, 1) ?>h
                        </p>
                        <p class="text-xs text-blue-600 dark:text-blue-300 mt-1">
                            <i class="fas fa-clock mr-1"></i> Période
                        </p>
                    </div>
                    <div class="p-3 bg-white dark:bg-gray-800 rounded-xl shadow">
                        <i class="fas fa-clock text-2xl text-blue-600"></i>
                    </div>
                </div>
            </div>
            
            <div class="bg-gradient-to-br from-red-50 to-red-100 dark:from-red-900 dark:to-red-800 rounded-2xl p-6 shadow-lg kpi-card">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-sm font-medium text-red-800 dark:text-red-200">Nombre d'arrêts</p>
                        <p class="text-2xl font-bold text-gray-900 dark:text-white mt-2">
                            <?= number_format($summaryStats['total_stops'] ?? 0) ?>
                        </p>
                        <p class="text-xs text-red-600 dark:text-red-300 mt-1">
                            <i class="fas fa-pause-circle mr-1"></i> Total
                        </p>
                    </div>
                    <div class="p-3 bg-white dark:bg-gray-800 rounded-xl shadow">
                        <i class="fas fa-pause-circle text-2xl text-red-600"></i>
                    </div>
                </div>
            </div>
            
            <div class="bg-gradient-to-br from-yellow-50 to-yellow-100 dark:from-yellow-900 dark:to-yellow-800 rounded-2xl p-6 shadow-lg kpi-card">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-sm font-medium text-yellow-800 dark:text-yellow-200">Durée moyenne</p>
                        <p class="text-2xl font-bold text-gray-900 dark:text-white mt-2">
                            <?= number_format($summaryStats['avg_duration'] ?? 0, 1) ?>h
                        </p>
                        <p class="text-xs text-yellow-600 dark:text-yellow-300 mt-1">
                            <i class="fas fa-chart-line mr-1"></i> Par arrêt
                        </p>
                    </div>
                    <div class="p-3 bg-white dark:bg-gray-800 rounded-xl shadow">
                        <i class="fas fa-chart-line text-2xl text-yellow-600"></i>
                    </div>
                </div>
            </div>
            
            <div class="bg-gradient-to-br from-purple-50 to-purple-100 dark:from-purple-900 dark:to-purple-800 rounded-2xl p-6 shadow-lg kpi-card">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-sm font-medium text-purple-800 dark:text-purple-200">MTBF</p>
                        <p class="text-2xl font-bold text-gray-900 dark:text-white mt-2">
                            <?= number_format($performanceMetrics['mtbf'] ?? 0, 1) ?>h
                        </p>
                        <p class="text-xs text-purple-600 dark:text-purple-300 mt-1">
                            <i class="fas fa-check-circle mr-1"></i> Entre pannes
                        </p>
                    </div>
                    <div class="p-3 bg-white dark:bg-gray-800 rounded-xl shadow">
                        <i class="fas fa-check-circle text-2xl text-purple-600"></i>
                    </div>
                </div>
            </div>
            
            <div class="bg-gradient-to-br from-green-50 to-green-100 dark:from-green-900 dark:to-green-800 rounded-2xl p-6 shadow-lg kpi-card">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-sm font-medium text-green-800 dark:text-green-200">MTTR</p>
                        <p class="text-2xl font-bold text-gray-900 dark:text-white mt-2">
                            <?= number_format($performanceMetrics['mttr'] ?? 0, 1) ?>h
                        </p>
                        <p class="text-xs text-green-600 dark:text-green-300 mt-1">
                            <i class="fas fa-tools mr-1"></i> Réparation
                        </p>
                    </div>
                    <div class="p-3 bg-white dark:bg-gray-800 rounded-xl shadow">
                        <i class="fas fa-tools text-2xl text-green-600"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Charts Row -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
            <!-- Stops by Cause -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl p-6">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white flex items-center">
                        <i class="fas fa-chart-pie text-blue-600 mr-2"></i>
                        Arrêts par cause
                    </h3>
                    <button onclick="exportChart('cause')" class="p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200" title="Exporter">
                        <i class="fas fa-download"></i>
                    </button>
                </div>
                <?php if (!empty($stopsByCause)): ?>
                <div class="chart-container">
                    <canvas id="causeChart"></canvas>
                </div>
                <?php else: ?>
                <div class="h-64 flex items-center justify-center text-gray-500">
                    <div class="text-center">
                        <i class="fas fa-chart-pie text-5xl mb-4 opacity-30"></i>
                        <p>Aucune donnée pour cette période</p>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Stops by Nature -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl p-6">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white flex items-center">
                        <i class="fas fa-chart-pie text-green-600 mr-2"></i>
                        Arrêts par nature
                    </h3>
                    <button onclick="exportChart('nature')" class="p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200" title="Exporter">
                        <i class="fas fa-download"></i>
                    </button>
                </div>
                <?php if (!empty($stopsByNature)): ?>
                <div class="chart-container">
                    <canvas id="natureChart"></canvas>
                </div>
                <?php else: ?>
                <div class="h-64 flex items-center justify-center text-gray-500">
                    <div class="text-center">
                        <i class="fas fa-chart-pie text-5xl mb-4 opacity-30"></i>
                        <p>Aucune donnée pour cette période</p>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Trend Chart -->
        <?php if (!empty($stopsByDay)): ?>
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl p-6 mb-8">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white flex items-center">
                    <i class="fas fa-chart-line text-purple-600 mr-2"></i>
                    Évolution des arrêts
                </h3>
                <select id="trendDays" class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg text-sm" onchange="updateTrendDays(this.value)">
                    <option value="7">7 jours</option>
                    <option value="30" selected>30 jours</option>
                    <option value="90">90 jours</option>
                </select>
            </div>
            <div class="chart-container">
                <canvas id="trendChart"></canvas>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Site Performance Table -->
        <?php if (!empty($stopsBySite)): ?>
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl overflow-hidden mb-8">
            <div class="px-6 py-4 bg-gray-50 dark:bg-gray-700 border-b dark:border-gray-600 flex justify-between items-center">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white flex items-center">
                    <i class="fas fa-building mr-2 text-blue-600"></i>
                    Performance par site
                </h3>
                <button onclick="exportTableToCSV('sites')" class="px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700 transition-colors">
                    <i class="fas fa-file-csv mr-1"></i> Exporter
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Site</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Arrêts</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Heures totales</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Durée moyenne</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">% du total</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">MTTR</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                        <?php 
                        $totalHours = array_sum(array_column($stopsBySite, 'total_hours'));
                        foreach ($stopsBySite as $site): 
                        $percentage = $totalHours > 0 ? round(($site['total_hours'] / $totalHours) * 100, 1) : 0;
                        ?>
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                            <td class="px-6 py-4 whitespace-nowrap font-medium">
                                <?= htmlspecialchars($site['site_name']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <?= number_format($site['stop_count']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap font-semibold text-red-600 dark:text-red-400">
                                <?= number_format($site['total_hours'], 1) ?>h
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <?= number_format($site['avg_duration'], 1) ?>h
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center">
                                    <span class="mr-2 text-sm"><?= $percentage ?>%</span>
                                    <div class="w-16 bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                                        <div class="bg-blue-600 rounded-full h-2" style="width: <?= $percentage ?>%"></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <?= number_format($site['mttr'] ?? 0, 1) ?>h
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Machine Performance Table -->
        <?php if (!empty($stopsByMachine)): ?>
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl overflow-hidden mb-8">
            <div class="px-6 py-4 bg-gray-50 dark:bg-gray-700 border-b dark:border-gray-600">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white flex items-center">
                    <i class="fas fa-cog mr-2 text-purple-600"></i>
                    Performance par machine
                </h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Machine</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Site</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Arrêts</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Heures totales</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">MTBF</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">MTTR</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                        <?php foreach (array_slice($stopsByMachine, 0, 5) as $machine): ?>
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-6 py-4 whitespace-nowrap font-medium">
                                <?= htmlspecialchars($machine['machine_name']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <?= htmlspecialchars($machine['site_name']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <?= $machine['stop_count'] ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap font-semibold text-red-600">
                                <?= number_format($machine['total_hours'], 1) ?>h
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <?= number_format($machine['mtbf'] ?? 0, 1) ?>h
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <?= number_format($machine['mttr'] ?? 0, 1) ?>h
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Detailed Stops Table -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl overflow-hidden">
            <div class="px-6 py-4 bg-gray-50 dark:bg-gray-700 border-b dark:border-gray-600 flex flex-wrap items-center justify-between">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white flex items-center">
                    <i class="fas fa-list mr-2 text-blue-600"></i>
                    Liste détaillée des arrêts
                    <span class="ml-3 px-2 py-1 bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-200 text-xs rounded-full">
                        <?= count($detailedStops) ?> arrêts
                    </span>
                </h3>
                
                <div class="flex space-x-2 mt-2 sm:mt-0">
                    <button onclick="exportTableToCSV('stops')" class="px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700 transition-colors">
                        <i class="fas fa-file-csv mr-1"></i> CSV
                    </button>
                </div>
            </div>
            
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Date/Heure</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Séquence</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Site</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Client</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Cause</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Nature</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Durée</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Coût estimé</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Statut</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                        <?php if (empty($detailedStops)): ?>
                        <tr>
                            <td colspan="10" class="px-6 py-12 text-center text-gray-500 dark:text-gray-400">
                                <div class="flex flex-col items-center">
                                    <i class="fas fa-chart-bar text-4xl mb-4 text-gray-300 dark:text-gray-600"></i>
                                    <p class="text-lg font-medium mb-2">Aucun arrêt trouvé</p>
                                    <p class="text-sm">Essayez d'ajuster vos filtres</p>
                                </div>
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($detailedStops as $stop): ?>
                            <?php 
                            $duration = $stop['stop_duration_hours'] ?? $stop['heures_arret'] ?? 0;
                            $costImpact = $duration * 125; // €125 per hour
                            $status = empty($stop['stop_end_datetime']) ? 'active' : 'resolved';
                            ?>
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <?= date('d/m/Y H:i', strtotime($stop['stop_start_datetime'] ?? $stop['date_arret'])) ?>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="font-medium text-blue-600 dark:text-blue-400">
                                        <?= htmlspecialchars($stop['code_sequence'] ?? '') ?>
                                    </div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400 truncate max-w-xs">
                                        <?= htmlspecialchars(substr($stop['titre_ouvrage'] ?? '', 0, 50)) ?>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <?= htmlspecialchars($stop['site_name'] ?? 'N/A') ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <?= htmlspecialchars($stop['client_name'] ?? 'N/A') ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php if (!empty($stop['stop_cause']) && isset($stopCauseConfig[$stop['stop_cause']])): ?>
                                    <span class="px-2 py-1 inline-flex items-center text-xs leading-5 font-semibold rounded-full bg-<?= $stopCauseConfig[$stop['stop_cause']]['color'] ?>-100 text-<?= $stopCauseConfig[$stop['stop_cause']]['color'] ?>-800">
                                        <i class="fas <?= $stopCauseConfig[$stop['stop_cause']]['icon'] ?> mr-1"></i>
                                        <?= htmlspecialchars($stopCauseConfig[$stop['stop_cause']]['label']) ?>
                                    </span>
                                    <?php else: ?>
                                    <span class="text-gray-500">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php if (!empty($stop['nature_arret']) && isset($natureArretConfig[$stop['nature_arret']])): ?>
                                    <span class="px-2 py-1 inline-flex items-center text-xs leading-5 font-semibold rounded-full bg-<?= $natureArretConfig[$stop['nature_arret']]['color'] ?>-100 text-<?= $natureArretConfig[$stop['nature_arret']]['color'] ?>-800">
                                        <i class="fas <?= $natureArretConfig[$stop['nature_arret']]['icon'] ?> mr-1"></i>
                                        <?= htmlspecialchars($natureArretConfig[$stop['nature_arret']]['label']) ?>
                                    </span>
                                    <?php else: ?>
                                    <span class="text-gray-500">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold">
                                    <?= number_format($duration, 1) ?>h
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    €<?= number_format($costImpact, 0) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php if ($status == 'active'): ?>
                                    <span class="px-2 py-1 inline-flex items-center text-xs leading-5 font-semibold rounded-full bg-yellow-100 text-yellow-800">
                                        <i class="fas fa-pause-circle mr-1"></i> Actif
                                    </span>
                                    <?php else: ?>
                                    <span class="px-2 py-1 inline-flex items-center text-xs leading-5 font-semibold rounded-full bg-green-100 text-green-800">
                                        <i class="fas fa-check-circle mr-1"></i> Résolu
                                    </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <button onclick="viewStopDetails(<?= $stop['stop_id'] ?? $stop['sequence_id'] ?>)" 
                                            class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300 mr-3"
                                            title="Voir détails">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <?php if ($status == 'active' && $auth->hasPermission('STOP_RESOLVE')): ?>
                                    <button onclick="resolveStop(<?= $stop['stop_id'] ?? $stop['sequence_id'] ?>)" 
                                            class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300"
                                            title="Résoudre l'arrêt">
                                        <i class="fas fa-play-circle"></i>
                                    </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Export Modal -->
    <div id="exportModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-md w-full">
            <div class="p-6 border-b dark:border-gray-700 flex justify-between items-center">
                <h3 class="text-xl font-semibold text-gray-900 dark:text-white">Exporter les données</h3>
                <button onclick="closeModal('exportModal')" class="text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6 space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Type d'export</label>
                    <select id="exportType" class="w-full px-4 py-2 border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 rounded-lg">
                        <option value="stops">Liste des arrêts</option>
                        <option value="analysis">Analyse complète</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Format</label>
                    <div class="flex space-x-4">
                        <label class="flex items-center">
                            <input type="radio" name="exportFormat" value="csv" class="mr-2" checked>
                            CSV
                        </label>
                        <label class="flex items-center">
                            <input type="radio" name="exportFormat" value="json" class="mr-2">
                            JSON
                        </label>
                    </div>
                </div>
            </div>
            <div class="p-6 border-t dark:border-gray-700 flex justify-end space-x-3">
                <button onclick="closeModal('exportModal')" class="px-6 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">
                    Annuler
                </button>
                <button onclick="processExport()" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    <i class="fas fa-download mr-2"></i> Exporter
                </button>
            </div>
        </div>
    </div>
    
    <!-- Save Filter Modal -->
    <div id="saveFilterModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-md w-full">
            <div class="p-6 border-b dark:border-gray-700">
                <h3 class="text-xl font-semibold text-gray-900 dark:text-white">Sauvegarder le filtre</h3>
            </div>
            <div class="p-6">
                <input type="text" id="filterName" placeholder="Nom du filtre (ex: Arrêts Q1 2024)" 
                       class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="p-6 border-t dark:border-gray-700 flex justify-end space-x-3">
                <button onclick="closeModal('saveFilterModal')" class="px-6 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300">
                    Annuler
                </button>
                <button onclick="saveCurrentFilter()" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    <i class="fas fa-save mr-2"></i> Sauvegarder
                </button>
            </div>
        </div>
    </div>
    
    <!-- Stop Details Modal -->
    <div id="stopDetailsModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <div class="p-6 border-b dark:border-gray-700 flex justify-between items-center sticky top-0 bg-white dark:bg-gray-800">
                <h3 class="text-xl font-semibold text-gray-900 dark:text-white">Détails de l'arrêt</h3>
                <button onclick="closeModal('stopDetailsModal')" class="text-gray-500 hover:text-gray-700">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div id="stopDetailsContent" class="p-6">
                <!-- Loaded via AJAX -->
                <div class="flex justify-center">
                    <div class="inline-block animate-spin rounded-full h-8 w-8 border-4 border-blue-500 border-t-transparent"></div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Initialize when DOM is ready
        document.addEventListener('DOMContentLoaded', function() {
            initializeCharts();
            initializeEventListeners();
            initializeDatePickers();
        });
        
        // Chart instances
        let causeChart, natureChart, trendChart;
        
        // Initialize charts - FIXED VERSION
        function initializeCharts() {
            <?php if (!empty($stopsByCause)): ?>
            // Cause Chart
            const causeCtx = document.getElementById('causeChart')?.getContext('2d');
            if (causeCtx) {
                const causeLabels = <?php 
                    $labels = array_map(function($c) use ($stopCauseConfig) { 
                        return $stopCauseConfig[$c['stop_cause']]['label'] ?? $c['stop_cause']; 
                    }, $stopsByCause);
                    echo json_encode(array_values($labels), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); 
                ?>;
                
                const causeData = <?php 
                    echo json_encode(array_values(array_column($stopsByCause, 'total_hours')), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); 
                ?>;
                
                causeChart = new Chart(causeCtx, {
                    type: 'pie',
                    data: {
                        labels: causeLabels,
                        datasets: [{
                            data: causeData,
                            backgroundColor: [
                                '#EF4444', '#F97316', '#EAB308', '#22C55E', '#3B82F6', 
                                '#A855F7', '#EC4899', '#6366F1', '#14B8A6', '#6B7280'
                            ],
                            borderWidth: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'right',
                                labels: { boxWidth: 12 }
                            }
                        }
                    }
                });
            }
            <?php endif; ?>
            
            <?php if (!empty($stopsByNature)): ?>
            // Nature Chart
            const natureCtx = document.getElementById('natureChart')?.getContext('2d');
            if (natureCtx) {
                const natureLabels = <?php 
                    $labels = array_map(function($n) use ($natureArretConfig) { 
                        return $natureArretConfig[$n['nature_arret']]['label'] ?? $n['nature_arret']; 
                    }, $stopsByNature);
                    echo json_encode(array_values($labels), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); 
                ?>;
                
                const natureData = <?php 
                    echo json_encode(array_values(array_column($stopsByNature, 'total_hours')), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); 
                ?>;
                
                natureChart = new Chart(natureCtx, {
                    type: 'doughnut',
                    data: {
                        labels: natureLabels,
                        datasets: [{
                            data: natureData,
                            backgroundColor: [
                                '#3B82F6', '#10B981', '#F59E0B', '#EF4444', '#8B5CF6',
                                '#EC4899', '#6366F1', '#14B8A6', '#F97316', '#6B7280'
                            ],
                            borderWidth: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'right',
                                labels: { boxWidth: 12 }
                            }
                        }
                    }
                });
            }
            <?php endif; ?>
            
            <?php if (!empty($stopsByDay)): ?>
            // Trend Chart
            const trendCtx = document.getElementById('trendChart')?.getContext('2d');
            if (trendCtx) {
                const days = <?php 
                    echo json_encode(array_values(array_reverse($stopsByDay)), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); 
                ?>;
                
                // Safely map the data
                const trendLabels = days.map(function(d) {
                    try {
                        return moment(d.stop_date).format('DD/MM');
                    } catch(e) {
                        return d.stop_date || '';
                    }
                });
                
                const trendHours = days.map(function(d) {
                    return parseFloat(d.total_hours) || 0;
                });
                
                const trendCounts = days.map(function(d) {
                    return parseInt(d.stop_count) || 0;
                });
                
                trendChart = new Chart(trendCtx, {
                    type: 'line',
                    data: {
                        labels: trendLabels,
                        datasets: [
                            {
                                label: 'Heures d\'arrêt',
                                data: trendHours,
                                borderColor: '#EF4444',
                                backgroundColor: 'rgba(239, 68, 68, 0.1)',
                                borderWidth: 2,
                                tension: 0.3,
                                yAxisID: 'y'
                            },
                            {
                                label: 'Nombre d\'arrêts',
                                data: trendCounts,
                                borderColor: '#3B82F6',
                                backgroundColor: 'rgba(59, 130, 246, 0.1)',
                                borderWidth: 2,
                                tension: 0.3,
                                yAxisID: 'y1'
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { position: 'top' }
                        },
                        scales: {
                            y: {
                                type: 'linear',
                                display: true,
                                position: 'left',
                                title: { display: true, text: 'Heures' }
                            },
                            y1: {
                                type: 'linear',
                                display: true,
                                position: 'right',
                                title: { display: true, text: 'Nombre' },
                                grid: { drawOnChartArea: false }
                            }
                        }
                    }
                });
            }
            <?php endif; ?>
        }
        
        // Initialize event listeners
        function initializeEventListeners() {
            // Sidebar toggle
            document.getElementById('sidebarToggle')?.addEventListener('click', toggleSidebar);
            
            // Mobile menu
            document.getElementById('mobileMenuButton')?.addEventListener('click', toggleMobileMenu);
            
            // Theme toggle
            document.getElementById('theme-toggle')?.addEventListener('click', toggleTheme);
            
            // Notification bell
            document.getElementById('notificationBell')?.addEventListener('click', toggleNotifications);
            
            // Close dropdowns on click outside
            document.addEventListener('click', function(e) {
                const notifDropdown = document.getElementById('notificationDropdown');
                const notifBell = document.getElementById('notificationBell');
                if (notifDropdown && notifBell && !notifDropdown.contains(e.target) && !notifBell.contains(e.target)) {
                    notifDropdown?.classList.add('hidden');
                }
            });
            
            // Site select change - reload machines via AJAX
            document.getElementById('siteSelect')?.addEventListener('change', function() {
                if (this.value) {
                    // Reload page with site filter
                    document.getElementById('filterForm').submit();
                }
            });
        }
        
        // Initialize date pickers
        function initializeDatePickers() {
            if (typeof flatpickr !== 'undefined') {
                flatpickr("#date_from", {
                    locale: "fr",
                    maxDate: "today",
                    defaultDate: "<?= $filters['date_from'] ?>"
                });
                
                flatpickr("#date_to", {
                    locale: "fr",
                    maxDate: "today",
                    defaultDate: "<?= $filters['date_to'] ?>"
                });
            }
        }
        
        // Toggle sidebar
        function toggleSidebar() {
            const sidebar = document.querySelector('.sidebar');
            const mainContent = document.getElementById('mainContent');
            const toggleIcon = document.querySelector('#sidebarToggle i');
            
            sidebar.classList.toggle('collapsed');
            
            if (sidebar.classList.contains('collapsed')) {
                mainContent.style.marginLeft = '5rem';
                toggleIcon.classList.remove('fa-chevron-left');
                toggleIcon.classList.add('fa-chevron-right');
                localStorage.setItem('sidebarCollapsed', 'true');
            } else {
                mainContent.style.marginLeft = '18rem';
                toggleIcon.classList.remove('fa-chevron-right');
                toggleIcon.classList.add('fa-chevron-left');
                localStorage.setItem('sidebarCollapsed', 'false');
            }
        }
        
        // Toggle mobile menu
        function toggleMobileMenu() {
            const sidebar = document.querySelector('.sidebar');
            const overlay = document.getElementById('mobile-menu-overlay');
            
            sidebar.classList.toggle('mobile-open');
            overlay.classList.toggle('hidden');
            document.body.classList.toggle('overflow-hidden');
        }
        
        // Toggle theme
        function toggleTheme() {
            const html = document.documentElement;
            const currentTheme = html.getAttribute('data-theme');
            const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
            
            html.setAttribute('data-theme', newTheme);
            document.body.classList.toggle('dark');
            
            // Update icon
            const icon = document.querySelector('#theme-toggle i');
            if (icon) {
                icon.className = newTheme === 'dark' ? 'fas fa-sun' : 'fas fa-moon';
            }
            
            // Save preference
            fetch('ajax/save_theme.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'theme=' + newTheme + '&csrf_token=<?= $csrfToken ?>'
            });
        }
        
        // Toggle notifications
        function toggleNotifications() {
            let dropdown = document.getElementById('notificationDropdown');
            
            if (!dropdown) {
                dropdown = document.createElement('div');
                dropdown.id = 'notificationDropdown';
                dropdown.className = 'absolute right-0 mt-2 w-80 bg-white dark:bg-gray-800 rounded-xl shadow-2xl z-50 hidden border dark:border-gray-700';
                dropdown.innerHTML = '<div class="p-4 border-b dark:border-gray-700"><h3 class="font-semibold">Notifications</h3></div><div class="p-4 text-center text-gray-500">Chargement...</div>';
                document.getElementById('notificationBell').parentNode.appendChild(dropdown);
            }
            
            dropdown.classList.toggle('hidden');
            
            if (!dropdown.classList.contains('hidden') && dropdown.querySelector('.text-center')) {
                // Load notifications via AJAX
                fetch('ajax/get_notifications.php')
                    .then(response => response.json())
                    .then(data => {
                        if (data.length > 0) {
                            let html = '<div class="p-4 border-b dark:border-gray-700"><h3 class="font-semibold">Notifications</h3></div>';
                            data.forEach(notif => {
                                html += `<div class="p-4 border-b dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700">
                                            <p class="text-sm font-medium">${notif.title}</p>
                                            <p class="text-xs text-gray-500 mt-1">${notif.message}</p>
                                            <p class="text-xs text-gray-400 mt-1">${moment(notif.created_at).fromNow()}</p>
                                        </div>`;
                            });
                            dropdown.innerHTML = html;
                        } else {
                            dropdown.innerHTML = '<div class="p-4 border-b dark:border-gray-700"><h3 class="font-semibold">Notifications</h3></div><div class="p-8 text-center text-gray-500">Aucune notification</div>';
                        }
                    });
            }
        }
        
        // Set date range from preset
        function setDateRange(range) {
            const today = moment();
            let fromDate, toDate = today.format('YYYY-MM-DD');
            
            switch(range) {
                case 'today':
                    fromDate = today.format('YYYY-MM-DD');
                    break;
                case 'yesterday':
                    fromDate = today.subtract(1, 'days').format('YYYY-MM-DD');
                    toDate = fromDate;
                    break;
                case '7d':
                    fromDate = today.subtract(7, 'days').format('YYYY-MM-DD');
                    break;
                case '30d':
                    fromDate = today.subtract(30, 'days').format('YYYY-MM-DD');
                    break;
                case '90d':
                    fromDate = today.subtract(90, 'days').format('YYYY-MM-DD');
                    break;
                case 'thisMonth':
                    fromDate = today.startOf('month').format('YYYY-MM-DD');
                    toDate = today.endOf('month').format('YYYY-MM-DD');
                    break;
            }
            
            document.getElementById('date_from').value = fromDate;
            document.getElementById('date_to').value = toDate;
            document.getElementById('filterForm').submit();
        }
        
        // Update trend days
        function updateTrendDays(days) {
            // Reload with different date range
            const toDate = moment().format('YYYY-MM-DD');
            const fromDate = moment().subtract(days, 'days').format('YYYY-MM-DD');
            
            document.getElementById('date_from').value = fromDate;
            document.getElementById('date_to').value = toDate;
            document.getElementById('filterForm').submit();
        }
        
        // Load saved filter
        function loadSavedFilter(filterData) {
            try {
                const filters = JSON.parse(filterData);
                Object.keys(filters).forEach(key => {
                    const input = document.querySelector(`[name="${key}"]`);
                    if (input) {
                        input.value = filters[key];
                    }
                });
                document.getElementById('filterForm').submit();
            } catch (e) {
                console.error('Invalid filter data');
            }
        }
        
        // Show export modal
        function showExportModal() {
            document.getElementById('exportModal').classList.remove('hidden');
        }
        
        // Show save filter modal
        function showSaveFilterModal() {
            document.getElementById('saveFilterModal').classList.remove('hidden');
        }
        
        // Close modal
        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
        }
        
        // Process export
        function processExport() {
            const exportType = document.getElementById('exportType').value;
            const format = document.querySelector('input[name="exportFormat"]:checked').value;
            
            let url = `stop_analysis.php?export=${exportType}&format=${format}`;
            
            // Add current filters
            const formData = new FormData(document.getElementById('filterForm'));
            formData.forEach((value, key) => {
                if (value && key !== 'csrf_token') {
                    url += `&${key}=${encodeURIComponent(value)}`;
                }
            });
            
            window.location.href = url;
            closeModal('exportModal');
            
            // Show success message
            showToast('Export démarré', 'success');
        }
        
        // Save current filter
        function saveCurrentFilter() {
            const filterName = document.getElementById('filterName').value;
            if (!filterName) {
                showToast('Veuillez entrer un nom pour le filtre', 'error');
                return;
            }
            
            // Collect current filter values
            const formData = new FormData(document.getElementById('filterForm'));
            const filters = {};
            formData.forEach((value, key) => {
                if (value && key !== 'csrf_token') {
                    filters[key] = value;
                }
            });
            
            // Send AJAX request
            fetch('stop_analysis.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({
                    action: 'save_filter',
                    filter_name: filterName,
                    filters: JSON.stringify(filters),
                    csrf_token: document.querySelector('meta[name="csrf-token"]').content
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Filtre sauvegardé avec succès', 'success');
                    closeModal('saveFilterModal');
                    
                    // Reload to show saved filter in dropdown
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showToast(data.error || 'Erreur lors de la sauvegarde', 'error');
                }
            })
            .catch(error => {
                showToast('Erreur de communication avec le serveur', 'error');
            });
        }
        
        // View stop details
        function viewStopDetails(stopId) {
            document.getElementById('stopDetailsModal').classList.remove('hidden');
            const contentDiv = document.getElementById('stopDetailsContent');
            contentDiv.innerHTML = '<div class="flex justify-center"><div class="inline-block animate-spin rounded-full h-8 w-8 border-4 border-blue-500 border-t-transparent"></div></div>';
            
            fetch('stop_analysis.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({
                    action: 'get_stop_details',
                    stop_id: stopId,
                    csrf_token: document.querySelector('meta[name="csrf-token"]').content
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data) {
                    const stop = data.data;
                    let html = `
                        <div class="space-y-4">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <p class="text-sm text-gray-500">Séquence</p>
                                    <p class="font-medium">${stop.code_sequence || '-'}</p>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-500">Site</p>
                                    <p class="font-medium">${stop.site_name || '-'}</p>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-500">Date début</p>
                                    <p class="font-medium">${moment(stop.stop_start_datetime).format('DD/MM/YYYY HH:mm')}</p>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-500">Date fin</p>
                                    <p class="font-medium">${stop.stop_end_datetime ? moment(stop.stop_end_datetime).format('DD/MM/YYYY HH:mm') : 'En cours'}</p>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-500">Durée</p>
                                    <p class="font-medium">${stop.stop_duration_hours ? stop.stop_duration_hours.toFixed(1) + 'h' : '-'}</p>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-500">Cause</p>
                                    <p class="font-medium">${stop.stop_cause || '-'}</p>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-500">Nature</p>
                                    <p class="font-medium">${stop.nature_arret || '-'}</p>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-500">Signalé par</p>
                                    <p class="font-medium">${stop.reported_by_first ? stop.reported_by_first + ' ' + stop.reported_by_last : '-'}</p>
                                </div>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Description</p>
                                <p class="mt-1 p-3 bg-gray-50 dark:bg-gray-700 rounded-lg">${stop.description || 'Aucune description'}</p>
                            </div>
                            ${stop.resolution_notes ? `
                            <div>
                                <p class="text-sm text-gray-500">Notes de résolution</p>
                                <p class="mt-1 p-3 bg-green-50 dark:bg-green-900 rounded-lg">${stop.resolution_notes}</p>
                            </div>
                            ` : ''}
                        </div>
                    `;
                    contentDiv.innerHTML = html;
                } else {
                    contentDiv.innerHTML = '<p class="text-red-600 text-center py-8">Erreur lors du chargement des détails</p>';
                }
            })
            .catch(error => {
                contentDiv.innerHTML = '<p class="text-red-600 text-center py-8">Erreur de communication avec le serveur</p>';
            });
        }
        
        // Resolve stop
        function resolveStop(stopId) {
            Swal.fire({
                title: 'Résoudre l\'arrêt',
                input: 'textarea',
                inputLabel: 'Notes de résolution',
                inputPlaceholder: 'Décrivez les actions prises...',
                inputAttributes: {
                    'aria-label': 'Notes de résolution'
                },
                showCancelButton: true,
                confirmButtonText: 'Résoudre',
                cancelButtonText: 'Annuler',
                inputValidator: (value) => {
                    if (!value) {
                        return 'Veuillez entrer des notes de résolution';
                    }
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('stop_analysis.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: new URLSearchParams({
                            action: 'resolve_stop',
                            stop_id: stopId,
                            resolution: result.value,
                            csrf_token: document.querySelector('meta[name="csrf-token"]').content
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire('Résolu!', 'L\'arrêt a été marqué comme résolu.', 'success')
                                .then(() => location.reload());
                        } else {
                            Swal.fire('Erreur', data.error || 'Impossible de résoudre l\'arrêt', 'error');
                        }
                    })
                    .catch(error => {
                        Swal.fire('Erreur', 'Erreur de communication avec le serveur', 'error');
                    });
                }
            });
        }
        
        // Export chart
        function exportChart(chartType) {
            let chart;
            if (chartType === 'cause') chart = causeChart;
            else if (chartType === 'nature') chart = natureChart;
            
            if (chart) {
                const url = chart.toBase64Image();
                const link = document.createElement('a');
                link.download = `${chartType}-chart-${moment().format('YYYY-MM-DD')}.png`;
                link.href = url;
                link.click();
                
                showToast('Graphique exporté', 'success');
            }
        }
        
        // Export table to CSV
        function exportTableToCSV(type) {
            let url = 'stop_analysis.php?export=stops&format=csv';
            
            // Add current filters
            const formData = new FormData(document.getElementById('filterForm'));
            formData.forEach((value, key) => {
                if (value && key !== 'csrf_token') {
                    url += `&${key}=${encodeURIComponent(value)}`;
                }
            });
            
            window.location.href = url;
            showToast('Export CSV démarré', 'success');
        }
        
        // Show toast notification
        function showToast(message, type = 'info') {
            const toastContainer = document.getElementById('toast-container');
            const toast = document.createElement('div');
            
            const colors = {
                success: 'bg-green-500',
                error: 'bg-red-500',
                warning: 'bg-yellow-500',
                info: 'bg-blue-500'
            };
            
            toast.className = `${colors[type]} text-white px-6 py-4 rounded-lg shadow-lg flex items-center animate-slide-in mb-2`;
            toast.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-circle' : 'info-circle'} mr-3"></i>
                <span>${message}</span>
                <button onclick="this.parentElement.remove()" class="ml-4 hover:text-white focus:outline-none">
                    <i class="fas fa-times"></i>
                </button>
            `;
            
            toastContainer.appendChild(toast);
            
            // Auto remove after 5 seconds
            setTimeout(() => {
                toast.remove();
            }, 5000);
        }
        
        // Show loading overlay
        function showLoading() {
            document.getElementById('loading-overlay').classList.remove('hidden');
        }
        
        // Hide loading overlay
        function hideLoading() {
            document.getElementById('loading-overlay').classList.add('hidden');
        }
        
        // Check if sidebar was collapsed
        (function() {
            if (localStorage.getItem('sidebarCollapsed') === 'true') {
                const sidebar = document.querySelector('.sidebar');
                const mainContent = document.getElementById('mainContent');
                const toggleIcon = document.querySelector('#sidebarToggle i');
                
                if (sidebar && mainContent && toggleIcon) {
                    sidebar.classList.add('collapsed');
                    mainContent.style.marginLeft = '5rem';
                    toggleIcon.classList.remove('fa-chevron-left');
                    toggleIcon.classList.add('fa-chevron-right');
                }
            }
        })();
    </script>
    
    <!-- Loading indicator for AJAX -->
    <script>
        // Show loading on form submit
        document.getElementById('filterForm')?.addEventListener('submit', function() {
            showLoading();
        });
        
        // Show loading on export links
        document.querySelectorAll('a[href*="export="]').forEach(link => {
            link.addEventListener('click', function(e) {
                showLoading();
            });
        });
    </script>
</body>
</html>