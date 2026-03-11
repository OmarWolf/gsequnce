<?php
// public/stop_resolve.php
// Resolve a stop for a production sequence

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
if (!$auth->hasPermission('STOP_RESOLVE')) {
    echo '<div class="p-8 text-center">
        <div class="text-red-600 text-xl">Access Denied</div>
        <p class="mt-2">You don\'t have permission to resolve stops.</p>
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
$hasHeuresArret = in_array('heures_arret', $availableColumns);
$hasArretStartDatetime = in_array('arret_start_datetime', $availableColumns);
$hasArretEndDatetime = in_array('arret_end_datetime', $availableColumns);
$hasDateArret = in_array('date_arret', $availableColumns);
$hasHeureArret = in_array('heure_arret', $availableColumns);
$hasNatureArret = in_array('nature_arret', $availableColumns);
$hasStopDescription = in_array('stop_description', $availableColumns);
$hasArretRaison = in_array('arret_raison', $availableColumns);
$hasResolutionNotes = in_array('resolution_notes', $availableColumns);
$hasResolvedBy = in_array('resolved_by', $availableColumns);
$hasResolvedAt = in_array('resolved_at', $availableColumns);
$hasStopDuration = in_array('stop_duration', $availableColumns);

// Get sequence details with stop information
try {
    // Build dynamic SELECT based on available columns
    $selectFields = [
        'ps.sequence_id', 'ps.code_sequence', 'ps.sequence_num', 'ps.titre_ouvrage',
        'ps.sequence_arret', 'ps.etat_sequence', 'ps.pds_fabrication', 'ps.pds_facturation',
        's.nom as site_name',
        'c.company_name as client_name'
    ];
    
    if ($hasArretStartDatetime) {
        $selectFields[] = 'ps.arret_start_datetime';
    }
    if ($hasDateArret) {
        $selectFields[] = 'ps.date_arret';
    }
    if ($hasHeureArret) {
        $selectFields[] = 'ps.heure_arret';
    }
    if ($hasStopCause) {
        $selectFields[] = 'ps.stop_cause';
    }
    if ($hasNatureArret) {
        $selectFields[] = 'ps.nature_arret';
    }
    if ($hasStopDescription) {
        $selectFields[] = 'ps.stop_description';
    }
    if ($hasArretRaison) {
        $selectFields[] = 'ps.arret_raison';
    }
    if ($hasHeuresArret) {
        $selectFields[] = 'ps.heures_arret';
    }
    
    $selectClause = implode(', ', $selectFields);
    
    $stmt = $db->prepare("
        SELECT $selectClause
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
    
    // Check if sequence is actually in stop
    if ($sequence['sequence_arret'] != 1) {
        header('Location: sequences.php');
        exit;
    }
    
    // Calculate current stop duration if start time exists
    $stopDuration = null;
    $stopStartTime = null;
    
    if ($hasArretStartDatetime && !empty($sequence['arret_start_datetime'])) {
        $stopStartTime = new DateTime($sequence['arret_start_datetime']);
        $now = new DateTime();
        $interval = $stopStartTime->diff($now);
        $stopDuration = $interval->h + ($interval->days * 24) + ($interval->i / 60);
        $stopDuration = round($stopDuration, 1);
    }
    
} catch (Exception $e) {
    die('Error loading sequence: ' . htmlspecialchars($e->getMessage()));
}

// Get stop history if table exists
$stopHistory = null;
$tableExists = $db->query("SHOW TABLES LIKE 'production_stops'")->rowCount() > 0;
if ($tableExists) {
    try {
        $stmt = $db->prepare("
            SELECT * FROM production_stops 
            WHERE sequence_id = ? AND stop_end_datetime IS NULL
            ORDER BY stop_start_datetime DESC
            LIMIT 1
        ");
        $stmt->execute([$sequenceId]);
        $stopHistory = $stmt->fetch();
    } catch (Exception $e) {
        // Table exists but query failed - ignore
    }
}

// Handle form submission
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();
        
        // Calculate stop duration
        $calculatedHeuresArret = null;
        $arretEndDatetime = date('Y-m-d H:i:s');
        
        if ($hasArretStartDatetime && !empty($sequence['arret_start_datetime'])) {
            $start = new DateTime($sequence['arret_start_datetime']);
            $end = new DateTime($arretEndDatetime);
            $interval = $start->diff($end);
            $calculatedHeuresArret = $interval->h + ($interval->days * 24) + ($interval->i / 60);
            $calculatedHeuresArret = round($calculatedHeuresArret, 2);
        } elseif ($hasDateArret && $hasHeureArret && !empty($sequence['date_arret']) && !empty($sequence['heure_arret'])) {
            // Try to combine date_arret and heure_arret
            try {
                $start = new DateTime($sequence['date_arret'] . ' ' . $sequence['heure_arret']);
                $end = new DateTime($arretEndDatetime);
                $interval = $start->diff($end);
                $calculatedHeuresArret = $interval->h + ($interval->days * 24) + ($interval->i / 60);
                $calculatedHeuresArret = round($calculatedHeuresArret, 2);
            } catch (Exception $e) {
                $calculatedHeuresArret = 0;
            }
        }
        
        // Build update query based on available columns
        $updateFields = ['sequence_arret = 0'];
        $params = [':sequence_id' => $sequenceId];
        
        if ($hasHeuresArret) {
            $updateFields[] = 'heures_arret = :heures_arret';
            $params[':heures_arret'] = $calculatedHeuresArret ?? $_POST['manual_duration'] ?? 0;
        }
        
        if ($hasArretEndDatetime) {
            $updateFields[] = 'arret_end_datetime = :arret_end_datetime';
            $params[':arret_end_datetime'] = $arretEndDatetime;
        }
        
        if ($hasResolutionNotes) {
            $updateFields[] = 'resolution_notes = :resolution_notes';
            $params[':resolution_notes'] = $_POST['resolution_notes'] ?? null;
        }
        
        if ($hasResolvedBy) {
            $updateFields[] = 'resolved_by = :resolved_by';
            $params[':resolved_by'] = $userId;
        }
        
        if ($hasResolvedAt) {
            $updateFields[] = 'resolved_at = :resolved_at';
            $params[':resolved_at'] = $arretEndDatetime;
        }
        
        // Update stop cause or add resolution cause if column exists
        if ($hasStopCause && !empty($_POST['resolved_cause'])) {
            $updateFields[] = 'stop_cause = :stop_cause';
            $params[':stop_cause'] = $_POST['resolved_cause'];
        }
        
        $updateQuery = "UPDATE production_sequences SET " . implode(', ', $updateFields) . " WHERE sequence_id = :sequence_id";
        
        $stmt = $db->prepare($updateQuery);
        $stmt->execute($params);
        
        // Update stop history table if it exists
        if ($tableExists) {
            // Check if there's an open stop record
            if ($stopHistory) {
                $stmt = $db->prepare("
                    UPDATE production_stops 
                    SET stop_end_datetime = :stop_end_datetime,
                        stop_duration_hours = :stop_duration_hours,
                        resolution_notes = :resolution_notes,
                        resolved_by = :resolved_by
                    WHERE stop_id = :stop_id
                ");
                
                $stmt->execute([
                    ':stop_end_datetime' => $arretEndDatetime,
                    ':stop_duration_hours' => $calculatedHeuresArret ?? $_POST['manual_duration'] ?? 0,
                    ':resolution_notes' => $_POST['resolution_notes'] ?? null,
                    ':resolved_by' => $userId,
                    ':stop_id' => $stopHistory['stop_id']
                ]);
            } else {
                // Insert a new stop resolution record
                $stmt = $db->prepare("
                    INSERT INTO production_stops (
                        sequence_id, stop_start_datetime, stop_end_datetime,
                        stop_duration_hours, stop_cause, nature_arret,
                        description, resolution_notes, reported_by, resolved_by
                    ) VALUES (
                        :sequence_id, :stop_start_datetime, :stop_end_datetime,
                        :stop_duration_hours, :stop_cause, :nature_arret,
                        :description, :resolution_notes, :reported_by, :resolved_by
                    )
                ");
                
                $stmt->execute([
                    ':sequence_id' => $sequenceId,
                    ':stop_start_datetime' => $sequence['arret_start_datetime'] ?? ($sequence['date_arret'] . ' ' . $sequence['heure_arret'] ?? date('Y-m-d H:i:s', strtotime('-1 hour'))),
                    ':stop_end_datetime' => $arretEndDatetime,
                    ':stop_duration_hours' => $calculatedHeuresArret ?? $_POST['manual_duration'] ?? 0,
                    ':stop_cause' => $sequence['stop_cause'] ?? $_POST['resolved_cause'] ?? 'OTHER',
                    ':nature_arret' => $sequence['nature_arret'] ?? null,
                    ':description' => $sequence['stop_description'] ?? $sequence['arret_raison'] ?? null,
                    ':resolution_notes' => $_POST['resolution_notes'] ?? null,
                    ':reported_by' => $sequence['reported_by'] ?? $userId,
                    ':resolved_by' => $userId
                ]);
            }
        }
        
        // Log notification for supervisors if table exists - FIXED VERSION
        $notifTableExists = $db->query("SHOW TABLES LIKE 'notifications'")->rowCount() > 0;
        if ($notifTableExists) {
            try {
                // Notify users with supervisor/manager level roles (level >= 50)
                $stmt = $db->prepare("
                    INSERT INTO notifications (user_id, type, title, message, link, created_at)
                    SELECT DISTINCT u.id, 'stop_resolved', 'Stop Résolu', 
                           CONCAT('Arrêt résolu pour la séquence ', :code_sequence, ' (Durée: ', :duration, ' heures)'),
                           CONCAT('detailed-sequence.php?id=', :sequence_id),
                           NOW()
                    FROM users u
                    JOIN user_roles ur ON u.id = ur.user_id
                    JOIN roles r ON ur.role_id = r.id
                    WHERE r.level >= 50
                    AND u.is_active = 1
                    AND u.id != :current_user
                ");
                
                $stmt->execute([
                    ':code_sequence' => $sequence['code_sequence'],
                    ':duration' => $calculatedHeuresArret ?? $_POST['manual_duration'] ?? 0,
                    ':sequence_id' => $sequenceId,
                    ':current_user' => $userId
                ]);
            } catch (Exception $e) {
                // Log error but don't stop the resolution process
                error_log("Notification error: " . $e->getMessage());
            }
        }
        
        $db->commit();
        $success = 'Stop resolved successfully. Duration: ' . number_format($calculatedHeuresArret ?? $_POST['manual_duration'] ?? 0, 1) . ' hours.';
        
        // Redirect after 3 seconds
        header("refresh:3;url=detailed-sequence.php?id=" . $sequenceId);
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = 'Error resolving stop: ' . htmlspecialchars($e->getMessage());
    }
}

// Stop cause labels for display
$stopCauseLabels = [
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

// Nature d'arrêt labels
$natureArretLabels = [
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
    <title>Resolve Stop - Production Sequences - SSD Enterprise</title>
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
                <li>
                    <a href="stop_analysis.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-chart-bar w-6"></i>
                        <span class="nav-text">Stop Analysis</span>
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
                        <a href="detailed-sequence.php?id=<?= $sequenceId ?>" class="flex items-center space-x-3 p-2 rounded-lg hover:bg-gray-800 transition-colors text-sm">
                            <i class="fas fa-info-circle text-green-400 w-5"></i>
                            <span class="nav-text">View Sequence</span>
                        </a>
                    </li>
                    <li>
                        <a href="public/index.php" class="flex items-center space-x-3 p-2 rounded-lg hover:bg-red-900 transition-colors text-sm">
                            <i class="fas fa-sign-out-alt text-red-400 w-5"></i>
                            <span class="nav-text">Logout</span>
                        </a> REPLACE
<<<<<<< SEARCH
                            <a href="logout.php" class="flex items-center space-x-2 p-2 rounded hover:bg-gray-100 text-red-600">
                                <i class="fas fa-sign-out-alt"></i>
                                <span>Logout</span>
                            </a>
=======
                            <a href="public/index.php" class="flex items-center space-x-2 p-2 rounded hover:bg-gray-100 text-red-600">
                                <i class="fas fa-sign-out-alt"></i>
                                <span>Logout</span>
                            </a> REPLACE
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
                <h1 class="text-2xl font-bold text-gray-900">Resolve Production Stop</h1>
                <p class="text-gray-600 mt-1">Record the resolution of the stop and calculate downtime</p>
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
                    <div>
                        <p class="font-medium"><?= $success ?></p>
                        <p class="text-sm mt-1">Redirecting to sequence details...</p>
                    </div>
                </div>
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
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                <i class="fas fa-pause-circle mr-1"></i>
                                En Arrêt
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Stop Information Card -->
            <div class="bg-white rounded-xl shadow-lg overflow-hidden mb-6">
                <div class="bg-gradient-to-r from-red-500 to-red-600 px-6 py-4">
                    <h2 class="text-white font-semibold text-lg flex items-center">
                        <i class="fas fa-info-circle mr-2"></i>
                        Stop Details
                    </h2>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <?php if ($hasStopCause && !empty($sequence['stop_cause'])): ?>
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Cause de l'arrêt</p>
                            <p class="text-base font-medium text-gray-900">
                                <?= htmlspecialchars($stopCauseLabels[$sequence['stop_cause']] ?? $sequence['stop_cause']) ?>
                            </p>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($hasNatureArret && !empty($sequence['nature_arret'])): ?>
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Nature de l'arrêt</p>
                            <p class="text-base font-medium text-gray-900">
                                <?= htmlspecialchars($natureArretLabels[$sequence['nature_arret']] ?? $sequence['nature_arret']) ?>
                            </p>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($hasArretStartDatetime && !empty($sequence['arret_start_datetime'])): ?>
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Début de l'arrêt</p>
                            <p class="text-base font-medium text-gray-900">
                                <?= date('d/m/Y H:i', strtotime($sequence['arret_start_datetime'])) ?>
                            </p>
                        </div>
                        <?php elseif ($hasDateArret && !empty($sequence['date_arret'])): ?>
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Date d'arrêt</p>
                            <p class="text-base font-medium text-gray-900">
                                <?= date('d/m/Y', strtotime($sequence['date_arret'])) ?>
                                <?php if ($hasHeureArret && !empty($sequence['heure_arret'])): ?>
                                à <?= htmlspecialchars($sequence['heure_arret']) ?>
                                <?php endif; ?>
                            </p>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($stopDuration !== null): ?>
                        <div class="md:col-span-2 bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                            <div class="flex items-start">
                                <i class="fas fa-clock text-yellow-600 mt-1 mr-3"></i>
                                <div>
                                    <p class="text-sm font-medium text-yellow-800">Durée actuelle de l'arrêt</p>
                                    <p class="text-2xl font-bold text-yellow-900"><?= number_format($stopDuration, 1) ?> heures</p>
                                    <p class="text-sm text-yellow-700 mt-1">
                                        Depuis le <?= date('d/m/Y H:i', strtotime($sequence['arret_start_datetime'])) ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($hasStopDescription && !empty($sequence['stop_description'])): ?>
                        <div class="md:col-span-2">
                            <p class="text-sm text-gray-500 mb-1">Description</p>
                            <p class="text-base text-gray-900 bg-gray-50 p-3 rounded-lg">
                                <?= nl2br(htmlspecialchars($sequence['stop_description'])) ?>
                            </p>
                        </div>
                        <?php elseif ($hasArretRaison && !empty($sequence['arret_raison'])): ?>
                        <div class="md:col-span-2">
                            <p class="text-sm text-gray-500 mb-1">Raison de l'arrêt</p>
                            <p class="text-base text-gray-900 bg-gray-50 p-3 rounded-lg">
                                <?= nl2br(htmlspecialchars($sequence['arret_raison'])) ?>
                            </p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Resolve Stop Form -->
            <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                <div class="bg-gradient-to-r from-green-500 to-green-600 px-6 py-4">
                    <h2 class="text-white font-semibold text-lg flex items-center">
                        <i class="fas fa-play-circle mr-2"></i>
                        Resolve Stop
                    </h2>
                </div>
                
                <form method="POST" class="p-6">
                    <div class="space-y-6">
                        <!-- Manual Duration Override (if no start time) -->
                        <?php if ($stopDuration === null): ?>
                        <div>
                            <label for="manual_duration" class="block text-sm font-medium text-gray-700 mb-2">
                                Durée de l'arrêt (heures) <span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input type="number" id="manual_duration" name="manual_duration" 
                                       step="0.1" min="0" required
                                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                       placeholder="0.0">
                                <span class="absolute right-3 top-2 text-gray-500">heures</span>
                            </div>
                            <p class="text-xs text-gray-500 mt-1">
                                <i class="fas fa-info-circle"></i>
                                Entrez la durée totale de l'arrêt en heures (ex: 1.5 pour 1h30)
                            </p>
                        </div>
                        <?php else: ?>
                        <input type="hidden" name="manual_duration" value="<?= $stopDuration ?>">
                        <?php endif; ?>
                        
                        <!-- Resolution Cause (optional - can update stop cause) -->
                        <?php if ($hasStopCause): ?>
                        <div>
                            <label for="resolved_cause" class="block text-sm font-medium text-gray-700 mb-2">
                                Cause finale (optionnel)
                            </label>
                            <select id="resolved_cause" name="resolved_cause"
                                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                <option value="">Conserver la cause actuelle</option>
                                <?php foreach ($stopCauseLabels as $value => $label): ?>
                                <option value="<?= $value ?>" <?= ($sequence['stop_cause'] ?? '') == $value ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($label) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Resolution Notes -->
                        <div>
                            <label for="resolution_notes" class="block text-sm font-medium text-gray-700 mb-2">
                                Notes de résolution
                            </label>
                            <textarea id="resolution_notes" name="resolution_notes" rows="4"
                                      class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                      placeholder="Décrivez les actions prises pour résoudre l'arrêt, les causes identifiées, les mesures correctives..."></textarea>
                        </div>
                        
                        <!-- Production Impact -->
                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                            <div class="flex items-start">
                                <i class="fas fa-chart-line text-blue-600 mt-1 mr-3"></i>
                                <div>
                                    <p class="text-sm font-medium text-blue-800">Impact sur la production</p>
                                    <p class="text-sm text-blue-700 mt-1">
                                        Poids fabrication: <?= number_format($sequence['pds_fabrication'] ?? 0, 2) ?> kg<br>
                                        Poids facturation: <?= number_format($sequence['pds_facturation'] ?? 0, 2) ?> kg
                                    </p>
                                    <p class="text-xs text-blue-600 mt-2">
                                        <i class="fas fa-info-circle"></i>
                                        La production pourra reprendre après résolution de l'arrêt.
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Form Actions -->
                        <div class="flex items-center justify-end space-x-4 pt-4 border-t">
                            <a href="detailed-sequence.php?id=<?= $sequenceId ?>" 
                               class="px-6 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                                Annuler
                            </a>
                            <button type="submit" 
                                    class="px-6 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors flex items-center">
                                <i class="fas fa-play-circle mr-2"></i>
                                Resolve Stop
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Historical Stops Summary -->
            <?php if ($tableExists): ?>
            <?php
            // Get stop history for this sequence
            $historyStmt = $db->prepare("
                SELECT * FROM production_stops 
                WHERE sequence_id = ? 
                ORDER BY stop_start_datetime DESC
                LIMIT 5
            ");
            $historyStmt->execute([$sequenceId]);
            $stopHistoryList = $historyStmt->fetchAll();
            
            if (count($stopHistoryList) > 0):
            ?>
            <div class="mt-6 bg-white rounded-xl shadow-lg overflow-hidden">
                <div class="bg-gray-50 px-6 py-4 border-b">
                    <h3 class="text-lg font-semibold text-gray-900 flex items-center">
                        <i class="fas fa-history mr-2"></i>
                        Recent Stop History
                    </h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Start</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">End</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Duration</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Cause</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Resolved By</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($stopHistoryList as $stop): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <?= date('d/m/Y H:i', strtotime($stop['stop_start_datetime'])) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <?= $stop['stop_end_datetime'] ? date('d/m/Y H:i', strtotime($stop['stop_end_datetime'])) : 'En cours' ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <?php if ($stop['stop_duration_hours']): ?>
                                    <?= number_format($stop['stop_duration_hours'], 1) ?> h
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <?= htmlspecialchars($stopCauseLabels[$stop['stop_cause']] ?? $stop['stop_cause'] ?? 'N/A') ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    User #<?= $stop['resolved_by'] ?? 'N/A' ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
            <?php endif; ?>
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
    
    // Confirm before resolving
    document.querySelector('form')?.addEventListener('submit', function(e) {
        const duration = <?= $stopDuration ?? 'null' ?>;
        if (duration === null) {
            const manualDuration = document.getElementById('manual_duration');
            if (manualDuration && manualDuration.value <= 0) {
                e.preventDefault();
                alert('Please enter a valid stop duration.');
            }
        }
    });
    </script>
</body>
</html>