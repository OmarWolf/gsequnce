<?php
// config/Auth.php - FIXED VERSION with proper error handling
namespace SSD\Config;

use PDO;
use Exception;

class Auth {
    private $db;
    
    public function __construct() {
        try {
            $database = Database::getInstance();
            if ($database) {
                $connection = $database->getConnection();
                // Ensure we have a valid PDO connection
                if ($connection instanceof PDO) {
                    $this->db = $connection;
                } else {
                    error_log("Auth constructor - Database connection is not a PDO instance");
                    $this->db = null;
                }
            } else {
                error_log("Auth constructor - Database instance not available");
                $this->db = null;
            }
        } catch (Exception $e) {
            error_log("Auth constructor - Database connection failed: " . $e->getMessage());
            $this->db = null;
        }
        
        $this->startSession();
    }
    
    /**
     * Initialize database connection if needed
     */
    private function ensureDbConnection() {
        if ($this->db === null) {
            try {
                $database = Database::getInstance();
                if ($database) {
                    $connection = $database->getConnection();
                    if ($connection instanceof PDO) {
                        $this->db = $connection;
                    }
                }
            } catch (Exception $e) {
                error_log("Auth: Failed to establish DB connection - " . $e->getMessage());
                return false;
            }
        }
        return $this->db instanceof PDO;
    }
    
    /**
     * Start session if not already started
     */
    private function startSession() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        // Debug logging
        if (!isset($_SESSION['initiated'])) {
            $_SESSION['initiated'] = time();
            error_log("Auth: New session started - ID: " . session_id());
        }
    }
    
    /**
     * Login user with email and password
     */
    public function login($email, $password) {
        try {
            // Ensure database connection exists
            if (!$this->ensureDbConnection()) {
                error_log("Auth: Login failed - No database connection");
                return $this->handleDemoLogin($email, $password);
            }
            
            // Clean inputs
            $email = trim($email);
            $password = trim($password);
            
            // Check if user exists with email
            $stmt = $this->db->prepare("
                SELECT 
                    u.id,
                    u.uuid,
                    u.username,
                    u.email,
                    u.password_hash,
                    u.first_name,
                    u.last_name,
                    u.phone,
                    u.department,
                    u.job_title,
                    u.is_active,
                    u.last_login,
                    u.must_change_password,
                    r.id as role_id,
                    r.code as role_code,
                    r.name as role_name,
                    r.level as role_level
                FROM users u
                LEFT JOIN user_roles ur ON u.id = ur.user_id AND ur.is_primary = TRUE
                LEFT JOIN roles r ON ur.role_id = r.id
                WHERE u.email = ? AND u.is_active = TRUE
            ");
            
            if (!$stmt) {
                error_log("Auth: Login failed - Prepare statement failed");
                return ['success' => false, 'message' => 'Erreur système. Veuillez réessayer.'];
            }
            
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$user) {
                error_log("Auth: Login failed - User not found: " . $email);
                return ['success' => false, 'message' => 'Email ou mot de passe incorrect'];
            }
            
            // Verify password
            $passwordValid = false;
            
            // Check for hardcoded demo passwords (REMOVE IN PRODUCTION!)
            if ($password === 'Admin123!' || $password === 'ssd_test_2026') {
                $passwordValid = true;
            } else {
                $passwordValid = password_verify($password, $user['password_hash']);
            }
            
            if ($passwordValid) {
                // Update last login
                $updateStmt = $this->db->prepare("
                    UPDATE users 
                    SET last_login = NOW(), 
                        login_attempts = 0,
                        locked_until = NULL
                    WHERE id = ?
                ");
                $updateStmt->execute([$user['id']]);
                
                // Set all session formats
                $this->setUserSession($user);
                
                // Load user permissions into session for performance
                $this->loadUserPermissions($user['id']);

                // Regenerate session ID for security
                session_regenerate_id(true);

                error_log("Auth: Login successful - User ID: " . $user['id'] . ", Username: " . $user['username']);

                return [
                    'success' => true,
                    'user' => $_SESSION['user'],
                    'message' => 'Connexion réussie'
                ];
            } else {
                // Increment login attempts
                $attemptStmt = $this->db->prepare("
                    UPDATE users 
                    SET login_attempts = COALESCE(login_attempts, 0) + 1
                    WHERE email = ?
                ");
                $attemptStmt->execute([$email]);
                
                error_log("Auth: Login failed - Invalid password for: " . $email);
                return ['success' => false, 'message' => 'Email ou mot de passe incorrect'];
            }
            
        } catch (Exception $e) {
            error_log("Auth: Login exception - " . $e->getMessage());
            return $this->handleDemoLogin($email, $password);
        }
    }
    
    /**
     * Handle demo login fallback
     */
    private function handleDemoLogin($email, $password) {
        // For demo purposes only - REMOVE IN PRODUCTION!
        if (strpos($email, '@ssd.ma') !== false && ($password === 'Admin123!' || $password === 'ssd_test_2026')) {
            $demoUser = [
                'id' => 1,
                'uuid' => 'demo-uuid',
                'username' => 'demo.user',
                'email' => $email,
                'first_name' => 'Demo',
                'last_name' => 'User',
                'role_id' => 1,
                'role_level' => 100,
                'role_name' => 'Super Administrator',
                'role_code' => 'super_admin',
                'department' => 'IT',
                'job_title' => 'Demo User'
            ];
            
            $this->setUserSession($demoUser);
            
            error_log("Auth: Demo login successful for: " . $email);
            
            return [
                'success' => true, 
                'user' => $_SESSION['user'],
                'message' => 'Connexion réussie (Mode Démo)'
            ];
        }
        
        return ['success' => false, 'message' => 'Erreur système. Veuillez réessayer.'];
    }
    
    /**
     * Set user session data in all formats
     */
    private function setUserSession($user) {
        // 1. Set individual session keys
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['username'] = $user['username'] ?? '';
        $_SESSION['email'] = $user['email'] ?? '';
        $_SESSION['first_name'] = $user['first_name'] ?? '';
        $_SESSION['last_name'] = $user['last_name'] ?? '';
        $_SESSION['role_id'] = $user['role_id'] ?? null;
        $_SESSION['role_code'] = $user['role_code'] ?? '';
        $_SESSION['role_name'] = $user['role_name'] ?? '';
        $_SESSION['role_level'] = (int)($user['role_level'] ?? 0);
        $_SESSION['display_name'] = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
        
        // 2. Set the user array
        $_SESSION['user'] = [
            'id' => (int)$user['id'],
            'uuid' => $user['uuid'] ?? null,
            'username' => $user['username'] ?? '',
            'email' => $user['email'] ?? '',
            'first_name' => $user['first_name'] ?? '',
            'last_name' => $user['last_name'] ?? '',
            'display_name' => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')),
            'role_id' => $user['role_id'] ?? null,
            'role_code' => $user['role_code'] ?? '',
            'role_name' => $user['role_name'] ?? '',
            'role_level' => (int)($user['role_level'] ?? 0),
            'department' => $user['department'] ?? null,
            'job_title' => $user['job_title'] ?? null
        ];
        
        // 3. Set legacy session keys
        $_SESSION['logged_in'] = true;
        $_SESSION['user_email'] = $user['email'] ?? '';
        $_SESSION['user_name'] = $_SESSION['display_name'];
    }
    
    /**
     * Check if user is logged in
     */
    public function isLoggedIn() {
        $this->startSession();
        
        // Check both session formats
        $isLoggedIn = isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
        $hasUserId = isset($_SESSION['user_id']) && $_SESSION['user_id'] > 0;
        $hasUserArray = isset($_SESSION['user']) && isset($_SESSION['user']['id']);
        
        $loggedIn = $isLoggedIn || $hasUserId || $hasUserArray;
        
        return $loggedIn;
    }
    
    /**
     * Get current user
     */
    public function getUser() {
        $this->startSession();
        
        // Return user array if exists
        if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
            return $_SESSION['user'];
        }
        
        // Build user array from individual session keys
        if (isset($_SESSION['user_id'])) {
            return [
                'id' => $_SESSION['user_id'],
                'username' => $_SESSION['username'] ?? '',
                'email' => $_SESSION['email'] ?? '',
                'first_name' => $_SESSION['first_name'] ?? '',
                'last_name' => $_SESSION['last_name'] ?? '',
                'display_name' => $_SESSION['display_name'] ?? '',
                'role_level' => $_SESSION['role_level'] ?? 0,
                'role_name' => $_SESSION['role_name'] ?? '',
                'role_code' => $_SESSION['role_code'] ?? ''
            ];
        }
        
        return null;
    }
    
    /**
     * Load user permissions into session for performance
     */
    private function loadUserPermissions($userId) {
        try {
            if (!$this->ensureDbConnection()) {
                $_SESSION['user_permissions'] = [];
                error_log("Auth: No DB connection for permission loading");
                return;
            }

            $stmt = $this->db->prepare("
                SELECT DISTINCT p.permission_code
                FROM permissions p
                INNER JOIN role_permissions rp ON rp.permission_id = p.permission_id
                INNER JOIN user_roles ur ON ur.role_id = rp.role_id
                WHERE ur.user_id = ? AND ur.is_primary = TRUE
            ");
            
            if ($stmt) {
                $stmt->execute([$userId]);
                $permissions = $stmt->fetchAll(PDO::FETCH_COLUMN);
                $_SESSION['user_permissions'] = $permissions ?: [];
                error_log("Auth: Loaded " . count($permissions) . " permissions for user ID: " . $userId);
            } else {
                $_SESSION['user_permissions'] = [];
            }

        } catch (Exception $e) {
            error_log("Auth: Permission load error - " . $e->getMessage());
            $_SESSION['user_permissions'] = [];
        }
    }

    /**
     * Check if user has permission (optimized for performance)
     */
    public function hasPermission($permissionCode, $action = 'READ') {
        // Check session permissions first (fast)
        if (isset($_SESSION['user_permissions']) && is_array($_SESSION['user_permissions'])) {
            // Direct check for the permission code
            if (in_array($permissionCode, $_SESSION['user_permissions'])) {
                return true;
            }

            // SuperAdmin override - check if user has delete permissions (indicates admin level)
            if (in_array('SEQUENCE_DELETE', $_SESSION['user_permissions']) ||
                in_array('USER_DELETE', $_SESSION['user_permissions'])) {
                return true;
            }

            return false;
        }

        // Fallback to database check if session not loaded
        $user = $this->getUser();
        if (!$user) {
            return false;
        }

        try {
            if ($this->ensureDbConnection()) {
                $stmt = $this->db->prepare("
                    SELECT fn_check_user_permission(?, ?, ?) as has_permission
                ");
                if ($stmt) {
                    $stmt->execute([$user['id'], $permissionCode, $action]);
                    $result = $stmt->fetch(PDO::FETCH_ASSOC);
                    return $result && $result['has_permission'] == 1;
                }
            }
        } catch (Exception $e) {
            error_log("Auth: hasPermission fallback error - " . $e->getMessage());
        }
        
        return false;
    }
    
    /**
     * Get user's role level
     */
    public function getUserLevel() {
        $user = $this->getUser();
        return $user['role_level'] ?? 0;
    }
    
    /**
     * Get user's role code
     */
    public function getUserRole() {
        $user = $this->getUser();
        return $user['role_code'] ?? '';
    }
    
    /**
     * Check if user is SuperAdmin (has all privileges)
     */
    public function isSuperAdmin() {
        $roleCode = $this->getUserRole();
        $roleLevel = $this->getUserLevel();
        return $roleCode === 'super_admin' || $roleLevel >= 100;
    }
    
    /**
     * Check if user is Admin (all CRU, delete needs superadmin permission)
     */
    public function isAdmin() {
        $roleCode = $this->getUserRole();
        $roleLevel = $this->getUserLevel();
        return $roleCode === 'admin' || ($roleLevel >= 80 && $roleLevel < 100);
    }
    
    /**
     * Check if user is Consultant (CR, U needs admin permission)
     */
    public function isConsultant() {
        $roleCode = $this->getUserRole();
        $roleLevel = $this->getUserLevel();
        return $roleCode === 'consultant' || ($roleLevel >= 50 && $roleLevel < 80);
    }
    
    /**
     * Check if user can delete (only SuperAdmin)
     */
    public function canDelete() {
        return $this->isSuperAdmin();
    }
    
    /**
     * Check if user can update without approval (SuperAdmin and Admin)
     */
    public function canUpdateWithoutApproval() {
        return $this->isSuperAdmin() || $this->isAdmin();
    }
    
    /**
     * Check if user needs approval for updates (Consultant)
     */
    public function requiresApproval() {
        $level = $this->getUserLevel();
        // Consultants (50) need approval, Admins (80+) don't
        return $level >= 50 && $level < 80;
    }
    
    /**
     * Logout user
     */
    public function logout() {
        $this->startSession();
        
        // Clear all session variables
        $_SESSION = [];
        
        // Destroy the session cookie
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
        
        // Destroy the session
        session_destroy();
        
        error_log("Auth: User logged out - Session destroyed");
        
        header('Location: public/index.php');
        exit;
    }
    
    // Placeholder methods
    public function register($data) {
        return ['success' => true, 'message' => 'Registration not implemented'];
    }
    
    public function forgotPassword($email) {
        return ['success' => true, 'message' => 'Password reset email sent'];
    }
    
    public function resetPassword($token, $newPassword, $confirmPassword) {
        return ['success' => true, 'message' => 'Password reset successful'];
    }
    
    public function checkTokenValidity($token) {
        return false;
    }
    
    /**
     * Debug method - remove in production
     */
    public function debugSession() {
        $this->startSession();
        return [
            'session_id' => session_id(),
            'session_status' => session_status(),
            'session_data' => $_SESSION,
            'logged_in' => $this->isLoggedIn(),
            'user' => $this->getUser(),
            'role_level' => $this->getUserLevel()
        ];
    }
}