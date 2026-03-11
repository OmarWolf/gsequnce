<?php
// public/detailed-sequence.php - COMPLETE UPDATED VERSION WITH PRODUCTION STATUS CHANGE TRACKING
// View sequence details with real-time update notifications and change tracking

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
if (!$auth->hasPermission('SEQUENCE_READ')) {
    echo '<div class="p-8 text-center">
        <div class="text-red-600 text-xl">Access Denied</div>
        <p class="mt-2">You don\'t have permission to view sequences.</p>
    </div>';
    exit;
}

$db = Database::getInstance()->getConnection();
$sequenceId = $_GET['id'] ?? 0;

// Get user's role level
try {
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
} catch (Exception $e) {
    $userLevel = 0;
    $isAdmin = false;
}

// Get sequence data with additional info
function getDetailedSequence($db, $id) {
    try {
        $stmt = $db->prepare("
            SELECT ps.*, 
                   s.nom as site_name, s.raison_sociale as site_company, s.city as site_city,
                   c.company_name as client_name, c.client_code,
                   d.full_name as decortiqueur_name, d.code as decortiqueur_code,
                   uc.first_name as created_by_first, uc.last_name as created_by_last,
                   uc2.first_name as updated_by_first, uc2.last_name as updated_by_last,
                   CONCAT(uc.first_name, ' ', uc.last_name) as created_by_full,
                   CONCAT(uc2.first_name, ' ', uc2.last_name) as updated_by_full
            FROM production_sequences ps
            LEFT JOIN sites s ON ps.site_id = s.site_id
            LEFT JOIN clients c ON ps.client_id = c.client_id
            LEFT JOIN decortiqueurs d ON ps.decortiqueur_id = d.decortiqueur_id
            LEFT JOIN users uc ON ps.created_by = uc.id
            LEFT JOIN users uc2 ON ps.updated_by = uc2.id
            WHERE ps.sequence_id = ?
        ");
        $stmt->execute([$id]);
        return $stmt->fetch();
    } catch (Exception $e) {
        return null;
    }
}

$sequence = getDetailedSequence($db, $sequenceId);

if (!$sequence) {
    echo '<div class="p-8 text-center">
        <div class="text-red-600 text-xl">Sequence not found</div>
        <p class="mt-2">The requested sequence does not exist.</p>
        <a href="sequences.php" class="mt-4 inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
            <i class="fas fa-arrow-left mr-2"></i>
            Back to Sequences
        </a>
    </div>';
    exit;
}

// Check for pending approval requests
$pendingRequest = null;
try {
    $pendingStmt = $db->prepare("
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
    $pendingStmt->execute([$sequenceId]);
    $pendingRequest = $pendingStmt->fetch();
    
    if ($pendingRequest) {
        $pendingRequest['sequence_data'] = json_decode($pendingRequest['sequence_data'], true);
    }
} catch (Exception $e) {
    $pendingRequest = null;
}

// Check if there's a recently approved request
$recentApproval = null;
try {
    if (isset($_GET['approved']) && $_GET['approved'] == 1 && isset($_GET['queue_id'])) {
        $approvalStmt = $db->prepare("
            SELECT * FROM sequence_approval_queue 
            WHERE queue_id = ? AND status = 'APPROVED'
        ");
        $approvalStmt->execute([$_GET['queue_id']]);
        $recentApproval = $approvalStmt->fetch();
        
        if ($recentApproval) {
            $recentApproval['sequence_data'] = json_decode($recentApproval['sequence_data'], true);
        }
    }
} catch (Exception $e) {
    $recentApproval = null;
}

// Check for recent direct update
$recentUpdate = isset($_GET['updated']) && $_GET['updated'] == 1;

// Check for pending submission
$pendingSubmitted = isset($_GET['pending']) && !empty($_GET['pending']);

// Get last update info from session or URL
$lastUpdateType = null;
$lastUpdateMessage = null;
$lastUpdateTime = null;

if ($recentApproval) {
    $lastUpdateType = 'approval';
    $lastUpdateMessage = 'Modifications approuvées et appliquées';
    $lastUpdateTime = $recentApproval['updated_at'] ?? date('Y-m-d H:i:s');
} elseif ($recentUpdate) {
    $lastUpdateType = 'direct';
    $lastUpdateMessage = 'Mise à jour directe effectuée';
    $lastUpdateTime = date('Y-m-d H:i:s');
} elseif ($pendingSubmitted) {
    $lastUpdateType = 'pending';
    $lastUpdateMessage = 'Demande de modification soumise';
    $lastUpdateTime = date('Y-m-d H:i:s');
}

// Check if there are any recent changes to display
$showChanges = false;
$changes = [];

if ($recentApproval && isset($recentApproval['sequence_data']['changes'])) {
    $showChanges = true;
    $changes = $recentApproval['sequence_data']['changes'];
} elseif ($pendingRequest && isset($pendingRequest['sequence_data']['changes'])) {
    $showChanges = true;
    $changes = $pendingRequest['sequence_data']['changes'];
}

// ============================================
// FIXED PRODUCTION STATUS DETERMINATION LOGIC
// ============================================
// The production status is determined by two database fields:
// - encours_fabrication: 1 = "En Fabrication", 0 = not in fabrication
// - etat_sequence: 10 = "En Production", 99 = "Production Achevé"
//
// IMPORTANT: These fields should NEVER both have values at the same time!
// When encours_fabrication = 1, etat_sequence should be 0
// When etat_sequence = 10 or 99, encours_fabrication should be 0

// Debug output
$debug_info = [
    'encours_fabrication' => $sequence['encours_fabrication'] ?? 'NULL',
    'etat_sequence' => $sequence['etat_sequence'] ?? 'NULL'
];

// Determine production status with corrected logic
$productionStatus = 'fabrication'; // Default fallback

// Check if we have a clean state (only one field should be set)
$hasEncoursFabrication = isset($sequence['encours_fabrication']) && $sequence['encours_fabrication'] == 1;
$hasEtatSequence = isset($sequence['etat_sequence']) && in_array($sequence['etat_sequence'], [10, 99]);

// If both fields are set (which shouldn't happen), log a warning
if ($hasEncoursFabrication && $hasEtatSequence) {
    error_log("WARNING: Sequence {$sequenceId} has both encours_fabrication=1 and etat_sequence={$sequence['etat_sequence']}. This is inconsistent!");
    // Prioritize encours_fabrication
    $productionStatus = 'fabrication';
} 
// Priority 1: Check fabrication status (encours_fabrication = 1)
elseif ($hasEncoursFabrication) {
    $productionStatus = 'fabrication';
} 
// Priority 2: Check production status (etat_sequence = 10)
elseif (isset($sequence['etat_sequence']) && $sequence['etat_sequence'] == 10) {
    $productionStatus = 'production';
} 
// Priority 3: Check completed status (etat_sequence = 99)
elseif (isset($sequence['etat_sequence']) && $sequence['etat_sequence'] == 99) {
    $productionStatus = 'acheve';
}

// Log for debugging
error_log("Detailed Sequence - ID: {$sequenceId}, encours_fabrication: {$debug_info['encours_fabrication']}, etat_sequence: {$debug_info['etat_sequence']}, Status: {$productionStatus}");

// Define production status display info with French labels
$productionStatusInfo = [
    'fabrication' => [
        'label' => 'En Fabrication',
        'icon' => 'fa-cogs',
        'color' => 'bg-yellow-100 text-yellow-800 border-yellow-300',
        'bgGradient' => 'from-yellow-50 to-yellow-100',
        'description' => 'Production en cours de fabrication',
        'badge_color' => 'bg-yellow-500',
        'text_color' => 'text-yellow-700',
        'db_encours' => 1,
        'db_etat' => null
    ],
    'production' => [
        'label' => 'En Production',
        'icon' => 'fa-industry',
        'color' => 'bg-blue-100 text-blue-800 border-blue-300',
        'bgGradient' => 'from-blue-50 to-blue-100',
        'description' => 'Prêt pour la production',
        'badge_color' => 'bg-blue-500',
        'text_color' => 'text-blue-700',
        'db_encours' => 0,
        'db_etat' => 10
    ],
    'acheve' => [
        'label' => 'Production Achevé',
        'icon' => 'fa-check-circle',
        'color' => 'bg-green-100 text-green-800 border-green-300',
        'bgGradient' => 'from-green-50 to-green-100',
        'description' => 'Production terminée',
        'badge_color' => 'bg-green-500',
        'text_color' => 'text-green-700',
        'db_encours' => 0,
        'db_etat' => 99
    ]
];

$currentStatus = $productionStatusInfo[$productionStatus] ?? $productionStatusInfo['fabrication'];

// Check if production status was recently changed
$productionStatusChanged = false;
$oldProductionStatus = null;
$newProductionStatus = null;

// Check in changes array
if ($showChanges && isset($changes['production_status'])) {
    $productionStatusChanged = true;
    $oldProductionStatus = $changes['production_status']['old'] ?? null;
    $newProductionStatus = $changes['production_status']['new'] ?? $currentStatus['label'];
}
// Check in URL parameters
elseif (isset($_GET['status_changed']) && $_GET['status_changed'] == 1) {
    $productionStatusChanged = true;
    $oldProductionStatus = $_GET['old_status'] ?? 'Inconnu';
    $newProductionStatus = $_GET['new_status'] ?? $currentStatus['label'];
}

// Define stop nature labels
$stopNatureLabels = [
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
    'AUTRE' => 'Autre'
];

// Define detailed reason labels
$detailedReasonLabels = [
    'PANNE_ELECTRIQUE' => 'Panne électrique',
    'PANNE_MECANIQUE' => 'Panne mécanique',
    'PANNE_HYDRAULIQUE' => 'Panne hydraulique',
    'PANNE_PNEUMATIQUE' => 'Panne pneumatique',
    'PANNE_INFORMATIQUE' => 'Panne informatique / logiciel',
    'CASSE_OUTIL' => 'Casse d\'outil',
    'USURE_PIECE' => 'Usure de pièce',
    'MAINTENANCE_PREVENTIVE' => 'Maintenance préventive programmée',
    'MAINTENANCE_CORRECTIVE' => 'Maintenance corrective',
    'INSPECTION' => 'Inspection / contrôle',
    'GRAISSAGE' => 'Graissage / lubrification',
    'NETTOYAGE_TECHNIQUE' => 'Nettoyage technique',
    'CALIBRAGE' => 'Calibrage / étalonnage',
    'REGLAGE_INITIAL' => 'Réglage initial de production',
    'REGLAGE_CHANGEMENT_SERIE' => 'Réglage pour changement de série',
    'REGLAGE_QUALITE' => 'Réglage pour problème qualité',
    'REGLAGE_OUTIL' => 'Réglage d\'outil',
    'REGLAGE_VITESSE' => 'Réglage de vitesse',
    'REGLAGE_TOLERANCE' => 'Réglage de tolérances',
    'CHANGEMENT_MOULE' => 'Changement de moule',
    'CHANGEMENT_LAME' => 'Changement de lame',
    'CHANGEMENT_FORET' => 'Changement de foret',
    'CHANGEMENT_FILIERE' => 'Changement de filière',
    'PREPARATION_OUTIL' => 'Préparation d\'outil',
    'RUPTURE_STOCK' => 'Rupture de stock',
    'RETARD_LIVRAISON' => 'Retard de livraison',
    'MATIERE_NON_CONFORME' => 'Matière non conforme',
    'ATTENTE_DECHARGEMENT' => 'Attente déchargement',
    'ATTENTE_CONTROLE' => 'Attente contrôle matière',
    'ABSENCE_OPERATEUR' => 'Absence opérateur',
    'PAUSE_DEROGATOIRE' => 'Pause dérogatoire',
    'REUNION_IMPROMPTUE' => 'Réunion impromptue',
    'FORMATION' => 'Formation en cours',
    'ATTENTE_SERVICE' => 'Attente intervention autre service',
    'DEFAUT_FABRICATION' => 'Défaut de fabrication',
    'NON_CONFORMITE' => 'Non-conformité détectée',
    'CONTROLE_RENFORCE' => 'Contrôle renforcé',
    'PRELEVEMENT' => 'Prélèvement pour analyse',
    'ARRET_URGENCE' => 'Arrêt d\'urgence actionné',
    'INCIDENT' => 'Incident de sécurité',
    'EVACUATION' => 'Évacuation',
    'INTERVENTION_SECOURS' => 'Intervention des secours',
    'TEST_SECURITE' => 'Test sécurité',
    'PAUSE_DEJEUNER' => 'Pause déjeuner',
    'PAUSE_CAFE' => 'Pause café',
    'PAUSE_SYNDICALE' => 'Pause syndicale',
    'PAUSE_TECHNIQUE' => 'Pause technique',
    'NETTOYAGE_QUOTIDIEN' => 'Nettoyage quotidien',
    'NETTOYAGE_HEBDOMADAIRE' => 'Nettoyage hebdomadaire',
    'NETTOYAGE_APPROFONDI' => 'Nettoyage approfondi',
    'NETTOYAGE_CHANGEMENT_SERIE' => 'Nettoyage changement de série',
    'NETTOYAGE_POST_INCIDENT' => 'Nettoyage post-incident',
    'AUTRE_ADMINISTRATIF' => 'Raison administrative',
    'AUTRE_TECHNIQUE' => 'Raison technique non listée',
    'AUTRE_ORGANISATION' => "Raison d'organisation",
    'AUTRE_EXTERNE' => 'Raison externe'
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sequence Details - SSD Enterprise</title>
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
        .pending-badge { background-color: #fef3c7; color: #92400e; border: 1px solid #fbbf24; }
        .approved-badge { background-color: #d1fae5; color: #065f46; border: 1px solid #10b981; }
        .rejected-badge { background-color: #fee2e2; color: #991b1b; border: 1px solid #ef4444; }
        .change-item { border-left: 3px solid #fbbf24; }
        .admin-badge { background-color: #fbbf24; color: #78350f; }
        .consultant-badge { background-color: #93c5fd; color: #1e3a8a; }
        .status-pill { transition: all 0.2s ease; }
        .status-pill:hover { transform: translateY(-1px); box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); }
        .highlight-update {
            animation: highlightPulse 2s ease-in-out;
        }
        @keyframes highlightPulse {
            0% { background-color: transparent; }
            30% { background-color: rgba(59, 130, 246, 0.2); }
            70% { background-color: rgba(59, 130, 246, 0.1); }
            100% { background-color: transparent; }
        }
        .fade-out {
            animation: fadeOut 5s ease-in-out forwards;
        }
        @keyframes fadeOut {
            0% { opacity: 1; }
            70% { opacity: 1; }
            100% { opacity: 0; }
        }
        .update-badge {
            position: absolute;
            top: -10px;
            right: -10px;
            background-color: #3b82f6;
            color: white;
            border-radius: 9999px;
            padding: 2px 8px;
            font-size: 10px;
            font-weight: bold;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .changes-panel {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.5s ease-out;
        }
        .changes-panel.show {
            max-height: 500px;
            transition: max-height 0.5s ease-in;
        }
        .status-update-indicator {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            margin-right: 5px;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }
        .status-change-badge {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 4px 12px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 600;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .status-transition {
            background: linear-gradient(135deg, #f6f9fc 0%, #e6f0f9 100%);
            border: 1px solid #b8d1e5;
        }
        .debug-info {
            font-size: 10px;
            color: #6b7280;
            border-top: 1px dashed #d1d5db;
            margin-top: 5px;
            padding-top: 5px;
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Notification Container -->
    <div id="notificationContainer" class="notification"></div>

    <div class="max-w-7xl mx-auto p-6">
        <div class="bg-white shadow-lg rounded-xl overflow-hidden">
            
            <!-- Header with Actions and Update Info -->
            <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-blue-50 to-indigo-50 relative">
                <?php if ($lastUpdateType): ?>
                <div class="absolute top-2 right-2 flex items-center bg-white rounded-full px-3 py-1 shadow-sm border border-blue-200">
                    <span class="status-update-indicator bg-green-500"></span>
                    <span class="text-xs text-gray-600 mr-2">Dernière modification:</span>
                    <span class="text-xs font-semibold text-blue-600"><?= date('H:i:s', strtotime($lastUpdateTime)) ?></span>
                </div>
                <?php endif; ?>
                
                <div class="flex flex-col md:flex-row md:items-center justify-between">
                    <div>
                        <div class="flex items-center flex-wrap gap-2">
                            <h2 class="text-2xl font-bold text-gray-900">
                                Séquence <?= htmlspecialchars($sequence['code_sequence']) ?>
                            </h2>
                            <?php if ($sequence['is_locked']): ?>
                                <span class="px-2 py-1 bg-gray-200 text-gray-700 text-xs rounded uppercase font-bold">
                                    <i class="fas fa-lock mr-1"></i> Verrouillé
                                </span>
                            <?php endif; ?>
                            <?php if ($pendingRequest): ?>
                                <span class="px-2 py-1 pending-badge text-xs rounded-full">
                                    <i class="fas fa-clock mr-1"></i> En attente
                                </span>
                            <?php endif; ?>
                            <?php if ($sequence['approval_status'] === 'APPROVED'): ?>
                                <span class="px-2 py-1 approved-badge text-xs rounded-full">
                                    <i class="fas fa-check-circle mr-1"></i> Approuvé
                                </span>
                            <?php endif; ?>
                            <span class="px-2 py-1 <?= $isAdmin ? 'admin-badge' : 'consultant-badge' ?> text-xs rounded-full">
                                <?= $isAdmin ? 'Admin' : 'Consultant' ?>
                            </span>
                        </div>
                        <p class="text-gray-600 mt-1 max-w-3xl">
                            <?= htmlspecialchars($sequence['titre_ouvrage']) ?>
                        </p>
                        
                        <!-- Last Update Details -->
                        <?php if ($lastUpdateType): ?>
                        <div class="mt-2 flex items-center text-xs text-gray-500">
                            <i class="fas fa-history mr-1"></i>
                            <span>
                                <?php if ($lastUpdateType == 'approval'): ?>
                                    Dernière action: <span class="text-green-600 font-medium">Approbation</span>
                                <?php elseif ($lastUpdateType == 'direct'): ?>
                                    Dernière action: <span class="text-blue-600 font-medium">Mise à jour directe</span>
                                <?php elseif ($lastUpdateType == 'pending'): ?>
                                    Dernière action: <span class="text-yellow-600 font-medium">Demande en attente</span>
                                <?php endif; ?>
                                à <?= date('H:i:s', strtotime($lastUpdateTime)) ?>
                            </span>
                        </div>
                        <?php endif; ?>

                        <!-- Debug Info - Remove in production -->
                        <div class="debug-info mt-2">
                            <span class="text-xs">Debug: encours_fabrication=<?= $debug_info['encours_fabrication'] ?>, etat_sequence=<?= $debug_info['etat_sequence'] ?>, status=<?= $productionStatus ?></span>
                        </div>
                    </div>
                    
                    <div class="mt-4 md:mt-0 flex space-x-2">
                        <a href="sequences.php" 
                           class="inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors">
                            <i class="fas fa-arrow-left mr-2"></i> Retour
                        </a>
                        
                        <?php if (!$sequence['is_locked'] && $auth->hasPermission('SEQUENCE_UPDATE')): ?>
                        <a href="edit-sequence.php?id=<?= $sequence['sequence_id'] ?>" 
                           class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors relative">
                            <i class="fas fa-edit mr-2"></i> Modifier
                            <?php if ($recentUpdate): ?>
                            <span class="update-badge">Nouveau</span>
                            <?php endif; ?>
                        </a>
                        <?php endif; ?>
                        
                        <?php if ($pendingRequest && $isAdmin): ?>
                        <a href="approve-update.php?queue_id=<?= $pendingRequest['queue_id'] ?>" 
                           class="inline-flex items-center px-4 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 transition-colors">
                            <i class="fas fa-check-double mr-2"></i> Réviser
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Changes Summary Panel (for recent updates) -->
            <?php if ($showChanges && ($recentUpdate || $recentApproval)): ?>
            <div class="mx-6 mt-4 p-4 bg-blue-50 border border-blue-200 rounded-lg relative" id="changesPanel">
                <div class="flex items-center justify-between mb-2">
                    <h4 class="text-sm font-semibold text-blue-800 flex items-center">
                        <i class="fas fa-exchange-alt mr-2"></i>
                        Modifications effectuées
                    </h4>
                    <button onclick="toggleChangesPanel()" class="text-blue-600 hover:text-blue-800">
                        <i class="fas fa-chevron-up" id="toggleIcon"></i>
                    </button>
                </div>
                <div id="changesContent" class="changes-panel show">
                    <div class="space-y-2 mt-2">
                        <?php foreach ($changes as $field => $change): ?>
                        <div class="bg-white p-2 rounded border border-blue-100 text-sm">
                            <span class="font-medium text-gray-700"><?= ucfirst(str_replace('_', ' ', $field)) ?>:</span>
                            <div class="grid grid-cols-2 gap-2 mt-1">
                                <div class="text-gray-500 line-through text-xs"><?= htmlspecialchars($change['old'] ?? '') ?></div>
                                <div class="text-green-600 text-xs font-medium">→ <?= htmlspecialchars($change['new'] ?? '') ?></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Pending Approval Banner -->
            <?php if ($pendingRequest): ?>
            <div class="mx-6 mt-4 p-4 bg-yellow-50 border-l-4 border-yellow-400 rounded-r-lg">
                <div class="flex items-start">
                    <div class="flex-shrink-0">
                        <i class="fas fa-clock text-yellow-600 text-xl"></i>
                    </div>
                    <div class="ml-3 flex-1">
                        <p class="text-sm font-medium text-yellow-800">
                            Modifications en attente d'approbation
                        </p>
                        <p class="text-xs text-yellow-700 mt-1">
                            Demandé par <?= htmlspecialchars($pendingRequest['requester_name'] ?? 'Inconnu') ?> le <?= date('d/m/Y H:i', strtotime($pendingRequest['created_at'])) ?>
                        </p>
                        
                        <?php if (isset($pendingRequest['sequence_data']['changes']) && !empty($pendingRequest['sequence_data']['changes'])): ?>
                        <div class="mt-3 space-y-2">
                            <p class="text-xs font-semibold text-yellow-800">Modifications proposées:</p>
                            <?php foreach ($pendingRequest['sequence_data']['changes'] as $field => $change): ?>
                                <div class="text-xs bg-white p-2 rounded border border-yellow-200 change-item">
                                    <span class="font-medium"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $field))) ?>:</span><br>
                                    <span class="text-gray-500 line-through"><?= htmlspecialchars($change['old'] ?? '') ?></span><br>
                                    <span class="text-green-600">→ <?= htmlspecialchars($change['new'] ?? '') ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($isAdmin): ?>
                        <div class="mt-3 flex space-x-2">
                            <a href="approve-update.php?queue_id=<?= $pendingRequest['queue_id'] ?>&action=approve" 
                               class="inline-flex items-center px-3 py-1 bg-green-600 text-white text-xs rounded hover:bg-green-700 transition-colors">
                                <i class="fas fa-check mr-1"></i> Approuver
                            </a>
                            <a href="approve-update.php?queue_id=<?= $pendingRequest['queue_id'] ?>&action=reject" 
                               class="inline-flex items-center px-3 py-1 bg-red-600 text-white text-xs rounded hover:bg-red-700 transition-colors">
                                <i class="fas fa-times mr-1"></i> Rejeter
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Production Status Banner with Update Indicator -->
            <div class="mx-6 mt-4 relative">
                <?php if ($productionStatusChanged): ?>
                <div class="absolute -top-3 left-4 status-change-badge animate-pulse z-10">
                    <i class="fas fa-arrow-right mr-1"></i> Statut modifié
                </div>
                <?php endif; ?>
                
                <!-- Status Transition Animation -->
                <?php if ($productionStatusChanged && $oldProductionStatus && $newProductionStatus): ?>
                <div class="mb-2 p-2 status-transition rounded-lg text-xs text-center">
                    <span class="text-gray-500"><?= htmlspecialchars($oldProductionStatus) ?></span>
                    <i class="fas fa-arrow-right mx-2 text-blue-500"></i>
                    <span class="font-bold <?= $currentStatus['text_color'] ?>"><?= htmlspecialchars($newProductionStatus) ?></span>
                </div>
                <?php endif; ?>
                
                <!-- Main Status Banner -->
                <div class="flex items-center p-4 rounded-lg border-2 <?= str_replace('bg-', 'border-', $currentStatus['color']) ?> bg-gradient-to-r <?= $currentStatus['bgGradient'] ?> <?= ($recentUpdate && isset($changes['production_status'])) ? 'highlight-update' : '' ?>">
                    <div class="flex-shrink-0 mr-4">
                        <i class="fas <?= $currentStatus['icon'] ?> text-3xl <?= str_replace('bg-', 'text-', $currentStatus['color']) ?>"></i>
                    </div>
                    <div class="flex-1">
                        <div class="flex items-center flex-wrap gap-2">
                            <h3 class="text-lg font-semibold"><?= $currentStatus['label'] ?></h3>
                            
                            <?php if ($sequence['sequence_arret']): ?>
                            <span class="px-2 py-0.5 bg-red-100 text-red-800 text-xs rounded-full">
                                <i class="fas fa-pause-circle mr-1"></i> En arrêt
                            </span>
                            <?php endif; ?>
                            
                            <!-- Status Update Badge -->
                            <?php if ($productionStatusChanged): ?>
                            <span class="px-2 py-0.5 <?= $currentStatus['badge_color'] ?> text-white text-xs rounded-full">
                                <i class="fas fa-check-circle mr-1"></i> Nouveau statut
                            </span>
                            <?php endif; ?>
                            
                            <!-- Display database values for verification (remove in production) -->
                            <span class="text-xs text-gray-500 ml-2">
                                (encours_fab: <?= $sequence['encours_fabrication'] ?? 0 ?>, etat_seq: <?= $sequence['etat_sequence'] ?? 'NULL' ?>)
                            </span>
                        </div>
                        <p class="text-sm opacity-75"><?= $currentStatus['description'] ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Stop Information Section (if active) with Update Highlighting -->
            <?php if ($sequence['sequence_arret']): ?>
            <div class="mx-6 mt-4 p-4 bg-red-50 border border-red-200 rounded-lg <?= ($recentUpdate && isset($changes['sequence_arret'])) ? 'highlight-update' : '' ?>">
                <div class="flex items-center mb-3">
                    <i class="fas fa-exclamation-triangle text-red-600 mr-2"></i>
                    <h3 class="text-lg font-semibold text-red-800">Information d'Arrêt</h3>
                    <?php if ($recentUpdate && isset($changes['sequence_arret'])): ?>
                    <span class="ml-2 text-xs bg-green-100 text-green-800 px-2 py-0.5 rounded-full">Nouveau</span>
                    <?php endif; ?>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <?php if (!empty($sequence['nature_arret'])): ?>
                    <div class="<?= ($recentUpdate && isset($changes['nature_arret'])) ? 'bg-yellow-50 p-2 rounded border border-yellow-300' : '' ?>">
                        <p class="text-xs text-red-600">Nature de l'arrêt</p>
                        <p class="font-medium"><?= htmlspecialchars($stopNatureLabels[$sequence['nature_arret']] ?? $sequence['nature_arret']) ?></p>
                        <?php if ($recentUpdate && isset($changes['nature_arret'])): ?>
                        <p class="text-xs text-green-600 mt-1">← Mis à jour</p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($sequence['raison_arret'])): ?>
                    <div class="<?= ($recentUpdate && isset($changes['raison_arret'])) ? 'bg-yellow-50 p-2 rounded border border-yellow-300' : '' ?>">
                        <p class="text-xs text-red-600">Raison détaillée</p>
                        <p class="font-medium"><?= htmlspecialchars($detailedReasonLabels[$sequence['raison_arret']] ?? $sequence['raison_arret']) ?></p>
                        <?php if ($recentUpdate && isset($changes['raison_arret'])): ?>
                        <p class="text-xs text-green-600 mt-1">← Mis à jour</p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($sequence['date_arret']) && !empty($sequence['heure_debut_arret'])): ?>
                    <div class="<?= ($recentUpdate && (isset($changes['date_arret']) || isset($changes['heure_debut_arret']))) ? 'bg-yellow-50 p-2 rounded border border-yellow-300' : '' ?>">
                        <p class="text-xs text-red-600">Début d'arrêt</p>
                        <p class="font-medium"><?= date('d/m/Y', strtotime($sequence['date_arret'])) ?> à <?= htmlspecialchars(substr($sequence['heure_debut_arret'], 0, 5)) ?></p>
                        <?php if ($recentUpdate && (isset($changes['date_arret']) || isset($changes['heure_debut_arret']))): ?>
                        <p class="text-xs text-green-600 mt-1">← Mis à jour</p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($sequence['heure_fin_arret'])): ?>
                    <div class="<?= ($recentUpdate && isset($changes['heure_fin_arret'])) ? 'bg-yellow-50 p-2 rounded border border-yellow-300' : '' ?>">
                        <p class="text-xs text-red-600">Fin d'arrêt</p>
                        <p class="font-medium"><?= htmlspecialchars(substr($sequence['heure_fin_arret'], 0, 5)) ?></p>
                        <?php if ($recentUpdate && isset($changes['heure_fin_arret'])): ?>
                        <p class="text-xs text-green-600 mt-1">← Mis à jour</p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($sequence['duree_arret_heures']) || !empty($sequence['duree_arret_minutes'])): ?>
                    <div class="<?= ($recentUpdate && (isset($changes['duree_arret_heures']) || isset($changes['duree_arret_minutes']))) ? 'bg-yellow-50 p-2 rounded border border-yellow-300' : '' ?>">
                        <p class="text-xs text-red-600">Durée totale</p>
                        <p class="font-medium">
                            <?php 
                            if ($sequence['duree_arret_heures'] > 0) echo $sequence['duree_arret_heures'] . 'h ';
                            if ($sequence['duree_arret_minutes'] > 0) echo $sequence['duree_arret_minutes'] . 'min';
                            if ($sequence['duree_arret_heures'] == 0 && $sequence['duree_arret_minutes'] == 0) echo '0h 0min';
                            ?>
                        </p>
                        <?php if ($recentUpdate && (isset($changes['duree_arret_heures']) || isset($changes['duree_arret_minutes']))): ?>
                        <p class="text-xs text-green-600 mt-1">← Mis à jour</p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                
                <?php if (!empty($sequence['description_arret'])): ?>
                <div class="mt-3 pt-3 border-t border-red-200 <?= ($recentUpdate && isset($changes['description_arret'])) ? 'bg-yellow-50 p-2 rounded' : '' ?>">
                    <p class="text-xs text-red-600">Description</p>
                    <p class="text-sm mt-1"><?= nl2br(htmlspecialchars($sequence['description_arret'])) ?></p>
                    <?php if ($recentUpdate && isset($changes['description_arret'])): ?>
                    <p class="text-xs text-green-600 mt-1">← Mis à jour</p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            
            <!-- Details Grid -->
            <div class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    
                    <!-- Basic Info -->
                    <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-4 rounded-lg border border-blue-200">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="fas fa-info-circle mr-2 text-blue-500"></i> Basic Information
                        </h3>
                        <div class="space-y-3">
                            <div>
                                <p class="text-sm text-gray-500">Code Sequence</p>
                                <p class="font-medium text-lg text-blue-600"><?= htmlspecialchars($sequence['code_sequence']) ?></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Titre Ouvrage</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['titre_ouvrage']) ?></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Type d'ouvrage</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['type_ouvrage'] ?? 'N/A') ?></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Assemblage</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['assemblage'] ?? 'N/A') ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Site & Client Info -->
                    <div class="bg-gradient-to-br from-green-50 to-green-100 p-4 rounded-lg border border-green-200">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="fas fa-map-marker-alt mr-2 text-green-500"></i> Site & Client
                        </h3>
                        <div class="space-y-3">
                            <div>
                                <p class="text-sm text-gray-500">Site</p>
                                <p class="font-medium text-lg"><?= htmlspecialchars($sequence['site_name']) ?></p>
                                <p class="text-sm text-gray-600"><?= htmlspecialchars($sequence['site_city'] ?? '') ?></p>
                            </div>
                            <?php if ($sequence['client_name']): ?>
                            <div class="pt-2 border-t border-green-200">
                                <p class="text-sm text-gray-500">Client</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['client_name']) ?></p>
                                <?php if ($sequence['client_code']): ?>
                                <p class="text-xs text-gray-500">Code: <?= htmlspecialchars($sequence['client_code']) ?></p>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Production Info -->
                    <div class="bg-gradient-to-br from-purple-50 to-purple-100 p-4 rounded-lg border border-purple-200">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="fas fa-industry mr-2 text-purple-500"></i> Production
                        </h3>
                        <div class="space-y-3">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <p class="text-sm text-gray-500">Poids Fabrication</p>
                                    <p class="font-medium"><?= number_format($sequence['pds_fabrication'], 3) ?> kg</p>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-500">Poids Facturation</p>
                                    <p class="font-medium"><?= number_format($sequence['pds_facturation'], 3) ?> kg</p>
                                </div>
                            </div>
                            <?php if ($sequence['decortiqueur_name']): ?>
                            <div class="pt-2 border-t border-purple-200">
                                <p class="text-sm text-gray-500">Décortiqueur</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['decortiqueur_name']) ?></p>
                                <?php if ($sequence['decortiqueur_code']): ?>
                                <p class="text-xs text-gray-500">Code: <?= htmlspecialchars($sequence['decortiqueur_code']) ?></p>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            <?php if ($sequence['code_dcortiquer']): ?>
                            <div>
                                <p class="text-sm text-gray-500">Code Décortiqueur</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['code_dcortiquer']) ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Dates Info -->
                    <div class="bg-gradient-to-br from-orange-50 to-orange-100 p-4 rounded-lg border border-orange-200">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="fas fa-calendar-alt mr-2 text-orange-500"></i> Dates
                        </h3>
                        <div class="space-y-3">
                            <div>
                                <p class="text-sm text-gray-500">Date Production</p>
                                <p class="font-medium"><?= $sequence['production_date'] ? date('d/m/Y', strtotime($sequence['production_date'])) : 'Non définie' ?></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Date Livraison Prévue</p>
                                <p class="font-medium"><?= $sequence['livraison_date'] ? date('d/m/Y', strtotime($sequence['livraison_date'])) : 'Non définie' ?></p>
                            </div>
                            <?php if ($sequence['point_date']): ?>
                            <div>
                                <p class="text-sm text-gray-500">Point Date</p>
                                <p class="font-medium"><?= date('d/m/Y', strtotime($sequence['point_date'])) ?></p>
                            </div>
                            <?php endif; ?>
                            <?php if ($sequence['a_liver']): ?>
                            <div>
                                <p class="text-sm text-gray-500">À Livrer</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['a_liver']) ?></p>
                            </div>
                            <?php endif; ?>
                            <?php if ($sequence['date_livraison_executee']): ?>
                            <div class="pt-2 border-t border-orange-200">
                                <p class="text-sm text-green-600 font-medium">Livraison effectuée le</p>
                                <p class="font-medium"><?= date('d/m/Y', strtotime($sequence['date_livraison_executee'])) ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Additional Info -->
                    <div class="lg:col-span-2 bg-gradient-to-br from-indigo-50 to-indigo-100 p-4 rounded-lg border border-indigo-200">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="fas fa-tasks mr-2 text-indigo-500"></i> Technical Details
                        </h3>
                        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                            <div>
                                <p class="text-sm text-gray-500">Numéro Pesage</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['numero_pesage'] ?? 'N/A') ?></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Dossier #</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['dossier_numro'] ?? 'N/A') ?></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Code Chantier</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['code_chantier'] ?? 'N/A') ?></p>
                            </div>
                            <div class="col-span-2">
                                <p class="text-sm text-gray-500">Chantier</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['chantier'] ?? 'N/A') ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Comments Section -->
                    <?php if ($sequence['commentaire1'] || $sequence['commentaire2']): ?>
                    <div class="md:col-span-2 lg:col-span-3 bg-white p-4 rounded-lg border border-gray-200">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="fas fa-comment-alt mr-2 text-gray-400"></i> Commentaires
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <?php if ($sequence['commentaire1']): ?>
                            <div>
                                <p class="text-xs text-gray-500 mb-1">Commentaire 1</p>
                                <div class="p-3 bg-gray-50 rounded"><?= nl2br(htmlspecialchars($sequence['commentaire1'])) ?></div>
                            </div>
                            <?php endif; ?>
                            <?php if ($sequence['commentaire2']): ?>
                            <div>
                                <p class="text-xs text-gray-500 mb-1">Commentaire 2</p>
                                <div class="p-3 bg-gray-50 rounded"><?= nl2br(htmlspecialchars($sequence['commentaire2'])) ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Audit Info -->
                    <div class="md:col-span-2 lg:col-span-3 bg-gray-50 p-3 rounded-lg border border-gray-200 text-xs text-gray-500">
                        <div class="flex flex-wrap gap-4">
                            <?php if ($sequence['created_by_full']): ?>
                            <span><i class="fas fa-user mr-1"></i> Créé par: <?= htmlspecialchars($sequence['created_by_full']) ?></span>
                            <?php endif; ?>
                            <?php if ($sequence['created_at']): ?>
                            <span><i class="fas fa-clock mr-1"></i> Créé le: <?= date('d/m/Y H:i', strtotime($sequence['created_at'])) ?></span>
                            <?php endif; ?>
                            <?php if ($sequence['updated_by_full']): ?>
                            <span><i class="fas fa-edit mr-1"></i> Modifié par: <?= htmlspecialchars($sequence['updated_by_full']) ?></span>
                            <?php endif; ?>
                            <?php if ($sequence['updated_at'] && $sequence['updated_at'] != $sequence['created_at']): ?>
                            <span><i class="fas fa-clock mr-1"></i> Modifié le: <?= date('d/m/Y H:i', strtotime($sequence['updated_at'])) ?></span>
                            <?php endif; ?>
                            
                            <?php if ($recentUpdate): ?>
                            <span class="text-green-600 font-medium">
                                <i class="fas fa-circle mr-1 text-green-500"></i> Mise à jour récente
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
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

    // Show update changes panel
    function showUpdateChanges(changes, type) {
        if (!changes || Object.keys(changes).length === 0) return;
        
        let message = type === 'approved' ? 'Modifications approuvées:' : 'Modifications effectuées:';
        let changesList = Object.keys(changes).map(field => {
            let fieldName = field.replace(/_/g, ' ');
            return `• ${fieldName}: ${changes[field].old || 'vide'} → ${changes[field].new || 'vide'}`;
        }).join('\n');
        
        showNotification(message + '\n' + changesList, 'success');
    }

    // Highlight updated fields
    function highlightUpdatedFields() {
        // Add highlight class to all main sections
        document.querySelectorAll('.bg-gradient-to-br, .bg-white, .bg-red-50, [class*="status-"]').forEach(section => {
            section.classList.add('highlight-update');
            setTimeout(() => {
                section.classList.remove('highlight-update');
            }, 2000);
        });
        
        // Clean URL without page reload
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('updated') || urlParams.get('pending') || urlParams.get('approved')) {
            const newUrl = window.location.pathname + '?id=' + urlParams.get('id');
            window.history.replaceState({}, document.title, newUrl);
        }
    }

    // Toggle changes panel
    function toggleChangesPanel() {
        const panel = document.getElementById('changesContent');
        const icon = document.getElementById('toggleIcon');
        
        if (panel.classList.contains('show')) {
            panel.classList.remove('show');
            icon.classList.remove('fa-chevron-up');
            icon.classList.add('fa-chevron-down');
        } else {
            panel.classList.add('show');
            icon.classList.remove('fa-chevron-down');
            icon.classList.add('fa-chevron-up');
        }
    }

    // Check for URL parameters on load
    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        
        // Show different messages based on URL parameters
        if (urlParams.get('updated')) {
            showNotification('✓ Séquence mise à jour avec succès!', 'success');
            highlightUpdatedFields();
            
            <?php if ($productionStatusChanged): ?>
            showNotification('⚡ Statut de production changé: <?= htmlspecialchars($oldProductionStatus) ?> → <?= htmlspecialchars($newProductionStatus) ?>', 'success');
            <?php endif; ?>
        }
        
        if (urlParams.get('pending')) {
            showNotification('⏳ Demande de modification en attente d\'approbation', 'warning');
        }
        
        if (urlParams.get('approved')) {
            showNotification('✓ Modifications approuvées et appliquées', 'success');
            highlightUpdatedFields();
            
            <?php if ($productionStatusChanged): ?>
            showNotification('⚡ Statut de production approuvé: <?= htmlspecialchars($oldProductionStatus) ?> → <?= htmlspecialchars($newProductionStatus) ?>', 'success');
            <?php endif; ?>
        }
        
        if (urlParams.get('rejected')) {
            showNotification('✗ Demande de modification rejetée', 'error');
        }
    });

    // Auto-hide notifications
    setTimeout(() => {
        const container = document.getElementById('notificationContainer');
        if (container) {
            const notifications = container.children;
            for (let i = 0; i < notifications.length; i++) {
                notifications[i].classList.add('fade-out');
                setTimeout((notif) => {
                    if (notif && notif.parentNode) notif.remove();
                }, 5000, notifications[i]);
            }
        }
    }, 100);
    </script>
</body>
</html>