<?php
// public/sequences.php 
// Enhanced with Stop Duration Tracking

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
$action = $_GET['action'] ?? 'list';
$userId = $_SESSION['user_id'] ?? 0;
$userLevel = $_SESSION['user_level'] ?? 0;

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

// Check if key columns exist
$hasEtatSequence = in_array('etat_sequence', $availableColumns);
$hasStopCause = in_array('stop_cause', $availableColumns);
$hasHeuresArret = in_array('heures_arret', $availableColumns);
$hasApprovalStatus = in_array('approval_status', $availableColumns);
$hasIsLocked = in_array('is_locked', $availableColumns);
$hasArretStartDatetime = in_array('arret_start_datetime', $availableColumns);
$hasArretEndDatetime = in_array('arret_end_datetime', $availableColumns);
$hasNatureArret = in_array('nature_arret', $availableColumns);
$hasDateArret = in_array('date_arret', $availableColumns);
$hasHeureArret = in_array('heure_arret', $availableColumns);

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
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
     <!-- favicon: logo.svg as modern dynamic favicon -->
    <link rel="icon" type="image/svg+xml" href="public/assets/images/logo.svg">
    <link rel="mask-icon" href="public/assets/images/logo.svg" color="#6366F1">
    <meta name="theme-color" content="#6366F1">
    <title>Production Sequences - SSD Enterprise</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-50">
    <div class="max-w-7xl mx-auto p-6">
        <!-- Header with Actions -->
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">Production Sequences</h1>
                <p class="text-gray-600 mt-2">Production Management System with Stop Tracking</p>
            </div>
            
            <div class="mt-4 md:mt-0 flex space-x-3">
                <!-- Search -->
                <div class="relative">
                    <input type="text" placeholder="Search sequences..." 
                           class="pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 w-full md:w-64"
                           id="searchInput">
                    <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                </div>
                
                <!-- Filters -->
                <div class="relative">
                    <button id="filterButton" 
                            class="flex items-center px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50">
                        <i class="fas fa-filter mr-2"></i>
                        <span>Filters</span>
                        <i class="fas fa-chevron-down ml-2"></i>
                    </button>
                    
                    <div id="filterDropdown" 
                         class="absolute right-0 mt-2 w-80 bg-white rounded-lg shadow-lg z-50 p-4 hidden">
                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                                <select id="statusFilter" class="w-full border-gray-300 rounded-lg">
                                    <option value="">All Statuses</option>
                                    <option value="0">En attente</option>
                                    <option value="1">En préparation</option>
                                    <option value="2">En fabrication</option>
                                    <option value="3">En arrêt</option>
                                    <option value="4">En contrôle</option>
                                    <option value="5">En livraison</option>
                                    <option value="6">Livrée</option>
                                    <option value="7">Facturée</option>
                                </select>
                            </div>
                            
                            <!-- Only show État filter if column exists -->
                            <?php if ($hasEtatSequence): ?>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">État</label>
                                <select id="etatFilter" class="w-full border-gray-300 rounded-lg">
                                    <option value="">All États</option>
                                    <option value="10">Créée</option>
                                    <option value="9">En attente</option>
                                    <option value="8">En préparation</option>
                                    <option value="7">En fabrication</option>
                                    <option value="6">En arrêt</option>
                                    <option value="5">En contrôle</option>
                                    <option value="4">En livraison</option>
                                    <option value="3">Livrée</option>
                                    <option value="2">Facturée</option>
                                    <option value="1">Annulée</option>
                                </select>
                            </div>
                            <?php endif; ?>
                            
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Stop Status</label>
                                <select id="stopFilter" class="w-full border-gray-300 rounded-lg">
                                    <option value="">All Stop Status</option>
                                    <option value="active">Active Stops</option>
                                    <option value="resolved">Resolved Stops</option>
                                    <option value="no_stop">No Stop</option>
                                </select>
                            </div>
                            
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Site</label>
                                <select id="siteFilter" class="w-full border-gray-300 rounded-lg">
                                    <option value="">All Sites</option>
                                    <?php
                                    $sites = $db->query("SELECT site_id, nom FROM sites WHERE is_active = TRUE ORDER BY nom")->fetchAll();
                                    foreach ($sites as $site): ?>
                                    <option value="<?= htmlspecialchars($site['site_id']) ?>">
                                        <?= htmlspecialchars($site['nom']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="flex space-x-2">
                                <button id="applyFilters" class="flex-1 bg-blue-600 text-white py-2 rounded-lg hover:bg-blue-700">
                                    Apply Filters
                                </button>
                                <button id="clearFilters" class="flex-1 border border-gray-300 text-gray-700 py-2 rounded-lg hover:bg-gray-50">
                                    Clear
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Create Button -->
                <?php if ($auth->hasPermission('SEQUENCE_CREATE')): ?>
                <a href="?action=create" 
                   class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="fas fa-plus mr-2"></i>
                    New Sequence
                </a>
                <?php endif; ?>
                
                <!-- Stop Analysis Button -->
                <?php if ($auth->hasPermission('STOP_ANALYZE')): ?>
                <a href="stop_analysis.php" 
                   class="inline-flex items-center px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500">
                    <i class="fas fa-chart-bar mr-2"></i>
                    Stop Analysis
                </a>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if ($action === 'list'): ?>
        <!-- Statistics with Stop Duration -->
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
            <?php
            // Get stats from database
            $stats = [
                ['label' => 'Total', 'query' => "SELECT COUNT(*) as count FROM production_sequences", 'color' => 'bg-gray-500', 'icon' => 'fa-layer-group'],
                ['label' => 'En Fabrication', 'query' => "SELECT COUNT(*) as count FROM production_sequences WHERE encours_fabrication = 1", 'color' => 'bg-blue-500', 'icon' => 'fa-spinner'],
                ['label' => 'En Arrêt', 'query' => "SELECT COUNT(*) as count FROM production_sequences WHERE sequence_arret = 1", 'color' => 'bg-yellow-500', 'icon' => 'fa-pause-circle'],
                ['label' => 'Livrées', 'query' => "SELECT COUNT(*) as count FROM production_sequences WHERE date_livraison_executee IS NOT NULL", 'color' => 'bg-green-500', 'icon' => 'fa-check-circle'],
            ];
            
            // Add total stop hours if column exists
            if ($hasHeuresArret) {
                $totalStopHours = $db->query("SELECT COALESCE(SUM(heures_arret), 0) as total FROM production_sequences WHERE sequence_arret = 1")->fetch()['total'];
                $stats[] = ['label' => 'Heures Arrêt Total', 'query' => "SELECT COALESCE(SUM(heures_arret), 0) as count FROM production_sequences WHERE sequence_arret = 1", 'color' => 'bg-red-500', 'icon' => 'fa-clock'];
            } else {
                $totalStopHours = 0;
            }
            
            foreach ($stats as $stat):
                $result = $db->query($stat['query'])->fetch();
                $count = $result ? $result['count'] : 0;
                $isHoursStat = strpos($stat['label'], 'Heures') !== false;
            ?>
            <div class="bg-white rounded-lg p-4 shadow hover:shadow-md transition-shadow">
                <div class="flex items-center">
                    <div class="p-2 rounded-lg <?= $stat['color'] ?> text-white mr-3">
                        <i class="fas <?= $stat['icon'] ?>"></i>
                    </div>
                    <div class="flex-1">
                        <p class="text-sm text-gray-500 truncate"><?= htmlspecialchars($stat['label']) ?></p>
                        <p class="text-xl font-bold text-gray-900">
                            <?php if ($isHoursStat): ?>
                            <?= number_format($count, 1) ?>h
                            <?php else: ?>
                            <?= htmlspecialchars($count) ?>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        
        <!-- Stop Summary -->
        <?php if ($hasHeuresArret): ?>
        <div class="mb-6 bg-white rounded-lg p-4 shadow">
            <h3 class="text-lg font-semibold text-gray-900 mb-3">Stop Duration Summary</h3>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <?php
                // Get stop statistics
                $stopStats = [
                    ['label' => 'Total Stop Hours', 'query' => "SELECT COALESCE(SUM(heures_arret), 0) as value FROM production_sequences WHERE sequence_arret = 1"],
                    ['label' => 'Average Stop Duration', 'query' => "SELECT COALESCE(AVG(heures_arret), 0) as value FROM production_sequences WHERE sequence_arret = 1 AND heures_arret > 0"],
                    ['label' => 'Longest Stop', 'query' => "SELECT COALESCE(MAX(heures_arret), 0) as value FROM production_sequences WHERE sequence_arret = 1"],
                    ['label' => 'Active Stops', 'query' => "SELECT COUNT(*) as value FROM production_sequences WHERE sequence_arret = 1 AND (arret_end_datetime IS NULL OR arret_end_datetime = '0000-00-00 00:00:00')"]
                ];
                
                foreach ($stopStats as $stat):
                    $result = $db->query($stat['query'])->fetch();
                    $value = $result ? $result['value'] : 0;
                ?>
                <div class="text-center">
                    <p class="text-sm text-gray-500"><?= htmlspecialchars($stat['label']) ?></p>
                    <p class="text-xl font-bold text-gray-900">
                        <?php if (strpos($stat['label'], 'Hour') !== false): ?>
                        <?= number_format($value, 1) ?>h
                        <?php else: ?>
                        <?= htmlspecialchars($value) ?>
                        <?php endif; ?>
                    </p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Sequences Table -->
        <div class="bg-white shadow-lg rounded-xl overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Seq #
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Titre Ouvrage
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Site
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Statut
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Stop Details
                            </th>
                            <?php if ($hasApprovalStatus): ?>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Approbation
                            </th>
                            <?php endif; ?>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Actions
                            </th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200" id="sequencesTable">
                        <?php
                        // Build dynamic SELECT clause based on available columns
                        $selectFields = [
                            'ps.sequence_id', 'ps.sequence_num', 'ps.code_sequence', 'ps.titre_ouvrage',
                            'ps.statut_sequence', 'ps.sequence_arret', 'ps.encours_fabrication',
                            'ps.pds_fabrication', 'ps.pds_facturation',
                            'ps.production_date', 'ps.livraison_date', 'ps.date_livraison_executee',
                            's.nom as site_name', 
                            'c.company_name as client_name'
                        ];
                        
                        // Add optional fields if they exist
                        if ($hasEtatSequence) {
                            $selectFields[] = 'ps.etat_sequence';
                        }
                        if ($hasStopCause) {
                            $selectFields[] = 'ps.stop_cause';
                        }
                        if ($hasHeuresArret) {
                            $selectFields[] = 'ps.heures_arret';
                        }
                        if ($hasArretStartDatetime) {
                            $selectFields[] = 'ps.arret_start_datetime';
                        }
                        if ($hasArretEndDatetime) {
                            $selectFields[] = 'ps.arret_end_datetime';
                        }
                        if ($hasNatureArret) {
                            $selectFields[] = 'ps.nature_arret';
                        }
                        if ($hasDateArret) {
                            $selectFields[] = 'ps.date_arret';
                        }
                        if ($hasHeureArret) {
                            $selectFields[] = 'ps.heure_arret';
                        }
                        if ($hasApprovalStatus) {
                            $selectFields[] = 'ps.approval_status';
                        }
                        if ($hasIsLocked) {
                            $selectFields[] = 'ps.is_locked';
                            $selectFields[] = 'ps.requires_approval';
                        }
                        
                        $selectClause = implode(', ', $selectFields);
                        
                        try {
                            $stmt = $db->prepare("
                                SELECT $selectClause
                                FROM production_sequences ps
                                LEFT JOIN sites s ON ps.site_id = s.site_id
                                LEFT JOIN clients c ON ps.client_id = c.client_id
                                ORDER BY ps.created_at DESC
                                LIMIT 30
                            ");
                            $stmt->execute();
                            $sequences = $stmt->fetchAll();
                        } catch (Exception $e) {
                            echo '<tr><td colspan="7" class="px-6 py-4 text-center text-red-600">Error loading sequences: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                            $sequences = [];
                        }
                        
                        $statusLabels = [
                            0 => ['label' => 'En attente', 'color' => 'bg-gray-100 text-gray-800'],
                            1 => ['label' => 'En préparation', 'color' => 'bg-blue-100 text-blue-800'],
                            2 => ['label' => 'En fabrication', 'color' => 'bg-yellow-100 text-yellow-800'],
                            3 => ['label' => 'En arrêt', 'color' => 'bg-red-100 text-red-800'],
                            4 => ['label' => 'En contrôle', 'color' => 'bg-purple-100 text-purple-800'],
                            5 => ['label' => 'En livraison', 'color' => 'bg-indigo-100 text-indigo-800'],
                            6 => ['label' => 'Livrée', 'color' => 'bg-green-100 text-green-800'],
                            7 => ['label' => 'Facturée', 'color' => 'bg-teal-100 text-teal-800']
                        ];
                        
                        // Only define if column exists
                        if ($hasEtatSequence) {
                            $etatLabels = [
                                10 => 'Créée',
                                9 => 'En attente',
                                8 => 'En préparation',
                                7 => 'En fabrication',
                                6 => 'En arrêt',
                                5 => 'En contrôle',
                                4 => 'En livraison',
                                3 => 'Livrée',
                                2 => 'Facturée',
                                1 => 'Annulée'
                            ];
                        }
                        
                        if ($hasStopCause) {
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
                        }
                        
                        if ($hasApprovalStatus) {
                            $approvalStatusLabels = [
                                'PENDING' => ['label' => 'En attente', 'color' => 'bg-yellow-100 text-yellow-800'],
                                'APPROVED' => ['label' => 'Approuvé', 'color' => 'bg-green-100 text-green-800'],
                                'REJECTED' => ['label' => 'Rejeté', 'color' => 'bg-red-100 text-red-800'],
                                'DRAFT' => ['label' => 'Brouillon', 'color' => 'bg-gray-100 text-gray-800']
                            ];
                        }
                        
                        foreach ($sequences as $seq):
                            $statusClass = $statusLabels[$seq['statut_sequence']]['color'] ?? 'bg-gray-100 text-gray-800';
                            if ($hasApprovalStatus) {
                                $approvalClass = $approvalStatusLabels[$seq['approval_status']]['color'] ?? 'bg-gray-100 text-gray-800';
                            }
                            $isLocked = $hasIsLocked ? ($seq['is_locked'] ?? false) : false;
                        ?>
                        <tr class="hover:bg-gray-50 <?= $isLocked ? 'bg-yellow-50' : '' ?>">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="font-semibold text-gray-900">
                                    <?= htmlspecialchars($seq['sequence_num'] ?? 'N/A') ?>
                                </div>
                                <div class="text-sm text-gray-500">
                                    <?= htmlspecialchars($seq['code_sequence'] ?? '') ?>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="max-w-xs truncate" title="<?= htmlspecialchars($seq['titre_ouvrage'] ?? '') ?>">
                                    <?= htmlspecialchars($seq['titre_ouvrage'] ?? 'N/A') ?>
                                </div>
                                <div class="text-sm text-gray-500 truncate">
                                    <?= htmlspecialchars($seq['client_name'] ?? '') ?>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <?= htmlspecialchars($seq['site_name'] ?? 'N/A') ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="space-y-1">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $statusClass ?>">
                                        <?= htmlspecialchars($statusLabels[$seq['statut_sequence']]['label'] ?? 'Inconnu') ?>
                                    </span>
                                    <?php if ($hasEtatSequence && isset($seq['etat_sequence']) && isset($etatLabels[$seq['etat_sequence']])): ?>
                                    <div class="text-xs text-gray-500">
                                        État: <?= htmlspecialchars($etatLabels[$seq['etat_sequence']]) ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <?php if ($seq['sequence_arret']): ?>
                                <div class="space-y-1">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-800">
                                        <i class="fas fa-pause-circle mr-1"></i>
                                        <?php if ($hasStopCause && !empty($seq['stop_cause'])): ?>
                                        <?= htmlspecialchars($stopCauseLabels[$seq['stop_cause']] ?? $seq['stop_cause']) ?>
                                        <?php else: ?>
                                        En Arrêt
                                        <?php endif; ?>
                                    </span>
                                    
                                    <!-- Stop Duration -->
                                    <div class="text-xs space-y-1">
                                        <?php if ($hasHeuresArret && $seq['heures_arret'] > 0): ?>
                                        <div class="text-gray-600">
                                            <i class="fas fa-clock mr-1"></i>
                                            <span class="font-semibold"><?= number_format($seq['heures_arret'], 1) ?>h</span>
                                            <?php 
                                            // Calculate duration category
                                            if ($seq['heures_arret'] > 24) {
                                                echo '<span class="ml-1 text-red-600">(Très long)</span>';
                                            } elseif ($seq['heures_arret'] > 8) {
                                                echo '<span class="ml-1 text-orange-600">(Long)</span>';
                                            } elseif ($seq['heures_arret'] > 4) {
                                                echo '<span class="ml-1 text-yellow-600">(Moyen)</span>';
                                            } else {
                                                echo '<span class="ml-1 text-green-600">(Court)</span>';
                                            }
                                            ?>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- When the stop happened -->
                                        <?php if ($hasArretStartDatetime && !empty($seq['arret_start_datetime'])): ?>
                                        <div class="text-gray-500">
                                            <i class="fas fa-calendar-alt mr-1"></i>
                                            Début: <?= date('d/m H:i', strtotime($seq['arret_start_datetime'])) ?>
                                        </div>
                                        <?php elseif ($hasDateArret && !empty($seq['date_arret'])): ?>
                                        <div class="text-gray-500">
                                            <i class="fas fa-calendar-alt mr-1"></i>
                                            Date: <?= date('d/m/Y', strtotime($seq['date_arret'])) ?>
                                            <?php if ($hasHeureArret && !empty($seq['heure_arret'])): ?>
                                            à <?= htmlspecialchars($seq['heure_arret']) ?>
                                            <?php endif; ?>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- Stop End -->
                                        <?php if ($hasArretEndDatetime && !empty($seq['arret_end_datetime']) && $seq['arret_end_datetime'] != '0000-00-00 00:00:00'): ?>
                                        <div class="text-green-600">
                                            <i class="fas fa-check-circle mr-1"></i>
                                            Fin: <?= date('d/m H:i', strtotime($seq['arret_end_datetime'])) ?>
                                        </div>
                                        <?php elseif ($hasHeuresArret && $seq['heures_arret'] > 0): ?>
                                        <div class="text-green-600">
                                            <i class="fas fa-check-circle mr-1"></i>
                                            Résolu
                                        </div>
                                        <?php else: ?>
                                        <div class="text-red-600">
                                            <i class="fas fa-exclamation-triangle mr-1"></i>
                                            En cours
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- Nature of stop -->
                                        <?php if ($hasNatureArret && !empty($seq['nature_arret'])): ?>
                                        <div class="text-gray-500 truncate max-w-xs" title="<?= htmlspecialchars($seq['nature_arret']) ?>">
                                            <i class="fas fa-info-circle mr-1"></i>
                                            <?= htmlspecialchars(substr($seq['nature_arret'], 0, 30)) ?><?= strlen($seq['nature_arret']) > 30 ? '...' : '' ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php else: ?>
                                <div class="space-y-1">
                                    <div class="text-sm text-gray-900">
                                        <?= number_format($seq['pds_fabrication'] ?? 0, 2) ?> kg
                                    </div>
                                    <div class="text-xs text-gray-500">
                                        Fact: <?= number_format($seq['pds_facturation'] ?? 0, 2) ?> kg
                                    </div>
                                    <?php if ($seq['encours_fabrication']): ?>
                                    <div class="text-xs text-blue-600">
                                        <i class="fas fa-spinner fa-spin mr-1"></i> En fabrication
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </td>
                            
                            <?php if ($hasApprovalStatus): ?>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $approvalClass ?>">
                                    <?= htmlspecialchars($approvalStatusLabels[$seq['approval_status']]['label'] ?? $seq['approval_status'] ?? 'DRAFT') ?>
                                </span>
                                <?php if ($hasIsLocked && $seq['is_locked']): ?>
                                <div class="text-xs text-red-600 mt-1">
                                    <i class="fas fa-lock"></i> Verrouillé
                                </div>
                                <?php endif; ?>
                            </td>
                            <?php endif; ?>
                            
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <div class="flex space-x-2">
                                    <a href="?action=view&id=<?= $seq['sequence_id'] ?>" 
                                       class="text-blue-600 hover:text-blue-900 p-1"
                                       title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    
                                    <?php 
                                    // Check if user can edit (not locked and has permission)
                                    $canEdit = (!$hasIsLocked || !$seq['is_locked']) && $auth->hasPermission('SEQUENCE_UPDATE');
                                    if ($canEdit): 
                                    ?>
                                    <a href="?action=edit&id=<?= $seq['sequence_id'] ?>" 
                                       class="text-green-600 hover:text-green-900 p-1"
                                       title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php endif; ?>
                                    
                                    <?php 
                                    // Check if user can DELETE (only SuperAdmin)
                                    if ($auth->isSuperAdmin()): 
                                    ?>
                                    <a href="#" onclick="deleteSequence(<?= $seq['sequence_id'] ?>)" 
                                       class="text-red-600 hover:text-red-900 p-1"
                                       title="Delete (SuperAdmin Only)">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                    <?php endif; ?>
                                    
                                    <!-- Stop Actions -->
                                    <?php if ($seq['sequence_arret'] && $auth->hasPermission('STOP_RESOLVE')): ?>
                                    <a href="stop_resolve.php?sequence_id=<?= $seq['sequence_id'] ?>" 
                                       class="text-green-600 hover:text-green-900 p-1"
                                       title="Resolve Stop">
                                        <i class="fas fa-play-circle"></i>
                                    </a>
                                    <?php endif; ?>
                                    
                                    <?php if (!$seq['sequence_arret'] && $auth->hasPermission('STOP_LOG')): ?>
                                    <a href="stop_log.php?sequence_id=<?= $seq['sequence_id'] ?>" 
                                       class="text-yellow-600 hover:text-yellow-900 p-1"
                                       title="Log Stop">
                                        <i class="fas fa-pause-circle"></i>
                                    </a>
                                    <?php endif; ?>
                                    
                                    <?php if ($auth->hasPermission('SEQUENCE_EXPORT')): ?>
                                    <a href="#" onclick="exportSequence(<?= $seq['sequence_id'] ?>)" 
                                       class="text-purple-600 hover:text-purple-900 p-1"
                                       title="Export">
                                        <i class="fas fa-download"></i>
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <?php if (empty($sequences)): ?>
                        <tr>
                            <td colspan="<?= $hasApprovalStatus ? '7' : '6' ?>" class="px-6 py-12 text-center text-gray-500">
                                <div class="inline-flex flex-col items-center">
                                    <i class="fas fa-inbox text-4xl mb-4 text-gray-300"></i>
                                    <p class="text-lg font-medium mb-2">No sequences found</p>
                                    <p class="text-sm mb-6">Start by creating your first production sequence</p>
                                    <?php if ($auth->hasPermission('SEQUENCE_CREATE')): ?>
                                    <a href="?action=create" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                                        <i class="fas fa-plus mr-2"></i>
                                        Create Sequence
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Pagination -->
        <div class="mt-6 flex flex-col md:flex-row md:items-center justify-between">
            <div class="text-sm text-gray-700 mb-4 md:mb-0">
                Showing <span class="font-medium">1</span> to <span class="font-medium"><?= count($sequences) ?></span> of results
            </div>
            <div class="flex space-x-2">
                <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
                    <i class="fas fa-chevron-left"></i>
                </button>
                <button class="px-4 py-2 border border-gray-300 rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors">
                    1
                </button>
                <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors">
                    2
                </button>
                <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors">
                    3
                </button>
                <button class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors">
                    <i class="fas fa-chevron-right"></i>
                </button>
            </div>
        </div>
        
        <?php elseif ($action === 'create' || $action === 'edit'): ?>
        <!-- Create/Edit Form with Stop Duration -->
        <?php
        $sequenceId = $_GET['id'] ?? 0;
        $sequence = null;
        $isEdit = ($action === 'edit');
        $userCanCreate = $auth->hasPermission('SEQUENCE_CREATE');
        $userCanUpdate = $auth->hasPermission('SEQUENCE_UPDATE');
        
        if ($isEdit) {
            if (!$userCanUpdate) {
                echo '<div class="p-8 text-center">
                    <div class="text-red-600 text-xl">Access Denied</div>
                    <p class="mt-2">You don\'t have permission to edit sequences.</p>
                </div>';
                exit;
            }
            
            // Build dynamic SELECT for edit
            $selectFields = [
                'ps.*', 
                's.nom as site_name', 
                'c.company_name as client_name',
                'd.code as decortiqueur_code', 
                'd.full_name as decortiqueur_name'
            ];
            
            $selectClause = implode(', ', $selectFields);
            
            $stmt = $db->prepare("
                SELECT $selectClause
                FROM production_sequences ps
                LEFT JOIN sites s ON ps.site_id = s.site_id
                LEFT JOIN clients c ON ps.client_id = c.client_id
                LEFT JOIN decortiqueurs d ON ps.decortiqueur_id = d.decortiqueur_id
                WHERE ps.sequence_id = ?
            ");
            $stmt->execute([$sequenceId]);
            $sequence = $stmt->fetch();
            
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
            
            // Check if locked for approval
            if ($hasIsLocked && $sequence['is_locked']) {
                echo '<div class="p-8 text-center">
                    <div class="text-yellow-600 text-xl">Sequence is Locked</div>
                    <p class="mt-2">This sequence is pending approval and cannot be edited.</p>
                    <div class="mt-4 space-x-3">
                        <a href="approval_queue.php" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                            <i class="fas fa-list mr-2"></i>
                            View Approval Queue
                        </a>
                        <a href="sequences.php" class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                            <i class="fas fa-arrow-left mr-2"></i>
                            Back to Sequences
                        </a>
                    </div>
                </div>';
                exit;
            }
        } else {
            if (!$userCanCreate) {
                echo '<div class="p-8 text-center">
                    <div class="text-red-600 text-xl">Access Denied</div>
                    <p class="mt-2">You don\'t have permission to create sequences.</p>
                </div>';
                exit;
            }
        }
        ?>
        
        <div class="bg-white shadow-lg rounded-xl overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-blue-50 to-indigo-50">
                <div class="flex items-center justify-between">
                    <h2 class="text-xl font-semibold text-gray-900">
                        <?php if ($isEdit): ?>
                        <i class="fas fa-edit mr-2 text-blue-600"></i>
                        Edit Sequence #<?= htmlspecialchars($sequence['sequence_num']) ?>
                        <?php else: ?>
                        <i class="fas fa-plus mr-2 text-green-600"></i>
                        Create New Sequence
                        <?php endif; ?>
                    </h2>
                    <a href="sequences.php" class="text-gray-600 hover:text-gray-900 p-2 rounded-full hover:bg-white transition-colors">
                        <i class="fas fa-times text-lg"></i>
                    </a>
                </div>
            </div>
            
            <form id="sequenceForm" action="../api/sequences/<?= $isEdit ? 'update' : 'create' ?>.php" method="POST">
                <?php if ($isEdit): ?>
                <input type="hidden" name="sequence_id" value="<?= htmlspecialchars($sequence['sequence_id']) ?>">
                <input type="hidden" name="current_status" value="<?= htmlspecialchars($sequence['approval_status'] ?? '') ?>">
                <input type="hidden" name="user_level" value="<?= htmlspecialchars($userLevel) ?>">
                <?php endif; ?>
                
                <input type="hidden" name="user_id" value="<?= htmlspecialchars($userId) ?>">
                
                <div class="p-6">
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                        <!-- Left Column -->
                        <div class="space-y-6">
                            <!-- Basic Information -->
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-info-circle mr-2 text-blue-500"></i>
                                    Basic Information
                                </h3>
                                <div class="space-y-4">
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Sequence Number *
                                            </label>
                                            <input type="number" name="sequence_num" required 
                                                   value="<?= htmlspecialchars($sequence['sequence_num'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Num Séquence *
                                            </label>
                                            <input type="number" name="num_squence" required 
                                                   value="<?= htmlspecialchars($sequence['num_squence'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Code Sequence
                                        </label>
                                        <input type="text" name="code_sequence" 
                                               value="<?= htmlspecialchars($sequence['code_sequence'] ?? '') ?>"
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Site & Client -->
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-map-marker-alt mr-2 text-green-500"></i>
                                    Location
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Site *
                                        </label>
                                        <select name="site_id" required 
                                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                            <option value="">Select Site</option>
                                            <?php
                                            $sites = $db->query("SELECT site_id, nom FROM sites WHERE is_active = TRUE ORDER BY nom")->fetchAll();
                                            foreach ($sites as $site):
                                                $selected = ($sequence && $sequence['site_id'] == $site['site_id']) ? 'selected' : '';
                                            ?>
                                            <option value="<?= htmlspecialchars($site['site_id']) ?>" <?= $selected ?>>
                                                <?= htmlspecialchars($site['nom']) ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Client
                                        </label>
                                        <select name="client_id" 
                                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                            <option value="">Select Client</option>
                                            <?php
                                            $clients = $db->query("SELECT client_id, company_name FROM clients WHERE status = 'ACTIVE' ORDER BY company_name")->fetchAll();
                                            foreach ($clients as $client):
                                                $selected = ($sequence && $sequence['client_id'] == $client['client_id']) ? 'selected' : '';
                                            ?>
                                            <option value="<?= htmlspecialchars($client['client_id']) ?>" <?= $selected ?>>
                                                <?= htmlspecialchars($client['company_name']) ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Décortiqueur
                                        </label>
                                        <select name="decortiqueur_id" 
                                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                            <option value="">Select Décortiqueur</option>
                                            <?php
                                            $decortiqueurs = $db->query("SELECT decortiqueur_id, code, full_name FROM decortiqueurs WHERE is_active = TRUE ORDER BY full_name")->fetchAll();
                                            foreach ($decortiqueurs as $decortiqueur):
                                                $selected = ($sequence && $sequence['decortiqueur_id'] == $decortiqueur['decortiqueur_id']) ? 'selected' : '';
                                            ?>
                                            <option value="<?= htmlspecialchars($decortiqueur['decortiqueur_id']) ?>" <?= $selected ?>>
                                                <?= htmlspecialchars($decortiqueur['full_name']) ?> (<?= htmlspecialchars($decortiqueur['code']) ?>)
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Production Details -->
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-weight-scale mr-2 text-orange-500"></i>
                                    Production Details
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Décortiqueur Code
                                        </label>
                                        <input type="text" name="code_dcortiquer" 
                                               value="<?= htmlspecialchars($sequence['code_dcortiquer'] ?? '') ?>"
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Poids Fabrication (kg)
                                            </label>
                                            <input type="number" step="0.001" min="0" name="pds_fabrication" 
                                                   value="<?= htmlspecialchars($sequence['pds_fabrication'] ?? '0.000') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Poids Facturation (kg)
                                            </label>
                                            <input type="number" step="0.001" min="0" name="pds_facturation" 
                                                   value="<?= htmlspecialchars($sequence['pds_facturation'] ?? '0.000') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <div class="flex items-center">
                                            <input type="checkbox" id="encours_fabrication" name="encours_fabrication" value="1"
                                                   <?= ($sequence && $sequence['encours_fabrication']) ? 'checked' : '' ?>
                                                   class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded">
                                            <label for="encours_fabrication" class="ml-2 block text-sm font-medium text-gray-700">
                                                En cours de fabrication
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Right Column -->
                        <div class="space-y-6">
                            <!-- Title & Description -->
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-file-alt mr-2 text-purple-500"></i>
                                    Work Description
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Titre Ouvrage *
                                        </label>
                                        <textarea name="titre_ouvrage" rows="3" required 
                                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"><?= htmlspecialchars($sequence['titre_ouvrage'] ?? '') ?></textarea>
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Type Ouvrage
                                            </label>
                                            <input type="text" name="type_ouvrage" 
                                                   value="<?= htmlspecialchars($sequence['type_ouvrage'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Assemblage
                                            </label>
                                            <input type="text" name="assemblage" 
                                                   value="<?= htmlspecialchars($sequence['assemblage'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Status & Dates -->
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-calendar-alt mr-2 text-teal-500"></i>
                                    Status & Dates
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Statut Sequence
                                        </label>
                                        <select name="statut_sequence" 
                                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                            <?php foreach ($statusLabels as $key => $data): ?>
                                            <?php $selected = ($sequence && $sequence['statut_sequence'] == $key) ? 'selected' : ''; ?>
                                            <option value="<?= $key ?>" <?= $selected ?>>
                                                <?= htmlspecialchars($data['label']) ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <!-- Only show État field if column exists -->
                                    <?php if ($hasEtatSequence): ?>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            État Sequence
                                        </label>
                                        <select name="etat_sequence" 
                                                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                            <?php foreach ($etatLabels as $key => $label): ?>
                                            <?php $selected = ($sequence && $sequence['etat_sequence'] == $key) ? 'selected' : ''; ?>
                                            <option value="<?= $key ?>" <?= $selected ?>>
                                                <?= htmlspecialchars($label) ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Date Production
                                            </label>
                                            <input type="date" name="production_date" 
                                                   value="<?= htmlspecialchars($sequence['production_date'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                        </div>
                                        
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Date Livraison
                                            </label>
                                            <input type="date" name="livraison_date" 
                                                   value="<?= htmlspecialchars($sequence['livraison_date'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                        </div>
                                    </div>
                                    
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                À Livrer
                                            </label>
                                            <input type="text" name="a_liver" 
                                                   value="<?= htmlspecialchars($sequence['a_liver'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                        </div>
                                        
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Point Date
                                            </label>
                                            <input type="date" name="point_date" 
                                                   value="<?= htmlspecialchars($sequence['point_date'] ?? '') ?>"
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Stop Information Section -->
                            <div class="bg-gradient-to-br from-red-50 to-red-100 p-4 rounded-lg border border-red-200">
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-exclamation-triangle mr-2 text-red-500"></i>
                                    Stop Information
                                </h3>
                                <div class="space-y-4">
                                    <div class="flex items-center">
                                        <input type="checkbox" id="sequence_arret" name="sequence_arret" value="1"
                                               <?= ($sequence && $sequence['sequence_arret']) ? 'checked' : '' ?>
                                               class="h-4 w-4 text-red-600 focus:ring-red-500 border-gray-300 rounded"
                                               onchange="toggleStopDetails()">
                                        <label for="sequence_arret" class="ml-2 block text-sm font-medium text-gray-700">
                                            Séquence en Arrêt
                                        </label>
                                    </div>
                                    
                                    <div id="stopDetails" class="space-y-4" style="display: <?= ($sequence && $sequence['sequence_arret']) ? 'block' : 'none' ?>;">
                                        <div class="grid grid-cols-2 gap-4">
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Nature de l'arrêt
                                                </label>
                                                <input type="text" name="nature_arret" 
                                                       value="<?= htmlspecialchars($sequence['nature_arret'] ?? '') ?>"
                                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                            </div>
                                            
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Date Arrêt
                                                </label>
                                                <input type="date" name="date_arret" 
                                                       value="<?= htmlspecialchars($sequence['date_arret'] ?? date('Y-m-d')) ?>"
                                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                            </div>
                                        </div>
                                        
                                        <div class="grid grid-cols-2 gap-4">
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Heure Arrêt
                                                </label>
                                                <input type="time" name="heure_arret" 
                                                       value="<?= htmlspecialchars($sequence['heure_arret'] ?? date('H:i')) ?>"
                                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                            </div>
                                            
                                            <?php if ($hasHeuresArret): ?>
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Heures d'arrêt (h)
                                                </label>
                                                <input type="number" step="0.1" min="0" name="heures_arret" 
                                                       value="<?= htmlspecialchars($sequence['heures_arret'] ?? '0.0') ?>"
                                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
                                                       placeholder="Ex: 2.5 pour 2h30">
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <?php if ($hasStopCause): ?>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                Cause de l'arrêt
                                            </label>
                                            <select name="stop_cause" 
                                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                                                <option value="">Select Cause</option>
                                                <option value="TECHNICAL" <?= ($sequence && $sequence['stop_cause'] == 'TECHNICAL') ? 'selected' : '' ?>>Problème technique</option>
                                                <option value="MATERIAL" <?= ($sequence && $sequence['stop_cause'] == 'MATERIAL') ? 'selected' : '' ?>>Manque de matériel</option>
                                                <option value="HUMAN" <?= ($sequence && $sequence['stop_cause'] == 'HUMAN') ? 'selected' : '' ?>>Erreur humaine</option>
                                                <option value="QUALITY" <?= ($sequence && $sequence['stop_cause'] == 'QUALITY') ? 'selected' : '' ?>>Contrôle qualité</option>
                                                <option value="PLANNING" <?= ($sequence && $sequence['stop_cause'] == 'PLANNING') ? 'selected' : '' ?>>Problème de planning</option>
                                                <option value="EXTERNAL" <?= ($sequence && $sequence['stop_cause'] == 'EXTERNAL') ? 'selected' : '' ?>>Cause externe</option>
                                                <option value="SAFETY" <?= ($sequence && $sequence['stop_cause'] == 'SAFETY') ? 'selected' : '' ?>>Sécurité</option>
                                                <option value="MAINTENANCE" <?= ($sequence && $sequence['stop_cause'] == 'MAINTENANCE') ? 'selected' : '' ?>>Maintenance</option>
                                                <option value="OTHER" <?= ($sequence && $sequence['stop_cause'] == 'OTHER') ? 'selected' : '' ?>>Autre</option>
                                            </select>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <div class="bg-red-50 p-3 rounded border border-red-200">
                                            <p class="text-sm text-red-700">
                                                <i class="fas fa-info-circle mr-1"></i>
                                                Note: Pour un suivi détaillé des arrêts (début, fin, durée automatique), 
                                                utilisez la fonction "Log Stop" depuis la liste des séquences.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Comments -->
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <h3 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                                    <i class="fas fa-comment-alt mr-2 text-blue-500"></i>
                                    Comments
                                </h3>
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Commentaire 1
                                        </label>
                                        <textarea name="commentaire1" rows="2"
                                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"><?= htmlspecialchars($sequence['commentaire1'] ?? '') ?></textarea>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            Commentaire 2
                                        </label>
                                        <textarea name="commentaire2" rows="2"
                                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"><?= htmlspecialchars($sequence['commentaire2'] ?? '') ?></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Form Actions -->
                    <div class="mt-8 pt-6 border-t border-gray-200 flex justify-end space-x-3">
                        <a href="sequences.php" 
                           class="px-5 py-2.5 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                            Cancel
                        </a>
                        <button type="submit" 
                                class="px-5 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                            <i class="fas fa-save mr-2"></i>
                            <?= $isEdit ? 'Update Sequence' : 'Create Sequence' ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
        
        <?php elseif ($action === 'view'): ?>
        <!-- View Details with Stop Duration -->
        <?php
        $sequenceId = $_GET['id'] ?? 0;
        
        // Build safe query for view
        $viewSelectFields = [
            'ps.*', 
            's.nom as site_name', 's.raison_sociale as site_company', 's.city as site_city',
            'c.company_name as client_name', 'c.client_code',
            'd.full_name as decortiqueur_name', 'd.code as decortiqueur_code',
            'uc.first_name as created_by_first', 'uc.last_name as created_by_last',
            'ua.first_name as approved_by_first', 'ua.last_name as approved_by_last'
        ];
        
        $viewSelectClause = implode(', ', $viewSelectFields);
        
        try {
            $stmt = $db->prepare("
                SELECT $viewSelectClause
                FROM production_sequences ps
                LEFT JOIN sites s ON ps.site_id = s.site_id
                LEFT JOIN clients c ON ps.client_id = c.client_id
                LEFT JOIN decortiqueurs d ON ps.decortiqueur_id = d.decortiqueur_id
                LEFT JOIN users uc ON ps.created_by = uc.id
                LEFT JOIN users ua ON ps.approved_by = ua.id
                WHERE ps.sequence_id = ?
            ");
            $stmt->execute([$sequenceId]);
            $sequence = $stmt->fetch();
        } catch (Exception $e) {
            echo '<div class="p-8 text-center text-red-600">Error loading sequence: ' . htmlspecialchars($e->getMessage()) . '</div>';
            $sequence = null;
        }
        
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
        
        // Calculate stop duration if we have start and end times
        $stopDuration = '';
        $isActiveStop = false;
        
        if ($sequence['sequence_arret']) {
            if ($hasArretStartDatetime && !empty($sequence['arret_start_datetime'])) {
                $startTime = strtotime($sequence['arret_start_datetime']);
                
                if ($hasArretEndDatetime && !empty($sequence['arret_end_datetime']) && $sequence['arret_end_datetime'] != '0000-00-00 00:00:00') {
                    // Stop has ended, calculate total duration
                    $endTime = strtotime($sequence['arret_end_datetime']);
                    $durationSeconds = $endTime - $startTime;
                    $durationHours = round($durationSeconds / 3600, 1);
                    $stopDuration = $durationHours . ' heures';
                } else {
                    // Stop is still active
                    $currentTime = time();
                    $durationSeconds = $currentTime - $startTime;
                    $durationHours = round($durationSeconds / 3600, 1);
                    $stopDuration = $durationHours . ' heures (en cours)';
                    $isActiveStop = true;
                }
            } elseif ($hasHeuresArret && $sequence['heures_arret'] > 0) {
                // Use the heures_arret field
                $stopDuration = number_format($sequence['heures_arret'], 1) . ' heures';
            }
        }
        ?>
        
        <div class="bg-white shadow-lg rounded-xl overflow-hidden">
            <!-- Header with Actions -->
            <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-blue-50 to-indigo-50">
                <div class="flex flex-col md:flex-row md:items-center justify-between">
                    <div>
                        <div class="flex items-center">
                            <h2 class="text-2xl font-bold text-gray-900">
                                Sequence #<?= htmlspecialchars($sequence['sequence_num']) ?>
                            </h2>
                            <span class="ml-3 text-sm font-semibold px-2.5 py-0.5 rounded-full bg-blue-100 text-blue-800">
                                <?= htmlspecialchars($sequence['code_sequence'] ?? 'N/A') ?>
                            </span>
                        </div>
                        <p class="text-gray-600 mt-1 max-w-3xl">
                            <?= htmlspecialchars($sequence['titre_ouvrage']) ?>
                        </p>
                    </div>
                    
                    <div class="mt-4 md:mt-0 flex space-x-2">
                        <?php if (!$sequence['is_locked'] && $auth->hasPermission('SEQUENCE_UPDATE')): ?>
                        <a href="sequences.php?action=edit&id=<?= $sequence['sequence_id'] ?>" 
                           class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                            <i class="fas fa-edit mr-2"></i>
                            Edit
                        </a>
                        <?php endif; ?>
                        
                        <?php if (!$sequence['sequence_arret'] && $auth->hasPermission('STOP_LOG')): ?>
                        <a href="stop_log.php?sequence_id=<?= $sequence['sequence_id'] ?>" 
                           class="inline-flex items-center px-4 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 transition-colors">
                            <i class="fas fa-pause-circle mr-2"></i>
                            Log Stop
                        </a>
                        <?php endif; ?>
                        
                        <?php if ($sequence['sequence_arret'] && $auth->hasPermission('STOP_RESOLVE')): ?>
                        <a href="stop_resolve.php?sequence_id=<?= $sequence['sequence_id'] ?>" 
                           class="inline-flex items-center px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors">
                            <i class="fas fa-play-circle mr-2"></i>
                            Resolve Stop
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Status Badges -->
            <div class="px-6 py-3 border-b border-gray-200 bg-gray-50">
                <div class="flex flex-wrap items-center gap-2">
                    <!-- Statut Badge -->
                    <?php
                    $statusBadge = $statusLabels[$sequence['statut_sequence']] ?? ['label' => 'Inconnu', 'color' => 'bg-gray-100 text-gray-800'];
                    ?>
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?= $statusBadge['color'] ?>">
                        <i class="fas fa-flag mr-1"></i>
                        <?= htmlspecialchars($statusBadge['label']) ?>
                    </span>
                    
                    <!-- Production Status -->
                    <?php if ($sequence['encours_fabrication']): ?>
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-orange-100 text-orange-800">
                        <i class="fas fa-spinner fa-spin mr-1"></i>
                        En cours de fabrication
                    </span>
                    <?php endif; ?>
                    
                    <!-- Stop Status -->
                    <?php if ($sequence['sequence_arret']): ?>
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?= $isActiveStop ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800' ?>">
                        <i class="fas fa-pause-circle mr-1"></i>
                        <?= $isActiveStop ? 'Arrêt actif' : 'Arrêt résolu' ?>
                        <?php if (!empty($stopDuration)): ?>
                        <span class="ml-1 font-bold">(<?= $stopDuration ?>)</span>
                        <?php endif; ?>
                    </span>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Details Grid -->
            <div class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <!-- Site & Client Info -->
                    <div class="bg-gradient-to-br from-blue-50 to-blue-100 p-4 rounded-lg border border-blue-200">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="fas fa-map-marker-alt mr-2 text-blue-500"></i>
                            Site & Client
                        </h3>
                        <div class="space-y-3">
                            <div>
                                <p class="text-sm text-gray-500">Site</p>
                                <p class="font-medium text-lg"><?= htmlspecialchars($sequence['site_name']) ?></p>
                                <p class="text-sm text-gray-600"><?= htmlspecialchars($sequence['site_company'] ?? '') ?> - <?= htmlspecialchars($sequence['site_city'] ?? '') ?></p>
                            </div>
                            
                            <?php if ($sequence['client_name']): ?>
                            <div class="pt-2 border-t border-blue-200">
                                <p class="text-sm text-gray-500">Client</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['client_name']) ?></p>
                                <p class="text-sm text-gray-600">Code: <?= htmlspecialchars($sequence['client_code'] ?? '') ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Production Info -->
                    <div class="bg-gradient-to-br from-green-50 to-green-100 p-4 rounded-lg border border-green-200">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="fas fa-industry mr-2 text-green-500"></i>
                            Production
                        </h3>
                        <div class="space-y-3">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <p class="text-sm text-gray-500">Poids Fabrication</p>
                                    <p class="font-medium text-lg text-gray-900"><?= number_format($sequence['pds_fabrication'], 2) ?> kg</p>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-500">Poids Facturation</p>
                                    <p class="font-medium text-lg text-gray-900"><?= number_format($sequence['pds_facturation'], 2) ?> kg</p>
                                </div>
                            </div>
                            
                            <?php if ($sequence['decortiqueur_name']): ?>
                            <div class="pt-2 border-t border-green-200">
                                <p class="text-sm text-gray-500">Décortiqueur</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['decortiqueur_name']) ?></p>
                                <p class="text-sm text-gray-600">Code: <?= htmlspecialchars($sequence['decortiqueur_code']) ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Dates Info -->
                    <div class="bg-gradient-to-br from-purple-50 to-purple-100 p-4 rounded-lg border border-purple-200">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="fas fa-calendar-alt mr-2 text-purple-500"></i>
                            Dates
                        </h3>
                        <div class="space-y-3">
                            <?php if ($sequence['production_date']): ?>
                            <div>
                                <p class="text-sm text-gray-500">Date Production</p>
                                <p class="font-medium"><?= date('d/m/Y', strtotime($sequence['production_date'])) ?></p>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($sequence['livraison_date']): ?>
                            <div>
                                <p class="text-sm text-gray-500">Date Livraison Prévue</p>
                                <p class="font-medium"><?= date('d/m/Y', strtotime($sequence['livraison_date'])) ?></p>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($sequence['date_livraison_executee']): ?>
                            <div class="pt-2 border-t border-purple-200">
                                <p class="text-sm text-gray-500">Date Livraison Réelle</p>
                                <p class="font-medium text-green-700"><?= date('d/m/Y', strtotime($sequence['date_livraison_executee'])) ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Stop Details (if applicable) -->
                    <?php if ($sequence['sequence_arret']): ?>
                    <div class="md:col-span-2 lg:col-span-3 bg-gradient-to-br from-red-50 to-red-100 p-4 rounded-lg border border-red-200">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="fas fa-exclamation-triangle mr-2 text-red-500"></i>
                            Détails de l'Arrêt
                        </h3>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                            <!-- Stop Duration Card -->
                            <div class="bg-white p-4 rounded-lg border border-red-300 shadow-sm">
                                <div class="flex items-center mb-2">
                                    <div class="p-2 bg-red-100 rounded-lg mr-3">
                                        <i class="fas fa-clock text-red-600"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm text-gray-500">Durée totale</p>
                                        <p class="text-xl font-bold text-red-700">
                                            <?php if (!empty($stopDuration)): ?>
                                            <?= $stopDuration ?>
                                            <?php elseif ($hasHeuresArret && $sequence['heures_arret'] > 0): ?>
                                            <?= number_format($sequence['heures_arret'], 1) ?> heures
                                            <?php else: ?>
                                            En cours
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>
                                <?php if ($hasHeuresArret && $sequence['heures_arret'] > 0): ?>
                                <div class="text-xs text-gray-600 mt-2">
                                    <?php 
                                    $hours = floor($sequence['heures_arret']);
                                    $minutes = round(($sequence['heures_arret'] - $hours) * 60);
                                    echo "($hours heures";
                                    if ($minutes > 0) echo " $minutes minutes";
                                    echo ")";
                                    ?>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <!-- When Stop Happened -->
                            <div class="bg-white p-4 rounded-lg border border-red-300 shadow-sm">
                                <div class="flex items-center mb-2">
                                    <div class="p-2 bg-red-100 rounded-lg mr-3">
                                        <i class="fas fa-calendar-day text-red-600"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm text-gray-500">Quand l'arrêt a commencé</p>
                                        <p class="text-lg font-bold text-gray-900">
                                            <?php if ($hasArretStartDatetime && !empty($sequence['arret_start_datetime'])): ?>
                                            <?= date('d/m/Y H:i', strtotime($sequence['arret_start_datetime'])) ?>
                                            <?php elseif ($hasDateArret && !empty($sequence['date_arret'])): ?>
                                            <?= date('d/m/Y', strtotime($sequence['date_arret'])) ?>
                                            <?php if ($hasHeureArret && !empty($sequence['heure_arret'])): ?>
                                            à <?= htmlspecialchars($sequence['heure_arret']) ?>
                                            <?php endif; ?>
                                            <?php else: ?>
                                            Date inconnue
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>
                                <div class="text-xs text-gray-600 mt-2">
                                    <?php 
                                    if ($hasArretStartDatetime && !empty($sequence['arret_start_datetime'])) {
                                        $startDate = new DateTime($sequence['arret_start_datetime']);
                                        $now = new DateTime();
                                        $interval = $startDate->diff($now);
                                        
                                        if ($interval->days > 0) {
                                            echo "Il y a {$interval->days} jour" . ($interval->days > 1 ? 's' : '');
                                            if ($interval->h > 0) {
                                                echo " et {$interval->h} heure" . ($interval->h > 1 ? 's' : '');
                                            }
                                        } elseif ($interval->h > 0) {
                                            echo "Il y a {$interval->h} heure" . ($interval->h > 1 ? 's' : '');
                                        } else {
                                            echo "Il y a {$interval->i} minute" . ($interval->i > 1 ? 's' : '');
                                        }
                                    }
                                    ?>
                                </div>
                            </div>
                            
                            <!-- Stop End Time -->
                            <?php if ($hasArretEndDatetime && !empty($sequence['arret_end_datetime']) && $sequence['arret_end_datetime'] != '0000-00-00 00:00:00'): ?>
                            <div class="bg-white p-4 rounded-lg border border-green-300 shadow-sm">
                                <div class="flex items-center mb-2">
                                    <div class="p-2 bg-green-100 rounded-lg mr-3">
                                        <i class="fas fa-check-circle text-green-600"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm text-gray-500">Quand l'arrêt s'est terminé</p>
                                        <p class="text-lg font-bold text-green-700">
                                            <?= date('d/m/Y H:i', strtotime($sequence['arret_end_datetime'])) ?>
                                        </p>
                                    </div>
                                </div>
                                <div class="text-xs text-gray-600 mt-2">
                                    <?php 
                                    $endDate = new DateTime($sequence['arret_end_datetime']);
                                    $now = new DateTime();
                                    $interval = $endDate->diff($now);
                                    
                                    if ($interval->days > 0) {
                                        echo "Il y a {$interval->days} jour" . ($interval->days > 1 ? 's' : '');
                                    } elseif ($interval->h > 0) {
                                        echo "Il y a {$interval->h} heure" . ($interval->h > 1 ? 's' : '');
                                    } else {
                                        echo "Il y a {$interval->i} minute" . ($interval->i > 1 ? 's' : '');
                                    }
                                    ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Stop Details -->
                            <div class="bg-white p-4 rounded-lg border border-red-300 shadow-sm">
                                <div class="flex items-center mb-2">
                                    <div class="p-2 bg-red-100 rounded-lg mr-3">
                                        <i class="fas fa-info-circle text-red-600"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm text-gray-500">Nature de l'arrêt</p>
                                        <p class="text-lg font-bold text-gray-900">
                                            <?= htmlspecialchars($sequence['nature_arret'] ?? 'Non spécifié') ?>
                                        </p>
                                    </div>
                                </div>
                                <?php if ($hasStopCause && !empty($sequence['stop_cause'])): ?>
                                <div class="text-sm text-gray-700 mt-2">
                                    Cause: <?= htmlspecialchars($stopCauseLabels[$sequence['stop_cause']] ?? $sequence['stop_cause']) ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Duration Analysis -->
                        <?php if ($hasHeuresArret && $sequence['heures_arret'] > 0): ?>
                        <div class="mt-4">
                            <h4 class="text-md font-semibold text-gray-900 mb-2">Analyse de la durée</h4>
                            <div class="space-y-2">
                                <?php 
                                $hours = $sequence['heures_arret'];
                                $durationCategory = '';
                                $colorClass = '';
                                
                                if ($hours > 24) {
                                    $durationCategory = 'Arrêt très long (> 24h)';
                                    $colorClass = 'bg-red-500';
                                } elseif ($hours > 8) {
                                    $durationCategory = 'Arrêt long (8-24h)';
                                    $colorClass = 'bg-orange-500';
                                } elseif ($hours > 4) {
                                    $durationCategory = 'Arrêt moyen (4-8h)';
                                    $colorClass = 'bg-yellow-500';
                                } else {
                                    $durationCategory = 'Arrêt court (< 4h)';
                                    $colorClass = 'bg-green-500';
                                }
                                ?>
                                
                                <div class="flex items-center justify-between">
                                    <span class="text-sm text-gray-600">Catégorie:</span>
                                    <span class="font-medium"><?= $durationCategory ?></span>
                                </div>
                                
                                <!-- Duration Bar -->
                                <div class="w-full bg-gray-200 rounded-full h-2.5">
                                    <?php 
                                    // Scale for visualization (max 48 hours)
                                    $percentage = min(($hours / 48) * 100, 100);
                                    ?>
                                    <div class="h-2.5 rounded-full <?= $colorClass ?>" style="width: <?= $percentage ?>%"></div>
                                </div>
                                <div class="flex justify-between text-xs text-gray-500">
                                    <span>0h</span>
                                    <span><?= number_format($hours, 1) ?>h</span>
                                    <span>48h</span>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Additional Info -->
                    <div class="lg:col-span-2 bg-gradient-to-br from-indigo-50 to-indigo-100 p-4 rounded-lg border border-indigo-200">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="fas fa-info-circle mr-2 text-indigo-500"></i>
                            Informations Additionnelles
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                            <div>
                                <p class="text-sm text-gray-500">Type Ouvrage</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['type_ouvrage'] ?? 'N/A') ?></p>
                            </div>
                            
                            <div>
                                <p class="text-sm text-gray-500">Assemblage</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['assemblage'] ?? 'N/A') ?></p>
                            </div>
                            
                            <div>
                                <p class="text-sm text-gray-500">À Livrer</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['a_liver'] ?? 'N/A') ?></p>
                            </div>
                            
                            <div>
                                <p class="text-sm text-gray-500">Numéro Pesage</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['numero_pesage'] ?? 'N/A') ?></p>
                            </div>
                            
                            <div>
                                <p class="text-sm text-gray-500">Dossier Numéro</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['dossier_numro'] ?? 'N/A') ?></p>
                            </div>
                            
                            <div>
                                <p class="text-sm text-gray-500">Code Chantier</p>
                                <p class="font-medium"><?= htmlspecialchars($sequence['code_chantier'] ?? 'N/A') ?></p>
                            </div>
                        </div>
                        <?php if ($sequence['chantier']): ?>
                        <div class="mt-4">
                            <p class="text-sm text-gray-500">Chantier</p>
                            <p class="font-medium"><?= htmlspecialchars($sequence['chantier']) ?></p>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Comments Section -->
                    <?php if ($sequence['commentaire1'] || $sequence['commentaire2']): ?>
                    <div class="md:col-span-2 lg:col-span-3 bg-gradient-to-br from-blue-50 to-blue-100 p-4 rounded-lg border border-blue-200">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center">
                            <i class="fas fa-comment-alt mr-2 text-blue-500"></i>
                            Commentaires
                        </h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <?php if ($sequence['commentaire1']): ?>
                            <div>
                                <p class="text-sm text-gray-500">Commentaire 1</p>
                                <p class="text-gray-700 bg-white p-3 rounded border"><?= nl2br(htmlspecialchars($sequence['commentaire1'])) ?></p>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($sequence['commentaire2']): ?>
                            <div>
                                <p class="text-sm text-gray-500">Commentaire 2</p>
                                <p class="text-gray-700 bg-white p-3 rounded border"><?= nl2br(htmlspecialchars($sequence['commentaire2'])) ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <?php endif; ?>
    </div>
    
    <!-- JavaScript -->
    <script>
    // Toggle filter dropdown
    document.getElementById('filterButton').addEventListener('click', function(e) {
        e.stopPropagation();
        document.getElementById('filterDropdown').classList.toggle('hidden');
    });
    
    // Close dropdown when clicking outside
    document.addEventListener('click', function(e) {
        if (!document.getElementById('filterDropdown').contains(e.target) && 
            !document.getElementById('filterButton').contains(e.target)) {
            document.getElementById('filterDropdown').classList.add('hidden');
        }
    });
    
    // Toggle stop details in edit form
    function toggleStopDetails() {
        const stopCheckbox = document.getElementById('sequence_arret');
        const stopDetails = document.getElementById('stopDetails');
        
        if (stopCheckbox && stopDetails) {
            if (stopCheckbox.checked) {
                stopDetails.style.display = 'block';
            } else {
                stopDetails.style.display = 'none';
            }
        }
    }
    
    // Apply filters
    document.getElementById('applyFilters').addEventListener('click', function() {
        const status = document.getElementById('statusFilter').value;
        const site = document.getElementById('siteFilter').value;
        const etat = document.getElementById('etatFilter') ? document.getElementById('etatFilter').value : '';
        const stopFilter = document.getElementById('stopFilter').value;
        
        const params = new URLSearchParams();
        if (status) params.append('status', status);
        if (etat) params.append('etat', etat);
        if (site) params.append('site', site);
        if (stopFilter) params.append('stop', stopFilter);
        
        window.location.href = `sequences.php?${params.toString()}`;
    });
    
    // Clear filters
    document.getElementById('clearFilters')?.addEventListener('click', function() {
        document.getElementById('statusFilter').value = '';
        document.getElementById('siteFilter').value = '';
        document.getElementById('stopFilter').value = '';
        if (document.getElementById('etatFilter')) {
            document.getElementById('etatFilter').value = '';
        }
    });
    
    // Form submission
    document.getElementById('sequenceForm')?.addEventListener('submit', async function(e) {
        e.preventDefault();
        
        const form = e.target;
        const formData = new FormData(form);
        
        // Show loading
        const submitBtn = form.querySelector('button[type="submit"]');
        const originalText = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Processing...';
        submitBtn.disabled = true;
        
        try {
            console.log('Submitting to:', form.action);
            
            const response = await fetch(form.action, {
                method: 'POST',
                body: formData
            });
            
            const responseText = await response.text();
            console.log('Raw response (first 500 chars):', responseText.substring(0, 500));
            
            let result;
            try {
                result = JSON.parse(responseText);
            } catch (parseError) {
                console.error('Failed to parse JSON:', parseError);
                
                if (responseText.includes('<!DOCTYPE') || responseText.includes('<html')) {
                    throw new Error('Server returned HTML instead of JSON. API endpoint might not exist or has PHP errors.');
                } else {
                    throw new Error('Invalid JSON response: ' + responseText.substring(0, 100));
                }
            }
            
            if (result.success) {
                alert('Sequence saved successfully!');
                if (result.redirect) {
                    window.location.href = result.redirect;
                } else if (result.requires_approval) {
                    alert('Sequence created successfully! It requires approval from an administrator.');
                    window.location.href = 'sequences.php';
                } else {
                    window.location.href = 'sequences.php';
                }
            } else {
                alert('Error: ' + (result.message || 'Unknown error'));
                console.error('API error:', result);
            }
        } catch (error) {
            console.error('Network error:', error);
            alert('Error: ' + error.message + '\n\nCheck browser console (F12) for details.');
        } finally {
            // Restore button
            submitBtn.innerHTML = originalText;
            submitBtn.disabled = false;
        }
    });
    
    // Live search
    document.getElementById('searchInput')?.addEventListener('input', function(e) {
        const searchTerm = e.target.value.toLowerCase();
        const rows = document.querySelectorAll('#sequencesTable tr');
        
        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            if (text.includes(searchTerm)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    });
    
    // Delete sequence (SuperAdmin only)
    function deleteSequence(sequenceId) {
        if (confirm('Are you sure you want to delete this sequence? This action can only be performed by SuperAdmin.')) {
            // You would need to implement the delete API
            alert('Delete functionality requires SuperAdmin privileges. Contact your administrator.');
        }
    }
    </script>
</body>
</html>