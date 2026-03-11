<?php
// public/user-management.php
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

if (!$auth->hasPermission('USER_READ')) {
    echo '<div class="p-8 text-center"><div class="text-red-600 text-xl">Access Denied</div></div>';
    exit;
}

$db = Database::getInstance()->getConnection();

// Get user ID from session
$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
    // Fallback: try to get from Auth class if it has getUser method
    if (method_exists($auth, 'getUser')) {
        $user = $auth->getUser();
        $userId = $user['id'] ?? null;
    }
}

// Handle user actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
        $response = ['success' => false, 'message' => 'Invalid CSRF token'];
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }
    
    $action = $_POST['action'] ?? '';
    $response = ['success' => false, 'message' => ''];
    
    try {
        switch ($action) {
            case 'create':
                if (!$auth->hasPermission('USER_CREATE')) {
                    throw new Exception('No permission to create users');
                }
                
                // Validate required fields
                $required = ['username', 'email', 'first_name', 'last_name', 'password', 'confirm_password'];
                foreach ($required as $field) {
                    if (empty($_POST[$field])) {
                        throw new Exception("Field '$field' is required");
                    }
                }
                
                // Validate password
                if ($_POST['password'] !== $_POST['confirm_password']) {
                    throw new Exception('Passwords do not match');
                }
                
                if (strlen($_POST['password']) < 8) {
                    throw new Exception('Password must be at least 8 characters long');
                }
                
                // Check if username or email already exists
                $stmt = $db->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
                $stmt->execute([$_POST['username'], $_POST['email']]);
                if ($stmt->fetch()) {
                    throw new Exception('Username or email already exists');
                }
                
                // Generate password hash
                $passwordHash = password_hash($_POST['password'], PASSWORD_DEFAULT);
                
                $stmt = $db->prepare("
                    INSERT INTO users 
                    (username, email, password_hash, first_name, last_name, 
                     phone, is_active, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                
                $stmt->execute([
                    htmlspecialchars($_POST['username']),
                    htmlspecialchars($_POST['email']),
                    $passwordHash,
                    htmlspecialchars($_POST['first_name']),
                    htmlspecialchars($_POST['last_name']),
                    htmlspecialchars($_POST['phone'] ?? ''),
                    ($_POST['is_active'] ?? '') === 'true' ? 1 : 0
                ]);
                
                $newUserId = $db->lastInsertId();
                
                // Assign role if provided
                if (!empty($_POST['role_id'])) {
                    $stmt = $db->prepare("
                        INSERT INTO user_roles (user_id, role_id, is_primary, assigned_by, assigned_at)
                        VALUES (?, ?, TRUE, ?, NOW())
                    ");
                    $stmt->execute([$newUserId, $_POST['role_id'], $userId]);
                }
                
                $response = ['success' => true, 'message' => 'User created successfully'];
                break;
                
            case 'update_status':
                if (!$auth->hasPermission('USER_UPDATE')) {
                    throw new Exception('No permission to update users');
                }
                
                if (empty($_POST['user_id'])) {
                    throw new Exception('User ID is required');
                }
                
                $stmt = $db->prepare("UPDATE users SET is_active = ? WHERE id = ?");
                $stmt->execute([
                    ($_POST['is_active'] ?? '') === 'true' ? 1 : 0, 
                    (int)$_POST['user_id']
                ]);
                $response = ['success' => true, 'message' => 'User status updated'];
                break;
                
            case 'assign_role':
                if (!$auth->hasPermission('USER_UPDATE')) {
                    throw new Exception('No permission to assign roles');
                }
                
                if (empty($_POST['user_id']) || empty($_POST['role_id'])) {
                    throw new Exception('User ID and Role ID are required');
                }
                
                // Remove existing primary role
                $stmt = $db->prepare("UPDATE user_roles SET is_primary = FALSE WHERE user_id = ?");
                $stmt->execute([(int)$_POST['user_id']]);
                
                // Check if role already assigned
                $stmt = $db->prepare("SELECT * FROM user_roles WHERE user_id = ? AND role_id = ?");
                $stmt->execute([(int)$_POST['user_id'], (int)$_POST['role_id']]);
                
                if ($stmt->fetch()) {
                    // Update existing to primary
                    $stmt = $db->prepare("UPDATE user_roles SET is_primary = TRUE WHERE user_id = ? AND role_id = ?");
                    $stmt->execute([(int)$_POST['user_id'], (int)$_POST['role_id']]);
                } else {
                    // Insert new role
                    $stmt = $db->prepare("
                        INSERT INTO user_roles (user_id, role_id, is_primary, assigned_by, assigned_at)
                        VALUES (?, ?, TRUE, ?, NOW())
                    ");
                    $stmt->execute([(int)$_POST['user_id'], (int)$_POST['role_id'], $userId]);
                }
                
                $response = ['success' => true, 'message' => 'Role assigned successfully'];
                break;
                
            default:
                throw new Exception('Invalid action');
        }
    } catch (Exception $e) {
        $response = ['success' => false, 'message' => $e->getMessage()];
    }
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Get all users with their roles
$users = $db->query("
    SELECT u.*, 
           GROUP_CONCAT(DISTINCT r.name SEPARATOR ', ') as roles,
           GROUP_CONCAT(DISTINCT r.code SEPARATOR ', ') as role_codes,
           (SELECT r2.name FROM user_roles ur2 
            JOIN roles r2 ON ur2.role_id = r2.id 
            WHERE ur2.user_id = u.id AND ur2.is_primary = TRUE LIMIT 1) as primary_role
    FROM users u
    LEFT JOIN user_roles ur ON u.id = ur.user_id
    LEFT JOIN roles r ON ur.role_id = r.id
    GROUP BY u.id
    ORDER BY u.created_at DESC
")->fetchAll();

// Get all roles
$roles = $db->query("SELECT * FROM roles ORDER BY level DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - SSD Enterprise</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <?php include 'partials/navbar.php'; ?>
</head>
<body class="bg-gray-50">
    <?php include 'partials/sidebar.php'; ?>
    
    <div class="main-content ml-64 p-6">
        <!-- Header -->
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">User Management</h1>
                <p class="text-gray-600 mt-1">Manage system users and permissions</p>
            </div>
            
            <?php if ($auth->hasPermission('USER_CREATE')): ?>
            <button id="newUserBtn" class="mt-4 md:mt-0 inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                <i class="fas fa-user-plus mr-2"></i> New User
            </button>
            <?php endif; ?>
        </div>
        
        <!-- Statistics -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
            <?php
            $stats = [
                ['label' => 'Total Users', 'query' => "SELECT COUNT(*) as count FROM users", 'color' => 'bg-blue-500', 'icon' => 'fa-users'],
                ['label' => 'Active Users', 'query' => "SELECT COUNT(*) as count FROM users WHERE is_active = TRUE", 'color' => 'bg-green-500', 'icon' => 'fa-user-check'],
                ['label' => 'Administrators', 'query' => "SELECT COUNT(DISTINCT u.id) as count FROM users u JOIN user_roles ur ON u.id = ur.user_id JOIN roles r ON ur.role_id = r.id WHERE r.code IN ('super_admin', 'admin')", 'color' => 'bg-purple-500', 'icon' => 'fa-user-shield'],
                ['label' => 'Consultants', 'query' => "SELECT COUNT(DISTINCT u.id) as count FROM users u JOIN user_roles ur ON u.id = ur.user_id JOIN roles r ON ur.role_id = r.id WHERE r.code = 'consultant'", 'color' => 'bg-yellow-500', 'icon' => 'fa-user-tie'],
            ];
            
            foreach ($stats as $stat):
                $result = $db->query($stat['query'])->fetch();
                $count = $result['count'] ?? 0;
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
        
        <!-- Users Table -->
        <div class="bg-white shadow-lg rounded-xl overflow-hidden">
            <div class="p-4 border-b flex justify-between items-center">
                <div class="relative">
                    <input type="text" placeholder="Search users..." 
                           class="pl-10 pr-4 py-2 border border-gray-300 rounded-lg w-64"
                           id="searchUser">
                    <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                </div>
                <div class="flex space-x-2">
                    <select id="roleFilter" class="border-gray-300 rounded-lg">
                        <option value="">All Roles</option>
                        <?php foreach ($roles as $role): ?>
                        <option value="<?= htmlspecialchars($role['code']) ?>"><?= htmlspecialchars($role['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="statusFilter" class="border-gray-300 rounded-lg">
                        <option value="">All Status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
            
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">User</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Contact</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Roles</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Last Login</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200" id="usersTable">
                        <?php foreach ($users as $user): 
                            $lastLogin = $user['last_login'] ? date('d/m/Y H:i', strtotime($user['last_login'])) : 'Never';
                        ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0 h-10 w-10 bg-blue-500 rounded-full flex items-center justify-center text-white">
                                        <?= strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1)) ?>
                                    </div>
                                    <div class="ml-4">
                                        <div class="font-medium text-gray-900">
                                            <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?>
                                        </div>
                                        <div class="text-sm text-gray-500">@<?= htmlspecialchars($user['username']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm"><?= htmlspecialchars($user['email']) ?></div>
                                <div class="text-sm text-gray-500"><?= htmlspecialchars($user['phone'] ?? '') ?></div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex flex-wrap gap-1">
                                    <?php if ($user['primary_role']): ?>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">
                                        <?= htmlspecialchars($user['primary_role']) ?>
                                    </span>
                                    <?php endif; ?>
                                    <?php if ($user['roles']): 
                                        $allRoles = explode(', ', $user['roles']);
                                        foreach ($allRoles as $role):
                                            if ($role !== $user['primary_role']):
                                    ?>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-800">
                                        <?= htmlspecialchars(trim($role)) ?>
                                    </span>
                                    <?php endif; endforeach; endif; ?>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $user['is_active'] ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                                    <?= $user['is_active'] ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm text-gray-900"><?= $lastLogin ?></div>
                                <div class="text-xs text-gray-500">Member since <?= date('d/m/Y', strtotime($user['created_at'])) ?></div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <div class="flex space-x-2">
                                    <?php if ($auth->hasPermission('USER_UPDATE')): ?>
                                    <button onclick="toggleStatus(<?= $user['id'] ?>, <?= $user['is_active'] ? 'true' : 'false' ?>)"
                                            class="text-<?= $user['is_active'] ? 'red' : 'green' ?>-600 hover:text-<?= $user['is_active'] ? 'red' : 'green' ?>-900 p-1"
                                            title="<?= $user['is_active'] ? 'Deactivate' : 'Activate' ?>">
                                        <i class="fas fa-<?= $user['is_active'] ? 'ban' : 'check' ?>"></i>
                                    </button>
                                    <button onclick="assignRole(<?= $user['id'] ?>)"
                                            class="text-purple-600 hover:text-purple-900 p-1"
                                            title="Assign Role">
                                        <i class="fas fa-user-tag"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- New User Modal -->
    <div id="userModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden z-50">
        <div class="fixed inset-0 flex items-center justify-center p-4">
            <div class="bg-white rounded-lg shadow-xl w-full max-w-2xl">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">New User</h3>
<form id="userForm">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">First Name *</label>
                                <input type="text" name="first_name" required class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Last Name *</label>
                                <input type="text" name="last_name" required class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Username *</label>
                                <input type="text" name="username" required class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Email *</label>
                                <input type="email" name="email" required class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Phone</label>
                                <input type="tel" name="phone" class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Primary Role</label>
                                <select name="role_id" class="w-full border-gray-300 rounded-lg">
                                    <option value="">Select Role</option>
                                    <?php foreach ($roles as $role): ?>
                                    <option value="<?= $role['id'] ?>"><?= htmlspecialchars($role['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Password *</label>
                                <input type="password" name="password" required minlength="8" 
                                       class="w-full border-gray-300 rounded-lg" 
                                       placeholder="At least 8 characters">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Confirm Password *</label>
                                <input type="password" name="confirm_password" required minlength="8" 
                                       class="w-full border-gray-300 rounded-lg">
                            </div>
                            <div class="md:col-span-2">
                                <label class="flex items-center">
                                    <input type="checkbox" name="is_active" value="true" checked class="rounded border-gray-300 text-blue-600">
                                    <span class="ml-2 text-sm text-gray-700">Active User</span>
                                </label>
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end space-x-3">
                            <button type="button" onclick="closeUserModal()" 
                                    class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                                Cancel
                            </button>
                            <button type="submit" 
                                    class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                Create User
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Assign Role Modal -->
    <div id="roleModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden z-50">
        <div class="fixed inset-0 flex items-center justify-center p-4">
            <div class="bg-white rounded-lg shadow-xl w-full max-w-md">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Assign Role</h3>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Select Role</label>
                            <select id="roleSelect" class="w-full border-gray-300 rounded-lg">
                                <?php foreach ($roles as $role): ?>
                                <option value="<?= $role['id'] ?>"><?= htmlspecialchars($role['name']) ?> (Level: <?= $role['level'] ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mt-6 flex justify-end space-x-3">
                            <button type="button" onclick="closeRoleModal()" 
                                    class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                                Cancel
                            </button>
                            <button onclick="saveRoleAssignment()" 
                                    class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                Assign Role
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
    let currentUserId = null;
    
    // User modal
    document.getElementById('newUserBtn')?.addEventListener('click', () => {
        document.getElementById('userModal').classList.remove('hidden');
    });
    
    function closeUserModal() {
        document.getElementById('userModal').classList.add('hidden');
        document.getElementById('userForm').reset();
    }
    
    function closeRoleModal() {
        document.getElementById('roleModal').classList.add('hidden');
        currentUserId = null;
    }
    
    // User form submission
    document.getElementById('userForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const form = e.target;
        const formData = new FormData(form);
        formData.append('action', 'create');
        
        // Client-side validation
        const password = formData.get('password');
        const confirmPassword = formData.get('confirm_password');
        
        if (password !== confirmPassword) {
            alert('Error: Passwords do not match');
            return;
        }
        
        if (password.length < 8) {
            alert('Error: Password must be at least 8 characters long');
            return;
        }
        
        const submitBtn = form.querySelector('button[type="submit"]');
        const originalText = submitBtn.textContent;
        submitBtn.disabled = true;
        submitBtn.textContent = 'Creating...';
        
        try {
            const response = await fetch('user-management.php', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            if (result.success) {
                alert('User created successfully!');
                location.reload();
            } else {
                alert('Error: ' + result.message);
            }
        } catch (error) {
            alert('Network error. Please try again.');
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = originalText;
        }
    });
    
    // Toggle user status
    async function toggleStatus(userId, isActive) {
        if (!confirm(`Are you sure you want to ${isActive ? 'deactivate' : 'activate'} this user?`)) {
            return;
        }
        
        const formData = new FormData();
        formData.append('action', 'update_status');
        formData.append('user_id', userId);
        formData.append('is_active', !isActive);
        
        try {
            const response = await fetch('user-management.php', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            if (result.success) {
                location.reload();
            } else {
                alert('Error: ' + result.message);
            }
        } catch (error) {
            alert('Network error. Please try again.');
        }
    }
    
    // Assign role
    function assignRole(userId) {
        currentUserId = userId;
        document.getElementById('roleModal').classList.remove('hidden');
    }
    
    async function saveRoleAssignment() {
        if (!currentUserId) return;
        
        const roleSelect = document.getElementById('roleSelect');
        const roleId = roleSelect.value;
        
        if (!roleId) {
            alert('Please select a role');
            return;
        }
        
        const formData = new FormData();
        formData.append('action', 'assign_role');
        formData.append('user_id', currentUserId);
        formData.append('role_id', roleId);
        
        try {
            const response = await fetch('user-management.php', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            if (result.success) {
                alert('Role assigned successfully');
                location.reload();
            } else {
                alert('Error: ' + result.message);
            }
        } catch (error) {
            alert('Network error. Please try again.');
        }
    }
    
    // Search and filter
    document.getElementById('searchUser').addEventListener('input', function(e) {
        const searchTerm = e.target.value.toLowerCase();
        const rows = document.querySelectorAll('#usersTable tr');
        
        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            row.style.display = text.includes(searchTerm) ? '' : 'none';
        });
    });
    
    document.getElementById('roleFilter').addEventListener('change', function(e) {
        filterUsers();
    });
    
    document.getElementById('statusFilter').addEventListener('change', function(e) {
        filterUsers();
    });
    
    function filterUsers() {
        const roleFilter = document.getElementById('roleFilter').value;
        const statusFilter = document.getElementById('statusFilter').value;
        const rows = document.querySelectorAll('#usersTable tr');
        
        rows.forEach(row => {
            let show = true;
            
            if (roleFilter) {
                const rolesCell = row.querySelector('td:nth-child(3)');
                if (rolesCell && !rolesCell.textContent.toLowerCase().includes(roleFilter.toLowerCase())) {
                    show = false;
                }
            }
            
            if (statusFilter) {
                const statusCell = row.querySelector('td:nth-child(4) span');
                if (statusCell) {
                    const isActive = statusCell.textContent.toLowerCase() === 'active';
                    if ((statusFilter === 'active' && !isActive) || (statusFilter === 'inactive' && isActive)) {
                        show = false;
                    }
                }
            }
            
            row.style.display = show ? '' : 'none';
        });
    }
    </script>
</body>
</html>