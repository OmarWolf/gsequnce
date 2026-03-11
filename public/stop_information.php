<?php
// public/stop_information.php
// Detailed view of stop information for a specific sequence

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
        <p class="mt-2">You don\'t have permission to view stop information.</p>
    </div>';
    exit;
}

$db = Database::getInstance()->getConnection();
$sequenceId = $_GET['sequence_id'] ?? 0;

if (!$sequenceId) {
    header('Location: sequences.php');
    exit;
}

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
$hasHeuresArret = in_array('heures_arret', $availableColumns);
$hasArretStartDatetime = in_array('arret_start_datetime', $availableColumns);
$hasArretEndDatetime = in_array('arret_end_datetime', $availableColumns);
$hasNatureArret = in_array('nature_arret', $availableColumns);
$hasDateArret = in_array('date_arret', $availableColumns);
$hasHeureArret = in_array('heure_arret', $availableColumns);
$hasStopCause = in_array('stop_cause', $availableColumns);
$hasStopCategory = in_array('stop_category', $availableColumns);

// Get sequence and stop data
$stmt = $db->prepare("
    SELECT ps.*, 
           s.nom as site_name, 
           c.company_name as client_name,
           d.full_name as decortiqueur_name,
           u.first_name as created_by_first, u.last_name as created_by_last
    FROM production_sequences ps
    LEFT JOIN sites s ON ps.site_id = s.site_id
    LEFT JOIN clients c ON ps.client_id = c.client_id
    LEFT JOIN decortiqueurs d ON ps.decortiqueur_id = d.decortiqueur_id
    LEFT JOIN users u ON ps.created_by = u.id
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

// Define stop cause labels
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

// Define stop category labels
$stopCategoryLabels = [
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

// Calculate stop statistics
$stopStats = [];
if ($sequence['sequence_arret']) {
    if ($hasArretStartDatetime && !empty($sequence['arret_start_datetime'])) {
        $startTime = strtotime($sequence['arret_start_datetime']);
        $currentTime = time();
        
        if ($hasArretEndDatetime && !empty($sequence['arret_end_datetime']) && $sequence['arret_end_datetime'] != '0000-00-00 00:00:00') {
            $endTime = strtotime($sequence['arret_end_datetime']);
            $durationSeconds = $endTime - $startTime;
            $stopStats['is_active'] = false;
            $stopStats['end_time'] = $endTime;
        } else {
            $durationSeconds = $currentTime - $startTime;
            $stopStats['is_active'] = true;
        }
        
        $stopStats['start_time'] = $startTime;
        $stopStats['duration_hours'] = round($durationSeconds / 3600, 2);
        $stopStats['duration_days'] = floor($stopStats['duration_hours'] / 24);
        $stopStats['duration_remaining_hours'] = round($stopStats['duration_hours'] - ($stopStats['duration_days'] * 24), 1);
        $stopStats['duration_minutes'] = round(($durationSeconds % 3600) / 60);
    } elseif ($hasHeuresArret && $sequence['heures_arret'] > 0) {
        $stopStats['duration_hours'] = $sequence['heures_arret'];
        $stopStats['duration_days'] = floor($stopStats['duration_hours'] / 24);
        $stopStats['duration_remaining_hours'] = round($stopStats['duration_hours'] - ($stopStats['duration_days'] * 24), 1);
        $stopStats['is_active'] = false;
    }
    
    // Determine stop category for analysis
    if ($stopStats['duration_hours'] > 24) {
        $stopStats['category'] = 'Très long (>24h)';
        $stopStats['category_color'] = 'bg-red-100 text-red-800';
    } elseif ($stopStats['duration_hours'] > 8) {
        $stopStats['category'] = 'Long (8-24h)';
        $stopStats['category_color'] = 'bg-orange-100 text-orange-800';
    } elseif ($stopStats['duration_hours'] > 4) {
        $stopStats['category'] = 'Moyen (4-8h)';
        $stopStats['category_color'] = 'bg-yellow-100 text-yellow-800';
    } else {
        $stopStats['category'] = 'Court (<4h)';
        $stopStats['category_color'] = 'bg-green-100 text-green-800';
    }
}

// Get stop history if available
$stopHistory = [];
if ($hasArretStartDatetime) {
    try {
        $historyStmt = $db->prepare("
            SELECT arret_start_datetime, arret_end_datetime, heures_arret, nature_arret, stop_cause
            FROM production_sequences 
            WHERE sequence_id = ? 
            AND sequence_arret = 1
            ORDER BY arret_start_datetime DESC
        ");
        $historyStmt->execute([$sequenceId]);
        $stopHistory = $historyStmt->fetchAll();
    } catch (Exception $e) {
        // Table might not have this structure
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stop Information - SSD Enterprise</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-gray-50">
    <div class="max-w-7xl mx-auto p-6">
        <!-- Header -->
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">Stop Information</h1>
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
                <a href="status_sequence.php?sequence_id=<?= $sequenceId ?>" 
                   class="inline-flex items-center px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700">
                    <i class="fas fa-chart-line mr-2"></i> View Status
                </a>
            </div>
        </div>

        <?php if (!$sequence['sequence_arret']): ?>
        <!-- No Stop Warning -->
        <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4 mb-6">
            <div class="flex">
                <div class="flex-shrink-0">
                    <i class="fas fa-exclamation-triangle text-yellow-400"></i>
                </div>
                <div class="ml-3">
                    <p class="text-sm text-yellow-700">
                        This sequence is currently not in stop state.
                        <?php if ($auth->hasPermission('STOP_LOG')): ?>
                        <a href="stop_log.php?sequence_id=<?= $sequenceId ?>" class="font-medium underline ml-2">Log a stop</a>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Stop Summary Cards -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <!-- Stop Status Card -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full <?= $sequence['sequence_arret'] ? 'bg-red-100' : 'bg-green-100' ?> mr-4">
                        <i class="fas <?= $sequence['sequence_arret'] ? 'fa-pause-circle text-red-600' : 'fa-play-circle text-green-600' ?> text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Stop Status</p>
                        <p class="text-xl font-bold <?= $sequence['sequence_arret'] ? 'text-red-600' : 'text-green-600' ?>">
                            <?= $sequence['sequence_arret'] ? 'Active Stop' : 'No Stop' ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Total Stop Duration Card -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-blue-100 mr-4">
                        <i class="fas fa-clock text-blue-600 text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Total Duration</p>
                        <p class="text-xl font-bold text-gray-900">
                            <?php if (isset($stopStats['duration_hours'])): ?>
                            <?= number_format($stopStats['duration_hours'], 1) ?> hours
                            <?php else: ?>
                            N/A
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                <?php if (isset($stopStats['duration_days']) && $stopStats['duration_days'] > 0): ?>
                <p class="text-xs text-gray-500 mt-2">
                    (<?= $stopStats['duration_days'] ?> days <?= $stopStats['duration_remaining_hours'] ?> hours)
                </p>
                <?php endif; ?>
            </div>

            <!-- Stop Category Card -->
            <?php if (isset($stopStats['category'])): ?>
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-purple-100 mr-4">
                        <i class="fas fa-tag text-purple-600 text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Category</p>
                        <p class="text-xl font-bold text-gray-900"><?= $stopStats['category'] ?></p>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Stop Count Card (if we have history) -->
            <?php if (!empty($stopHistory)): ?>
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center">
                    <div class="p-3 rounded-full bg-orange-100 mr-4">
                        <i class="fas fa-history text-orange-600 text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Total Stops</p>
                        <p class="text-xl font-bold text-gray-900"><?= count($stopHistory) ?></p>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Detailed Stop Information -->
        <?php if ($sequence['sequence_arret']): ?>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Stop Details -->
            <div class="bg-white rounded-lg shadow overflow-hidden">
                <div class="px-6 py-4 bg-red-50 border-b border-red-200">
                    <h2 class="text-lg font-semibold text-red-800 flex items-center">
                        <i class="fas fa-info-circle mr-2"></i>
                        Stop Details
                    </h2>
                </div>
                <div class="p-6">
                    <dl class="grid grid-cols-1 gap-4">
                        <!-- Nature of Stop -->
                        <?php if ($hasNatureArret && !empty($sequence['nature_arret'])): ?>
                        <div class="border-b border-gray-200 pb-3">
                            <dt class="text-sm font-medium text-gray-500">Nature of Stop</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                <?= htmlspecialchars($stopCategoryLabels[$sequence['nature_arret']] ?? $sequence['nature_arret']) ?>
                                <?php if ($hasStopCategory && !empty($sequence['stop_category'])): ?>
                                <span class="ml-2 text-xs bg-gray-100 px-2 py-1 rounded">
                                    <?= htmlspecialchars($sequence['stop_category']) ?>
                                </span>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <!-- Stop Cause -->
                        <?php if ($hasStopCause && !empty($sequence['stop_cause'])): ?>
                        <div class="border-b border-gray-200 pb-3">
                            <dt class="text-sm font-medium text-gray-500">Cause</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                <?= htmlspecialchars($stopCauseLabels[$sequence['stop_cause']] ?? $sequence['stop_cause']) ?>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <!-- Start Time -->
                        <?php if ($hasArretStartDatetime && !empty($sequence['arret_start_datetime'])): ?>
                        <div class="border-b border-gray-200 pb-3">
                            <dt class="text-sm font-medium text-gray-500">Start Time</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                <?= date('l, F j, Y H:i:s', strtotime($sequence['arret_start_datetime'])) ?>
                            </dd>
                        </div>
                        <?php elseif ($hasDateArret && !empty($sequence['date_arret'])): ?>
                        <div class="border-b border-gray-200 pb-3">
                            <dt class="text-sm font-medium text-gray-500">Stop Date</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                <?= date('l, F j, Y', strtotime($sequence['date_arret'])) ?>
                                <?php if ($hasHeureArret && !empty($sequence['heure_arret'])): ?>
                                at <?= htmlspecialchars($sequence['heure_arret']) ?>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <!-- End Time -->
                        <?php if ($hasArretEndDatetime && !empty($sequence['arret_end_datetime']) && $sequence['arret_end_datetime'] != '0000-00-00 00:00:00'): ?>
                        <div class="border-b border-gray-200 pb-3">
                            <dt class="text-sm font-medium text-gray-500">End Time</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                <?= date('l, F j, Y H:i:s', strtotime($sequence['arret_end_datetime'])) ?>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <!-- Duration -->
                        <?php if (isset($stopStats['duration_hours'])): ?>
                        <div class="border-b border-gray-200 pb-3">
                            <dt class="text-sm font-medium text-gray-500">Duration</dt>
                            <dd class="mt-1 text-sm text-gray-900">
                                <?php if ($stopStats['duration_days'] > 0): ?>
                                <?= $stopStats['duration_days'] ?> days <?= $stopStats['duration_remaining_hours'] ?> hours <?= $stopStats['duration_minutes'] ?> minutes
                                <?php else: ?>
                                <?= $stopStats['duration_hours'] ?> hours <?= $stopStats['duration_minutes'] ?> minutes
                                <?php endif; ?>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <!-- Status -->
                        <div class="pb-3">
                            <dt class="text-sm font-medium text-gray-500">Status</dt>
                            <dd class="mt-1">
                                <?php if (isset($stopStats['is_active']) && $stopStats['is_active']): ?>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                    <i class="fas fa-exclamation-triangle mr-1"></i>
                                    Active Stop
                                </span>
                                <?php elseif ($sequence['sequence_arret']): ?>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                    <i class="fas fa-check-circle mr-1"></i>
                                    Resolved
                                </span>
                                <?php endif; ?>
                            </dd>
                        </div>

                        <!-- Description -->
                        <?php if (!empty($sequence['description_arret'])): ?>
                        <div>
                            <dt class="text-sm font-medium text-gray-500">Description</dt>
                            <dd class="mt-1 text-sm text-gray-900 bg-gray-50 p-3 rounded border">
                                <?= nl2br(htmlspecialchars($sequence['description_arret'])) ?>
                            </dd>
                        </div>
                        <?php endif; ?>
                    </dl>
                </div>
            </div>

            <!-- Stop Analysis -->
            <div class="bg-white rounded-lg shadow overflow-hidden">
                <div class="px-6 py-4 bg-blue-50 border-b border-blue-200">
                    <h2 class="text-lg font-semibold text-blue-800 flex items-center">
                        <i class="fas fa-chart-pie mr-2"></i>
                        Stop Analysis
                    </h2>
                </div>
                <div class="p-6">
                    <!-- Duration Timeline -->
                    <?php if (isset($stopStats['start_time'])): ?>
                    <div class="mb-6">
                        <h3 class="text-sm font-medium text-gray-700 mb-3">Timeline</h3>
                        <div class="relative pt-1">
                            <?php 
                            $now = time();
                            $totalWidth = 100;
                            $startOffset = 0;
                            $endOffset = 100;
                            
                            if (isset($stopStats['end_time'])) {
                                // Stop has ended
                                $duration = $stopStats['end_time'] - $stopStats['start_time'];
                                $elapsed = $duration;
                                $progress = 100;
                            } else {
                                // Active stop
                                $duration = $now - $stopStats['start_time'];
                                $elapsed = $duration;
                                $progress = 100; // Show full but with active indicator
                            }
                            ?>
                            
                            <div class="flex mb-2 items-center justify-between">
                                <div>
                                    <span class="text-xs font-semibold inline-block text-blue-600">
                                        Start
                                    </span>
                                </div>
                                <div class="text-center">
                                    <span class="text-xs font-semibold inline-block text-green-600">
                                        <?= isset($stopStats['end_time']) ? 'End' : 'Now' ?>
                                    </span>
                                </div>
                            </div>
                            <div class="overflow-hidden h-2 mb-4 text-xs flex rounded bg-gray-200">
                                <div style="width:100%" class="shadow-none flex flex-col text-center whitespace-nowrap text-white justify-center bg-blue-500"></div>
                            </div>
                            
                            <!-- Time labels -->
                            <div class="flex justify-between text-xs text-gray-500">
                                <span><?= date('H:i', $stopStats['start_time']) ?></span>
                                <span><?= isset($stopStats['end_time']) ? date('H:i', $stopStats['end_time']) : 'Now' ?></span>
                            </div>
                            <div class="flex justify-between text-xs text-gray-500 mt-1">
                                <span><?= date('d/m/Y', $stopStats['start_time']) ?></span>
                                <span><?= isset($stopStats['end_time']) ? date('d/m/Y', $stopStats['end_time']) : date('d/m/Y', $now) ?></span>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Impact Analysis -->
                    <div class="mb-6">
                        <h3 class="text-sm font-medium text-gray-700 mb-3">Production Impact</h3>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="bg-gray-50 p-3 rounded-lg">
                                <p class="text-xs text-gray-500">Production Loss</p>
                                <p class="text-lg font-bold text-red-600">
                                    <?php if (isset($stopStats['duration_hours'])): ?>
                                    ~<?= number_format($stopStats['duration_hours'] * 100, 0) ?> kg
                                    <?php else: ?>
                                    N/A
                                    <?php endif; ?>
                                </p>
                                <p class="text-xs text-gray-500">Estimated at 100kg/h</p>
                            </div>
                            <div class="bg-gray-50 p-3 rounded-lg">
                                <p class="text-xs text-gray-500">Delay Impact</p>
                                <p class="text-lg font-bold text-orange-600">
                                    <?php if (isset($stopStats['duration_hours'])): ?>
                                    +<?= number_format($stopStats['duration_hours'], 1) ?>h
                                    <?php else: ?>
                                    N/A
                                    <?php endif; ?>
                                </p>
                                <p class="text-xs text-gray-500">On production schedule</p>
                            </div>
                        </div>
                    </div>

                    <!-- Recommendations -->
                    <div>
                        <h3 class="text-sm font-medium text-gray-700 mb-3">Recommendations</h3>
                        <div class="bg-blue-50 p-4 rounded-lg">
                            <?php if (isset($stopStats['category'])): ?>
                                <?php if ($stopStats['duration_hours'] > 24): ?>
                                <p class="text-sm text-blue-800">
                                    <i class="fas fa-exclamation-triangle mr-2"></i>
                                    This is a very long stop. Consider:
                                </p>
                                <ul class="mt-2 text-sm text-blue-700 list-disc list-inside">
                                    <li>Root cause analysis investigation</li>
                                    <li>Review maintenance procedures</li>
                                    <li>Consider equipment upgrade</li>
                                    <li>Update preventive maintenance schedule</li>
                                </ul>
                                <?php elseif ($stopStats['duration_hours'] > 8): ?>
                                <p class="text-sm text-blue-800">
                                    <i class="fas fa-clock mr-2"></i>
                                    Long stop detected. Recommendations:
                                </p>
                                <ul class="mt-2 text-sm text-blue-700 list-disc list-inside">
                                    <li>Analyze recurring patterns</li>
                                    <li>Check spare parts availability</li>
                                    <li>Review operator training</li>
                                </ul>
                                <?php else: ?>
                                <p class="text-sm text-blue-800">
                                    <i class="fas fa-check-circle mr-2"></i>
                                    Stop duration within normal range.
                                </p>
                                <ul class="mt-2 text-sm text-blue-700 list-disc list-inside">
                                    <li>Continue monitoring for patterns</li>
                                    <li>Document in maintenance log</li>
                                </ul>
                                <?php endif; ?>
                            <?php else: ?>
                            <p class="text-sm text-blue-800">
                                <i class="fas fa-info-circle mr-2"></i>
                                Log stop details to get recommendations.
                            </p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="mt-6 flex space-x-3">
                        <?php if ($sequence['sequence_arret'] && $auth->hasPermission('STOP_RESOLVE')): ?>
                        <a href="stop_resolve.php?sequence_id=<?= $sequenceId ?>" 
                           class="flex-1 inline-flex justify-center items-center px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                            <i class="fas fa-play-circle mr-2"></i>
                            Resolve Stop
                        </a>
                        <?php endif; ?>
                        
                        <a href="stop_analysis.php?sequence_id=<?= $sequenceId ?>" 
                           class="flex-1 inline-flex justify-center items-center px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50">
                            <i class="fas fa-chart-bar mr-2"></i>
                            Full Analysis
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Stop History -->
        <?php if (!empty($stopHistory)): ?>
        <div class="mt-8 bg-white rounded-lg shadow overflow-hidden">
            <div class="px-6 py-4 bg-gray-50 border-b border-gray-200">
                <h2 class="text-lg font-semibold text-gray-800 flex items-center">
                    <i class="fas fa-history mr-2"></i>
                    Stop History
                </h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Start Time</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">End Time</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Duration</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nature</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Cause</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($stopHistory as $stop): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <?= date('d/m/Y H:i', strtotime($stop['arret_start_datetime'])) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <?php if (!empty($stop['arret_end_datetime']) && $stop['arret_end_datetime'] != '0000-00-00 00:00:00'): ?>
                                <?= date('d/m/Y H:i', strtotime($stop['arret_end_datetime'])) ?>
                                <?php else: ?>
                                <span class="text-red-600">Active</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <?php if ($stop['heures_arret'] > 0): ?>
                                <?= number_format($stop['heures_arret'], 1) ?>h
                                <?php else: ?>
                                -
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <?= htmlspecialchars($stopCategoryLabels[$stop['nature_arret']] ?? $stop['nature_arret'] ?? 'N/A') ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <?= htmlspecialchars($stopCauseLabels[$stop['stop_cause']] ?? $stop['stop_cause'] ?? 'N/A') ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>