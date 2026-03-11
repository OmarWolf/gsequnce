<?php
// public/edit-sequence.php
// Edit sequence with stop duration tracking - COMPLETE FIXED VERSION WITH PRODUCTION STATUS

// Enable debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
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
$configDir = dirname(__DIR__) . '/config';
require_once $configDir . '/Database.php';
require_once $configDir . '/Auth.php';

use SSD\Config\Auth;
use SSD\Config\Database;

// Check authentication
$auth = new Auth();
if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

// Check permissions
if (!$auth->hasPermission('SEQUENCE_UPDATE')) {
    echo '<div class="p-8 text-center">
        <div class="text-red-600 text-xl">Access Denied</div>
        <p class="mt-2">You don\'t have permission to edit sequences.</p>
    </div>';
    exit;
}

try {
    $db = Database::getInstance()->getConnection();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    echo '<div class="p-8 text-center">
        <div class="text-red-600 text-xl">Database Error</div>
        <p class="mt-2">' . htmlspecialchars($e->getMessage()) . '</p>
    </div>';
    exit;
}

$userId = $_SESSION['user_id'] ?? 0;
$sequenceId = $_GET['id'] ?? 0;

if (!$sequenceId) {
    echo '<div class="p-8 text-center">
        <div class="text-red-600 text-xl">Invalid Request</div>
        <p class="mt-2">No sequence ID provided.</p>
        <a href="sequences.php" class="mt-4 inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
            <i class="fas fa-arrow-left mr-2"></i>
            Back to Sequences
        </a>
    </div>';
    exit;
}

// Get sequence data
try {
    $stmt = $db->prepare("
        SELECT ps.*, 
               s.nom as site_name, 
               c.company_name as client_name,
               d.code as decortiqueur_code, 
               d.full_name as decortiqueur_name,
               CONCAT(u.first_name, ' ', u.last_name) as created_by_name,
               CONCAT(u2.first_name, ' ', u2.last_name) as updated_by_name
        FROM production_sequences ps
        LEFT JOIN sites s ON ps.site_id = s.site_id
        LEFT JOIN clients c ON ps.client_id = c.client_id
        LEFT JOIN decortiqueurs d ON ps.decortiqueur_id = d.decortiqueur_id
        LEFT JOIN users u ON ps.created_by = u.id
        LEFT JOIN users u2 ON ps.updated_by = u2.id
        WHERE ps.sequence_id = ?
    ");
    $stmt->execute([$sequenceId]);
    $sequence = $stmt->fetch();
    
    if (!$sequence) {
        throw new Exception("Sequence not found");
    }
    
    // Debug: Log current etat_sequence value
    error_log("Current etat_sequence for sequence {$sequenceId}: " . ($sequence['etat_sequence'] ?? 'NULL'));
    
    // Check if sequence is in approval queue
    $queueStmt = $db->prepare("
        SELECT sq.*, 
               CONCAT(u.first_name, ' ', u.last_name) as requester_name
        FROM sequence_approval_queue sq
        LEFT JOIN users u ON sq.requester_id = u.id
        WHERE JSON_EXTRACT(sq.sequence_data, '$.sequence_id') = ? 
        AND sq.status = 'PENDING'
        AND JSON_EXTRACT(sq.sequence_data, '$.request_type') = 'UPDATE'
        ORDER BY sq.created_at DESC
        LIMIT 1
    ");
    $queueStmt->execute([$sequenceId]);
    $pendingRequest = $queueStmt->fetch();
    
    if ($pendingRequest) {
        $pendingRequest['sequence_data'] = json_decode($pendingRequest['sequence_data'], true);
    }
    
} catch (Exception $e) {
    echo '<div class="p-8 text-center">
        <div class="text-red-600 text-xl">Error Loading Sequence</div>
        <p class="mt-2">' . htmlspecialchars($e->getMessage()) . '</p>
        <a href="sequences.php" class="mt-4 inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
            <i class="fas fa-arrow-left mr-2"></i>
            Back to Sequences
        </a>
    </div>';
    exit;
}

// Get user role level
try {
    $levelStmt = $db->prepare("
        SELECT COALESCE(MAX(r.level), 0) as level
        FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = ?
    ");
    $levelStmt->execute([$userId]);
    $levelResult = $levelStmt->fetch();
    $userLevel = $levelResult['level'] ?? 0;
    $isAdmin = $userLevel >= 80;
} catch (Exception $e) {
    $userLevel = 0;
    $isAdmin = false;
}

// Check if locked
$isLocked = false;
if (isset($sequence['is_locked'])) {
    $isLocked = (bool)$sequence['is_locked'];
}

// If there's a pending request, show pending approval page
if ($pendingRequest && $isLocked) {
    ?>
    <!DOCTYPE html>
    <html lang="fr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Pending Approval - SSD Enterprise</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style>
            .notification {
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 9999;
                min-width: 300px;
                max-width: 500px;
                animation: slideIn 0.3s ease-out;
            }
            @keyframes slideIn {
                from { transform: translateX(100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
            .change-item {
                border-left: 3px solid #fbbf24;
            }
            .fade-out {
                animation: fadeOut 5s ease-in-out forwards;
            }
            @keyframes fadeOut {
                0% { opacity: 1; }
                70% { opacity: 1; }
                100% { opacity: 0; }
            }
        </style>
    </head>
    <body class="bg-gray-50">
        <!-- Notification Container -->
        <div id="notificationContainer" class="notification"></div>

        <div class="max-w-7xl mx-auto p-6">
            <div class="bg-white shadow-lg rounded-xl overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-yellow-50 to-amber-50">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xl font-semibold text-gray-900">
                            <i class="fas fa-clock mr-2 text-yellow-600"></i>
                            Modification en attente d'approbation
                        </h2>
                        <a href="detailed-sequence.php?id=<?= $sequenceId ?>" class="text-gray-600 hover:text-gray-900 p-2 rounded-full hover:bg-white transition-colors">
                            <i class="fas fa-times text-lg"></i>
                        </a>
                    </div>
                </div>
                <div class="p-6">
                    <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4 mb-6">
                        <div class="flex">
                            <div class="flex-shrink-0">
                                <i class="fas fa-info-circle text-yellow-400"></i>
                            </div>
                            <div class="ml-3">
                                <p class="text-sm text-yellow-700">
                                    Cette séquence est actuellement verrouillée car une demande de modification est en attente d'approbation.
                                </p>
                                <p class="text-xs text-yellow-600 mt-1">
                                    Demandé par <?= htmlspecialchars($pendingRequest['requester_name'] ?? 'Inconnu') ?> le <?= date('d/m/Y H:i', strtotime($pendingRequest['created_at'])) ?>
                                </p>
                            </div>
                        </div>
                    </div>
                    
                    <h3 class="text-lg font-medium mb-4">Modifications proposées:</h3>
                    
                    <div class="space-y-3 mb-6">
                        <?php if (isset($pendingRequest['sequence_data']['changes']) && !empty($pendingRequest['sequence_data']['changes'])): ?>
                            <?php foreach ($pendingRequest['sequence_data']['changes'] as $field => $change): ?>
                                <div class="bg-gray-50 p-3 rounded border border-gray-200 change-item">
                                    <p class="font-medium text-sm mb-2"><?= ucfirst(str_replace('_', ' ', $field)) ?></p>
                                    <div class="grid grid-cols-2 gap-4 text-sm">
                                        <div>
                                            <p class="text-gray-500 text-xs">Valeur actuelle</p>
                                            <p class="text-gray-700 line-through"><?= htmlspecialchars($change['old'] ?? '') ?></p>
                                        </div>
                                        <div>
                                            <p class="text-green-600 text-xs">Nouvelle valeur</p>
                                            <p class="text-green-700"><?= htmlspecialchars($change['new'] ?? '') ?></p>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-gray-500">Aucun détail de modification disponible.</p>
                        <?php endif; ?>
                    </div>
                    
                    <div class="flex justify-end space-x-3">
                        <?php if ($isAdmin): ?>
                            <a href="approve-update.php?queue_id=<?= $pendingRequest['queue_id'] ?>&action=reject" 
                               class="px-5 py-2.5 border border-red-300 text-red-700 rounded-lg hover:bg-red-50 transition-colors">
                                <i class="fas fa-times mr-2"></i>
                                Rejeter
                            </a>
                            <a href="approve-update.php?queue_id=<?= $pendingRequest['queue_id'] ?>&action=approve" 
                               class="px-5 py-2.5 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors">
                                <i class="fas fa-check mr-2"></i>
                                Approuver
                            </a>
                        <?php else: ?>
                            <a href="detailed-sequence.php?id=<?= $sequenceId ?>" 
                               class="px-5 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                                <i class="fas fa-eye mr-2"></i>
                                Voir les détails
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <script>
        function showNotification(message, type = 'success') {
            const container = document.getElementById('notificationContainer');
            const notificationId = 'notif-' + Date.now();
            
            let bgColor, borderColor, textColor, icon;
            if (type === 'success') {
                bgColor = 'bg-green-100';
                borderColor = 'border-green-500';
                textColor = 'text-green-800';
                icon = 'check-circle';
            } else if (type === 'warning') {
                bgColor = 'bg-yellow-100';
                borderColor = 'border-yellow-500';
                textColor = 'text-yellow-800';
                icon = 'exclamation-triangle';
            } else {
                bgColor = 'bg-red-100';
                borderColor = 'border-red-500';
                textColor = 'text-red-800';
                icon = 'exclamation-circle';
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
            
            if (type === 'success') {
                setTimeout(() => {
                    const elem = document.getElementById(notificationId);
                    if (elem) {
                        elem.classList.add('fade-out');
                        setTimeout(() => {
                            if (elem && elem.parentNode) elem.remove();
                        }, 5000);
                    }
                }, 100);
            }
            
            return notificationId;
        }

        // Check for URL parameters
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('pending')) {
                showNotification('Une demande de modification est déjà en attente pour cette séquence.', 'warning');
            }
        });
        </script>
    </body>
    </html>
    <?php
    exit;
}

if ($isLocked && !$pendingRequest) {
    echo '<div class="p-8 text-center">
        <div class="text-yellow-600 text-xl">Sequence is Locked</div>
        <p class="mt-2">This sequence is locked and cannot be edited.</p>
        <a href="detailed-sequence.php?id=' . $sequenceId . '" class="mt-4 inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
            <i class="fas fa-eye mr-2"></i>
            View Details
        </a>
    </div>';
    exit;
}

// ============================================
// FIXED: Determine current production status based on database values
// ============================================
$productionStatus = 'fabrication'; // Default

// Get the current etat_sequence value from the database
$currentEtatSequence = isset($sequence['etat_sequence']) ? (int)$sequence['etat_sequence'] : null;
$currentEncoursFabrication = isset($sequence['encours_fabrication']) ? (int)$sequence['encours_fabrication'] : 0;

// Map database values to UI status
if ($currentEtatSequence === 10) {
    $productionStatus = 'fabrication';
} elseif ($currentEtatSequence === 20) {
    $productionStatus = 'production';
} elseif ($currentEtatSequence === 30) {
    $productionStatus = 'acheve';
} elseif ($currentEtatSequence === 0) {
    $productionStatus = 'production'; // Créée maps to production
} elseif ($currentEncoursFabrication === 1) {
    $productionStatus = 'fabrication';
}

// Debug output in HTML comments
echo "<!-- DEBUG: Current etat_sequence = {$currentEtatSequence}, encours_fabrication = {$currentEncoursFabrication}, mapped status = {$productionStatus} -->";
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Sequence - SSD Enterprise</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .loading {
            opacity: 0.7;
            cursor: not-allowed;
        }
        .error-field {
            border-color: #ef4444 !important;
            border-width: 2px !important;
        }
        .success-message {
            background-color: #d1fae5;
            border-color: #10b981;
            color: #065f46;
        }
        .error-message {
            background-color: #fee2e2;
            border-color: #ef4444;
            color: #991b1b;
        }
        .warning-message {
            background-color: #fef3c7;
            border-color: #f59e0b;
            color: #92400e;
        }
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
            max-width: 500px;
            animation: slideIn 0.3s ease-out;
        }
        @keyframes slideIn {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        /* Status Button Styles */
        .status-btn {
            transition: all 0.2s ease;
            border: 2px solid transparent;
        }
        .status-btn.active {
            border-color: #3b82f6;
            transform: scale(1.02);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }
        .status-fabrication.active {
            background-color: #fef3c7;
            color: #92400e;
        }
        .status-production.active {
            background-color: #dbeafe;
            color: #1e40af;
        }
        .status-acheve.active {
            background-color: #d1fae5;
            color: #065f46;
        }
        
        /* Read-only field styles */
        .readonly-field {
            background-color: #f3f4f6;
            cursor: not-allowed;
            opacity: 0.7;
        }
        .readonly-field:focus {
            outline: none;
            ring: none;
            border-color: #d1d5db;
        }
        .editable-field {
            background-color: white;
        }
        .section-locked {
            position: relative;
        }
        .section-locked::after {
            content: '🔒';
            position: absolute;
            top: 10px;
            right: 10px;
            font-size: 14px;
            opacity: 0.5;
        }
        .lock-icon {
            color: #9ca3af;
            margin-left: 5px;
            font-size: 12px;
        }
        .admin-badge {
            background-color: #fbbf24;
            color: #78350f;
        }
        .consultant-badge {
            background-color: #93c5fd;
            color: #1e3a8a;
        }
        .fade-out {
            animation: fadeOut 5s ease-in-out forwards;
        }
        @keyframes fadeOut {
            0% { opacity: 1; }
            70% { opacity: 1; }
            100% { opacity: 0; }
        }
        .debug-console {
            background-color: #1e1e1e;
            color: #00ff00;
            font-family: monospace;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 10px;
            display: none;
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Notification Container -->
    <div id="notificationContainer" class="notification"></div>
    
    <!-- Debug Console (hidden by default, press Ctrl+Shift+D to show) -->
    <div id="debugConsole" class="debug-console fixed bottom-4 left-4 z-50 max-w-md overflow-auto" style="display: none;">
        <div class="flex justify-between items-center mb-2">
            <span class="text-white font-bold">DEBUG CONSOLE</span>
            <button onclick="document.getElementById('debugConsole').style.display='none'" class="text-gray-400 hover:text-white">✕</button>
        </div>
        <div id="debugOutput"></div>
    </div>
    
    <div class="max-w-7xl mx-auto p-6">
        <div class="bg-white shadow-lg rounded-xl overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-blue-50 to-indigo-50">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-xl font-semibold text-gray-900">
                                <i class="fas fa-edit mr-2 text-blue-600"></i>
                                Edit Sequence
                            </h2>
                            <span class="px-2 py-1 text-xs rounded-full <?= $isAdmin ? 'admin-badge' : 'consultant-badge' ?>">
                                <?= $isAdmin ? 'Mode Admin (Modification directe)' : 'Mode Consultant (Nécessite approbation)' ?>
                            </span>
                            <?php if ($sequence['approval_status'] === 'APPROVED'): ?>
                                <span class="px-2 py-1 bg-green-100 text-green-800 text-xs rounded-full">
                                    <i class="fas fa-check-circle mr-1"></i> Approuvé
                                </span>
                            <?php endif; ?>
                        </div>
                        <p class="text-sm text-gray-600 mt-1 flex items-center">
                            <i class="fas fa-info-circle mr-1 text-blue-500"></i>
                            <span class="font-medium">Sequence:</span> <?= htmlspecialchars($sequence['code_sequence']) ?>
                        </p>
                        <?php if (!$isAdmin): ?>
                            <p class="text-xs text-amber-600 mt-1">
                                <i class="fas fa-exclamation-triangle mr-1"></i>
                                Les modifications nécessiteront une approbation par un administrateur
                            </p>
                        <?php endif; ?>
                    </div>
                    <a href="detailed-sequence.php?id=<?= $sequenceId ?>" class="text-gray-600 hover:text-gray-900 p-2 rounded-full hover:bg-white transition-colors">
                        <i class="fas fa-times text-lg"></i>
                    </a>
                </div>
                <div class="text-sm text-gray-600 mt-2 flex flex-wrap gap-4 border-t border-blue-200 pt-2">
                    <span><i class="fas fa-user mr-1 text-gray-400"></i> Créé par: <?= htmlspecialchars($sequence['created_by_name'] ?? 'N/A') ?></span>
                    <span><i class="fas fa-calendar mr-1 text-gray-400"></i> <?= $sequence['created_at'] ? date('d/m/Y', strtotime($sequence['created_at'])) : 'N/A' ?></span>
                    <?php if ($sequence['updated_by_name']): ?>
                        <span><i class="fas fa-edit mr-1 text-gray-400"></i> Modifié par: <?= htmlspecialchars($sequence['updated_by_name']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            
            <form id="sequenceForm" method="POST" action="../api/sequences/update.php">
                <input type="hidden" name="sequence_id" value="<?= htmlspecialchars($sequence['sequence_id']) ?>">
                <input type="hidden" name="user_id" value="<?= htmlspecialchars($userId) ?>">
                
                <!-- Hidden inputs for disabled fields -->
                <input type="hidden" name="site_id" value="<?= htmlspecialchars($sequence['site_id']) ?>">
                <input type="hidden" name="client_id" value="<?= htmlspecialchars($sequence['client_id']) ?>">
                <input type="hidden" name="decortiqueur_id" value="<?= htmlspecialchars($sequence['decortiqueur_id']) ?>">
                <input type="hidden" name="code_dcortiquer" value="<?= htmlspecialchars($sequence['code_dcortiquer'] ?? '') ?>">
                <input type="hidden" name="pds_fabrication" value="<?= htmlspecialchars($sequence['pds_fabrication'] ?? '0.000') ?>">
                <input type="hidden" name="pds_facturation" value="<?= htmlspecialchars($sequence['pds_facturation'] ?? '0.000') ?>">
                <input type="hidden" name="titre_ouvrage" value="<?= htmlspecialchars($sequence['titre_ouvrage'] ?? '') ?>">
                <input type="hidden" name="type_ouvrage" value="<?= htmlspecialchars($sequence['type_ouvrage'] ?? '') ?>">
                <input type="hidden" name="assemblage" value="<?= htmlspecialchars($sequence['assemblage'] ?? '') ?>">
                <input type="hidden" name="production_date" value="<?= htmlspecialchars($sequence['production_date'] ?? '') ?>">
                <input type="hidden" name="livraison_date" value="<?= htmlspecialchars($sequence['livraison_date'] ?? '') ?>">
                <input type="hidden" name="a_liver" value="<?= htmlspecialchars($sequence['a_liver'] ?? '') ?>">
                <input type="hidden" name="point_date" value="<?= htmlspecialchars($sequence['point_date'] ?? '') ?>">
                <input type="hidden" name="numero_pesage" value="<?= htmlspecialchars($sequence['numero_pesage'] ?? '') ?>">
                <input type="hidden" name="dossier_numro" value="<?= htmlspecialchars($sequence['dossier_numro'] ?? '') ?>">
                <input type="hidden" name="code_chantier" value="<?= htmlspecialchars($sequence['code_chantier'] ?? '') ?>">
                <input type="hidden" name="chantier" value="<?= htmlspecialchars($sequence['chantier'] ?? '') ?>">
                <input type="hidden" name="commentaire1" value="<?= htmlspecialchars($sequence['commentaire1'] ?? '') ?>">
                <input type="hidden" name="commentaire2" value="<?= htmlspecialchars($sequence['commentaire2'] ?? '') ?>">
                <input type="hidden" name="code_sequence" value="<?= htmlspecialchars($sequence['code_sequence'] ?? '') ?>">
                
                <!-- Production Status Hidden Fields -->
                <input type="hidden" name="production_status" id="productionStatus" value="<?= htmlspecialchars($productionStatus) ?>">
                <input type="hidden" name="encours_fabrication" id="encoursFabrication" value="<?= htmlspecialchars($sequence['encours_fabrication'] ?? '0') ?>">
                <input type="hidden" name="etat_sequence" id="etatSequence" value="<?= htmlspecialchars($sequence['etat_sequence'] ?? '0') ?>">
                
                <div class="p-6">
                    <!-- Production Status Buttons - EDITABLE -->
                    <div class="mb-8 bg-white p-6 rounded-xl shadow-sm border-2 border-blue-200 relative">
                        <div class="absolute top-3 right-3 bg-blue-100 text-blue-800 text-xs px-2 py-1 rounded-full">
                            <i class="fas fa-pen mr-1"></i>Éditable
                        </div>
                        <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                            <i class="fas fa-chart-line mr-2 text-blue-600"></i>
                            Statut de Production
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <!-- En Fabrication Button (10) -->
                            <button type="button" id="statusFabrication" 
                                    class="status-btn status-fabrication p-4 rounded-lg border-2 text-center transition-all <?= $productionStatus == 'fabrication' ? 'active border-blue-500 bg-yellow-50' : 'border-gray-200 hover:border-yellow-300 hover:bg-yellow-50' ?>"
                                    onclick="setProductionStatus('fabrication')">
                                <div class="flex flex-col items-center">
                                    <i class="fas fa-cogs text-3xl mb-2 <?= $productionStatus == 'fabrication' ? 'text-yellow-600' : 'text-gray-400' ?>"></i>
                                    <span class="font-semibold <?= $productionStatus == 'fabrication' ? 'text-yellow-800' : 'text-gray-600' ?>">En Fabrication</span>
                                    <span class="text-xs mt-1 <?= $productionStatus == 'fabrication' ? 'text-yellow-600' : 'text-gray-400' ?>">Production en cours (code 10)</span>
                                </div>
                            </button>
                            
                            <!-- En Production Button (20) -->
                            <button type="button" id="statusProduction" 
                                    class="status-btn status-production p-4 rounded-lg border-2 text-center transition-all <?= $productionStatus == 'production' ? 'active border-blue-500 bg-blue-50' : 'border-gray-200 hover:border-blue-300 hover:bg-blue-50' ?>"
                                    onclick="setProductionStatus('production')">
                                <div class="flex flex-col items-center">
                                    <i class="fas fa-industry text-3xl mb-2 <?= $productionStatus == 'production' ? 'text-blue-600' : 'text-gray-400' ?>"></i>
                                    <span class="font-semibold <?= $productionStatus == 'production' ? 'text-blue-800' : 'text-gray-600' ?>">En Production</span>
                                    <span class="text-xs mt-1 <?= $productionStatus == 'production' ? 'text-blue-600' : 'text-gray-400' ?>">Prêt pour la production (code 20)</span>
                                </div>
                            </button>
                            
                            <!-- Production Achevé Button (30) -->
                            <button type="button" id="statusAcheve" 
                                    class="status-btn status-acheve p-4 rounded-lg border-2 text-center transition-all <?= $productionStatus == 'acheve' ? 'active border-blue-500 bg-green-50' : 'border-gray-200 hover:border-green-300 hover:bg-green-50' ?>"
                                    onclick="setProductionStatus('acheve')">
                                <div class="flex flex-col items-center">
                                    <i class="fas fa-check-circle text-3xl mb-2 <?= $productionStatus == 'acheve' ? 'text-green-600' : 'text-gray-400' ?>"></i>
                                    <span class="font-semibold <?= $productionStatus == 'acheve' ? 'text-green-800' : 'text-gray-600' ?>">Production Achevé</span>
                                    <span class="text-xs mt-1 <?= $productionStatus == 'acheve' ? 'text-green-600' : 'text-gray-400' ?>">Production terminée (code 30)</span>
                                </div>
                            </button>
                        </div>
                        <p class="text-xs text-gray-500 mt-2 text-center">
                            <i class="fas fa-info-circle mr-1"></i>
                            Codes DB: En Fabrication (10), En Production (20), Achevé (30) | Actuel: <?= $currentEtatSequence ?>
                        </p>
                    </div>
                    
                    <!-- Site & Client Information - LOCKED -->
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                        <!-- Left Column -->
                        <div class="space-y-6">
                            <!-- Basic Information - FULLY LOCKED -->
                            <div class="bg-gray-50 p-4 rounded-lg relative section-locked">
                                <div class="absolute top-3 right-3 text-gray-400 text-xs">
                                    <i class="fas fa-lock mr-1"></i>Verrouillé
                                </div>
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-info-circle mr-2 text-blue-500"></i>
                                    Basic Information <i class="fas fa-lock lock-icon"></i>
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Code Sequence *
                                        </label>
                                        <input type="text" 
                                               value="<?= htmlspecialchars($sequence['code_sequence'] ?? '') ?>"
                                               disabled
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Site & Client - FULLY LOCKED -->
                            <div class="bg-gray-50 p-4 rounded-lg relative section-locked">
                                <div class="absolute top-3 right-3 text-gray-400 text-xs">
                                    <i class="fas fa-lock mr-1"></i>Verrouillé
                                </div>
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-map-marker-alt mr-2 text-green-500"></i>
                                    Location <i class="fas fa-lock lock-icon"></i>
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Site *
                                        </label>
                                        <select disabled
                                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                            <option value="">Select Site</option>
                                            <?php
                                            try {
                                                $sites = $db->query("SELECT site_id, nom FROM sites WHERE is_active = TRUE ORDER BY nom")->fetchAll();
                                                foreach ($sites as $site):
                                                    $selected = ($sequence['site_id'] == $site['site_id']) ? 'selected' : '';
                                            ?>
                                            <option value="<?= htmlspecialchars($site['site_id']) ?>" <?= $selected ?>>
                                                <?= htmlspecialchars($site['nom']) ?>
                                            </option>
                                            <?php endforeach;
                                            } catch (Exception $e) {
                                                echo '<option value="">Error loading sites</option>';
                                            }
                                            ?>
                                        </select>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Client *
                                        </label>
                                        <select disabled
                                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                            <option value="">Select Client</option>
                                            <?php
                                            try {
                                                $clients = $db->query("SELECT client_id, company_name FROM clients WHERE status = 'ACTIVE' ORDER BY company_name")->fetchAll();
                                                foreach ($clients as $client):
                                                    $selected = ($sequence['client_id'] == $client['client_id']) ? 'selected' : '';
                                            ?>
                                            <option value="<?= htmlspecialchars($client['client_id']) ?>" <?= $selected ?>>
                                                <?= htmlspecialchars($client['company_name']) ?>
                                            </option>
                                            <?php endforeach;
                                            } catch (Exception $e) {
                                                echo '<option value="">Error loading clients</option>';
                                            }
                                            ?>
                                        </select>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Décortiqueur *
                                        </label>
                                        <select disabled
                                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                            <option value="">Select Décortiqueur</option>
                                            <?php
                                            try {
                                                $decortiqueurs = $db->query("SELECT decortiqueur_id, code, full_name FROM decortiqueurs WHERE is_active = TRUE ORDER BY full_name")->fetchAll();
                                                foreach ($decortiqueurs as $decortiqueur):
                                                    $selected = ($sequence['decortiqueur_id'] == $decortiqueur['decortiqueur_id']) ? 'selected' : '';
                                            ?>
                                            <option value="<?= htmlspecialchars($decortiqueur['decortiqueur_id']) ?>" <?= $selected ?>>
                                                <?= htmlspecialchars($decortiqueur['full_name']) ?> (<?= htmlspecialchars($decortiqueur['code']) ?>)
                                            </option>
                                            <?php endforeach;
                                            } catch (Exception $e) {
                                                echo '<option value="">Error loading décortiqueurs</option>';
                                            }
                                            ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Production Details - FULLY LOCKED -->
                            <div class="bg-gray-50 p-4 rounded-lg relative section-locked">
                                <div class="absolute top-3 right-3 text-gray-400 text-xs">
                                    <i class="fas fa-lock mr-1"></i>Verrouillé
                                </div>
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-weight-scale mr-2 text-orange-500"></i>
                                    Production Details <i class="fas fa-lock lock-icon"></i>
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Décortiqueur Code
                                        </label>
                                        <input type="text" 
                                               value="<?= htmlspecialchars($sequence['code_dcortiquer'] ?? '') ?>"
                                               disabled
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Poids Fabrication (kg) *
                                            </label>
                                            <input type="number" step="0.001" min="0" 
                                                   value="<?= htmlspecialchars($sequence['pds_fabrication'] ?? '0.000') ?>" disabled
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Poids Facturation (kg) *
                                            </label>
                                            <input type="number" step="0.001" min="0" 
                                                   value="<?= htmlspecialchars($sequence['pds_facturation'] ?? '0.000') ?>" disabled
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Stop Information - FULLY EDITABLE -->
                            <div class="bg-gradient-to-br from-red-50 to-red-100 p-4 rounded-lg border-2 border-red-300 relative">
                                <div class="absolute top-3 right-3 bg-red-100 text-red-800 text-xs px-2 py-1 rounded-full">
                                    <i class="fas fa-pen mr-1"></i>Éditable
                                </div>
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-exclamation-triangle mr-2 text-red-500"></i>
                                    Stop Information
                                </h3>
                                <div class="space-y-4">
                                    <div class="flex items-center">
                                        <input type="checkbox" id="sequence_arret" name="sequence_arret" value="1"
                                               <?= (!empty($sequence['sequence_arret']) && $sequence['sequence_arret']) ? 'checked' : '' ?>
                                               class="h-4 w-4 text-red-600 focus:ring-red-500 border-gray-300 rounded"
                                               onchange="toggleStopDetails()">
                                        <label for="sequence_arret" class="ml-2 block text-sm font-medium text-gray-700">
                                            Séquence en Arrêt
                                        </label>
                                    </div>
                                    
                                    <div id="stopDetails" class="space-y-4" style="display: <?= (!empty($sequence['sequence_arret']) && $sequence['sequence_arret']) ? 'block' : 'none' ?>;">
                                        <div class="grid grid-cols-2 gap-4">
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Nature de l'arrêt
                                                </label>
                                                <select name="nature_arret" 
                                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors bg-white">
                                                    <option value="">Sélectionnez une nature d'arrêt</option>
                                                    <?php
                                                    $stopNatures = [
                                                        'PANNE' => 'Panne technique',
                                                        'MAINTENANCE' => 'Maintenance préventive',
                                                        'REGLAGE' => 'Réglage machine',
                                                        'CHANGEMENT_OUTIL' => 'Changement d\'outil',
                                                        'ATTENTE_MATIERE' => 'Attente matière première',
                                                        'ATTENTE_MAIN_OEUVRE' => 'Attente main d\'œuvre',
                                                        'QUALITE' => 'Problème qualité',
                                                        'SECURITE' => 'Arrêt sécurité',
                                                        'PAUSE' => 'Pause opérateur',
                                                        'NETTOYAGE' => 'Nettoyage',
                                                        'AUTRE' => 'Autre (à préciser)'
                                                    ];
                                                    
                                                    $currentValue = $sequence['nature_arret'] ?? '';
                                                    
                                                    foreach ($stopNatures as $value => $label):
                                                        $selected = ($currentValue == $value) ? 'selected' : '';
                                                    ?>
                                                    <option value="<?= htmlspecialchars($value) ?>" <?= $selected ?>>
                                                        <?= htmlspecialchars($label) ?>
                                                    </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Raison détaillée
                                                </label>
                                                <select name="raison_arret" 
                                                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors bg-white">
                                                    <option value="">Sélectionnez une raison détaillée</option>
                                                    <?php
                                                    $detailedReasons = [
                                                        'PANNE' => [
                                                            'PANNE_ELECTRIQUE' => 'Panne électrique',
                                                            'PANNE_MECANIQUE' => 'Panne mécanique',
                                                            'PANNE_HYDRAULIQUE' => 'Panne hydraulique',
                                                            'PANNE_PNEUMATIQUE' => 'Panne pneumatique',
                                                            'PANNE_INFORMATIQUE' => 'Panne informatique / logiciel',
                                                            'CASSE_OUTIL' => 'Casse d\'outil',
                                                            'USURE_PIECE' => 'Usure de pièce'
                                                        ],
                                                        'MAINTENANCE' => [
                                                            'MAINTENANCE_PREVENTIVE' => 'Maintenance préventive programmée',
                                                            'MAINTENANCE_CORRECTIVE' => 'Maintenance corrective',
                                                            'INSPECTION' => 'Inspection / contrôle',
                                                            'GRAISSAGE' => 'Graissage / lubrification',
                                                            'NETTOYAGE_TECHNIQUE' => 'Nettoyage technique',
                                                            'CALIBRAGE' => 'Calibrage / étalonnage'
                                                        ],
                                                        'REGLAGE' => [
                                                            'REGLAGE_INITIAL' => 'Réglage initial de production',
                                                            'REGLAGE_CHANGEMENT_SERIE' => 'Réglage pour changement de série',
                                                            'REGLAGE_QUALITE' => 'Réglage pour problème qualité',
                                                            'REGLAGE_OUTIL' => 'Réglage d\'outil',
                                                            'REGLAGE_VITESSE' => 'Réglage de vitesse',
                                                            'REGLAGE_TOLERANCE' => 'Réglage de tolérances'
                                                        ],
                                                        'CHANGEMENT_OUTIL' => [
                                                            'CHANGEMENT_MOULE' => 'Changement de moule',
                                                            'CHANGEMENT_LAME' => 'Changement de lame',
                                                            'CHANGEMENT_FORET' => 'Changement de foret',
                                                            'CHANGEMENT_FILIERE' => 'Changement de filière',
                                                            'PREPARATION_OUTIL' => 'Préparation d\'outil'
                                                        ],
                                                        'ATTENTE_MATIERE' => [
                                                            'RUPTURE_STOCK' => 'Rupture de stock',
                                                            'RETARD_LIVRAISON' => 'Retard de livraison',
                                                            'MATIERE_NON_CONFORME' => 'Matière non conforme',
                                                            'ATTENTE_DECHARGEMENT' => 'Attente déchargement',
                                                            'ATTENTE_CONTROLE' => 'Attente contrôle matière'
                                                        ],
                                                        'ATTENTE_MAIN_OEUVRE' => [
                                                            'ABSENCE_OPERATEUR' => 'Absence opérateur',
                                                            'PAUSE_DEROGATOIRE' => 'Pause dérogatoire',
                                                            'REUNION_IMPROMPTUE' => 'Réunion impromptue',
                                                            'FORMATION' => 'Formation en cours',
                                                            'ATTENTE_SERVICE' => 'Attente intervention autre service'
                                                        ],
                                                        'QUALITE' => [
                                                            'DEFAUT_FABRICATION' => 'Défaut de fabrication',
                                                            'NON_CONFORMITE' => 'Non-conformité détectée',
                                                            'CONTROLE_RENFORCE' => 'Contrôle renforcé',
                                                            'PRELEVEMENT' => 'Prélèvement pour analyse'
                                                        ],
                                                        'SECURITE' => [
                                                            'ARRET_URGENCE' => 'Arrêt d\'urgence actionné',
                                                            'INCIDENT' => 'Incident de sécurité',
                                                            'EVACUATION' => 'Évacuation',
                                                            'INTERVENTION_SECOURS' => 'Intervention des secours',
                                                            'TEST_SECURITE' => 'Test sécurité'
                                                        ],
                                                        'PAUSE' => [
                                                            'PAUSE_DEJEUNER' => 'Pause déjeuner',
                                                            'PAUSE_CAFE' => 'Pause café',
                                                            'PAUSE_SYNDICALE' => 'Pause syndicale',
                                                            'PAUSE_TECHNIQUE' => 'Pause technique'
                                                        ],
                                                        'NETTOYAGE' => [
                                                            'NETTOYAGE_QUOTIDIEN' => 'Nettoyage quotidien',
                                                            'NETTOYAGE_HEBDOMADAIRE' => 'Nettoyage hebdomadaire',
                                                            'NETTOYAGE_APPROFONDI' => 'Nettoyage approfondi',
                                                            'NETTOYAGE_CHANGEMENT_SERIE' => 'Nettoyage changement de série',
                                                            'NETTOYAGE_POST_INCIDENT' => 'Nettoyage post-incident'
                                                        ],
                                                        'AUTRE' => [
                                                            'AUTRE_ADMINISTRATIF' => 'Raison administrative',
                                                            'AUTRE_TECHNIQUE' => 'Raison technique non listée',
                                                            'AUTRE_ORGANISATION' => "Raison d'organisation",
                                                            'AUTRE_EXTERNE' => 'Raison externe'
                                                        ]
                                                    ];
                                                    
                                                    $currentRaison = $sequence['raison_arret'] ?? '';
                                                    
                                                    foreach ($detailedReasons as $category => $reasons):
                                                        if (!empty($reasons)):
                                                            $categoryLabel = '';
                                                            switch($category) {
                                                                case 'PANNE': $categoryLabel = 'Pannes'; break;
                                                                case 'MAINTENANCE': $categoryLabel = 'Maintenance'; break;
                                                                case 'REGLAGE': $categoryLabel = 'Réglages'; break;
                                                                case 'CHANGEMENT_OUTIL': $categoryLabel = 'Changements d\'outil'; break;
                                                                case 'ATTENTE_MATIERE': $categoryLabel = 'Attente matière'; break;
                                                                case 'ATTENTE_MAIN_OEUVRE': $categoryLabel = 'Attente main d\'œuvre'; break;
                                                                case 'QUALITE': $categoryLabel = 'Qualité'; break;
                                                                case 'SECURITE': $categoryLabel = 'Sécurité'; break;
                                                                case 'PAUSE': $categoryLabel = 'Pauses'; break;
                                                                case 'NETTOYAGE': $categoryLabel = 'Nettoyage'; break;
                                                                case 'AUTRE': $categoryLabel = 'Autres'; break;
                                                                default: $categoryLabel = $category;
                                                            }
                                                            ?>
                                                            <optgroup label="<?= htmlspecialchars($categoryLabel) ?>" data-category="<?= $category ?>">
                                                            <?php
                                                            foreach ($reasons as $value => $label):
                                                                $selected = ($currentRaison == $value) ? 'selected' : '';
                                                            ?>
                                                                <option value="<?= htmlspecialchars($value) ?>" <?= $selected ?>>
                                                                    <?= htmlspecialchars($label) ?>
                                                                </option>
                                                            <?php 
                                                            endforeach;
                                                            ?>
                                                            </optgroup>
                                                        <?php 
                                                        endif;
                                                    endforeach; 
                                                    ?>
                                                </select>
                                            </div>
                                        </div>
                                        
                                        <div class="grid grid-cols-2 gap-4">
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Date Arrêt *
                                                </label>
                                                <input type="date" name="date_arret" 
                                                       value="<?= htmlspecialchars($sequence['date_arret'] ?? '') ?>"
                                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors bg-white"
                                                       onchange="calculateStopDuration()">
                                            </div>
                                            
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Heure Début *
                                                </label>
                                                <input type="time" name="heure_debut_arret" 
                                                       value="<?= htmlspecialchars($sequence['heure_debut_arret'] ?? '') ?>"
                                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors bg-white"
                                                       onchange="calculateStopDuration()">
                                            </div>
                                        </div>
                                        
                                        <div class="grid grid-cols-3 gap-4">
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Heure Fin
                                                </label>
                                                <input type="time" name="heure_fin_arret" 
                                                       value="<?= htmlspecialchars($sequence['heure_fin_arret'] ?? '') ?>"
                                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors bg-white"
                                                       onchange="calculateStopDuration()">
                                            </div>
                                            
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Durée (heures)
                                                </label>
                                                <input type="number" id="duree_arret_heures" name="duree_arret_heures" 
                                                       value="<?= htmlspecialchars($sequence['duree_arret_heures'] ?? '0') ?>"
                                                       placeholder="Heures" min="0" max="23"
                                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors bg-white"
                                                       onchange="updateDurationDisplay()">
                                            </div>
                                            
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Minutes
                                                </label>
                                                <input type="number" id="duree_arret_minutes" name="duree_arret_minutes" 
                                                       value="<?= htmlspecialchars($sequence['duree_arret_minutes'] ?? '0') ?>"
                                                       placeholder="Minutes" min="0" max="59"
                                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors bg-white"
                                                       onchange="updateDurationDisplay()">
                                            </div>
                                        </div>
                                        
                                        <div class="flex items-end">
                                            <div class="w-full bg-blue-50 p-3 rounded border border-blue-200">
                                                <p id="durationDisplay" class="text-sm text-blue-700 font-medium">
                                                    <?php
                                                    if (!empty($sequence['duree_arret_heures']) || !empty($sequence['duree_arret_minutes'])) {
                                                        $hours = $sequence['duree_arret_heures'] ?? 0;
                                                        $minutes = $sequence['duree_arret_minutes'] ?? 0;
                                                        echo "Durée totale: ";
                                                        if ($hours > 0) echo $hours . "h ";
                                                        if ($minutes > 0) echo $minutes . "min";
                                                        if ($hours == 0 && $minutes == 0) echo "0h 0min";
                                                    } else {
                                                        echo "Durée: --";
                                                    }
                                                    ?>
                                                </p>
                                            </div>
                                        </div>
                                        
                                        <div class="bg-yellow-50 p-3 rounded border border-yellow-200 mt-2">
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                <i class="fas fa-pen mr-1 text-yellow-600"></i>
                                                Description détaillée de l'arrêt
                                            </label>
                                            <textarea name="description_arret" rows="2"
                                                      placeholder="Décrivez la raison précise de l'arrêt, les actions entreprises, etc."
                                                      class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors bg-white"><?= htmlspecialchars($sequence['description_arret'] ?? '') ?></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Right Column - ALL FIELDS LOCKED -->
                        <div class="space-y-6">
                            <!-- Title & Description - FULLY LOCKED -->
                            <div class="bg-gray-50 p-4 rounded-lg relative section-locked">
                                <div class="absolute top-3 right-3 text-gray-400 text-xs">
                                    <i class="fas fa-lock mr-1"></i>Verrouillé
                                </div>
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-file-alt mr-2 text-purple-500"></i>
                                    Work Description <i class="fas fa-lock lock-icon"></i>
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Titre Ouvrage *
                                        </label>
                                        <textarea rows="3" disabled
                                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field"><?= htmlspecialchars($sequence['titre_ouvrage'] ?? '') ?></textarea>
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Type Ouvrage *
                                            </label>
                                            <input type="text" disabled
                                                   value="<?= htmlspecialchars($sequence['type_ouvrage'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Assemblage *
                                            </label>
                                            <input type="text" disabled
                                                   value="<?= htmlspecialchars($sequence['assemblage'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Status & Dates - FULLY LOCKED -->
                            <div class="bg-gray-50 p-4 rounded-lg relative section-locked">
                                <div class="absolute top-3 right-3 text-gray-400 text-xs">
                                    <i class="fas fa-lock mr-1"></i>Verrouillé
                                </div>
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-calendar-alt mr-2 text-teal-500"></i>
                                    Dates <i class="fas fa-lock lock-icon"></i>
                                </h3>
                                <div class="space-y-4">
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Date Production *
                                            </label>
                                            <input type="date" 
                                                   value="<?= htmlspecialchars($sequence['production_date'] ?? '') ?>" disabled
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                        </div>
                                        
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Date Livraison *
                                            </label>
                                            <input type="date" 
                                                   value="<?= htmlspecialchars($sequence['livraison_date'] ?? '') ?>" disabled
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                        </div>
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                À Livrer *
                                            </label>
                                            <input type="text" disabled
                                                   value="<?= htmlspecialchars($sequence['a_liver'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                        </div>
                                        
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Point Date *
                                            </label>
                                            <input type="date" 
                                                   value="<?= htmlspecialchars($sequence['point_date'] ?? '') ?>" disabled
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Additional Information - FULLY LOCKED -->
                            <div class="bg-gray-50 p-4 rounded-lg relative section-locked">
                                <div class="absolute top-3 right-3 text-gray-400 text-xs">
                                    <i class="fas fa-lock mr-1"></i>Verrouillé
                                </div>
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-info-circle mr-2 text-indigo-500"></i>
                                    Additional Information <i class="fas fa-lock lock-icon"></i>
                                </h3>
                                <div class="space-y-4">
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Numéro Pesage *
                                            </label>
                                            <input type="text" disabled
                                                   value="<?= htmlspecialchars($sequence['numero_pesage'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                        </div>
                                        
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Dossier Numéro *
                                            </label>
                                            <input type="text" disabled
                                                   value="<?= htmlspecialchars($sequence['dossier_numro'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                        </div>
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Code Chantier *
                                            </label>
                                            <input type="text" disabled
                                                   value="<?= htmlspecialchars($sequence['code_chantier'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                        </div>
                                        
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Chantier *
                                            </label>
                                            <input type="text" disabled
                                                   value="<?= htmlspecialchars($sequence['chantier'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field">
                                        </div>
                                    </div>
                                    
                                    <?php if (!empty($sequence['date_livraison_executee'])): ?>
                                    <div class="bg-green-50 p-3 rounded border border-green-200">
                                        <p class="text-sm text-green-700">
                                            <i class="fas fa-check-circle mr-1"></i>
                                            Date Livraison Réelle: <?= date('d/m/Y', strtotime($sequence['date_livraison_executee'])) ?>
                                        </p>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Comments - FULLY LOCKED -->
                            <div class="bg-gray-50 p-4 rounded-lg relative section-locked">
                                <div class="absolute top-3 right-3 text-gray-400 text-xs">
                                    <i class="fas fa-lock mr-1"></i>Verrouillé
                                </div>
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-comment-alt mr-2 text-blue-500"></i>
                                    Comments <i class="fas fa-lock lock-icon"></i>
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Commentaire 1
                                        </label>
                                        <textarea rows="2" disabled
                                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field"><?= htmlspecialchars($sequence['commentaire1'] ?? '') ?></textarea>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Commentaire 2
                                        </label>
                                        <textarea rows="2" disabled
                                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 readonly-field"><?= htmlspecialchars($sequence['commentaire2'] ?? '') ?></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Form Actions -->
                    <div class="mt-8 pt-6 border-t border-gray-200 flex justify-end space-x-3">
                        <a href="detailed-sequence.php?id=<?= $sequenceId ?>" 
                           class="px-5 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                            Cancel
                        </a>
                        <button type="submit" id="submitBtn"
                                class="px-5 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                            <i class="fas fa-save mr-2"></i>
                            <?= $isAdmin ? 'Update Sequence' : 'Submit for Approval' ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    
    <script>
    // Debug console toggle (Ctrl+Shift+D)
    document.addEventListener('keydown', function(e) {
        if (e.ctrlKey && e.shiftKey && e.key === 'D') {
            e.preventDefault();
            const debugConsole = document.getElementById('debugConsole');
            debugConsole.style.display = debugConsole.style.display === 'none' ? 'block' : 'none';
        }
    });

    function debugLog(message, data = null) {
        const debugOutput = document.getElementById('debugOutput');
        const timestamp = new Date().toLocaleTimeString();
        let logLine = `[${timestamp}] ${message}`;
        if (data) {
            logLine += `\nData: ${JSON.stringify(data, null, 2)}`;
        }
        debugOutput.innerHTML = logLine + '<br>' + debugOutput.innerHTML;
        console.log(message, data);
    }

    // Show notification function
    function showNotification(message, type = 'success') {
        const container = document.getElementById('notificationContainer');
        const notificationId = 'notif-' + Date.now();
        
        let bgColor, borderColor, textColor, icon;
        if (type === 'success') {
            bgColor = 'bg-green-100';
            borderColor = 'border-green-500';
            textColor = 'text-green-800';
            icon = 'check-circle';
        } else if (type === 'warning') {
            bgColor = 'bg-yellow-100';
            borderColor = 'border-yellow-500';
            textColor = 'text-yellow-800';
            icon = 'exclamation-triangle';
        } else {
            bgColor = 'bg-red-100';
            borderColor = 'border-red-500';
            textColor = 'text-red-800';
            icon = 'exclamation-circle';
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
        
        if (type === 'success') {
            setTimeout(() => {
                const elem = document.getElementById(notificationId);
                if (elem) {
                    elem.classList.add('fade-out');
                    setTimeout(() => {
                        if (elem && elem.parentNode) elem.remove();
                    }, 5000);
                }
            }, 100);
        }
        
        return notificationId;
    }

    // ============================================
    // FIXED: Set production status with database mapping
    // ============================================
    function setProductionStatus(status) {
        debugLog('setProductionStatus called', { status: status });
        
        // Update hidden input
        document.getElementById('productionStatus').value = status;
        
        // Update button styles
        const btnFabrication = document.getElementById('statusFabrication');
        const btnProduction = document.getElementById('statusProduction');
        const btnAcheve = document.getElementById('statusAcheve');
        
        // Reset all buttons
        [btnFabrication, btnProduction, btnAcheve].forEach(btn => {
            if (!btn) return;
            btn.classList.remove('active', 'border-blue-500', 'bg-yellow-50', 'bg-blue-50', 'bg-green-50');
            btn.classList.add('border-gray-200');
            
            const icon = btn.querySelector('i');
            const span = btn.querySelector('span.font-semibold');
            const small = btn.querySelector('span.text-xs');
            
            if (icon) {
                icon.classList.remove('text-yellow-600', 'text-blue-600', 'text-green-600');
                icon.classList.add('text-gray-400');
            }
            
            if (span) {
                span.classList.remove('text-yellow-800', 'text-blue-800', 'text-green-800');
                span.classList.add('text-gray-600');
            }
            
            if (small) {
                small.classList.remove('text-yellow-600', 'text-blue-600', 'text-green-600');
                small.classList.add('text-gray-400');
            }
        });
        
        // Set values based on status
        let etatValue, encoursValue;
        
        if (status === 'fabrication') {
            // En Fabrication - etat_sequence = 10
            if (btnFabrication) {
                btnFabrication.classList.add('active', 'border-blue-500', 'bg-yellow-50');
                const icon = btnFabrication.querySelector('i');
                const span = btnFabrication.querySelector('span.font-semibold');
                const small = btnFabrication.querySelector('span.text-xs');
                
                if (icon) {
                    icon.classList.remove('text-gray-400');
                    icon.classList.add('text-yellow-600');
                }
                
                if (span) {
                    span.classList.remove('text-gray-600');
                    span.classList.add('text-yellow-800');
                }
                
                if (small) {
                    small.classList.remove('text-gray-400');
                    small.classList.add('text-yellow-600');
                }
            }
            
            etatValue = 10;
            encoursValue = 1;
            
        } else if (status === 'production') {
            // En Production - etat_sequence = 20
            if (btnProduction) {
                btnProduction.classList.add('active', 'border-blue-500', 'bg-blue-50');
                const icon = btnProduction.querySelector('i');
                const span = btnProduction.querySelector('span.font-semibold');
                const small = btnProduction.querySelector('span.text-xs');
                
                if (icon) {
                    icon.classList.remove('text-gray-400');
                    icon.classList.add('text-blue-600');
                }
                
                if (span) {
                    span.classList.remove('text-gray-600');
                    span.classList.add('text-blue-800');
                }
                
                if (small) {
                    small.classList.remove('text-gray-400');
                    small.classList.add('text-blue-600');
                }
            }
            
            etatValue = 20;
            encoursValue = 0;
            
        } else if (status === 'acheve') {
            // Production Achevé - etat_sequence = 30
            if (btnAcheve) {
                btnAcheve.classList.add('active', 'border-blue-500', 'bg-green-50');
                const icon = btnAcheve.querySelector('i');
                const span = btnAcheve.querySelector('span.font-semibold');
                const small = btnAcheve.querySelector('span.text-xs');
                
                if (icon) {
                    icon.classList.remove('text-gray-400');
                    icon.classList.add('text-green-600');
                }
                
                if (span) {
                    span.classList.remove('text-gray-600');
                    span.classList.add('text-green-800');
                }
                
                if (small) {
                    small.classList.remove('text-gray-400');
                    small.classList.add('text-green-600');
                }
            }
            
            etatValue = 30;
            encoursValue = 0;
        }
        
        // Set the values - try both string and number formats
        document.getElementById('encoursFabrication').value = encoursValue.toString();
        
        // TRY WITH QUOTES (as string)
        // document.getElementById('etatSequence').value = etatValue.toString();
        
        // TRY WITHOUT QUOTES (as number)
        document.getElementById('etatSequence').value = etatValue;
        
        debugLog('Status values set', {
            status: status,
            encoursFabrication: document.getElementById('encoursFabrication').value,
            encoursFabricationType: typeof document.getElementById('encoursFabrication').value,
            etatSequence: document.getElementById('etatSequence').value,
            etatSequenceType: typeof document.getElementById('etatSequence').value
        });
        
        showNotification(`Statut mis à jour: ${status === 'fabrication' ? 'En Fabrication' : status === 'production' ? 'En Production' : 'Production Achevé'}`, 'success');
    }

    // Toggle stop details
    function toggleStopDetails() {
        const stopCheckbox = document.getElementById('sequence_arret');
        const stopDetails = document.getElementById('stopDetails');
        
        if (stopCheckbox && stopDetails) {
            stopDetails.style.display = stopCheckbox.checked ? 'block' : 'none';
            
            // If unchecked, clear required fields
            if (!stopCheckbox.checked) {
                const natureArret = document.querySelector('select[name="nature_arret"]');
                const raisonArret = document.querySelector('select[name="raison_arret"]');
                const dateArret = document.querySelector('input[name="date_arret"]');
                const heureDebut = document.querySelector('input[name="heure_debut_arret"]');
                const heureFin = document.querySelector('input[name="heure_fin_arret"]');
                
                if (natureArret) natureArret.value = '';
                if (raisonArret) raisonArret.value = '';
                if (dateArret) dateArret.value = '';
                if (heureDebut) heureDebut.value = '';
                if (heureFin) heureFin.value = '';
                
                document.getElementById('duree_arret_heures').value = '0';
                document.getElementById('duree_arret_minutes').value = '0';
                updateDurationDisplay();
            }
        }
    }

    // Calculate duration between start and end times
    function calculateStopDuration() {
        const startTime = document.querySelector('input[name="heure_debut_arret"]')?.value;
        const endTime = document.querySelector('input[name="heure_fin_arret"]')?.value;
        const dateArret = document.querySelector('input[name="date_arret"]')?.value;
        
        if (!startTime || !endTime || !dateArret) return;
        
        let startDateTime = new Date(dateArret + 'T' + startTime);
        let endDateTime = new Date(dateArret + 'T' + endTime);
        
        // Handle case where end time is on next day
        if (endDateTime < startDateTime) {
            endDateTime.setDate(endDateTime.getDate() + 1);
        }
        
        const diffMs = endDateTime - startDateTime;
        const diffHours = Math.floor(diffMs / (1000 * 60 * 60));
        const diffMinutes = Math.floor((diffMs % (1000 * 60 * 60)) / (1000 * 60));
        
        document.getElementById('duree_arret_heures').value = diffHours;
        document.getElementById('duree_arret_minutes').value = diffMinutes;
        updateDurationDisplay();
    }

    // Manual duration calculation
    function updateDurationDisplay() {
        const hours = parseInt(document.getElementById('duree_arret_heures').value) || 0;
        const minutes = parseInt(document.getElementById('duree_arret_minutes').value) || 0;
        
        const durationDisplay = document.getElementById('durationDisplay');
        if (durationDisplay) {
            let displayText = 'Durée totale: ';
            if (hours > 0) displayText += hours + 'h ';
            if (minutes > 0) displayText += minutes + 'min';
            if (hours === 0 && minutes === 0) displayText += '0h 0min';
            durationDisplay.textContent = displayText;
        }
    }

    // Clear error fields on input
    document.querySelectorAll('input:not([disabled]), select:not([disabled]), textarea:not([disabled])').forEach(field => {
        field.addEventListener('input', function() {
            this.classList.remove('error-field');
        });
    });

    // Filter detailed reasons based on selected nature
    function filterDetailedReasons() {
        const natureSelect = document.querySelector('select[name="nature_arret"]');
        const raisonSelect = document.querySelector('select[name="raison_arret"]');
        
        if (!natureSelect || !raisonSelect) return;
        
        const optgroups = raisonSelect.querySelectorAll('optgroup');
        
        natureSelect.addEventListener('change', function() {
            const selectedNature = this.value;
            
            if (!selectedNature) {
                optgroups.forEach(group => {
                    group.style.display = '';
                });
                raisonSelect.value = '';
                return;
            }
            
            optgroups.forEach(group => {
                group.style.display = 'none';
            });
            
            const matchingGroup = Array.from(optgroups).find(group => 
                group.getAttribute('data-category') === selectedNature
            );
            
            if (matchingGroup) {
                matchingGroup.style.display = '';
                raisonSelect.value = '';
            }
        });
        
        if (natureSelect.value) {
            setTimeout(() => {
                natureSelect.dispatchEvent(new Event('change'));
            }, 100);
        }
    }

    // Validate stop details
    function validateStopDetails() {
        const isStopped = document.getElementById('sequence_arret').checked;
        if (!isStopped) return true;
        
        const natureArret = document.querySelector('select[name="nature_arret"]');
        const raisonArret = document.querySelector('select[name="raison_arret"]');
        const dateArret = document.querySelector('input[name="date_arret"]');
        const heureDebutArret = document.querySelector('input[name="heure_debut_arret"]');
        
        if (!natureArret.value) {
            showNotification('Erreur: Veuillez sélectionner une nature d\'arrêt', 'error');
            natureArret.classList.add('error-field');
            natureArret.focus();
            return false;
        }
        
        if (!raisonArret.value) {
            showNotification('Erreur: Veuillez sélectionner une raison détaillée', 'error');
            raisonArret.classList.add('error-field');
            raisonArret.focus();
            return false;
        }
        
        if (!dateArret.value) {
            showNotification('Erreur: La date d\'arrêt est requise', 'error');
            dateArret.classList.add('error-field');
            dateArret.focus();
            return false;
        }
        
        if (!heureDebutArret.value) {
            showNotification('Erreur: L\'heure de début d\'arrêt est requise', 'error');
            heureDebutArret.classList.add('error-field');
            heureDebutArret.focus();
            return false;
        }
        
        return true;
    }

    // Form submission
    document.getElementById('sequenceForm').addEventListener('submit', async function(e) {
        e.preventDefault();
        
        debugLog('Form submission started');
        
        // Clear previous errors
        document.querySelectorAll('.error-field').forEach(el => {
            el.classList.remove('error-field');
        });
        
        // Validate stop details first
        if (!validateStopDetails()) {
            debugLog('Stop details validation failed');
            return;
        }
        
        const form = e.target;
        const formData = new FormData(form);
        
        // Log all form data
        debugLog('Form data being submitted:');
        for (let pair of formData.entries()) {
            debugLog(`  ${pair[0]}: ${pair[1]} (type: ${typeof pair[1]})`);
        }
        
        // Show loading
        const submitBtn = document.getElementById('submitBtn');
        const originalText = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Traitement...';
        submitBtn.disabled = true;
        submitBtn.classList.add('loading');
        
        try {
            const apiUrl = '../api/sequences/update.php';
            
            debugLog('Sending request to', apiUrl);
            
            const response = await fetch(apiUrl, {
                method: 'POST',
                body: formData
            });
            
            const responseText = await response.text();
            debugLog('Raw response:', responseText);
            
            let result;
            
            try {
                result = JSON.parse(responseText);
                debugLog('Parsed response:', result);
            } catch (parseError) {
                console.error('Failed to parse JSON:', responseText);
                debugLog('JSON parse error', parseError.message);
                throw new Error('Invalid JSON response from server');
            }
            
            if (result.success) {
                // Check if it was an approval request or direct update
                if (result.data && result.data.needs_approval) {
                    // Consultant mode - sent for approval
                    showNotification('✓ Demande de modification envoyée pour approbation!', 'warning');
                    
                    setTimeout(() => {
                        window.location.href = 'detailed-sequence.php?id=<?= $sequenceId ?>&pending=' + result.data.queue_id;
                    }, 2000);
                } else {
                    // Admin mode - direct update
                    showNotification('✓ Séquence mise à jour avec succès!', 'success');
                    
                    // Pass status change info to detail page
                    let redirectUrl = 'detailed-sequence.php?id=<?= $sequenceId ?>&updated=1';
                    if (result.data?.production_status?.changed) {
                        redirectUrl += '&status_changed=1&old_status=' + encodeURIComponent(result.data.production_status.old) + 
                                     '&new_status=' + encodeURIComponent(result.data.production_status.new);
                    }
                    
                    setTimeout(() => {
                        window.location.href = redirectUrl;
                    }, 1500);
                }
            } else {
                let errorMessage = result.message || 'Erreur inconnue';
                
                if (result.errors) {
                    errorMessage += '\n\nErreurs:\n';
                    Object.keys(result.errors).forEach(field => {
                        errorMessage += '• ' + result.errors[field] + '\n';
                        const fieldElement = document.querySelector(`[name="${field}"]:not([disabled])`);
                        if (fieldElement) {
                            fieldElement.classList.add('error-field');
                        }
                    });
                }
                
                debugLog('Server returned error', errorMessage);
                showNotification(errorMessage, 'error');
            }
        } catch (error) {
            console.error('Submission error:', error);
            debugLog('Submission error', error.message);
            showNotification('Erreur: ' + error.message, 'error');
        } finally {
            submitBtn.innerHTML = originalText;
            submitBtn.disabled = false;
            submitBtn.classList.remove('loading');
            debugLog('Form submission completed');
        }
    });

    // Initialize on DOM loaded
    document.addEventListener('DOMContentLoaded', function() {
        debugLog('DOM loaded, initializing...');
        
        // Set initial production status based on PHP value
        const currentStatus = '<?= $productionStatus ?>';
        const currentEtatSequence = <?= $currentEtatSequence ?? 'null' ?>;
        
        debugLog('Initial values', {
            currentStatus: currentStatus,
            currentEtatSequence: currentEtatSequence
        });
        
        if (currentStatus === 'production') {
            setProductionStatus('production');
        } else if (currentStatus === 'acheve') {
            setProductionStatus('acheve');
        } else {
            setProductionStatus('fabrication');
        }
        
        // Initialize stop details visibility
        const stopCheckbox = document.getElementById('sequence_arret');
        if (stopCheckbox) {
            toggleStopDetails();
            stopCheckbox.addEventListener('change', toggleStopDetails);
        }
        
        // Initialize duration display
        updateDurationDisplay();
        
        // Add event listeners for duration fields
        const dureeHeures = document.getElementById('duree_arret_heures');
        const dureeMinutes = document.getElementById('duree_arret_minutes');
        
        if (dureeHeures) {
            dureeHeures.addEventListener('input', updateDurationDisplay);
        }
        
        if (dureeMinutes) {
            dureeMinutes.addEventListener('input', updateDurationDisplay);
        }
        
        // Add event listeners for time changes
        const heureDebut = document.querySelector('input[name="heure_debut_arret"]');
        if (heureDebut) {
            heureDebut.addEventListener('change', calculateStopDuration);
        }
        
        const heureFin = document.querySelector('input[name="heure_fin_arret"]');
        if (heureFin) {
            heureFin.addEventListener('change', calculateStopDuration);
        }
        
        // Initialize dynamic filtering for reasons
        filterDetailedReasons();
        
        // Check for URL parameters
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('pending')) {
            showNotification('Une demande de modification est déjà en attente pour cette séquence.', 'warning');
        }
        
        debugLog('Initialization complete');
    });
    </script>
</body>
</html>