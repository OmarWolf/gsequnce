<?php
// public/clients.php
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

if (!$auth->hasPermission('CLIENT_READ')) {
    echo '<div class="p-8 text-center"><div class="text-red-600 text-xl">Access Denied</div></div>';
    exit;
}

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'] ?? 0;

// DEBUG: Log session info
error_log("Session user_id: " . $userId);
error_log("Session data: " . print_r($_SESSION, true));

// Get a valid user ID (fallback to admin if needed)
$validUserId = null;
try {
    // First, try to get the first valid user from the database
    $userCheck = $db->query("SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1");
    $validUser = $userCheck->fetch();
    
    if ($validUser) {
        $validUserId = $validUser['id'];
        error_log("Found valid user ID: " . $validUserId);
    } else {
        // If no users exist, we need to handle this differently
        error_log("ERROR: No users found in database!");
        // We'll set created_by to NULL temporarily
        $validUserId = null;
    }
} catch (Exception $e) {
    error_log("Error checking users: " . $e->getMessage());
    $validUserId = null;
}

// Handle client actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
        exit;
    }
    
    if (!$auth->hasPermission('CLIENT_CREATE')) {
        echo json_encode(['success' => false, 'error' => 'No permission to create clients']);
        exit;
    }
    
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        try {
            // Validate required fields
            $required = ['client_code', 'company_name'];
            foreach ($required as $field) {
                if (empty($_POST[$field])) {
                    echo json_encode(['success' => false, 'error' => "Field '$field' is required"]);
                    exit;
                }
            }
            
            // Check if client code already exists
            $checkStmt = $db->prepare("SELECT COUNT(*) FROM clients WHERE client_code = ?");
            $checkStmt->execute([trim($_POST['client_code'])]);
            if ($checkStmt->fetchColumn() > 0) {
                echo json_encode(['success' => false, 'error' => 'Client code already exists']);
                exit;
            }
            
            // Prepare SQL based on whether we have a valid user ID
            if ($validUserId !== null) {
                // Use the valid user ID
                $sql = "
                    INSERT INTO clients 
                    (client_code, company_name, first_name, last_name, email, phone, 
                     address, city, status, credit_limit, payment_terms, created_by, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ";
                $params = [
                    trim($_POST['client_code']),
                    trim($_POST['company_name']),
                    trim($_POST['first_name'] ?? ''),
                    trim($_POST['last_name'] ?? ''),
                    trim($_POST['email'] ?? ''),
                    trim($_POST['phone'] ?? ''),
                    trim($_POST['address'] ?? ''),
                    trim($_POST['city'] ?? ''),
                    $_POST['status'] ?? 'PENDING',
                    floatval($_POST['credit_limit'] ?? 0),
                    trim($_POST['payment_terms'] ?? ''),
                    $validUserId
                ];
            } else {
                // created_by will be NULL (if column allows NULL)
                $sql = "
                    INSERT INTO clients 
                    (client_code, company_name, first_name, last_name, email, phone, 
                     address, city, status, credit_limit, payment_terms, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ";
                $params = [
                    trim($_POST['client_code']),
                    trim($_POST['company_name']),
                    trim($_POST['first_name'] ?? ''),
                    trim($_POST['last_name'] ?? ''),
                    trim($_POST['email'] ?? ''),
                    trim($_POST['phone'] ?? ''),
                    trim($_POST['address'] ?? ''),
                    trim($_POST['city'] ?? ''),
                    $_POST['status'] ?? 'PENDING',
                    floatval($_POST['credit_limit'] ?? 0),
                    trim($_POST['payment_terms'] ?? '')
                ];
            }
            
            $stmt = $db->prepare($sql);
            $result = $stmt->execute($params);
            
            if ($result) {
                $clientId = $db->lastInsertId();
                echo json_encode([
                    'success' => true, 
                    'message' => 'Client created successfully',
                    'client_id' => $clientId
                ]);
            } else {
                $errorInfo = $stmt->errorInfo();
                echo json_encode([
                    'success' => false, 
                    'error' => 'Database error: ' . ($errorInfo[2] ?? 'Unknown error')
                ]);
            }
            
        } catch (Exception $e) {
            error_log("Client creation error: " . $e->getMessage());
            $errorMsg = 'Database error';
            if (strpos($e->getMessage(), 'foreign key constraint') !== false) {
                $errorMsg = 'User not found in database. Please check users table.';
            }
            echo json_encode(['success' => false, 'error' => $errorMsg . ': ' . $e->getMessage()]);
        }
        exit;
    }
}

// Helper function to check database health
function checkDatabaseHealth($db) {
    try {
        // Check users table
        $usersCount = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
        // Check clients table
        $clientsCount = $db->query("SELECT COUNT(*) FROM clients")->fetchColumn();
        
        return [
            'users_count' => $usersCount,
            'clients_count' => $clientsCount,
            'status' => 'OK'
        ];
    } catch (Exception $e) {
        return ['status' => 'ERROR', 'message' => $e->getMessage()];
    }
}

$dbHealth = checkDatabaseHealth($db);

$pageTitle = "Clients Management";
include __DIR__ . '/partials/header.php';
include __DIR__ . '/partials/sidebar.php';
?>
    
<div class="main-content ml-64 p-6">
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900"><?= htmlspecialchars($pageTitle) ?></h1>
            <p class="text-gray-600 mt-1">Manage all client information and relationships</p>
            
            <!-- Debug info (hidden by default, show if needed) -->
            <div class="mt-2 text-xs text-gray-500 bg-gray-100 p-2 rounded hidden" id="debugInfo">
                <p>Database Health: <?= $dbHealth['status'] ?></p>
                <p>Users in DB: <?= $dbHealth['users_count'] ?? 0 ?></p>
                <p>Current User ID: <?= $userId ?></p>
                <p>Valid User ID: <?= $validUserId ?? 'NULL' ?></p>
            </div>
        </div>
        
        <?php if ($auth->hasPermission('CLIENT_CREATE')): ?>
        <div class="mt-4 md:mt-0 flex items-center space-x-3">
            <button onclick="toggleDebug()" class="px-3 py-1 text-xs bg-gray-200 text-gray-700 rounded">
                Debug
            </button>
            <button id="newClientBtn" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                <i class="fas fa-plus mr-2"></i> New Client
            </button>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Statistics -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <?php
        $stats = [
            ['label' => 'Total Clients', 'query' => "SELECT COUNT(*) as count FROM clients", 'color' => 'bg-blue-500', 'icon' => 'fa-users'],
            ['label' => 'Active', 'query' => "SELECT COUNT(*) as count FROM clients WHERE status = 'ACTIVE'", 'color' => 'bg-green-500', 'icon' => 'fa-check-circle'],
            ['label' => 'Pending', 'query' => "SELECT COUNT(*) as count FROM clients WHERE status = 'PENDING'", 'color' => 'bg-yellow-500', 'icon' => 'fa-clock'],
            ['label' => 'Blacklisted', 'query' => "SELECT COUNT(*) as count FROM clients WHERE status = 'BLACKLISTED'", 'color' => 'bg-red-500', 'icon' => 'fa-ban'],
        ];
        
        foreach ($stats as $stat):
            try {
                $result = $db->query($stat['query'])->fetch();
                $count = $result['count'] ?? 0;
            } catch (Exception $e) {
                $count = 0;
            }
        ?>
        <div class="bg-white rounded-lg p-4 shadow hover:shadow-md transition-shadow">
            <div class="flex items-center">
                <div class="p-2 rounded-lg <?= $stat['color'] ?> text-white mr-3">
                    <i class="fas <?= $stat['icon'] ?>"></i>
                </div>
                <div class="flex-1">
                    <p class="text-sm text-gray-500"><?= htmlspecialchars($stat['label']) ?></p>
                    <p class="text-xl font-bold text-gray-900"><?= htmlspecialchars($count) ?></p>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <!-- Clients Table -->
    <div class="bg-white shadow-lg rounded-xl overflow-hidden">
        <div class="p-4 border-b flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
            <div class="relative">
                <input type="text" placeholder="Search clients..." 
                       class="pl-10 pr-4 py-2 border border-gray-300 rounded-lg w-full md:w-64"
                       id="searchClient">
                <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
            </div>
            <div class="flex space-x-2">
                <select id="statusFilter" class="border-gray-300 rounded-lg px-3 py-2">
                    <option value="">All Status</option>
                    <option value="ACTIVE">Active</option>
                    <option value="PENDING">Pending</option>
                    <option value="INACTIVE">Inactive</option>
                    <option value="BLACKLISTED">Blacklisted</option>
                    <option value="SUSPENDED">Suspended</option>
                </select>
            </div>
        </div>
        
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Client Code</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Company Name</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Contact</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Credit Limit</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Actions</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200" id="clientsTable">
                    <?php
                    try {
                        $clients = $db->query("
                            SELECT c.*, 
                                   u.first_name as sales_rep_first, u.last_name as sales_rep_last,
                                   COUNT(ps.sequence_id) as total_sequences
                            FROM clients c
                            LEFT JOIN users u ON c.sales_rep_id = u.id
                            LEFT JOIN production_sequences ps ON c.client_id = ps.client_id
                            GROUP BY c.client_id
                            ORDER BY c.created_at DESC
                            LIMIT 50
                        ")->fetchAll();
                    } catch (Exception $e) {
                        $clients = [];
                        error_log("Client query error: " . $e->getMessage());
                    }
                    
                    $statusColors = [
                        'ACTIVE' => 'bg-green-100 text-green-800',
                        'PENDING' => 'bg-yellow-100 text-yellow-800',
                        'INACTIVE' => 'bg-gray-100 text-gray-800',
                        'BLACKLISTED' => 'bg-red-100 text-red-800',
                        'SUSPENDED' => 'bg-orange-100 text-orange-800'
                    ];
                    
                    foreach ($clients as $client):
                    ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="font-medium text-blue-600"><?= htmlspecialchars($client['client_code'] ?? '') ?></div>
                            <div class="text-sm text-gray-500">ID: <?= $client['client_id'] ?? '' ?></div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="font-medium"><?= htmlspecialchars($client['company_name'] ?? '') ?></div>
                            <div class="text-sm text-gray-500"><?= htmlspecialchars($client['city'] ?? '') ?></div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-sm"><?= htmlspecialchars($client['email'] ?? '') ?></div>
                            <div class="text-sm text-gray-500"><?= htmlspecialchars($client['phone'] ?? '') ?></div>
                            <?php if (!empty($client['sales_rep_first'])): ?>
                            <div class="text-xs text-gray-400 mt-1">
                                Rep: <?= htmlspecialchars($client['sales_rep_first'] . ' ' . $client['sales_rep_last']) ?>
                            </div>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $statusColors[$client['status']] ?? 'bg-gray-100 text-gray-800' ?>">
                                <?= htmlspecialchars($client['status'] ?? 'PENDING') ?>
                            </span>
                            <div class="text-xs text-gray-500 mt-1">
                                <?= $client['total_sequences'] ?? 0 ?> sequences
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm font-medium"><?= number_format($client['credit_limit'] ?? 0, 2) ?> MAD</div>
                            <div class="text-xs text-gray-500"><?= htmlspecialchars($client['payment_terms'] ?? '') ?></div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                            <div class="flex space-x-2">
                                <a href="client-details.php?id=<?= $client['client_id'] ?? '' ?>" 
                                   class="text-blue-600 hover:text-blue-900 p-1"
                                   title="View Details">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <?php if ($auth->hasPermission('CLIENT_UPDATE')): ?>
                                <button onclick="editClient(<?= $client['client_id'] ?? '' ?>)" 
                                        class="text-green-600 hover:text-green-900 p-1"
                                        title="Edit">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    
                    <?php if (empty($clients)): ?>
                    <tr>
                        <td colspan="6" class="px-6 py-8 text-center text-gray-500">
                            <div class="inline-flex flex-col items-center">
                                <i class="fas fa-users text-4xl mb-4 text-gray-300"></i>
                                <p class="text-lg font-medium mb-2">No clients found</p>
                                <p class="text-sm">Start by adding your first client</p>
                                <?php if ($dbHealth['users_count'] == 0): ?>
                                <p class="text-sm text-red-600 mt-2">
                                    ⚠️ No users in database. Please create a user first.
                                </p>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- New Client Modal -->
<div id="clientModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden z-50">
    <div class="fixed inset-0 flex items-center justify-center p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md">
            <div class="p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">New Client</h3>
<form id="clientForm">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Client Code *</label>
                            <input type="text" name="client_code" required 
                                   class="w-full border-gray-300 rounded-lg px-3 py-2" 
                                   placeholder="e.g., CLIENT-001">
                            <p class="text-xs text-gray-500 mt-1">Unique identifier for the client</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Company Name *</label>
                            <input type="text" name="company_name" required 
                                   class="w-full border-gray-300 rounded-lg px-3 py-2"
                                   placeholder="e.g., ABC Corporation">
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">First Name</label>
                                <input type="text" name="first_name" class="w-full border-gray-300 rounded-lg px-3 py-2"
                                       placeholder="John">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Last Name</label>
                                <input type="text" name="last_name" class="w-full border-gray-300 rounded-lg px-3 py-2"
                                       placeholder="Doe">
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                            <input type="email" name="email" class="w-full border-gray-300 rounded-lg px-3 py-2"
                                   placeholder="contact@example.com">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Phone</label>
                            <input type="tel" name="phone" class="w-full border-gray-300 rounded-lg px-3 py-2"
                                   placeholder="+212 600 000 000">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">City</label>
                            <input type="text" name="city" class="w-full border-gray-300 rounded-lg px-3 py-2"
                                   placeholder="Casablanca">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Credit Limit (MAD)</label>
                            <input type="number" name="credit_limit" step="0.01" 
                                   class="w-full border-gray-300 rounded-lg px-3 py-2" value="0">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                            <select name="status" class="w-full border-gray-300 rounded-lg px-3 py-2">
                                <option value="PENDING" selected>Pending</option>
                                <option value="ACTIVE">Active</option>
                                <option value="INACTIVE">Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div class="mt-6 flex justify-end space-x-3">
                        <button type="button" onclick="closeModal()" 
                                class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                            Cancel
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            Create Client
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function toggleDebug() {
    const debugInfo = document.getElementById('debugInfo');
    debugInfo.classList.toggle('hidden');
}

// Client modal
document.getElementById('newClientBtn')?.addEventListener('click', () => {
    document.getElementById('clientModal').classList.remove('hidden');
});

function closeModal() {
    document.getElementById('clientModal').classList.add('hidden');
}

// Client form submission
document.getElementById('clientForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const formData = new FormData(e.target);
    formData.append('action', 'create');
    
    const submitBtn = e.target.querySelector('button[type="submit"]');
    const originalText = submitBtn.textContent;
    submitBtn.disabled = true;
    submitBtn.textContent = 'Creating...';
    
    try {
        const response = await fetch('clients.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        if (result.success) {
            alert(result.message);
            location.reload();
        } else {
            alert('Error: ' + result.error);
            // Show more details in console
            console.error('Client creation error:', result);
        }
    } catch (error) {
        alert('Network error: ' + error.message);
        console.error('Network error:', error);
    } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = originalText;
    }
});

// Search and filter
document.getElementById('searchClient').addEventListener('input', function(e) {
    const searchTerm = e.target.value.toLowerCase();
    const rows = document.querySelectorAll('#clientsTable tr');
    
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(searchTerm) ? '' : 'none';
    });
});

document.getElementById('statusFilter').addEventListener('change', function(e) {
    const status = e.target.value;
    const rows = document.querySelectorAll('#clientsTable tr');
    
    rows.forEach(row => {
        if (!status) {
            row.style.display = '';
            return;
        }
        
        const statusCell = row.querySelector('td:nth-child(4) span');
        if (statusCell?.textContent.includes(status)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
});

function editClient(clientId) {
    alert('Edit client ' + clientId + ' - Feature coming soon!');
}
</script>
</body>
</html>