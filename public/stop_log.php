<?php
// public/stop_log.php
// Log a stop for a production sequence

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
if (!$auth->hasPermission('STOP_LOG')) {
    echo '<div class="p-8 text-center">
        <div class="text-red-600 text-xl">Access Denied</div>
        <p class="mt-2">You don\'t have permission to log stops.</p>
        <a href="sequences.php" class="mt-4 inline-block px-4 py-2 bg-blue-600 text-white rounded-lg">Return to Sequences</a>
    </div>';
    exit;
}

// Get sequence ID from URL
$sequenceId = $_GET['sequence_id'] ?? 0;
if (!$sequenceId) {
    header('Location: sequences.php');
    exit;
}

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'] ?? 0;

// Check what columns actually exist in the database
function getTableColumns($db, $table) {
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM $table");
        $stmt->execute();
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return $columns;
    } catch (Exception $e) {
        return [];
    }
}

// Get available columns
$availableColumns = getTableColumns($db, 'production_sequences');
$hasSequenceArret = in_array('sequence_arret', $availableColumns);
$hasStopCause = in_array('stop_cause', $availableColumns);
$hasNatureArret = in_array('nature_arret', $availableColumns);
$hasArretStartDatetime = in_array('arret_start_datetime', $availableColumns);
$hasDateArret = in_array('date_arret', $availableColumns);
$hasHeureArret = in_array('heure_arret', $availableColumns);
$hasStopDescription = in_array('stop_description', $availableColumns);
$hasArretRaison = in_array('arret_raison', $availableColumns);
$hasReportedBy = in_array('reported_by', $availableColumns);

// Get sequence details
try {
    $stmt = $db->prepare("
        SELECT ps.sequence_id, ps.code_sequence, ps.sequence_num, ps.titre_ouvrage, 
               ps.sequence_arret, ps.etat_sequence,
               s.nom as site_name,
               c.company_name as client_name
        FROM production_sequences ps
        LEFT JOIN sites s ON ps.site_id = s.site_id
        LEFT JOIN clients c ON ps.client_id = c.client_id
        WHERE ps.sequence_id = ?
    ");
    $stmt->execute([$sequenceId]);
    $sequence = $stmt->fetch();
    
    if (!$sequence) {
        throw new Exception('Sequence not found');
    }
    
    // Check if sequence is already in stop
    if ($sequence['sequence_arret'] == 1) {
        header('Location: stop_resolve.php?sequence_id=' . $sequenceId);
        exit;
    }
    
} catch (Exception $e) {
    die('Error loading sequence: ' . htmlspecialchars($e->getMessage()));
}

// Handle form submission
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();
        
        // Build update query based on available columns
        $updateFields = ['sequence_arret = 1'];
        $params = [':sequence_id' => $sequenceId];
        
        if ($hasArretStartDatetime) {
            // Use current datetime for start
            $arretStartDatetime = date('Y-m-d H:i:s');
            $updateFields[] = 'arret_start_datetime = :arret_start_datetime';
            $params[':arret_start_datetime'] = $arretStartDatetime;
        }
        
        if ($hasDateArret) {
            $updateFields[] = 'date_arret = :date_arret';
            $params[':date_arret'] = $_POST['date_arret'] ?? date('Y-m-d');
        }
        
        if ($hasHeureArret) {
            $updateFields[] = 'heure_arret = :heure_arret';
            $params[':heure_arret'] = $_POST['heure_arret'] ?? date('H:i:s');
        }
        
        if ($hasStopCause) {
            $updateFields[] = 'stop_cause = :stop_cause';
            $params[':stop_cause'] = $_POST['stop_cause'] ?? 'OTHER';
        }
        
        if ($hasNatureArret) {
            $updateFields[] = 'nature_arret = :nature_arret';
            $params[':nature_arret'] = $_POST['nature_arret'] ?? null;
        }
        
        if ($hasStopDescription) {
            $updateFields[] = 'stop_description = :stop_description';
            $params[':stop_description'] = $_POST['stop_description'] ?? null;
        }
        
        if ($hasArretRaison) {
            $updateFields[] = 'arret_raison = :arret_raison';
            $params[':arret_raison'] = $_POST['arret_raison'] ?? null;
        }
        
        if ($hasReportedBy) {
            $updateFields[] = 'reported_by = :reported_by';
            $params[':reported_by'] = $userId;
        }
        
        // Add heures_arret as NULL initially (will be calculated when resolved)
        if (in_array('heures_arret', $availableColumns)) {
            $updateFields[] = 'heures_arret = NULL';
        }
        
        $updateQuery = "UPDATE production_sequences SET " . implode(', ', $updateFields) . " WHERE sequence_id = :sequence_id";
        
        $stmt = $db->prepare($updateQuery);
        $stmt->execute($params);
        
        // Log the stop in a stops history table if it exists
        $tableExists = $db->query("SHOW TABLES LIKE 'production_stops'")->rowCount() > 0;
        if ($tableExists) {
            $stmt = $db->prepare("
                INSERT INTO production_stops (
                    sequence_id, stop_start_datetime, stop_cause, 
                    nature_arret, description, reported_by, created_at
                ) VALUES (
                    :sequence_id, :stop_start_datetime, :stop_cause,
                    :nature_arret, :description, :reported_by, NOW()
                )
            ");
            
            $stmt->execute([
                ':sequence_id' => $sequenceId,
                ':stop_start_datetime' => $arretStartDatetime ?? date('Y-m-d H:i:s'),
                ':stop_cause' => $_POST['stop_cause'] ?? 'OTHER',
                ':nature_arret' => $_POST['nature_arret'] ?? null,
                ':description' => $_POST['stop_description'] ?? $_POST['arret_raison'] ?? null,
                ':reported_by' => $userId
            ]);
        }
        
        $db->commit();
        $success = 'Stop logged successfully.';
        
        // Redirect after 2 seconds
        header("refresh:2;url=sequences.php");
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = 'Error logging stop: ' . htmlspecialchars($e->getMessage());
    }
}

// Get stop causes for dropdown
$stopCauses = [
    'TECHNICAL' => 'Problème technique',
    'MATERIAL' => 'Manque de matériel',
    'HUMAN' => 'Erreur humaine',
    'QUALITY' => 'Contrôle qualité',
    'PLANNING' => 'Problème de planning',
    'EXTERNAL' => 'Cause externe',
    'SAFETY' => 'Sécurité',
    'MAINTENANCE' => 'Maintenance',
    'OTHER' => 'Autre'
];

// Nature d'arrêt options
$natureArret = [
    'MAINTENANCE' => 'Maintenance préventive',
    'BREAKDOWN' => 'Panne',
    'SETUP' => 'Réglage/Changement de série',
    'CLEANING' => 'Nettoyage',
    'QUALITY' => 'Contrôle qualité',
    'SUPPLY' => 'Attente approvisionnement',
    'OPERATOR' => 'Absence opérateur',
    'MEETING' => 'Réunion',
    'BREAK' => 'Pause',
    'OTHER' => 'Autre'
];

// Get user's roles for permission checks
$userRoles = [];
if ($userId) {
    $stmt = $db->prepare("
        SELECT r.code, r.level 
        FROM user_roles ur 
        JOIN roles r ON ur.role_id = r.id 
        WHERE ur.user_id = ?
    ");
    $stmt->execute([$userId]);
    $userRoles = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get unread notification count
$notificationCount = 0;
try {
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$userId]);
    $result = $stmt->fetch();
    $notificationCount = $result['count'] ?? 0;
} catch (Exception $e) {
    $notificationCount = 0;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Stop - Production Sequences - SSD Enterprise</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .sidebar {
            transition: all 0.3s ease;
        }
        .sidebar.collapsed {
            width: 70px;
        }
        .sidebar.collapsed .nav-text {
            display: none;
        }
        .sidebar.collapsed .logo-text {
            display: none;
        }
        .sidebar.collapsed .user-info {
            display: none;
        }
        .main-content {
            transition: margin-left 0.3s ease;
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Navigation Sidebar (same as sequences.php) -->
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
                <?php if ($auth->hasPermission('USER_MANAGE')): ?>
                <li>
                    <a href="user-management.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-user-cog w-6"></i>
                        <span class="nav-text">User Management</span>
                    </a>
                </li>
                <?php endif; ?>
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
                    <li>
                        <a href="sequences.php" class="flex items-center space-x-3 p-2 rounded-lg hover:bg-gray-800 transition-colors text-sm">
                            <i class="fas fa-arrow-left text-blue-400 w-5"></i>
                            <span class="nav-text">Back to Sequences</span>
                        </a>
                    </li>
                    <li>
<a href="public/index.php" class="flex items-center space-x-3 p-2 rounded-lg hover:bg-red-900 transition-colors text-sm">
                            <i class="fas fa-sign-out-alt text-red-400 w-5"></i> REPLACE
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
    
    <!-- Main Content Area -->
    <div class="main-content ml-64 p-6">
        <!-- Top Header Bar -->
        <div class="flex items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">Log Production Stop</h1>
                <p class="text-gray-600 mt-1">Record a stop for the production sequence</p>
            </div>
            
            <!-- Top Right Actions -->
            <div class="flex items-center space-x-4">
                <a href="notifications.php" class="relative text-gray-600 hover:text-gray-900">
                    <i class="fas fa-bell text-xl"></i>
                    <?php if ($notificationCount > 0): ?>
                    <span class="absolute -top-1 -right-1 bg-red-500 text-white text-xs w-5 h-5 rounded-full flex items-center justify-center">
                        <?= $notificationCount ?>
                    </span>
                    <?php endif; ?>
                </a>
                
                <div class="relative">
                    <button id="userMenuButton" class="flex items-center space-x-2 focus:outline-none">
                        <div class="w-8 h-8 bg-blue-500 rounded-full flex items-center justify-center text-white">
                            <?= strtoupper(substr($_SESSION['user_name'] ?? 'U', 0, 1)) ?>
                        </div>
                        <span class="hidden md:inline text-gray-700"><?= htmlspecialchars($_SESSION['user_name'] ?? 'User') ?></span>
                        <i class="fas fa-chevron-down text-gray-500"></i>
                    </button>
                    
                    <div id="userDropdown" class="absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg z-50 hidden">
                        <div class="p-4 border-b">
                            <p class="font-medium"><?= htmlspecialchars($_SESSION['user_name'] ?? 'User') ?></p>
                            <p class="text-sm text-gray-500"><?= htmlspecialchars($_SESSION['user_email'] ?? '') ?></p>
                        </div>
                        <div class="p-2">
                            <a href="my-profile.php" class="flex items-center space-x-2 p-2 rounded hover:bg-gray-100">
                                <i class="fas fa-user-circle text-gray-500"></i>
                                <span>My Profile</span>
                            </a>
                            <a href="logout.php" class="flex items-center space-x-2 p-2 rounded hover:bg-gray-100 text-red-600">
                                <i class="fas fa-sign-out-alt"></i>
                                <span>Logout</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="max-w-4xl mx-auto">
            <?php if ($success): ?>
            <div class="mb-6 bg-green-50 border-l-4 border-green-500 text-green-700 p-4 rounded shadow">
                <div class="flex items-center">
                    <i class="fas fa-check-circle text-green-500 mr-3"></i>
                    <p><?= $success ?></p>
                </div>
                <p class="text-sm mt-2">Redirecting to sequences list...</p>
            </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
            <div class="mb-6 bg-red-50 border-l-4 border-red-500 text-red-700 p-4 rounded shadow">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-red-500 mr-3"></i>
                    <p><?= $error ?></p>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Sequence Info Card -->
            <div class="bg-white rounded-xl shadow-lg overflow-hidden mb-6">
                <div class="bg-gradient-to-r from-blue-600 to-blue-700 px-6 py-4">
                    <h2 class="text-white font-semibold text-lg">Sequence Information</h2>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Code Sequence</p>
                            <p class="text-lg font-semibold text-gray-900"><?= htmlspecialchars($sequence['code_sequence'] ?? '') ?></p>
                            <p class="text-sm text-gray-600 mt-1">#<?= htmlspecialchars($sequence['sequence_num'] ?? 'N/A') ?></p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Titre Ouvrage</p>
                            <p class="text-lg font-semibold text-gray-900"><?= htmlspecialchars($sequence['titre_ouvrage'] ?? 'N/A') ?></p>
                            <p class="text-sm text-gray-600 mt-1"><?= htmlspecialchars($sequence['client_name'] ?? '') ?></p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Site</p>
                            <p class="text-base font-medium text-gray-900"><?= htmlspecialchars($sequence['site_name'] ?? 'N/A') ?></p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Status Actuel</p>
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                <i class="fas fa-play-circle mr-1"></i>
                                En production
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Stop Log Form -->
            <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                <div class="bg-gradient-to-r from-yellow-500 to-yellow-600 px-6 py-4">
                    <h2 class="text-white font-semibold text-lg flex items-center">
                        <i class="fas fa-pause-circle mr-2"></i>
                        Log Stop Details
                    </h2>
                </div>
                
                <form method="POST" class="p-6">
                    <div class="space-y-6">
                        <!-- Stop Cause -->
                        <?php if ($hasStopCause): ?>
                        <div>
                            <label for="stop_cause" class="block text-sm font-medium text-gray-700 mb-2">
                                Cause de l'arrêt <span class="text-red-500">*</span>
                            </label>
                            <select id="stop_cause" name="stop_cause" required
                                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                <option value="">Sélectionnez une cause</option>
                                <?php foreach ($stopCauses as $value => $label): ?>
                                <option value="<?= $value ?>"><?= htmlspecialchars($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Nature de l'arrêt -->
                        <?php if ($hasNatureArret): ?>
                        <div>
                            <label for="nature_arret" class="block text-sm font-medium text-gray-700 mb-2">
                                Nature de l'arrêt
                            </label>
                            <select id="nature_arret" name="nature_arret"
                                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                <option value="">Sélectionnez une nature</option>
                                <?php foreach ($natureArret as $value => $label): ?>
                                <option value="<?= $value ?>"><?= htmlspecialchars($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Date and Time -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <?php if ($hasDateArret): ?>
                            <div>
                                <label for="date_arret" class="block text-sm font-medium text-gray-700 mb-2">
                                    Date d'arrêt <span class="text-red-500">*</span>
                                </label>
                                <input type="date" id="date_arret" name="date_arret" 
                                       value="<?= date('Y-m-d') ?>"
                                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($hasHeureArret): ?>
                            <div>
                                <label for="heure_arret" class="block text-sm font-medium text-gray-700 mb-2">
                                    Heure d'arrêt <span class="text-red-500">*</span>
                                </label>
                                <input type="time" id="heure_arret" name="heure_arret" 
                                       value="<?= date('H:i') ?>"
                                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($hasArretStartDatetime): ?>
                            <input type="hidden" name="arret_start_datetime" value="<?= date('Y-m-d H:i:s') ?>">
                            <?php endif; ?>
                        </div>
                        
                        <!-- Description / Raison -->
                        <div>
                            <?php if ($hasStopDescription): ?>
                            <label for="stop_description" class="block text-sm font-medium text-gray-700 mb-2">
                                Description détaillée
                            </label>
                            <textarea id="stop_description" name="stop_description" rows="4"
                                      class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                      placeholder="Décrivez la raison de l'arrêt en détail..."></textarea>
                            <?php elseif ($hasArretRaison): ?>
                            <label for="arret_raison" class="block text-sm font-medium text-gray-700 mb-2">
                                Raison de l'arrêt
                            </label>
                            <textarea id="arret_raison" name="arret_raison" rows="4"
                                      class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                      placeholder="Indiquez la raison de l'arrêt..."></textarea>
                            <?php else: ?>
                            <label for="description" class="block text-sm font-medium text-gray-700 mb-2">
                                Description
                            </label>
                            <textarea id="description" name="stop_description" rows="4"
                                      class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                      placeholder="Description de l'arrêt..."></textarea>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Impact Estimate -->
                        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                            <div class="flex items-start">
                                <i class="fas fa-clock text-yellow-600 mt-1 mr-3"></i>
                                <div>
                                    <p class="text-sm font-medium text-yellow-800">Impact sur la production</p>
                                    <p class="text-sm text-yellow-700 mt-1">
                                        La durée de l'arrêt sera calculée automatiquement lors de la reprise de production.
                                        Vous pourrez enregistrer la fin de l'arrêt via le bouton "Resolve Stop".
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Form Actions -->
                        <div class="flex items-center justify-end space-x-4 pt-4 border-t">
                            <a href="sequences.php" 
                               class="px-6 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                                Annuler
                            </a>
                            <button type="submit" 
                                    class="px-6 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500 transition-colors flex items-center">
                                <i class="fas fa-pause-circle mr-2"></i>
                                Log Stop
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Quick Tips -->
            <div class="mt-6 bg-blue-50 rounded-lg p-4">
                <h3 class="text-sm font-medium text-blue-800 flex items-center mb-2">
                    <i class="fas fa-info-circle mr-2"></i>
                    Informations
                </h3>
                <ul class="text-sm text-blue-700 space-y-1">
                    <li>• L'arrêt sera immédiatement enregistré dans le système</li>
                    <li>• La séquence apparaîtra avec le statut "En Arrêt" dans la liste</li>
                    <li>• Vous pourrez ajouter des détails supplémentaires lors de la résolution de l'arrêt</li>
                    <li>• Un historique complet des arrêts est conservé pour analyse</li>
                </ul>
            </div>
        </div>
    </div>
    
    <!-- JavaScript -->
    <script>
    // Toggle sidebar collapse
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
    
    // User dropdown
    document.getElementById('userMenuButton').addEventListener('click', function(e) {
        e.stopPropagation();
        document.getElementById('userDropdown').classList.toggle('hidden');
    });
    
    // Close dropdowns when clicking outside
    document.addEventListener('click', function(e) {
        const userDropdown = document.getElementById('userDropdown');
        const userButton = document.getElementById('userMenuButton');
        
        if (userDropdown && userButton &&
            !userDropdown.contains(e.target) &&
            !userButton.contains(e.target)) {
            userDropdown.classList.add('hidden');
        }
    });
    
    // Set default date and time to current
    document.addEventListener('DOMContentLoaded', function() {
        const dateInput = document.getElementById('date_arret');
        const timeInput = document.getElementById('heure_arret');
        
        if (dateInput && !dateInput.value) {
            const today = new Date().toISOString().split('T')[0];
            dateInput.value = today;
        }
        
        if (timeInput && !timeInput.value) {
            const now = new Date();
            const hours = String(now.getHours()).padStart(2, '0');
            const minutes = String(now.getMinutes()).padStart(2, '0');
            timeInput.value = `${hours}:${minutes}`;
        }
    });
    </script>
</body>
</html>