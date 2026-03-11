<?php
// public/status_sequence.php
// Detailed view of sequence status history and timeline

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
        <p class="mt-2">You don\'t have permission to view sequence status.</p>
    </div>';
    exit;
}

$db = Database::getInstance()->getConnection();
$sequenceId = $_GET['sequence_id'] ?? 0;

if (!$sequenceId) {
    header('Location: sequences.php');
    exit;
}

// Check what columns actually exist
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

$availableColumns = getTableColumns($db, 'production_sequences');
$hasEtatSequence = in_array('etat_sequence', $availableColumns);
$hasApprovalStatus = in_array('approval_status', $availableColumns);
$hasIsLocked = in_array('is_locked', $availableColumns);
$hasSequenceArret = in_array('sequence_arret', $availableColumns);

// Get sequence data
$stmt = $db->prepare("
    SELECT ps.*, 
           s.nom as site_name, 
           c.company_name as client_name,
           d.full_name as decortiqueur_name,
           u.first_name as created_by_first, u.last_name as created_by_last,
           ua.first_name as approved_by_first, ua.last_name as approved_by_last
    FROM production_sequences ps
    LEFT JOIN sites s ON ps.site_id = s.site_id
    LEFT JOIN clients c ON ps.client_id = c.client_id
    LEFT JOIN decortiqueurs d ON ps.decortiqueur_id = d.decortiqueur_id
    LEFT JOIN users u ON ps.created_by = u.id
    LEFT JOIN users ua ON ps.approved_by = ua.id
    WHERE ps.sequence_id = ?
");
$stmt->execute([$sequenceId]);
$sequence = $stmt->fetch();

if (!$sequence) {
    echo '<div class="p-8 text-center">
        <div class="text-red-600 text-xl">Sequence not found</div>
        <a href="sequences.php" class="mt-4 inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
            Back to Sequences
        </a>
    </div>';
    exit;
}

// Define status labels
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

// Valid etat_sequence values: 0, 10, 20, 30, 99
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
    1 => 'Annulée',
    0 => 'En fabrication',
    20 => 'En contrôle',
    30 => 'En livraison',
    99 => 'Achevé'
];

$approvalStatusLabels = [
    'PENDING' => ['label' => 'En attente', 'color' => 'bg-yellow-100 text-yellow-800'],
    'APPROVED' => ['label' => 'Approuvé', 'color' => 'bg-green-100 text-green-800'],
    'REJECTED' => ['label' => 'Rejeté', 'color' => 'bg-red-100 text-red-800'],
    'DRAFT' => ['label' => 'Brouillon', 'color' => 'bg-gray-100 text-gray-800']
];

// Determine production status (matching edit page logic)
// Valid etat_sequence values: 0, 10, 20, 30, 99
$productionStatus = 'fabrication'; // Default
if (!empty($sequence['encours_fabrication']) && $sequence['encours_fabrication'] == 1) {
    $productionStatus = 'fabrication';
} elseif (!empty($sequence['etat_sequence']) && $sequence['etat_sequence'] == 10) {
    $productionStatus = 'production';
} elseif (!empty($sequence['etat_sequence']) && $sequence['etat_sequence'] == 99) {
    $productionStatus = 'acheve';
}

$productionStatusInfo = [
    'fabrication' => [
        'label' => 'En Fabrication',
        'icon' => 'fa-cogs',
        'color' => 'bg-yellow-100 text-yellow-800 border-yellow-300',
        'description' => 'Production en cours de fabrication'
    ],
    'production' => [
        'label' => 'En Production',
        'icon' => 'fa-industry',
        'color' => 'bg-blue-100 text-blue-800 border-blue-300',
        'description' => 'Prêt pour la production'
    ],
    'acheve' => [
        'label' => 'Production Achevé',
        'icon' => 'fa-check-circle',
        'color' => 'bg-green-100 text-green-800 border-green-300',
        'description' => 'Production terminée'
    ]
];

$currentStatus = $productionStatusInfo[$productionStatus] ?? $productionStatusInfo['fabrication'];

// Try to get status history from audit logs if table exists
$statusHistory = [];
try {
    $auditStmt = $db->prepare("
        SELECT * FROM sequence_audit_log 
        WHERE sequence_id = ? 
        ORDER BY created_at DESC 
        LIMIT 20
    ");
    $auditStmt->execute([$sequenceId]);
    $statusHistory = $auditStmt->fetchAll();
} catch (Exception $e) {
    // Audit table might not exist
    $statusHistory = [];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sequence Status - SSD Enterprise</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-gray-50">
    <div class="max-w-7xl mx-auto p-6">
        <!-- Header -->
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">Sequence Status</h1>
                <p class="text-gray-600 mt-2">
                    Sequence: <?= htmlspecialchars($sequence['code_sequence'] ?? '#' . $sequence['sequence_num']) ?> - 
                    <?= htmlspecialchars($sequence['titre_ouvrage']) ?>
                </p>
            </div>
            <div class="flex space-x-3">
                <a href="sequences.php" 
                   class="inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Sequences
                </a>
                <a href="detailed-sequence.php?id=<?= $sequenceId ?>" 
                   class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    <i class="fas fa-eye mr-2"></i> View Details
                </a>
            </div>
        </div>

        <!-- Current Status Banner -->
        <div class="mb-8">
            <div class="flex items-center p-6 rounded-lg border-2 <?= str_replace('bg-', 'border-', $currentStatus['color']) ?> <?= $currentStatus['color'] ?>">
                <div class="flex-shrink-0 mr-4">
                    <i class="fas <?= $currentStatus['icon'] ?> text-4xl"></i>
                </div>
                <div class="flex-1">
                    <div class="flex items-center flex-wrap gap-2">
                        <h2 class="text-2xl font-bold"><?= $currentStatus['label'] ?></h2>
                        
                        <!-- Additional Status Badges -->
                        <?php if ($hasSequenceArret && $sequence['sequence_arret']): ?>
                        <span class="px-3 py-1 bg-red-100 text-red-800 text-sm rounded-full">
                            <i class="fas fa-pause-circle mr-1"></i> En arrêt
                        </span>
                        <?php endif; ?>
                        
                        <?php if ($hasIsLocked && $sequence['is_locked']): ?>
                        <span class="px-3 py-1 bg-gray-100 text-gray-800 text-sm rounded-full">
                            <i class="fas fa-lock mr-1"></i> Verrouillé
                        </span>
                        <?php endif; ?>
                        
                        <?php if ($hasApprovalStatus && isset($approvalStatusLabels[$sequence['approval_status']])): ?>
                        <span class="px-3 py-1 <?= $approvalStatusLabels[$sequence['approval_status']]['color'] ?> text-sm rounded-full">
                            <i class="fas fa-check-circle mr-1"></i> <?= $approvalStatusLabels[$sequence['approval_status']]['label'] ?>
                        </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-lg opacity-75 mt-1"><?= $currentStatus['description'] ?></p>
                </div>
            </div>
        </div>

        <!-- Status Timeline -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
            <!-- Timeline Card -->
            <div class="lg:col-span-2 bg-white rounded-lg shadow overflow-hidden">
                <div class="px-6 py-4 bg-blue-50 border-b border-blue-200">
                    <h2 class="text-lg font-semibold text-blue-800 flex items-center">
                        <i class="fas fa-clock mr-2"></i>
                        Status Timeline
                    </h2>
                </div>
                <div class="p-6">
                    <?php if (!empty($statusHistory)): ?>
                    <div class="flow-root">
                        <ul class="-mb-8">
                            <?php foreach ($statusHistory as $index => $log): ?>
                            <li>
                                <div class="relative pb-8">
                                    <?php if ($index < count($statusHistory) - 1): ?>
                                    <span class="absolute top-4 left-4 -ml-px h-full w-0.5 bg-gray-200" aria-hidden="true"></span>
                                    <?php endif; ?>
                                    <div class="relative flex space-x-3">
                                        <div>
                                            <span class="h-8 w-8 rounded-full bg-blue-500 flex items-center justify-center ring-8 ring-white">
                                                <i class="fas fa-history text-white text-sm"></i>
                                            </span>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <div>
                                                <p class="text-sm text-gray-500">
                                                    <?= date('d/m/Y H:i:s', strtotime($log['created_at'])) ?>
                                                </p>
                                                <p class="mt-1 text-sm text-gray-900">
                                                    <?= htmlspecialchars($log['action']) ?> - 
                                                    <?= htmlspecialchars($log['field_changes']) ?>
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php else: ?>
                    <div class="text-center py-8 text-gray-500">
                        <i class="fas fa-history text-4xl mb-3 text-gray-300"></i>
                        <p>No status history available</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Status Details Card -->
            <div class="bg-white rounded-lg shadow overflow-hidden">
                <div class="px-6 py-4 bg-purple-50 border-b border-purple-200">
                    <h2 class="text-lg font-semibold text-purple-800 flex items-center">
                        <i class="fas fa-info-circle mr-2"></i>
                        Current Status Details
                    </h2>
                </div>
                <div class="p-6">
                    <dl class="space-y-4">
                        <!-- Statut Sequence -->
                        <div>
                            <dt class="text-sm font-medium text-gray-500">Statut Sequence</dt>
                            <dd class="mt-1">
                                <?php $status = $statusLabels[$sequence['statut_sequence']] ?? ['label' => 'Inconnu', 'color' => 'bg-gray-100']; ?>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $status['color'] ?>">
                                    <?= htmlspecialchars($status['label']) ?>
                                </span>
                            </dd>
                        </div>

                        <!-- État Sequence -->
                        <?php if ($hasEtatSequence && isset($etatLabels[$sequence['etat_sequence']])): ?>
                        <div>
                            <dt class="text-sm font-medium text-gray-500">État Sequence</dt>
                            <dd class="mt-1 text-sm text-gray-900"><?= htmlspecialchars($etatLabels[$sequence['etat_sequence']]) ?></dd>
                        </div>
                        <?php endif; ?>

                        <!-- Production Status -->
                        <div>
                            <dt class="text-sm font-medium text-gray-500">Production Status</dt>
                            <dd class="mt-1">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $currentStatus['color'] ?>">
                                    <?= htmlspecialchars($currentStatus['label']) ?>
                                </span>
                            </dd>
                        </div>

                        <!-- Stop Status -->
                        <div>
                            <dt class="text-sm font-medium text-gray-500">Stop Status</dt>
                            <dd class="mt-1">
                                <?php if ($sequence['sequence_arret']): ?>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                    <i class="fas fa-pause-circle mr-1"></i> En arrêt
                                </span>
                                <?php else: ?>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                    <i class="fas fa-play-circle mr-1"></i> En fonctionnement
                                </span>
                                <?php endif; ?>
                            </dd>
                        </div>

                        <!-- Approval Status -->
                        <?php if ($hasApprovalStatus && isset($approvalStatusLabels[$sequence['approval_status']])): ?>
                        <div>
                            <dt class="text-sm font-medium text-gray-500">Approval Status</dt>
                            <dd class="mt-1">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $approvalStatusLabels[$sequence['approval_status']]['color'] ?>">
                                    <?= htmlspecialchars($approvalStatusLabels[$sequence['approval_status']]['label']) ?>
                                </span>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <!-- Locked Status -->
                        <?php if ($hasIsLocked): ?>
                        <div>
                            <dt class="text-sm font-medium text-gray-500">Locked</dt>
                            <dd class="mt-1">
                                <?php if ($sequence['is_locked']): ?>
                                <span class="text-red-600"><i class="fas fa-lock mr-1"></i> Yes</span>
                                <?php else: ?>
                                <span class="text-green-600"><i class="fas fa-lock-open mr-1"></i> No</span>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <!-- Dates -->
                        <div>
                            <dt class="text-sm font-medium text-gray-500">Created</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                <?= $sequence['created_at'] ? date('d/m/Y H:i', strtotime($sequence['created_at'])) : 'N/A' ?>
                                <?php if ($sequence['created_by_first']): ?>
                                <span class="text-gray-500">by <?= htmlspecialchars($sequence['created_by_first'] . ' ' . $sequence['created_by_last']) ?></span>
                                <?php endif; ?>
                            </dd>
                        </div>

                        <div>
                            <dt class="text-sm font-medium text-gray-500">Last Updated</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                <?= $sequence['updated_at'] ? date('d/m/Y H:i', strtotime($sequence['updated_at'])) : 'N/A' ?>
                            </dd>
                        </div>

                        <?php if ($sequence['approved_at']): ?>
                        <div>
                            <dt class="text-sm font-medium text-gray-500">Approved</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                <?= date('d/m/Y H:i', strtotime($sequence['approved_at'])) ?>
                                <?php if ($sequence['approved_by_first']): ?>
                                <span class="text-gray-500">by <?= htmlspecialchars($sequence['approved_by_first'] . ' ' . $sequence['approved_by_last']) ?></span>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <?php endif; ?>
                    </dl>

                    <!-- Actions -->
                    <div class="mt-6 space-y-2">
                        <?php if (!$sequence['is_locked'] && $auth->hasPermission('SEQUENCE_UPDATE')): ?>
                        <a href="edit-sequence.php?id=<?= $sequenceId ?>" 
                           class="block w-full text-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            <i class="fas fa-edit mr-2"></i> Edit Sequence
                        </a>
                        <?php endif; ?>
                        
                        <a href="stop_information.php?sequence_id=<?= $sequenceId ?>" 
                           class="block w-full text-center px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50">
                            <i class="fas fa-pause-circle mr-2"></i> View Stop Information
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Status Metrics -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <!-- Time in Current Status -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-blue-100 mr-4">
                        <i class="fas fa-hourglass-half text-blue-600"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Time in Current Status</p>
                        <p class="text-xl font-bold text-gray-900">
                            <?php 
                            if ($sequence['updated_at']) {
                                $updated = new DateTime($sequence['updated_at']);
                                $now = new DateTime();
                                $interval = $updated->diff($now);
                                
                                if ($interval->days > 0) {
                                    echo $interval->days . ' days';
                                } elseif ($interval->h > 0) {
                                    echo $interval->h . ' hours';
                                } else {
                                    echo $interval->i . ' minutes';
                                }
                            } else {
                                echo 'N/A';
                            }
                            ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Total Time in Production -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-green-100 mr-4">
                        <i class="fas fa-industry text-green-600"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Total Time in Production</p>
                        <p class="text-xl font-bold text-gray-900">
                            <?php 
                            if ($sequence['production_date'] && $sequence['date_livraison_executee']) {
                                $start = new DateTime($sequence['production_date']);
                                $end = new DateTime($sequence['date_livraison_executee']);
                                $interval = $start->diff($end);
                                echo $interval->days . ' days';
                            } elseif ($sequence['production_date']) {
                                $start = new DateTime($sequence['production_date']);
                                $now = new DateTime();
                                $interval = $start->diff($now);
                                echo $interval->days . ' days (ongoing)';
                            } else {
                                echo 'N/A';
                            }
                            ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Status Changes Count -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-purple-100 mr-4">
                        <i class="fas fa-sync-alt text-purple-600"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Status Changes</p>
                        <p class="text-xl font-bold text-gray-900"><?= count($statusHistory) ?></p>
                    </div>
                </div>
            </div>

            <!-- Days Since Creation -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-orange-100 mr-4">
                        <i class="fas fa-calendar-alt text-orange-600"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Days Since Creation</p>
                        <p class="text-xl font-bold text-gray-900">
                            <?php 
                            if ($sequence['created_at']) {
                                $created = new DateTime($sequence['created_at']);
                                $now = new DateTime();
                                $interval = $created->diff($now);
                                echo $interval->days;
                            } else {
                                echo 'N/A';
                            }
                            ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Status Flow Diagram -->
        <div class="bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 bg-gray-50 border-b border-gray-200">
                <h2 class="text-lg font-semibold text-gray-800 flex items-center">
                    <i class="fas fa-project-diagram mr-2"></i>
                    Status Flow
                </h2>
            </div>
            <div class="p-6">
                <div class="flex items-center justify-between">
                    <!-- Step 1: Created -->
                    <div class="flex-1 text-center">
                        <div class="relative">
                            <div class="w-12 h-12 mx-auto rounded-full <?= $sequence['created_at'] ? 'bg-green-500' : 'bg-gray-300' ?> flex items-center justify-center text-white mb-2">
                                <i class="fas fa-plus"></i>
                            </div>
                            <p class="text-sm font-medium">Created</p>
                            <p class="text-xs text-gray-500"><?= $sequence['created_at'] ? date('d/m/Y', strtotime($sequence['created_at'])) : '' ?></p>
                        </div>
                    </div>

                    <!-- Arrow -->
                    <div class="flex-1 text-center">
                        <i class="fas fa-arrow-right text-2xl text-gray-400"></i>
                    </div>

                    <!-- Step 2: In Progress / Status -->
                    <div class="flex-1 text-center">
                        <div class="relative">
                            <div class="w-12 h-12 mx-auto rounded-full <?= $sequence['encours_fabrication'] ? 'bg-yellow-500' : ($sequence['sequence_arret'] ? 'bg-red-500' : 'bg-blue-500') ?> flex items-center justify-center text-white mb-2">
                                <i class="fas <?= $sequence['encours_fabrication'] ? 'fa-spinner' : ($sequence['sequence_arret'] ? 'fa-pause-circle' : 'fa-industry') ?>"></i>
                            </div>
                            <p class="text-sm font-medium">
                                <?= $sequence['encours_fabrication'] ? 'In Progress' : ($sequence['sequence_arret'] ? 'Stopped' : 'Active') ?>
                            </p>
                        </div>
                    </div>

                    <!-- Arrow -->
                    <div class="flex-1 text-center">
                        <i class="fas fa-arrow-right text-2xl text-gray-400"></i>
                    </div>

                    <!-- Step 3: Completed -->
                    <div class="flex-1 text-center">
                        <div class="relative">
                            <div class="w-12 h-12 mx-auto rounded-full <?= $sequence['date_livraison_executee'] ? 'bg-green-500' : 'bg-gray-300' ?> flex items-center justify-center text-white mb-2">
                                <i class="fas fa-check"></i>
                            </div>
                            <p class="text-sm font-medium">Completed</p>
                            <p class="text-xs text-gray-500"><?= $sequence['date_livraison_executee'] ? date('d/m/Y', strtotime($sequence['date_livraison_executee'])) : 'Pending' ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>