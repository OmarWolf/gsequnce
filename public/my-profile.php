<?php
// public/my-profile.php
session_start();
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Auth.php';

use SSD\Config\Auth;
use SSD\Config\Database;

/*$auth = new Auth();
if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}*/

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];

// Get user data
$stmt = $db->prepare("
    SELECT u.*, 
           r.name as primary_role,
           r.code as role_code,
           r.level as role_level
    FROM users u
    LEFT JOIN user_roles ur ON u.id = ur.user_id AND ur.is_primary = TRUE
    LEFT JOIN roles r ON ur.role_id = r.id
    WHERE u.id = ?
");
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    header('Location: public/logout.php');
    exit;
}

// Get user's permissions
$permissions = $db->prepare("
    SELECT p.permission_code, p.permission_name, p.category,
           rp.can_create, rp.can_read, rp.can_update, rp.can_delete, rp.can_approve
    FROM user_roles ur
    JOIN roles r ON ur.role_id = r.id
    JOIN role_permissions rp ON r.id = rp.role_id
    JOIN permissions p ON rp.permission_id = p.permission_id
    WHERE ur.user_id = ?
    ORDER BY p.category, p.permission_name
");
$permissions->execute([$userId]);

// Handle profile updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $response = ['success' => false, 'message' => ''];
    
    try {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'update_profile') {
            $stmt = $db->prepare("
                UPDATE users 
                SET first_name = ?, last_name = ?, phone = ?, 
                    department = ?, job_title = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([
                $_POST['first_name'],
                $_POST['last_name'],
                $_POST['phone'] ?? '',
                $_POST['department'] ?? '',
                $_POST['job_title'] ?? '',
                $userId
            ]);
            
            // Update session
            $_SESSION['user_name'] = $_POST['first_name'] . ' ' . $_POST['last_name'];
            
            $response = ['success' => true, 'message' => 'Profile updated successfully'];
        }
        elseif ($action === 'change_password') {
            // Verify current password
            $stmt = $db->prepare("SELECT password_hash FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $currentHash = $stmt->fetch()['password_hash'];
            
            if (!password_verify($_POST['current_password'], $currentHash)) {
                throw new Exception('Current password is incorrect');
            }
            
            if ($_POST['new_password'] !== $_POST['confirm_password']) {
                throw new Exception('New passwords do not match');
            }
            
            if (strlen($_POST['new_password']) < 8) {
                throw new Exception('Password must be at least 8 characters');
            }
            
            $newHash = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET password_hash = ?, must_change_password = FALSE WHERE id = ?");
            $stmt->execute([$newHash, $userId]);
            
            $response = ['success' => true, 'message' => 'Password changed successfully'];
        }
    } catch (Exception $e) {
        $response = ['success' => false, 'message' => $e->getMessage()];
    }
    
    echo json_encode($response);
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - SSD Enterprise</title>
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
                <h1 class="text-2xl font-bold text-gray-900">My Profile</h1>
                <p class="text-gray-600 mt-1">Manage your account and preferences</p>
            </div>
        </div>
        
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Profile Card -->
            <div class="lg:col-span-1">
                <div class="bg-white rounded-xl shadow">
                    <div class="p-6">
                        <div class="flex flex-col items-center">
                            <div class="h-32 w-32 bg-blue-500 rounded-full flex items-center justify-center text-white text-4xl mb-4">
                                <?= strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1)) ?>
                            </div>
                            <h2 class="text-xl font-bold text-gray-900"><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></h2>
                            <p class="text-gray-600">@<?= htmlspecialchars($user['username']) ?></p>
                            
                            <div class="mt-4">
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-blue-100 text-blue-800">
                                    <i class="fas fa-user-tag mr-1"></i>
                                    <?= htmlspecialchars($user['primary_role'] ?? 'No Role') ?>
                                </span>
                            </div>
                        </div>
                        
                        <div class="mt-6 space-y-4">
                            <div class="flex items-center">
                                <i class="fas fa-envelope text-gray-400 w-5"></i>
                                <span class="ml-3 text-gray-700"><?= htmlspecialchars($user['email']) ?></span>
                            </div>
                            <div class="flex items-center">
                                <i class="fas fa-phone text-gray-400 w-5"></i>
                                <span class="ml-3 text-gray-700"><?= htmlspecialchars($user['phone'] ?? 'Not provided') ?></span>
                            </div>
                            <div class="flex items-center">
                                <i class="fas fa-briefcase text-gray-400 w-5"></i>
                                <span class="ml-3 text-gray-700"><?= htmlspecialchars($user['job_title'] ?? 'Not specified') ?></span>
                            </div>
                            <div class="flex items-center">
                                <i class="fas fa-building text-gray-400 w-5"></i>
                                <span class="ml-3 text-gray-700"><?= htmlspecialchars($user['department'] ?? 'Not specified') ?></span>
                            </div>
                        </div>
                        
                        <div class="mt-6 pt-6 border-t">
                            <h4 class="font-medium text-gray-900 mb-2">Account Information</h4>
                            <div class="space-y-2 text-sm text-gray-600">
                                <div class="flex justify-between">
                                    <span>Member since:</span>
                                    <span class="font-medium"><?= date('d/m/Y', strtotime($user['created_at'])) ?></span>
                                </div>
                                <div class="flex justify-between">
                                    <span>Last login:</span>
                                    <span class="font-medium"><?= $user['last_login'] ? date('d/m/Y H:i', strtotime($user['last_login'])) : 'Never' ?></span>
                                </div>
                                <div class="flex justify-between">
                                    <span>Account status:</span>
                                    <span class="font-medium <?= $user['is_active'] ? 'text-green-600' : 'text-red-600' ?>">
                                        <?= $user['is_active'] ? 'Active' : 'Inactive' ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Main Content -->
            <div class="lg:col-span-2">
                <!-- Profile Settings -->
                <div class="bg-white rounded-xl shadow mb-6">
                    <div class="p-6 border-b">
                        <h3 class="text-lg font-semibold text-gray-900">Profile Settings</h3>
                    </div>
                    <div class="p-6">
                        <form id="profileForm" class="space-y-6">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">First Name</label>
                                    <input type="text" name="first_name" required
                                           value="<?= htmlspecialchars($user['first_name']) ?>"
                                           class="w-full border-gray-300 rounded-lg">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Last Name</label>
                                    <input type="text" name="last_name" required
                                           value="<?= htmlspecialchars($user['last_name']) ?>"
                                           class="w-full border-gray-300 rounded-lg">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Username</label>
                                    <input type="text" value="<?= htmlspecialchars($user['username']) ?>"
                                           class="w-full border-gray-300 rounded-lg bg-gray-50" disabled>
                                    <p class="text-xs text-gray-500 mt-1">Username cannot be changed</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Email</label>
                                    <input type="email" value="<?= htmlspecialchars($user['email']) ?>"
                                           class="w-full border-gray-300 rounded-lg bg-gray-50" disabled>
                                    <p class="text-xs text-gray-500 mt-1">Email cannot be changed</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Phone</label>
                                    <input type="tel" name="phone"
                                           value="<?= htmlspecialchars($user['phone'] ?? '') ?>"
                                           class="w-full border-gray-300 rounded-lg">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Department</label>
                                    <input type="text" name="department"
                                           value="<?= htmlspecialchars($user['department'] ?? '') ?>"
                                           class="w-full border-gray-300 rounded-lg">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Job Title</label>
                                    <input type="text" name="job_title"
                                           value="<?= htmlspecialchars($user['job_title'] ?? '') ?>"
                                           class="w-full border-gray-300 rounded-lg">
                                </div>
                            </div>
                            
                            <div class="flex justify-end">
                                <button type="button" onclick="updateProfile()" 
                                        class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                    Update Profile
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Change Password -->
                <div class="bg-white rounded-xl shadow mb-6">
                    <div class="p-6 border-b">
                        <h3 class="text-lg font-semibold text-gray-900">Change Password</h3>
                    </div>
                    <div class="p-6">
                        <form id="passwordForm" class="space-y-6">
                            <div class="space-y-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Current Password</label>
                                    <input type="password" name="current_password" required
                                           class="w-full border-gray-300 rounded-lg">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">New Password</label>
                                    <input type="password" name="new_password" required
                                           class="w-full border-gray-300 rounded-lg">
                                    <p class="text-xs text-gray-500 mt-1">Minimum 8 characters with letters and numbers</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Confirm New Password</label>
                                    <input type="password" name="confirm_password" required
                                           class="w-full border-gray-300 rounded-lg">
                                </div>
                            </div>
                            
                            <div class="flex justify-end">
                                <button type="button" onclick="changePassword()" 
                                        class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                    Change Password
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Permissions -->
                <?php if ($permissions->rowCount() > 0): ?>
                <div class="bg-white rounded-xl shadow">
                    <div class="p-6 border-b">
                        <h3 class="text-lg font-semibold text-gray-900">My Permissions</h3>
                        <p class="text-gray-600 text-sm">Based on your role: <?= htmlspecialchars($user['primary_role']) ?></p>
                    </div>
                    <div class="p-6">
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Category</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Permission</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Create</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Read</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Update</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Delete</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Approve</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php while ($perm = $permissions->fetch()): ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            <?= htmlspecialchars($perm['category']) ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($perm['permission_name']) ?></div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($perm['permission_code']) ?></div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $perm['can_create'] ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' ?>">
                                                <?= $perm['can_create'] ? 'Yes' : 'No' ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $perm['can_read'] ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' ?>">
                                                <?= $perm['can_read'] ? 'Yes' : 'No' ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $perm['can_update'] ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' ?>">
                                                <?= $perm['can_update'] ? 'Yes' : 'No' ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $perm['can_delete'] ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' ?>">
                                                <?= $perm['can_delete'] ? 'Yes' : 'No' ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $perm['can_approve'] ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' ?>">
                                                <?= $perm['can_approve'] ? 'Yes' : 'No' ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
    async function updateProfile() {
        const form = document.getElementById('profileForm');
        const formData = new FormData(form);
        formData.append('action', 'update_profile');
        
        const response = await fetch('public/my-profile.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        if (result.success) {
            alert(result.message);
            location.reload();
        } else {
            alert('Error: ' + result.message);
        }
    }
    
    async function changePassword() {
        const form = document.getElementById('passwordForm');
        const formData = new FormData(form);
        formData.append('action', 'change_password');
        
        const response = await fetch('public/my-profile.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        if (result.success) {
            alert(result.message);
            form.reset();
        } else {
            alert('Error: ' + result.message);
        }
    }
    </script>
</body>
</html>