<?php
namespace SSD\Auth;

use SSD\Config\Database;
use PDO;

class Auth {
    private $db;
    private $session;
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
        $this->session = new Session();
    }
    
    public function login($username, $password, $remember = false) {
        // Validate inputs
        $this->validateUsername($username);
        $this->validatePassword($password);
        
        try {
            $this->db->beginTransaction();
            
            // Check if user exists and is not locked
            $stmt = $this->db->prepare("
                SELECT user_id, password_hash, is_active, is_locked, login_attempts, 
                       locked_until, must_change_password, two_factor_enabled
                FROM users 
                WHERE username = ? AND deleted_at IS NULL
                FOR UPDATE
            ");
            
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            
            if (!$user) {
                $this->logFailedAttempt($username, 'User not found');
                $this->db->commit();
                throw new \Exception('Invalid credentials');
            }
            
            // Check account status
            if (!$user['is_active']) {
                $this->db->commit();
                throw new \Exception('Account is inactive');
            }
            
            if ($user['is_locked']) {
                if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
                    $this->db->commit();
                    throw new \Exception('Account is temporarily locked');
                }
            }
            
            // Verify password
            if (!password_verify($password, $user['password_hash'])) {
                $this->handleFailedLogin($user['user_id'], $user['login_attempts']);
                $this->db->commit();
                throw new \Exception('Invalid credentials');
            }
            
            // Successful login
            $this->handleSuccessfulLogin($user['user_id']);
            
            // Get user data with roles
            $userData = $this->getUserWithRoles($user['user_id']);
            
            // Set session
            $this->session->set('user', $userData);
            $this->session->set('logged_in', true);
            $this->session->set('last_activity', time());
            
            // Set remember me cookie
            if ($remember) {
                $this->setRememberMeToken($user['user_id']);
            }
            
            // Log success
            $this->logLogin($user['user_id'], 'SUCCESS');
            
            $this->db->commit();
            
            return [
                'success' => true,
                'user' => $userData,
                'requires_password_change' => $user['must_change_password'],
                'requires_2fa' => $user['two_factor_enabled']
            ];
            
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }
    
    public function logout() {
        $userId = $this->session->get('user')['user_id'] ?? null;
        
        if ($userId) {
            $this->logLogout($userId);
        }
        
        $this->session->destroy();
        
        // Clear remember me cookie
        if (isset($_COOKIE['remember_token'])) {
            setcookie('remember_token', '', time() - 3600, '/', '', true, true);
        }
        
        // Redirect to public/index.php
        header('Location: public/index.php');
        exit;
    }
    
    public function register($data) {
        $this->validateRegistration($data);
        
        try {
            $this->db->beginTransaction();
            
            // Check if username/email exists
            $stmt = $this->db->prepare("
                SELECT user_id FROM users 
                WHERE username = ? OR email = ? 
                AND deleted_at IS NULL
            ");
            $stmt->execute([$data['username'], $data['email']]);
            
            if ($stmt->fetch()) {
                throw new \Exception('Username or email already exists');
            }
            
            // Validate domain for non-system accounts
            if (!preg_match('/@ssd\.ma$/i', $data['email'])) {
                throw new \Exception('Only @ssd.ma email addresses are allowed');
            }
            
            // Hash password
            $passwordHash = password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 12]);
            
            // Insert user
            $stmt = $this->db->prepare("
                INSERT INTO users (
                    username, email, password_hash, first_name, last_name,
                    phone, department, job_title, is_verified, must_change_password
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, FALSE, TRUE)
            ");
            
            $stmt->execute([
                $data['username'],
                $data['email'],
                $passwordHash,
                $data['first_name'],
                $data['last_name'],
                $data['phone'] ?? null,
                $data['department'] ?? null,
                $data['job_title'] ?? null
            ]);
            
            $userId = $this->db->lastInsertId();
            
            // Assign default role (Viewer)
            $stmt = $this->db->prepare("
                INSERT INTO user_roles (user_id, role_id, is_primary, assigned_by)
                SELECT ?, role_id, TRUE, 1 
                FROM roles 
                WHERE role_code = 'viewer'
            ");
            $stmt->execute([$userId]);
            
            // Send verification email
            $this->sendVerificationEmail($userId, $data['email']);
            
            // Log registration
            $this->logRegistration($userId);
            
            $this->db->commit();
            
            return [
                'success' => true,
                'user_id' => $userId,
                'message' => 'Registration successful. Please check your email for verification.'
            ];
            
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }
    
    public function forgotPassword($email) {
        $this->validateEmail($email);
        
        try {
            $stmt = $this->db->prepare("
                SELECT user_id FROM users 
                WHERE email = ? AND is_active = TRUE 
                AND deleted_at IS NULL
            ");
            $stmt->execute([$email]);
            
            if ($user = $stmt->fetch()) {
                // Generate reset token
                $token = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
                
                $stmt = $this->db->prepare("
                    UPDATE users 
                    SET password_reset_token = ?, 
                        password_reset_expires = ?
                    WHERE user_id = ?
                ");
                $stmt->execute([$token, $expires, $user['user_id']]);
                
                // Send reset email
                $this->sendPasswordResetEmail($email, $token);
                
                // Log password reset request
                $this->logPasswordResetRequest($user['user_id']);
            }
            
            // Always return success (security by obscurity)
            return [
                'success' => true,
                'message' => 'If your email exists in our system, you will receive a password reset link.'
            ];
            
        } catch (\Exception $e) {
            throw new \Exception('Unable to process password reset request');
        }
    }
    
    public function resetPassword($token, $newPassword) {
        $this->validatePassword($newPassword);
        
        try {
            $this->db->beginTransaction();
            
            $stmt = $this->db->prepare("
                SELECT user_id FROM users 
                WHERE password_reset_token = ? 
                AND password_reset_expires > NOW()
                AND is_active = TRUE
                FOR UPDATE
            ");
            $stmt->execute([$token]);
            
            if (!$user = $stmt->fetch()) {
                throw new \Exception('Invalid or expired reset token');
            }
            
            // Update password
            $passwordHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
            
            $stmt = $this->db->prepare("
                UPDATE users 
                SET password_hash = ?,
                    password_reset_token = NULL,
                    password_reset_expires = NULL,
                    must_change_password = TRUE,
                    last_password_change = NOW()
                WHERE user_id = ?
            ");
            $stmt->execute([$passwordHash, $user['user_id']]);
            
            // Invalidate all sessions
            $this->invalidateUserSessions($user['user_id']);
            
            // Log password reset
            $this->logPasswordReset($user['user_id']);
            
            $this->db->commit();
            
            return [
                'success' => true,
                'message' => 'Password has been reset successfully. Please login with your new password.'
            ];
            
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }
    
    public function changePassword($userId, $currentPassword, $newPassword) {
        $this->validatePassword($newPassword);
        
        try {
            $this->db->beginTransaction();
            
            // Verify current password
            $stmt = $this->db->prepare("
                SELECT password_hash FROM users 
                WHERE user_id = ? 
                FOR UPDATE
            ");
            $stmt->execute([$userId]);
            
            if (!$user = $stmt->fetch()) {
                throw new \Exception('User not found');
            }
            
            if (!password_verify($currentPassword, $user['password_hash'])) {
                throw new \Exception('Current password is incorrect');
            }
            
            // Check if new password is same as old
            if (password_verify($newPassword, $user['password_hash'])) {
                throw new \Exception('New password must be different from current password');
            }
            
            // Update password
            $passwordHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
            
            $stmt = $this->db->prepare("
                UPDATE users 
                SET password_hash = ?,
                    must_change_password = FALSE,
                    last_password_change = NOW(),
                    password_reset_token = NULL,
                    password_reset_expires = NULL
                WHERE user_id = ?
            ");
            $stmt->execute([$passwordHash, $userId]);
            
            // Log password change
            $this->logPasswordChange($userId);
            
            $this->db->commit();
            
            return [
                'success' => true,
                'message' => 'Password changed successfully'
            ];
            
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            throw $e;
        }
    }
    
    public function isLoggedIn() {
        if (!$this->session->get('logged_in')) {
            return false;
        }
        
        // Check session timeout (30 minutes)
        $lastActivity = $this->session->get('last_activity');
        if (time() - $lastActivity > 1800) {
            $this->logout();
            return false;
        }
        
        // Update last activity
        $this->session->set('last_activity', time());
        
        return true;
    }
    
    public function hasPermission($permissionCode, $action = 'READ') {
        if (!$this->isLoggedIn()) {
            return false;
        }
        
        $user = $this->session->get('user');
        
        // Super admin has all permissions
        if (isset($user['role_level']) && $user['role_level'] >= 100) {
            return true;
        }
        
        try {
            $stmt = $this->db->prepare("
                SELECT 
                    CASE ?
                        WHEN 'CREATE' THEN rp.can_create
                        WHEN 'READ' THEN rp.can_read
                        WHEN 'UPDATE' THEN rp.can_update
                        WHEN 'DELETE' THEN rp.can_delete
                        WHEN 'APPROVE' THEN rp.can_approve
                        WHEN 'EXPORT' THEN rp.can_export
                        WHEN 'IMPORT' THEN rp.can_import
                        ELSE FALSE
                    END AS has_permission
                FROM user_roles ur
                JOIN role_permissions rp ON ur.role_id = rp.role_id
                JOIN permissions p ON rp.permission_id = p.permission_id
                WHERE ur.user_id = ?
                AND ur.is_primary = TRUE
                AND p.permission_code = ?
                LIMIT 1
            ");
            
            $stmt->execute([$action, $user['user_id'], $permissionCode]);
            
            if ($result = $stmt->fetch()) {
                return (bool)$result['has_permission'];
            }
            
            return false;
            
        } catch (\Exception $e) {
            error_log("Permission check failed: " . $e->getMessage());
            return false;
        }
    }
    
    private function getUserWithRoles($userId) {
        $stmt = $this->db->prepare("
            SELECT 
                u.user_id, u.uuid, u.username, u.email, u.display_name,
                u.avatar_url, u.department, u.job_title,
                r.role_id, r.role_code, r.role_name, r.role_level,
                r.color_hex, r.icon_class
            FROM users u
            LEFT JOIN user_roles ur ON u.user_id = ur.user_id AND ur.is_primary = TRUE
            LEFT JOIN roles r ON ur.role_id = r.role_id
            WHERE u.user_id = ?
            AND u.deleted_at IS NULL
        ");
        $stmt->execute([$userId]);
        
        return $stmt->fetch();
    }
    
    private function handleFailedLogin($userId, $currentAttempts) {
        $newAttempts = $currentAttempts + 1;
        $isLocked = $newAttempts >= 5;
        $lockedUntil = $isLocked ? date('Y-m-d H:i:s', strtotime('+30 minutes')) : null;
        
        $stmt = $this->db->prepare("
            UPDATE users 
            SET login_attempts = ?,
                is_locked = ?,
                locked_until = ?
            WHERE user_id = ?
        ");
        $stmt->execute([$newAttempts, $isLocked, $lockedUntil, $userId]);
        
        $this->logFailedAttempt($userId, 'Invalid password');
    }
    
    private function handleSuccessfulLogin($userId) {
        $stmt = $this->db->prepare("
            UPDATE users 
            SET login_attempts = 0,
                is_locked = FALSE,
                locked_until = NULL,
                last_login = NOW(),
                last_activity = NOW()
            WHERE user_id = ?
        ");
        $stmt->execute([$userId]);
    }
    
    private function setRememberMeToken($userId) {
        $token = bin2hex(random_bytes(32));
        $selector = bin2hex(random_bytes(16));
        
        $hashedToken = hash('sha256', $token);
        $expires = time() + (86400 * 30); // 30 days
        
        // Store in database
        $stmt = $this->db->prepare("
            INSERT INTO remember_tokens (user_id, selector, hashed_token, expires_at)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $selector, $hashedToken, date('Y-m-d H:i:s', $expires)]);
        
        // Set cookie
        setcookie('remember_token', $selector . ':' . $token, $expires, '/', '', true, true);
    }
    
    private function invalidateUserSessions($userId) {
        // Delete all sessions
        $stmt = $this->db->prepare("DELETE FROM user_sessions WHERE user_id = ?");
        $stmt->execute([$userId]);
        
        // Delete remember tokens
        $stmt = $this->db->prepare("DELETE FROM remember_tokens WHERE user_id = ?");
        $stmt->execute([$userId]);
    }
    
    private function logLogin($userId, $status) {
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (user_id, action, entity_type, entity_id, status, user_ip, user_agent)
            VALUES (?, ?, 'USER', ?, ?, ?, ?)
        ");
        $stmt->execute([
            $userId,
            'LOGIN_' . $status,
            $userId,
            $status,
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);
    }
    
    private function logFailedAttempt($identifier, $reason) {
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (action, entity_type, status, error_message, user_ip, user_agent)
            VALUES ('LOGIN_FAILED', 'USER', 'FAILED', ?, ?, ?)
        ");
        $stmt->execute([
            $reason,
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);
    }
    
    private function logLogout($userId) {
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (user_id, action, entity_type, entity_id, user_ip)
            VALUES (?, 'LOGOUT', 'USER', ?, ?)
        ");
        $stmt->execute([$userId, $userId, $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
    }
    
    private function logRegistration($userId) {
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (user_id, action, entity_type, entity_id, user_ip)
            VALUES (?, 'REGISTER', 'USER', ?, ?)
        ");
        $stmt->execute([$userId, $userId, $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
    }
    
    private function logPasswordResetRequest($userId) {
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (user_id, action, entity_type, entity_id, user_ip)
            VALUES (?, 'PASSWORD_RESET_REQUEST', 'USER', ?, ?)
        ");
        $stmt->execute([$userId, $userId, $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
    }
    
    private function logPasswordReset($userId) {
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (user_id, action, entity_type, entity_id, user_ip)
            VALUES (?, 'PASSWORD_RESET', 'USER', ?, ?)
        ");
        $stmt->execute([$userId, $userId, $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
    }
    
    private function logPasswordChange($userId) {
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (user_id, action, entity_type, entity_id, user_ip)
            VALUES (?, 'PASSWORD_CHANGE', 'USER', ?, ?)
        ");
        $stmt->execute([$userId, $userId, $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
    }
    
    private function sendVerificationEmail($userId, $email) {
        // In production, implement email sending
        $token = bin2hex(random_bytes(32));
        $verificationLink = "https://yourdomain.com/verify?token=$token";
        
        // Store verification token in database
        $stmt = $this->db->prepare("
            UPDATE users 
            SET verification_token = ? 
            WHERE user_id = ?
        ");
        $stmt->execute([$token, $userId]);
        
        // Send email (implement with PHPMailer or similar)
        // mail($email, 'Verify Your Account', "Click here to verify: $verificationLink");
    }
    
    private function sendPasswordResetEmail($email, $token) {
        $resetLink = "https://yourdomain.com/reset-password?token=$token";
        
        // Send email (implement with PHPMailer or similar)
        // mail($email, 'Password Reset Request', "Click here to reset: $resetLink");
    }
    
    // Validation methods
    private function validateUsername($username) {
        if (empty($username) || strlen($username) < 3) {
            throw new \Exception('Username must be at least 3 characters long');
        }
        
        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $username)) {
            throw new \Exception('Username can only contain letters, numbers, dots, dashes and underscores');
        }
    }
    
    private function validatePassword($password) {
        if (empty($password) || strlen($password) < 8) {
            throw new \Exception('Password must be at least 8 characters long');
        }
        
        if (!preg_match('/[A-Z]/', $password) || 
            !preg_match('/[a-z]/', $password) || 
            !preg_match('/[0-9]/', $password)) {
            throw new \Exception('Password must contain at least one uppercase letter, one lowercase letter and one number');
        }
    }
    
    private function validateEmail($email) {
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \Exception('Invalid email address');
        }
    }
    
    private function validateRegistration($data) {
        $this->validateUsername($data['username']);
        $this->validateEmail($data['email']);
        $this->validatePassword($data['password']);
        
        if (empty($data['first_name']) || empty($data['last_name'])) {
            throw new \Exception('First name and last name are required');
        }
    }
}

class Session {
    public function __construct() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }
    
    public function set($key, $value) {
        $_SESSION[$key] = $value;
    }
    
    public function get($key, $default = null) {
        return $_SESSION[$key] ?? $default;
    }
    
    public function destroy() {
        session_destroy();
    }
}