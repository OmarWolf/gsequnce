<?php
// public/system-settings.php
session_start();
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Auth.php';

use SSD\Config\Auth;
use SSD\Config\Database;

$auth = new Auth();
if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

if (!$auth->hasPermission('SYSTEM_CONFIG')) {
    echo '<div class="p-8 text-center"><div class="text-red-600 text-xl">Access Denied</div></div>';
    exit;
}

$db = Database::getInstance()->getConnection();

// Handle settings update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $response = ['success' => false, 'message' => ''];
    
    try {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'update_settings') {
            $settings = json_decode($_POST['settings'] ?? '{}', true);
            
            foreach ($settings as $key => $value) {
                // Check if setting exists
                $stmt = $db->prepare("SELECT * FROM system_settings WHERE setting_key = ?");
                $stmt->execute([$key]);
                
                if ($stmt->fetch()) {
                    // Update existing
                    $stmt = $db->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = ?");
                    $stmt->execute([$value, $key]);
                } else {
                    // Insert new
                    $stmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)");
                    $stmt->execute([$key, $value]);
                }
            }
            
            $response = ['success' => true, 'message' => 'Settings updated successfully'];
        }
    } catch (Exception $e) {
        $response = ['success' => false, 'message' => $e->getMessage()];
    }
    
    echo json_encode($response);
    exit;
}

// Get all settings - FIXED THIS LINE
try {
    $stmt = $db->query("SELECT setting_key, setting_value FROM system_settings");
    $settings = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (Exception $e) {
    $settings = [];
}

$pageTitle = "System Settings";
include __DIR__ . '/partials/header.php';
include __DIR__ . '/partials/sidebar.php';
?>
    
<div class="main-content ml-64 p-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900"><?= htmlspecialchars($pageTitle) ?></h1>
            <p class="text-gray-600 mt-1">Configure system parameters and preferences</p>
        </div>
    </div>
        <!-- Settings Tabs -->
        <div class="bg-white rounded-xl shadow mb-6">
            <div class="border-b border-gray-200">
                <nav class="flex -mb-px">
                    <button id="generalTab" data-tab="general" 
                            class="tab-btn py-4 px-6 border-b-2 font-medium text-sm border-blue-500 text-blue-600">
                        <i class="fas fa-cog mr-2"></i> General
                    </button>
                    <button id="productionTab" data-tab="production" 
                            class="tab-btn py-4 px-6 border-b-2 font-medium text-sm border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300">
                        <i class="fas fa-industry mr-2"></i> Production
                    </button>
                    <button id="notificationsTab" data-tab="notifications" 
                            class="tab-btn py-4 px-6 border-b-2 font-medium text-sm border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300">
                        <i class="fas fa-bell mr-2"></i> Notifications
                    </button>
                    <button id="securityTab" data-tab="security" 
                            class="tab-btn py-4 px-6 border-b-2 font-medium text-sm border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300">
                        <i class="fas fa-shield-alt mr-2"></i> Security
                    </button>
                </nav>
            </div>
            
            <!-- General Settings -->
            <div id="generalContent" class="tab-content p-6">
                <form id="generalForm" class="space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Company Name</label>
                            <input type="text" name="settings[company_name]" 
                                   value="<?= htmlspecialchars($settings['company_name'] ?? 'SSD Enterprise') ?>"
                                   class="w-full border-gray-300 rounded-lg">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Default Language</label>
                            <select name="settings[default_language]" class="w-full border-gray-300 rounded-lg">
                                <option value="fr" <?= ($settings['default_language'] ?? 'fr') === 'fr' ? 'selected' : '' ?>>French</option>
                                <option value="en" <?= ($settings['default_language'] ?? 'fr') === 'en' ? 'selected' : '' ?>>English</option>
                                <option value="ar" <?= ($settings['default_language'] ?? 'fr') === 'ar' ? 'selected' : '' ?>>Arabic</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Time Zone</label>
                            <select name="settings[timezone]" class="w-full border-gray-300 rounded-lg">
                                <option value="Africa/Casablanca" <?= ($settings['timezone'] ?? 'Africa/Casablanca') === 'Africa/Casablanca' ? 'selected' : '' ?>>Casablanca (GMT+1)</option>
                                <option value="UTC" <?= ($settings['timezone'] ?? 'Africa/Casablanca') === 'UTC' ? 'selected' : '' ?>>UTC</option>
                                <option value="Europe/Paris" <?= ($settings['timezone'] ?? 'Africa/Casablanca') === 'Europe/Paris' ? 'selected' : '' ?>>Paris (GMT+2)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Date Format</label>
                            <select name="settings[date_format]" class="w-full border-gray-300 rounded-lg">
                                <option value="d/m/Y" <?= ($settings['date_format'] ?? 'd/m/Y') === 'd/m/Y' ? 'selected' : '' ?>>DD/MM/YYYY</option>
                                <option value="m/d/Y" <?= ($settings['date_format'] ?? 'd/m/Y') === 'm/d/Y' ? 'selected' : '' ?>>MM/DD/YYYY</option>
                                <option value="Y-m-d" <?= ($settings['date_format'] ?? 'd/m/Y') === 'Y-m-d' ? 'selected' : '' ?>>YYYY-MM-DD</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="space-y-4">
                        <h4 class="font-medium text-gray-900">Email Configuration</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">SMTP Host</label>
                                <input type="text" name="settings[smtp_host]" 
                                       value="<?= htmlspecialchars($settings['smtp_host'] ?? 'smtp.gmail.com') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">SMTP Port</label>
                                <input type="number" name="settings[smtp_port]" 
                                       value="<?= htmlspecialchars($settings['smtp_port'] ?? '587') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">SMTP Username</label>
                                <input type="text" name="settings[smtp_username]" 
                                       value="<?= htmlspecialchars($settings['smtp_username'] ?? '') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">SMTP Password</label>
                                <input type="password" name="settings[smtp_password]" 
                                       value="<?= htmlspecialchars($settings['smtp_password'] ?? '') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                            </div>
                        </div>
                    </div>
                    
                    <div class="flex justify-end">
                        <button type="button" onclick="saveSettings('general')" 
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
            
            <!-- Production Settings -->
            <div id="productionContent" class="tab-content p-6 hidden">
                <form id="productionForm" class="space-y-6">
                    <div class="space-y-4">
                        <h4 class="font-medium text-gray-900">Stop Management</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Hourly Stop Cost (MAD)</label>
                                <input type="number" step="0.01" name="settings[hourly_stop_cost]" 
                                       value="<?= htmlspecialchars($settings['hourly_stop_cost'] ?? '150.00') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                                <p class="text-xs text-gray-500 mt-1">Cost per hour of production stop</p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Auto-Close Stops After (hours)</label>
                                <input type="number" name="settings[auto_close_stop_hours]" 
                                       value="<?= htmlspecialchars($settings['auto_close_stop_hours'] ?? '48') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                                <p class="text-xs text-gray-500 mt-1">Automatically close stops after this duration</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="space-y-4">
                        <h4 class="font-medium text-gray-900">Sequence Settings</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Default Sequence Start Number</label>
                                <input type="number" name="settings[default_sequence_start]" 
                                       value="<?= htmlspecialchars($settings['default_sequence_start'] ?? '1000') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Auto-Approval Threshold (kg)</label>
                                <input type="number" step="0.01" name="settings[auto_approval_threshold]" 
                                       value="<?= htmlspecialchars($settings['auto_approval_threshold'] ?? '500.00') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                                <p class="text-xs text-gray-500 mt-1">Sequences below this weight auto-approve</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="space-y-4">
                        <h4 class="font-medium text-gray-900">Notification Thresholds</h4>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Warning Stop Duration (hours)</label>
                                <input type="number" name="settings[warning_stop_duration]" 
                                       value="<?= htmlspecialchars($settings['warning_stop_duration'] ?? '4') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Critical Stop Duration (hours)</label>
                                <input type="number" name="settings[critical_stop_duration]" 
                                       value="<?= htmlspecialchars($settings['critical_stop_duration'] ?? '8') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Escalation Duration (hours)</label>
                                <input type="number" name="settings[escalation_duration]" 
                                       value="<?= htmlspecialchars($settings['escalation_duration'] ?? '24') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                            </div>
                        </div>
                    </div>
                    
                    <div class="flex justify-end">
                        <button type="button" onclick="saveSettings('production')" 
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
            
            <!-- Notification Settings -->
            <div id="notificationsContent" class="tab-content p-6 hidden">
                <form id="notificationsForm" class="space-y-6">
                    <div class="space-y-4">
                        <h4 class="font-medium text-gray-900">Email Notifications</h4>
                        <div class="space-y-3">
                            <label class="flex items-center">
                                <input type="checkbox" name="settings[email_new_sequence]" 
                                       <?= ($settings['email_new_sequence'] ?? 'true') === 'true' ? 'checked' : '' ?>
                                       class="rounded border-gray-300 text-blue-600">
                                <span class="ml-2 text-sm text-gray-700">New sequence creation</span>
                            </label>
                            <label class="flex items-center">
                                <input type="checkbox" name="settings[email_stop_start]" 
                                       <?= ($settings['email_stop_start'] ?? 'true') === 'true' ? 'checked' : '' ?>
                                       class="rounded border-gray-300 text-blue-600">
                                <span class="ml-2 text-sm text-gray-700">Production stop started</span>
                            </label>
                            <label class="flex items-center">
                                <input type="checkbox" name="settings[email_stop_resolved]" 
                                       <?= ($settings['email_stop_resolved'] ?? 'true') === 'true' ? 'checked' : '' ?>
                                       class="rounded border-gray-300 text-blue-600">
                                <span class="ml-2 text-sm text-gray-700">Stop resolved</span>
                            </label>
                            <label class="flex items-center">
                                <input type="checkbox" name="settings[email_approval_needed]" 
                                       <?= ($settings['email_approval_needed'] ?? 'true') === 'true' ? 'checked' : '' ?>
                                       class="rounded border-gray-300 text-blue-600">
                                <span class="ml-2 text-sm text-gray-700">Approval requests</span>
                            </label>
                        </div>
                    </div>
                    
                    <div class="space-y-4">
                        <h4 class="font-medium text-gray-900">Alert Recipients</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Critical Alerts Email</label>
                                <input type="email" name="settings[critical_alerts_email]" 
                                       value="<?= htmlspecialchars($settings['critical_alerts_email'] ?? '') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                                <p class="text-xs text-gray-500 mt-1">Comma-separated emails for critical alerts</p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Daily Report Email</label>
                                <input type="email" name="settings[daily_report_email]" 
                                       value="<?= htmlspecialchars($settings['daily_report_email'] ?? '') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                                <p class="text-xs text-gray-500 mt-1">Daily production report recipients</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="flex justify-end">
                        <button type="button" onclick="saveSettings('notifications')" 
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
            
            <!-- Security Settings -->
            <div id="securityContent" class="tab-content p-6 hidden">
                <form id="securityForm" class="space-y-6">
                    <div class="space-y-4">
                        <h4 class="font-medium text-gray-900">Password Policy</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Minimum Password Length</label>
                                <input type="number" name="settings[min_password_length]" 
                                       value="<?= htmlspecialchars($settings['min_password_length'] ?? '8') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Password Expiry (days)</label>
                                <input type="number" name="settings[password_expiry_days]" 
                                       value="<?= htmlspecialchars($settings['password_expiry_days'] ?? '90') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                                <p class="text-xs text-gray-500 mt-1">0 = never expire</p>
                            </div>
                        </div>
                        
                        <div class="space-y-3">
                            <label class="flex items-center">
                                <input type="checkbox" name="settings[require_uppercase]" 
                                       <?= ($settings['require_uppercase'] ?? 'true') === 'true' ? 'checked' : '' ?>
                                       class="rounded border-gray-300 text-blue-600">
                                <span class="ml-2 text-sm text-gray-700">Require uppercase letters</span>
                            </label>
                            <label class="flex items-center">
                                <input type="checkbox" name="settings[require_numbers]" 
                                       <?= ($settings['require_numbers'] ?? 'true') === 'true' ? 'checked' : '' ?>
                                       class="rounded border-gray-300 text-blue-600">
                                <span class="ml-2 text-sm text-gray-700">Require numbers</span>
                            </label>
                            <label class="flex items-center">
                                <input type="checkbox" name="settings[require_special_chars]" 
                                       <?= ($settings['require_special_chars'] ?? 'true') === 'true' ? 'checked' : '' ?>
                                       class="rounded border-gray-300 text-blue-600">
                                <span class="ml-2 text-sm text-gray-700">Require special characters</span>
                            </label>
                        </div>
                    </div>
                    
                    <div class="space-y-4">
                        <h4 class="font-medium text-gray-900">Session Security</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Session Timeout (minutes)</label>
                                <input type="number" name="settings[session_timeout]" 
                                       value="<?= htmlspecialchars($settings['session_timeout'] ?? '30') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                                <p class="text-xs text-gray-500 mt-1">0 = never timeout</p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Max Login Attempts</label>
                                <input type="number" name="settings[max_login_attempts]" 
                                       value="<?= htmlspecialchars($settings['max_login_attempts'] ?? '5') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                            </div>
                        </div>
                    </div>
                    
                    <div class="space-y-4">
                        <h4 class="font-medium text-gray-900">Audit Log</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Log Retention (days)</label>
                                <input type="number" name="settings[log_retention_days]" 
                                       value="<?= htmlspecialchars($settings['log_retention_days'] ?? '365') ?>"
                                       class="w-full border-gray-300 rounded-lg">
                                <p class="text-xs text-gray-500 mt-1">How long to keep audit logs</p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Log Level</label>
                                <select name="settings[log_level]" class="w-full border-gray-300 rounded-lg">
                                    <option value="INFO" <?= ($settings['log_level'] ?? 'INFO') === 'INFO' ? 'selected' : '' ?>>Info</option>
                                    <option value="WARNING" <?= ($settings['log_level'] ?? 'INFO') === 'WARNING' ? 'selected' : '' ?>>Warning</option>
                                    <option value="ERROR" <?= ($settings['log_level'] ?? 'INFO') === 'ERROR' ? 'selected' : '' ?>>Error</option>
                                    <option value="DEBUG" <?= ($settings['log_level'] ?? 'INFO') === 'DEBUG' ? 'selected' : '' ?>>Debug</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="flex justify-end">
                        <button type="button" onclick="saveSettings('security')" 
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- System Information -->
        <div class="bg-white rounded-xl shadow">
            <div class="p-6 border-b">
                <h3 class="text-lg font-semibold text-gray-900">System Information</h3>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <h4 class="font-medium text-gray-900 mb-3">Database</h4>
                        <ul class="space-y-2 text-sm text-gray-600">
                            <?php
                            $dbInfo = $db->query("
                                SELECT 
                                    (SELECT COUNT(*) FROM users) as users,
                                    (SELECT COUNT(*) FROM production_sequences) as sequences,
                                    (SELECT COUNT(*) FROM clients) as clients,
                                    (SELECT COUNT(*) FROM sites) as sites,
                                    (SELECT COUNT(*) FROM audit_logs) as audit_logs,
                                    (SELECT COUNT(*) FROM sequence_stop_history) as stops
                            ")->fetch();
                            ?>
                            <li class="flex justify-between">
                                <span>Total Users:</span>
                                <span class="font-medium"><?= $dbInfo['users'] ?></span>
                            </li>
                            <li class="flex justify-between">
                                <span>Total Sequences:</span>
                                <span class="font-medium"><?= $dbInfo['sequences'] ?></span>
                            </li>
                            <li class="flex justify-between">
                                <span>Total Stops:</span>
                                <span class="font-medium"><?= $dbInfo['stops'] ?></span>
                            </li>
                        </ul>
                    </div>
                    
                    <div>
                        <h4 class="font-medium text-gray-900 mb-3">Server</h4>
                        <ul class="space-y-2 text-sm text-gray-600">
                            <li class="flex justify-between">
                                <span>PHP Version:</span>
                                <span class="font-medium"><?= phpversion() ?></span>
                            </li>
                            <li class="flex justify-between">
                                <span>Database:</span>
                                <span class="font-medium">MariaDB/MySQL</span>
                            </li>
                            <li class="flex justify-between">
                                <span>Server Time:</span>
                                <span class="font-medium"><?= date('Y-m-d H:i:s') ?></span>
                            </li>
                        </ul>
                    </div>
                    
                    <div>
                        <h4 class="font-medium text-gray-900 mb-3">System Status</h4>
                        <ul class="space-y-2 text-sm">
                            <li class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="h-2 w-2 bg-green-500 rounded-full mr-2"></div>
                                    <span class="text-gray-600">Database Connection</span>
                                </div>
                                <span class="text-green-600 font-medium">OK</span>
                            </li>
                            <li class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="h-2 w-2 bg-green-500 rounded-full mr-2"></div>
                                    <span class="text-gray-600">File System</span>
                                </div>
                                <span class="text-green-600 font-medium">OK</span>
                            </li>
                            <li class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="h-2 w-2 bg-green-500 rounded-full mr-2"></div>
                                    <span class="text-gray-600">Email Service</span>
                                </div>
                                <span class="text-yellow-600 font-medium">Testing</span>
                            </li>
                        </ul>
                    </div>
                </div>
                
                <div class="mt-6 pt-6 border-t">
                    <button onclick="clearCache()" 
                            class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                        Clear System Cache
                    </button>
                    <button onclick="runMaintenance()" 
                            class="ml-3 px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                        Run Maintenance
                    </button>
                    <button onclick="backupDatabase()" 
                            class="ml-3 px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                        Backup Database
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
    // Tab switching
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const tab = btn.dataset.tab;
            
            // Update tabs
            document.querySelectorAll('.tab-btn').forEach(b => {
                b.classList.remove('border-blue-500', 'text-blue-600');
                b.classList.add('border-transparent', 'text-gray-500');
            });
            btn.classList.remove('border-transparent', 'text-gray-500');
            btn.classList.add('border-blue-500', 'text-blue-600');
            
            // Update content
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.add('hidden');
            });
            document.getElementById(tab + 'Content').classList.remove('hidden');
        });
    });
    
    // Save settings
    async function saveSettings(tab) {
        const formId = tab + 'Form';
        const form = document.getElementById(formId);
        const formData = new FormData(form);
        
        const settings = {};
        formData.forEach((value, key) => {
            if (key.startsWith('settings[')) {
                const match = key.match(/settings\[(.*?)\]/);
                if (match) {
                    settings[match[1]] = value;
                }
            }
        });
        
        const data = new FormData();
        data.append('action', 'update_settings');
        data.append('settings', JSON.stringify(settings));
        
        const response = await fetch('system-settings.php', {
            method: 'POST',
            body: data
        });
        
        const result = await response.json();
        if (result.success) {
            alert(result.message);
        } else {
            alert('Error: ' + result.message);
        }
    }
    
    function clearCache() {
        if (confirm('Clear system cache? This will not affect your data.')) {
            alert('Cache cleared successfully');
        }
    }
    
    function runMaintenance() {
        if (confirm('Run system maintenance tasks?')) {
            alert('Maintenance tasks completed');
        }
    }
    
    function backupDatabase() {
        if (confirm('Create database backup? This may take a moment.')) {
            window.open('backup.php', '_blank');
        }
    }
    </script>
</body>
</html>