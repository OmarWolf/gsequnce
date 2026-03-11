<?php
// public/new-sequence.php
// Create new sequence with auto-increment code (Format: SYY-XXXX) and approval workflow

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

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

session_start();

// Check authentication
$auth = new Auth();
if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

// Check permissions
if (!$auth->hasPermission('SEQUENCE_CREATE')) {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied: No permission to create sequences']);
    exit;
}

// Get database connection
try {
    $db = Database::getInstance()->getConnection();
    $userId = $_SESSION['user_id'] ?? 0;
    
    // Get user role and level
    $userRole = $_SESSION['user_role'] ?? '';
    
    // Get user's highest role level
    $stmt = $db->prepare("
        SELECT COALESCE(MAX(r.level), 0) as level
        FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = ?
    ");
    $stmt->execute([$userId]);
    $result = $stmt->fetch();
    $userLevel = $result['level'] ?? 0;
    
    // Determine if user is admin (level >= 80)
    $isAdmin = $userLevel >= 80;
    $needsApproval = !$isAdmin;
    
    // Fetch data for dropdowns
    $sites = $db->query("SELECT site_id, nom FROM sites WHERE is_active = TRUE ORDER BY nom")->fetchAll(PDO::FETCH_ASSOC);
    $clients = $db->query("SELECT client_id, company_name FROM clients WHERE status = 'ACTIVE' ORDER BY company_name")->fetchAll(PDO::FETCH_ASSOC);
    $decortiqueurs = $db->query("SELECT decortiqueur_id, code, full_name FROM decortiqueurs WHERE is_active = TRUE ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    die("Database connection failed: " . $e->getMessage());
}

/**
 * Generate next code sequence in format SYY-XXXX (e.g., S26-0001)
 */
function generateNextSequenceCode($db) {
    $currentYear = date('y');
    $prefix = "S{$currentYear}-";
    
    try {
        $stmt = $db->prepare("SELECT code_sequence FROM production_sequences WHERE code_sequence LIKE ? ORDER BY code_sequence DESC LIMIT 1");
        $stmt->execute([$prefix . '%']);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result && !empty($result['code_sequence'])) {
            $parts = explode('-', $result['code_sequence']);
            if (count($parts) === 2) {
                $lastNumber = (int)$parts[1];
                $nextNumber = $lastNumber + 1;
            } else {
                $nextNumber = 1;
            }
        } else {
            $nextNumber = 1;
        }
        
        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    } catch (Exception $e) {
        error_log("Error generating sequence code: " . $e->getMessage());
        return $prefix . '0001';
    }
}

/**
 * Generate a simple numeric sequence number for internal DB tracking
 */
function generateSequenceNumber($db) {
    try {
        $stmt = $db->query("SELECT MAX(CAST(sequence_num AS UNSIGNED)) as max_num FROM production_sequences");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $maxNum = $result['max_num'] ? (int)$result['max_num'] : 0;
        return $maxNum + 1;
    } catch (Exception $e) {
        error_log("Error generating sequence number: " . $e->getMessage());
        return 1;
    }
}

$nextCodeSequence = generateNextSequenceCode($db);
$nextSequenceNum = generateSequenceNumber($db);

// Get status message if any
$statusMessage = $_GET['message'] ?? '';
$statusType = $_GET['type'] ?? 'info';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Sequence - SSD Enterprise</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <style>
        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
        }
        ::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 4px;
        }
        ::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: #a1a1a1;
        }
        
        /* Smooth transitions */
        input, select, textarea, button {
            transition: all 0.2s ease-in-out;
        }
        
        /* Focus styles */
        input:focus, select:focus, textarea:focus {
            outline: none;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        
        /* Approval badge animation */
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.7; }
        }
        .approval-badge {
            animation: pulse 2s infinite;
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Navigation Sidebar (same as approvals.php) -->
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
                    <i class="fas fa-user"></i>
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
                    <a href="sequences.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-list-ol w-6"></i>
                        <span class="nav-text">Production Sequences</span>
                    </a>
                </li>
                <li>
                    <a href="approvals.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-check-circle w-6"></i>
                        <span class="nav-text">Approbations</span>
                        <?php if (!$isAdmin): ?>
                        <!-- Show pending count for consultants -->
                        <?php
                        try {
                            $pendingStmt = $db->prepare("SELECT COUNT(*) as count FROM production_sequences WHERE approval_status = 'PENDING' AND created_by = ?");
                            $pendingStmt->execute([$userId]);
                            $pendingCount = $pendingStmt->fetch()['count'] ?? 0;
                            if ($pendingCount > 0): ?>
                            <span class="ml-auto bg-yellow-500 text-white text-xs px-2 py-1 rounded-full nav-text">
                                <?= $pendingCount ?>
                            </span>
                        <?php endif; } catch (Exception $e) {} ?>
                        <?php endif; ?>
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
                <li>
                    <a href="stop_analysis.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-chart-bar w-6"></i>
                        <span class="nav-text">Stop Analysis</span>
                    </a>
                </li>
                <li>
                    <a href="public/index.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-red-900 transition-colors mt-4">
                        <i class="fas fa-sign-out-alt w-6"></i>
                        <span class="nav-text">Déconnexion</span>
                    </a>
                </li>
            </ul>
        </div>
        
        <!-- Collapse Toggle -->
        <div class="absolute -right-3 top-6">
            <button id="sidebarToggle" class="bg-gray-800 text-white p-2 rounded-full shadow-lg hover:bg-gray-700">
                <i class="fas fa-chevron-left text-sm"></i>
            </button>
        </div>
    </div>
    
    <!-- Main Content Area -->
    <div class="main-content ml-64 p-6">
        <!-- Top Header Bar -->
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">Create New Sequence</h1>
                <p class="text-gray-600 mt-1">Add a new production sequence to the system</p>
            </div>
            
            <!-- Quick Actions -->
            <div class="flex items-center space-x-3">
                <a href="sequences.php" class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors">
                    <i class="fas fa-arrow-left mr-2"></i>Back to List
                </a>
            </div>
        </div>

        <!-- Approval Notice for Consultants -->
        <?php if ($needsApproval): ?>
        <div class="mb-6 bg-yellow-50 border-l-4 border-yellow-400 p-4 rounded-lg shadow-sm">
            <div class="flex items-start">
                <div class="flex-shrink-0">
                    <i class="fas fa-clock text-yellow-500 text-xl"></i>
                </div>
                <div class="ml-3 flex-1">
                    <p class="text-sm font-medium text-yellow-800">Approval Required</p>
                    <p class="text-sm text-yellow-700 mt-1">
                        As a consultant, sequences you create will require admin approval before they become active. 
                        You will be notified once your sequence is approved or if changes are requested.
                    </p>
                    <div class="mt-3 flex items-center">
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                            <i class="fas fa-info-circle mr-1"></i> Status: Pending Approval
                        </span>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Success Message -->
        <?php if ($statusMessage): ?>
        <div class="mb-6 bg-green-50 border-l-4 border-green-400 p-4 rounded-lg shadow-sm">
            <div class="flex items-center">
                <i class="fas fa-check-circle text-green-500 mr-3 text-xl"></i>
                <p class="text-green-700"><?= htmlspecialchars($statusMessage) ?></p>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Main Form -->
        <div class="bg-white shadow-xl rounded-2xl overflow-hidden border border-gray-100">
            <form id="sequenceForm" action="../api/sequences/create.php" method="POST" class="p-8">
                <!-- Hidden Fields -->
                <input type="hidden" name="user_id" value="<?= htmlspecialchars($userId) ?>">
                <input type="hidden" name="sequence_num" value="<?= htmlspecialchars($nextSequenceNum) ?>">
                <input type="hidden" name="num_squence" value="<?= htmlspecialchars($nextSequenceNum) ?>">
                <input type="hidden" name="etat_sequence" value="<?= $needsApproval ? '9' : '10' ?>"> <!-- 9=En attente, 10=Créée -->
                
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <!-- Left Column -->
                    <div class="space-y-8">
                        <!-- Basic Information Card -->
                        <div class="bg-gradient-to-br from-blue-50 to-white rounded-2xl p-6 border border-blue-100 shadow-sm">
                            <div class="flex items-center mb-6">
                                <div class="p-3 bg-blue-100 rounded-xl mr-4">
                                    <i class="fas fa-hashtag text-blue-600"></i>
                                </div>
                                <h3 class="text-xl font-semibold text-gray-900">Sequence Information</h3>
                                <?php if ($needsApproval): ?>
                                <span class="ml-auto px-3 py-1 bg-yellow-100 text-yellow-800 text-xs font-medium rounded-full approval-badge">
                                    <i class="fas fa-clock mr-1"></i> Pending Approval
                                </span>
                                <?php else: ?>
                                <span class="ml-auto px-3 py-1 bg-green-100 text-green-800 text-xs font-medium rounded-full">
                                    <i class="fas fa-check-circle mr-1"></i> Auto-Approved
                                </span>
                                <?php endif; ?>
                            </div>
                            
                            <div class="space-y-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-barcode mr-1"></i> Code Sequence
                                    </label>
                                    <div class="relative">
                                        <input type="text" name="code_sequence" 
                                               value="<?= htmlspecialchars($nextCodeSequence) ?>"
                                               readonly
                                               class="w-full px-4 py-3 border border-blue-200 rounded-xl bg-blue-50 text-blue-700 font-bold font-mono text-lg shadow-inner">
                                        <div class="absolute inset-y-0 right-0 flex items-center pr-3">
                                            <i class="fas fa-lock text-blue-400"></i>
                                        </div>
                                    </div>
                                    <p class="text-xs text-gray-500 mt-2">Format: S[Year]-[Number] - Auto-generated</p>
                                </div>
                            </div>
                        </div>

                        <!-- Location Card -->
                        <div class="bg-gradient-to-br from-green-50 to-white rounded-2xl p-6 border border-green-100 shadow-sm">
                            <div class="flex items-center mb-6">
                                <div class="p-3 bg-green-100 rounded-xl mr-4">
                                    <i class="fas fa-map-marker-alt text-green-600"></i>
                                </div>
                                <h3 class="text-xl font-semibold text-gray-900">Location & Parties</h3>
                            </div>
                            
                            <div class="space-y-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-industry mr-1"></i> Site <span class="text-red-500">*</span>
                                    </label>
                                    <select name="site_id" required 
                                            class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 hover:border-blue-400">
                                        <option value="">-- Select Site --</option>
                                        <?php foreach ($sites as $site): ?>
                                            <option value="<?= htmlspecialchars($site['site_id']) ?>">
                                                <?= htmlspecialchars($site['nom']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-building mr-1"></i> Client <span class="text-red-500">*</span>
                                    </label>
                                    <select name="client_id" required 
                                            class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 hover:border-blue-400">
                                        <option value="">-- Select Client --</option>
                                        <?php foreach ($clients as $client): ?>
                                            <option value="<?= htmlspecialchars($client['client_id']) ?>">
                                                <?= htmlspecialchars($client['company_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-user-tie mr-1"></i> Décortiqueur <span class="text-red-500">*</span>
                                    </label>
                                    <select name="decortiqueur_id" required 
                                            class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 hover:border-blue-400">
                                        <option value="">-- Select Décortiqueur --</option>
                                        <?php foreach ($decortiqueurs as $dec): ?>
                                            <option value="<?= htmlspecialchars($dec['decortiqueur_id']) ?>">
                                                <?= htmlspecialchars($dec['full_name']) ?> 
                                                <span class="text-gray-500">(<?= htmlspecialchars($dec['code']) ?>)</span>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-qrcode mr-1"></i> Décortiqueur Code
                                    </label>
                                    <input type="text" name="code_dcortiquer" 
                                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200"
                                           placeholder="Enter décortiqueur code">
                                </div>
                            </div>
                        </div>

                        <!-- Production Details Card -->
                        <div class="bg-gradient-to-br from-orange-50 to-white rounded-2xl p-6 border border-orange-100 shadow-sm">
                            <div class="flex items-center mb-6">
                                <div class="p-3 bg-orange-100 rounded-xl mr-4">
                                    <i class="fas fa-weight-scale text-orange-600"></i>
                                </div>
                                <h3 class="text-xl font-semibold text-gray-900">Production Details</h3>
                            </div>
                            
                            <div class="space-y-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            <i class="fas fa-weight-hanging mr-1"></i> Poids Fabrication (kg) <span class="text-red-500">*</span>
                                        </label>
                                        <div class="relative">
                                            <input type="number" step="0.001" min="0" name="pds_fabrication" 
                                                   value="0.000" required 
                                                   class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                                            <div class="absolute inset-y-0 right-0 flex items-center pr-3">
                                                <span class="text-gray-500">kg</span>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            <i class="fas fa-file-invoice-dollar mr-1"></i> Poids Facturation (kg) <span class="text-red-500">*</span>
                                        </label>
                                        <div class="relative">
                                            <input type="number" step="0.001" min="0" name="pds_facturation" 
                                                   value="0.000" required 
                                                   class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                                            <div class="absolute inset-y-0 right-0 flex items-center pr-3">
                                                <span class="text-gray-500">kg</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="flex items-center p-4 bg-gray-50 rounded-xl">
                                    <input type="checkbox" id="encours_fabrication" name="encours_fabrication" value="1" 
                                           class="h-5 w-5 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                                    <label for="encours_fabrication" class="ml-3 flex-1">
                                        <span class="block text-sm font-medium text-gray-700">En cours de fabrication</span>
                                        <span class="block text-xs text-gray-500">Check if production is currently in progress</span>
                                    </label>
                                    <i class="fas fa-spinner text-blue-500 ml-2"></i>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column -->
                    <div class="space-y-8">
                        <!-- Work Description Card -->
                        <div class="bg-gradient-to-br from-purple-50 to-white rounded-2xl p-6 border border-purple-100 shadow-sm">
                            <div class="flex items-center mb-6">
                                <div class="p-3 bg-purple-100 rounded-xl mr-4">
                                    <i class="fas fa-file-alt text-purple-600"></i>
                                </div>
                                <h3 class="text-xl font-semibold text-gray-900">Work Description</h3>
                            </div>
                            
                            <div class="space-y-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-heading mr-1"></i> Titre Ouvrage <span class="text-red-500">*</span>
                                    </label>
                                    <textarea name="titre_ouvrage" rows="3" required 
                                              class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200"
                                              placeholder="Enter work title..."></textarea>
                                </div>
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            <i class="fas fa-cube mr-1"></i> Type Ouvrage <span class="text-red-500">*</span>
                                        </label>
                                        <input type="text" name="type_ouvrage" required 
                                               class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200"
                                               placeholder="e.g., Type A">
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            <i class="fas fa-puzzle-piece mr-1"></i> Assemblage <span class="text-red-500">*</span>
                                        </label>
                                        <input type="text" name="assemblage" required 
                                               class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200"
                                               placeholder="e.g., Assembly type">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Dates & Status Card -->
                        <div class="bg-gradient-to-br from-teal-50 to-white rounded-2xl p-6 border border-teal-100 shadow-sm">
                            <div class="flex items-center mb-6">
                                <div class="p-3 bg-teal-100 rounded-xl mr-4">
                                    <i class="fas fa-calendar-alt text-teal-600"></i>
                                </div>
                                <h3 class="text-xl font-semibold text-gray-900">Dates & Status</h3>
                            </div>
                            
                            <div class="space-y-6">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            <i class="fas fa-calendar-day mr-1"></i> Date Production <span class="text-red-500">*</span>
                                        </label>
                                        <input type="date" name="production_date" value="<?= date('Y-m-d') ?>" required 
                                               class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            <i class="fas fa-truck mr-1"></i> Date Livraison <span class="text-red-500">*</span>
                                        </label>
                                        <input type="date" name="livraison_date" required 
                                               class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                                    </div>
                                </div>
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            <i class="fas fa-map-pin mr-1"></i> À Livrer <span class="text-red-500">*</span>
                                        </label>
                                        <input type="text" name="a_liver" required 
                                               class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200"
                                               placeholder="Delivery location">
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">
                                            <i class="fas fa-calendar-check mr-1"></i> Point Date <span class="text-red-500">*</span>
                                        </label>
                                        <input type="date" name="point_date" required 
                                               class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200">
                                    </div>
                                </div>
                                
                                <!-- Status Summary -->
                                <div class="p-4 bg-gray-50 rounded-xl">
                                    <div class="flex items-center justify-between">
                                        <div>
                                            <span class="block text-sm font-medium text-gray-700">Sequence Status</span>
                                            <span class="block text-xs text-gray-500 mt-1">
                                                <?php if ($needsApproval): ?>
                                                Will be created as "En attente" and requires admin approval
                                                <?php else: ?>
                                                Will be created as "Créée" and immediately active
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                        <?php if ($needsApproval): ?>
                                        <span class="px-3 py-1 bg-yellow-100 text-yellow-800 text-sm font-medium rounded-full">
                                            <i class="fas fa-clock mr-1"></i> Pending Approval
                                        </span>
                                        <?php else: ?>
                                        <span class="px-3 py-1 bg-green-100 text-green-800 text-sm font-medium rounded-full">
                                            <i class="fas fa-check-circle mr-1"></i> Active
                                        </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Additional Information Card -->
                        <div class="bg-gradient-to-br from-indigo-50 to-white rounded-2xl p-6 border border-indigo-100 shadow-sm">
                            <div class="flex items-center mb-6">
                                <div class="p-3 bg-indigo-100 rounded-xl mr-4">
                                    <i class="fas fa-info-circle text-indigo-600"></i>
                                </div>
                                <h3 class="text-xl font-semibold text-gray-900">Additional Information</h3>
                            </div>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-balance-scale mr-1"></i> Numéro Pesage <span class="text-red-500">*</span>
                                    </label>
                                    <input type="text" name="numero_pesage" required 
                                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200"
                                           placeholder="Weight number">
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-folder mr-1"></i> Dossier Numéro <span class="text-red-500">*</span>
                                    </label>
                                    <input type="text" name="dossier_numro" required 
                                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200"
                                           placeholder="Folder number">
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-code mr-1"></i> Code Chantier <span class="text-red-500">*</span>
                                    </label>
                                    <input type="text" name="code_chantier" required 
                                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200"
                                           placeholder="Site code">
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-hard-hat mr-1"></i> Chantier <span class="text-red-500">*</span>
                                    </label>
                                    <input type="text" name="chantier" required 
                                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200"
                                           placeholder="Construction site">
                                </div>
                            </div>
                        </div>

                        <!-- Comments Card -->
                        <div class="bg-gradient-to-br from-gray-50 to-white rounded-2xl p-6 border border-gray-200 shadow-sm">
                            <div class="flex items-center mb-6">
                                <div class="p-3 bg-gray-100 rounded-xl mr-4">
                                    <i class="fas fa-comments text-gray-600"></i>
                                </div>
                                <h3 class="text-xl font-semibold text-gray-900">Comments</h3>
                            </div>
                            
                            <div class="space-y-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-comment-dots mr-1"></i> Commentaire 1
                                    </label>
                                    <textarea name="commentaire1" rows="2" 
                                              class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200"
                                              placeholder="Additional notes..."></textarea>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">
                                        <i class="fas fa-comment-medical mr-1"></i> Commentaire 2
                                    </label>
                                    <textarea name="commentaire2" rows="2" 
                                              class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200"
                                              placeholder="More notes..."></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="mt-12 pt-8 border-t border-gray-200 flex justify-end space-x-4">
                    <a href="sequences.php" 
                       class="px-8 py-3.5 border border-gray-300 rounded-xl text-gray-700 hover:bg-gray-50 transition-all duration-200 hover:shadow-md flex items-center">
                        <i class="fas fa-times mr-2"></i> Cancel
                    </a>
                    <button type="submit" 
                            class="px-8 py-3.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-xl hover:from-blue-700 hover:to-indigo-700 transition-all duration-200 hover:shadow-lg flex items-center">
                        <i class="fas fa-save mr-2"></i> 
                        <?= $needsApproval ? 'Submit for Approval' : 'Create Sequence' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('sequenceForm');
        const submitBtn = form.querySelector('button[type="submit"]');
        const needsApproval = <?= json_encode($needsApproval) ?>;
        
        // Set minimum dates for date inputs
        const today = new Date().toISOString().split('T')[0];
        const dateInputs = form.querySelectorAll('input[type="date"]');
        dateInputs.forEach(input => {
            input.min = today;
        });
        
        // Set livraison_date to tomorrow by default
        const livraisonDate = form.querySelector('input[name="livraison_date"]');
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        livraisonDate.value = tomorrow.toISOString().split('T')[0];
        
        // Set point_date to today + 3 days
        const pointDate = form.querySelector('input[name="point_date"]');
        const pointDateValue = new Date();
        pointDateValue.setDate(pointDateValue.getDate() + 3);
        pointDate.value = pointDateValue.toISOString().split('T')[0];
        
        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            
            // Validate required fields
            const requiredFields = form.querySelectorAll('[required]');
            let isValid = true;
            let firstInvalidField = null;
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    isValid = false;
                    field.classList.add('border-red-500', 'bg-red-50');
                    
                    if (!firstInvalidField) {
                        firstInvalidField = field;
                    }
                } else {
                    field.classList.remove('border-red-500', 'bg-red-50');
                }
            });
            
            if (!isValid) {
                // Scroll to first invalid field
                if (firstInvalidField) {
                    firstInvalidField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    firstInvalidField.focus();
                }
                
                await Swal.fire({
                    icon: 'error',
                    title: 'Missing Information',
                    text: 'Please fill in all required fields marked with *',
                    confirmButtonColor: '#3b82f6',
                });
                return;
            }
            
            // Validate date order
            const productionDate = new Date(form.querySelector('input[name="production_date"]').value);
            const livraisonDate = new Date(form.querySelector('input[name="livraison_date"]').value);
            
            if (livraisonDate < productionDate) {
                await Swal.fire({
                    icon: 'warning',
                    title: 'Date Validation',
                    text: 'Delivery date cannot be before production date',
                    confirmButtonColor: '#3b82f6',
                });
                return;
            }
            
            // Custom confirmation message based on user role
            const confirmTitle = needsApproval ? 'Submit for Approval?' : 'Create Sequence?';
            const confirmText = needsApproval 
                ? 'This sequence will be submitted for admin approval. You will be notified once it is approved.'
                : 'Are you sure you want to create this new sequence?';
            
            // Confirm submission
            const confirmResult = await Swal.fire({
                title: confirmTitle,
                text: confirmText,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#3b82f6',
                cancelButtonColor: '#6b7280',
                confirmButtonText: needsApproval ? 'Yes, submit for approval' : 'Yes, create it!',
                cancelButtonText: 'Cancel'
            });
            
            if (!confirmResult.isConfirmed) {
                return;
            }
            
            // Prepare form data
            const formData = new FormData(form);
            const originalText = submitBtn.innerHTML;
            
            // Show loading state
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>' + 
                (needsApproval ? 'Submitting...' : 'Creating...');
            submitBtn.disabled = true;
            
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    let successMessage = result.message || (needsApproval 
                        ? 'Sequence submitted for approval successfully' 
                        : 'Sequence created successfully');
                    
                    await Swal.fire({
                        icon: 'success',
                        title: 'Success!',
                        text: successMessage,
                        confirmButtonColor: '#10b981',
                    });
                    
                    // Redirect after success
                    setTimeout(() => {
                        window.location.href = result.redirect || (needsApproval ? 'approvals.php' : 'sequences.php');
                    }, 1500);
                    
                } else {
                    let errorMessage = result.message || 'An error occurred';
                    
                    // Add validation errors if present
                    if (result.errors && Array.isArray(result.errors)) {
                        errorMessage += '\n\n' + result.errors.join('\n');
                    }
                    
                    await Swal.fire({
                        icon: 'error',
                        title: needsApproval ? 'Submission Failed' : 'Creation Failed',
                        html: errorMessage.replace(/\n/g, '<br>'),
                        confirmButtonColor: '#3b82f6',
                    });
                }
            } catch (error) {
                console.error('Network error:', error);
                await Swal.fire({
                    icon: 'error',
                    title: 'Network Error',
                    text: 'Please check your connection and try again',
                    confirmButtonColor: '#3b82f6',
                });
            } finally {
                // Restore button state
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }
        });
        
        // Real-time validation feedback
        const inputs = form.querySelectorAll('input, select, textarea');
        inputs.forEach(input => {
            input.addEventListener('blur', function() {
                if (this.hasAttribute('required') && !this.value.trim()) {
                    this.classList.add('border-red-500', 'bg-red-50');
                } else {
                    this.classList.remove('border-red-500', 'bg-red-50');
                }
            });
            
            input.addEventListener('input', function() {
                if (this.value.trim()) {
                    this.classList.remove('border-red-500', 'bg-red-50');
                    this.classList.add('border-green-300', 'bg-green-50');
                    
                    // Remove green highlight after 1 second
                    setTimeout(() => {
                        this.classList.remove('border-green-300', 'bg-green-50');
                    }, 1000);
                }
            });
        });
    });
    </script>

    <script>
    // Sidebar toggle
    let sidebarCollapsed = false;
    document.getElementById('sidebarToggle').addEventListener('click', function() {
        sidebarCollapsed = !sidebarCollapsed;
        const sidebar = document.querySelector('.sidebar');
        const mainContent = document.querySelector('.main-content');
        const toggleIcon = this.querySelector('i');
        
        if (sidebarCollapsed) {
            sidebar.classList.add('collapsed');
            mainContent.classList.remove('ml-64');
            mainContent.classList.add('ml-16');
            toggleIcon.classList.remove('fa-chevron-left');
            toggleIcon.classList.add('fa-chevron-right');
        } else {
            sidebar.classList.remove('collapsed');
            mainContent.classList.remove('ml-16');
            mainContent.classList.add('ml-64');
            toggleIcon.classList.remove('fa-chevron-right');
            toggleIcon.classList.add('fa-chevron-left');
        }
    });
    </script>
</body>
</html>