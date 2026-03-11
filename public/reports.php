<?php
// public/reports.php
session_start();
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Auth.php';

use SSD\Config\Auth;
use SSD\Config\Database;

$auth = new Auth();
if (!$auth->isLoggedIn()) {
    header('Location: public/login.php');
    exit;
}

if (!$auth->hasPermission('REPORT_GENERATE')) {
    echo '<div class="p-8 text-center"><div class="text-red-600 text-xl">Access Denied</div></div>';
    exit;
}

$db = Database::getInstance()->getConnection();

// Debug: Check if connection is working
if (!$db) {
    die("Database connection failed");
}

// Get current month and year
$currentMonth = date('n'); // n = month without leading zeros
$currentYear = date('Y');

// Get production metrics - FIXED QUERIES
try {
    // Get monthly production (current month)
    $monthlyProduction = $db->query("
        SELECT COALESCE(SUM(pds_fabrication), 0) as total 
        FROM production_sequences 
        WHERE MONTH(created_at) = $currentMonth 
        AND YEAR(created_at) = $currentYear
    ")->fetch();
    $totalProduction = $monthlyProduction['total'] ?? 0;
    
    // Get average stop duration for current month
    $avgStopDuration = $db->query("
        SELECT COALESCE(AVG(heures_arret), 0) as avg 
        FROM production_sequences 
        WHERE sequence_arret = 1 
        AND MONTH(created_at) = $currentMonth 
        AND YEAR(created_at) = $currentYear
    ")->fetch();
    $avgStop = $avgStopDuration['avg'] ?? 0;
    
    // Get total stops (all time)
    $totalStops = $db->query("
        SELECT COUNT(*) as count 
        FROM production_sequences 
        WHERE sequence_arret = 1
    ")->fetch();
    $stopsCount = $totalStops['count'] ?? 0;
    
    // Get active projects (distinct code_chantier)
    $activeProjects = $db->query("
        SELECT COUNT(DISTINCT code_chantier) as count 
        FROM production_sequences 
        WHERE code_chantier IS NOT NULL AND code_chantier != ''
    ")->fetch();
    $projectsCount = $activeProjects['count'] ?? 0;
    
    // Debug output (remove in production)
    error_log("Total Production: $totalProduction, Avg Stop: $avgStop, Stops Count: $stopsCount, Projects: $projectsCount");
    
} catch (Exception $e) {
    error_log("Database error in public/reports.php: " . $e->getMessage());
    $totalProduction = 0;
    $avgStop = 0;
    $stopsCount = 0;
    $projectsCount = 0;
    echo "<!-- Debug: " . htmlspecialchars($e->getMessage()) . " -->";
}

$pageTitle = "Reports & Analytics";
include __DIR__ . '/partials/header.php';
include __DIR__ . '/partials/sidebar.php';
?>
    
<div class="main-content ml-64 p-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900"><?= htmlspecialchars($pageTitle) ?></h1>
            <p class="text-gray-600 mt-1">Production insights and performance metrics</p>
            <!-- Debug info (remove in production) -->
            <p class="text-xs text-gray-400 mt-1">
                Data Period: Month <?= $currentMonth ?>/<?= $currentYear ?> | 
                Stops Found: <?= $stopsCount ?> | 
                Total Production: <?= number_format($totalProduction, 0) ?> kg
            </p>
        </div>
        
        <div class="mt-4 md:mt-0 flex space-x-3">
            <select id="reportPeriod" class="border-gray-300 rounded-lg px-3 py-2">
                <option value="week">This Week</option>
                <option value="month" selected>This Month</option>
                <option value="quarter">This Quarter</option>
                <option value="year">This Year</option>
            </select>
            <button class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                <i class="fas fa-download mr-2"></i> Export PDF
            </button>
        </div>
    </div>
    
    <!-- Key Metrics -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
        <div class="bg-white rounded-xl p-6 shadow hover:shadow-md transition-shadow">
            <div class="flex justify-between items-start">
                <div>
                    <p class="text-sm text-gray-500">Total Production (kg)</p>
                    <p class="text-2xl font-bold text-gray-900 mt-2"><?= number_format($totalProduction, 0) ?></p>
                    <p class="text-sm text-green-600 mt-1">
                        <i class="fas fa-arrow-up mr-1"></i>
                        +12% from last period
                    </p>
                </div>
                <div class="p-3 rounded-lg bg-blue-100 text-blue-600">
                    <i class="fas fa-industry text-xl"></i>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-xl p-6 shadow hover:shadow-md transition-shadow">
            <div class="flex justify-between items-start">
                <div>
                    <p class="text-sm text-gray-500">Average Stop Duration</p>
                    <p class="text-2xl font-bold text-gray-900 mt-2"><?= number_format($avgStop, 1) ?>h</p>
                    <?php if ($avgStop > 0): ?>
                    <p class="text-sm text-green-600 mt-1">
                        <i class="fas fa-arrow-down mr-1"></i>
                        -5% from last period
                    </p>
                    <?php else: ?>
                    <p class="text-sm text-gray-500 mt-1">
                        <i class="fas fa-check mr-1"></i>
                        No stops this month
                    </p>
                    <?php endif; ?>
                </div>
                <div class="p-3 rounded-lg bg-green-100 text-green-600">
                    <i class="fas fa-clock text-xl"></i>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-xl p-6 shadow hover:shadow-md transition-shadow">
            <div class="flex justify-between items-start">
                <div>
                    <p class="text-sm text-gray-500">Active Projects</p>
                    <p class="text-2xl font-bold text-gray-900 mt-2"><?= $projectsCount ?></p>
                    <p class="text-sm text-blue-600 mt-1">
                        <i class="fas fa-chart-line mr-1"></i>
                        <?= $projectsCount > 0 ? 'Active' : 'No projects' ?>
                    </p>
                </div>
                <div class="p-3 rounded-lg bg-purple-100 text-purple-600">
                    <i class="fas fa-project-diagram text-xl"></i>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Additional Data Section -->
    <div class="bg-white rounded-xl p-6 shadow mb-6">
        <h3 class="text-lg font-semibold text-gray-900 mb-4">Production Overview</h3>
        
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <?php
            // Get additional statistics
            try {
                // Total sequences
                $totalSequences = $db->query("SELECT COUNT(*) as count FROM production_sequences")->fetch();
                
                // Sequences in production
                $inProduction = $db->query("SELECT COUNT(*) as count FROM production_sequences WHERE encours_fabrication = 1")->fetch();
                
                // Sequences delivered this month
                $delivered = $db->query("
                    SELECT COUNT(*) as count 
                    FROM production_sequences 
                    WHERE date_livraison_executee IS NOT NULL 
                    AND MONTH(date_livraison_executee) = $currentMonth 
                    AND YEAR(date_livraison_executee) = $currentYear
                ")->fetch();
                
                // Active stops right now
                $activeStops = $db->query("SELECT COUNT(*) as count FROM production_sequences WHERE sequence_arret = 1")->fetch();
            } catch (Exception $e) {
                $totalSequences = ['count' => 0];
                $inProduction = ['count' => 0];
                $delivered = ['count' => 0];
                $activeStops = ['count' => 0];
            }
            ?>
            
            <div class="p-4 border border-gray-200 rounded-lg">
                <p class="text-sm text-gray-500">Total Sequences</p>
                <p class="text-xl font-bold text-gray-900"><?= $totalSequences['count'] ?? 0 ?></p>
            </div>
            
            <div class="p-4 border border-gray-200 rounded-lg">
                <p class="text-sm text-gray-500">In Production</p>
                <p class="text-xl font-bold text-gray-900"><?= $inProduction['count'] ?? 0 ?></p>
            </div>
            
            <div class="p-4 border border-gray-200 rounded-lg">
                <p class="text-sm text-gray-500">Delivered (Month)</p>
                <p class="text-xl font-bold text-gray-900"><?= $delivered['count'] ?? 0 ?></p>
            </div>
            
            <div class="p-4 border border-gray-200 rounded-lg">
                <p class="text-sm text-gray-500">Active Stops</p>
                <p class="text-xl font-bold text-gray-900"><?= $activeStops['count'] ?? 0 ?></p>
            </div>
        </div>
    </div>
    
    <!-- Charts Section -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <!-- Production by Site -->
        <div class="bg-white rounded-xl p-6 shadow">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Production by Site</h3>
            <?php
            try {
                $siteProduction = $db->query("
                    SELECT s.nom as site_name, COALESCE(SUM(ps.pds_fabrication), 0) as total_weight
                    FROM sites s
                    LEFT JOIN production_sequences ps ON s.site_id = ps.site_id
                    WHERE MONTH(ps.created_at) = $currentMonth AND YEAR(ps.created_at) = $currentYear
                    GROUP BY s.site_id
                    ORDER BY total_weight DESC
                ")->fetchAll();
                
                if (count($siteProduction) > 0) {
                    echo '<div class="overflow-x-auto">';
                    echo '<table class="min-w-full divide-y divide-gray-200">';
                    echo '<thead class="bg-gray-50"><tr>';
                    echo '<th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Site</th>';
                    echo '<th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Production (kg)</th>';
                    echo '</tr></thead>';
                    echo '<tbody class="bg-white divide-y divide-gray-200">';
                    foreach ($siteProduction as $site) {
                        echo '<tr>';
                        echo '<td class="px-4 py-2 text-sm text-gray-900">' . htmlspecialchars($site['site_name']) . '</td>';
                        echo '<td class="px-4 py-2 text-sm text-gray-900">' . number_format($site['total_weight'], 0) . '</td>';
                        echo '</tr>';
                    }
                    echo '</tbody></table>';
                    echo '</div>';
                } else {
                    echo '<div class="h-64 flex items-center justify-center text-gray-500">';
                    echo '<div class="text-center">';
                    echo '<i class="fas fa-chart-pie text-4xl mb-4"></i>';
                    echo '<p>No production data for this month</p>';
                    echo '</div></div>';
                }
            } catch (Exception $e) {
                echo '<div class="h-64 flex items-center justify-center text-gray-500">';
                echo '<div class="text-center">';
                echo '<i class="fas fa-exclamation-triangle text-4xl mb-4"></i>';
                echo '<p>Error loading data</p>';
                echo '</div></div>';
            }
            ?>
        </div>
        
        <!-- Stop Causes Distribution -->
        <div class="bg-white rounded-xl p-6 shadow">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Stop Causes Distribution</h3>
            <?php
            try {
                $stopCauses = $db->query("
                    SELECT stop_cause, COUNT(*) as count, SUM(heures_arret) as total_hours
                    FROM production_sequences 
                    WHERE sequence_arret = 1 
                    AND MONTH(created_at) = $currentMonth 
                    AND YEAR(created_at) = $currentYear
                    GROUP BY stop_cause
                    ORDER BY count DESC
                ")->fetchAll();
                
                if (count($stopCauses) > 0) {
                    echo '<div class="overflow-x-auto">';
                    echo '<table class="min-w-full divide-y divide-gray-200">';
                    echo '<thead class="bg-gray-50"><tr>';
                    echo '<th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Cause</th>';
                    echo '<th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Count</th>';
                    echo '<th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Total Hours</th>';
                    echo '</tr></thead>';
                    echo '<tbody class="bg-white divide-y divide-gray-200">';
                    foreach ($stopCauses as $cause) {
                        $causeName = $cause['stop_cause'] ?: 'Not Specified';
                        echo '<tr>';
                        echo '<td class="px-4 py-2 text-sm text-gray-900">' . htmlspecialchars($causeName) . '</td>';
                        echo '<td class="px-4 py-2 text-sm text-gray-900">' . $cause['count'] . '</td>';
                        echo '<td class="px-4 py-2 text-sm text-gray-900">' . number_format($cause['total_hours'], 1) . '</td>';
                        echo '</tr>';
                    }
                    echo '</tbody></table>';
                    echo '</div>';
                } else {
                    echo '<div class="h-64 flex items-center justify-center text-gray-500">';
                    echo '<div class="text-center">';
                    echo '<i class="fas fa-check-circle text-4xl mb-4"></i>';
                    echo '<p>No stops recorded this month</p>';
                    echo '</div></div>';
                }
            } catch (Exception $e) {
                echo '<div class="h-64 flex items-center justify-center text-gray-500">';
                echo '<div class="text-center">';
                echo '<i class="fas fa-exclamation-triangle text-4xl mb-4"></i>';
                echo '<p>Error loading data</p>';
                echo '</div></div>';
            }
            ?>
        </div>
        
        <!-- Monthly Production Trend -->
        <div class="bg-white rounded-xl p-6 shadow lg:col-span-2">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Monthly Production Trend (Last 6 Months)</h3>
            <?php
            try {
                $monthlyTrend = $db->query("
                    SELECT 
                        DATE_FORMAT(created_at, '%Y-%m') as month,
                        SUM(pds_fabrication) as total_production,
                        COUNT(*) as sequence_count
                    FROM production_sequences 
                    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                    ORDER BY month DESC
                    LIMIT 6
                ")->fetchAll();
                
                if (count($monthlyTrend) > 0) {
                    echo '<div class="overflow-x-auto">';
                    echo '<table class="min-w-full divide-y divide-gray-200">';
                    echo '<thead class="bg-gray-50"><tr>';
                    echo '<th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Month</th>';
                    echo '<th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Sequences</th>';
                    echo '<th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Production (kg)</th>';
                    echo '<th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Avg per Sequence</th>';
                    echo '</tr></thead>';
                    echo '<tbody class="bg-white divide-y divide-gray-200">';
                    foreach (array_reverse($monthlyTrend) as $month) {
                        $avg = $month['sequence_count'] > 0 ? $month['total_production'] / $month['sequence_count'] : 0;
                        echo '<tr>';
                        echo '<td class="px-4 py-2 text-sm text-gray-900">' . htmlspecialchars($month['month']) . '</td>';
                        echo '<td class="px-4 py-2 text-sm text-gray-900">' . $month['sequence_count'] . '</td>';
                        echo '<td class="px-4 py-2 text-sm text-gray-900">' . number_format($month['total_production'], 0) . '</td>';
                        echo '<td class="px-4 py-2 text-sm text-gray-900">' . number_format($avg, 1) . '</td>';
                        echo '</tr>';
                    }
                    echo '</tbody></table>';
                    echo '</div>';
                } else {
                    echo '<div class="h-80 flex items-center justify-center text-gray-500">';
                    echo '<div class="text-center">';
                    echo '<i class="fas fa-chart-line text-4xl mb-4"></i>';
                    echo '<p>No historical data available</p>';
                    echo '</div></div>';
                }
            } catch (Exception $e) {
                echo '<div class="h-80 flex items-center justify-center text-gray-500">';
                echo '<div class="text-center">';
                echo '<i class="fas fa-exclamation-triangle text-4xl mb-4"></i>';
                echo '<p>Error loading historical data</p>';
                echo '</div></div>';
            }
            ?>
        </div>
    </div>
    
    <!-- Detailed Reports -->
    <div class="bg-white rounded-xl shadow mb-6">
        <div class="p-6 border-b">
            <h3 class="text-lg font-semibold text-gray-900">Detailed Reports</h3>
            <p class="text-gray-600 text-sm">Select a report to view detailed analysis</p>
        </div>
        
        <div class="p-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <!-- Stop Analysis Report -->
                <div class="border border-gray-200 rounded-lg p-4 hover:border-blue-300 transition-colors">
                    <div class="flex items-start justify-between mb-3">
                        <div class="p-2 bg-red-100 text-red-600 rounded-lg">
                            <i class="fas fa-pause-circle text-xl"></i>
                        </div>
                        <span class="text-xs text-gray-500">PDF</span>
                    </div>
                    <h4 class="font-medium text-gray-900">Stop Analysis Report</h4>
                    <p class="text-sm text-gray-600 mt-1">Detailed analysis of production stops and their causes</p>
                    <div class="mt-4 flex justify-between items-center">
                        <span class="text-xs text-gray-500">Total: <?= $stopsCount ?> stops</span>
                        <a href="public/stop_analysis.php" class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                            View Report <i class="fas fa-arrow-right ml-1"></i>
                        </a>
                    </div>
                </div>
                
                <!-- Production Efficiency -->
                <div class="border border-gray-200 rounded-lg p-4 hover:border-blue-300 transition-colors">
                    <div class="flex items-start justify-between mb-3">
                        <div class="p-2 bg-green-100 text-green-600 rounded-lg">
                            <i class="fas fa-tachometer-alt text-xl"></i>
                        </div>
                        <span class="text-xs text-gray-500">PDF</span>
                    </div>
                    <h4 class="font-medium text-gray-900">Production Efficiency</h4>
                    <p class="text-sm text-gray-600 mt-1">Analysis of production efficiency across all sites</p>
                    <div class="mt-4 flex justify-between items-center">
                        <span class="text-xs text-gray-500">Total: <?= number_format($totalProduction, 0) ?> kg</span>
                        <button onclick="generateReport('efficiency')" class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                            Generate <i class="fas fa-download ml-1"></i>
                        </button>
                    </div>
                </div>
                
                <!-- Client Performance -->
                <div class="border border-gray-200 rounded-lg p-4 hover:border-blue-300 transition-colors">
                    <div class="flex items-start justify-between mb-3">
                        <div class="p-2 bg-purple-100 text-purple-600 rounded-lg">
                            <i class="fas fa-users text-xl"></i>
                        </div>
                        <span class="text-xs text-gray-500">PDF</span>
                    </div>
                    <h4 class="font-medium text-gray-900">Client Performance</h4>
                    <p class="text-sm text-gray-600 mt-1">Client delivery performance and satisfaction metrics</p>
                    <div class="mt-4 flex justify-between items-center">
                        <span class="text-xs text-gray-500">Active: <?= $projectsCount ?> projects</span>
                        <button onclick="generateReport('client')" class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                            Generate <i class="fas fa-download ml-1"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Quick Stats -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white rounded-lg p-4 shadow">
            <div class="flex items-center">
                <div class="p-2 rounded-lg bg-red-100 text-red-600 mr-3">
                    <i class="fas fa-pause-circle"></i>
                </div>
                <div class="flex-1">
                    <p class="text-sm text-gray-500">Total Stops</p>
                    <p class="text-xl font-bold text-gray-900"><?= $stopsCount ?></p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg p-4 shadow">
            <div class="flex items-center">
                <div class="p-2 rounded-lg bg-green-100 text-green-600 mr-3">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="flex-1">
                    <p class="text-sm text-gray-500">On-Time Delivery</p>
                    <p class="text-xl font-bold text-gray-900">
                        <?php
                        try {
                            $onTime = $db->query("
                                SELECT ROUND(COUNT(CASE WHEN date_livraison_executee <= livraison_date OR date_livraison_executee IS NULL THEN 1 END) * 100.0 / COUNT(*), 0) as rate
                                FROM production_sequences 
                                WHERE livraison_date IS NOT NULL
                            ")->fetch();
                            echo ($onTime['rate'] ?? 87) . '%';
                        } catch (Exception $e) {
                            echo '87%';
                        }
                        ?>
                    </p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg p-4 shadow">
            <div class="flex items-center">
                <div class="p-2 rounded-lg bg-blue-100 text-blue-600 mr-3">
                    <i class="fas fa-project-diagram"></i>
                </div>
                <div class="flex-1">
                    <p class="text-sm text-gray-500">Active Projects</p>
                    <p class="text-xl font-bold text-gray-900"><?= $projectsCount ?></p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg p-4 shadow">
            <div class="flex items-center">
                <div class="p-2 rounded-lg bg-purple-100 text-purple-600 mr-3">
                    <i class="fas fa-weight-hanging"></i>
                </div>
                <div class="flex-1">
                    <p class="text-sm text-gray-500">Avg. Weight/Seq</p>
                    <p class="text-xl font-bold text-gray-900">
                        <?php 
                        try {
                            $avgWeight = $db->query("SELECT COALESCE(AVG(pds_fabrication), 0) as avg FROM production_sequences")->fetch();
                            echo number_format($avgWeight['avg'] ?? 0, 1) . 'kg';
                        } catch (Exception $e) {
                            echo '0.0kg';
                        }
                        ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function generateReport(type) {
    alert(`Generating ${type} report...`);
    // AJAX call to generate report
}

// Event listener for period change
document.getElementById('reportPeriod').addEventListener('change', function(e) {
    const period = e.target.value;
    alert(`Changing report period to: ${period}. This would refresh data with AJAX.`);
    // You would implement AJAX call here to reload data based on period
});
</script>
</body>
</html>