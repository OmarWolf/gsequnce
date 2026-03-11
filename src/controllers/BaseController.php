<?php
/**
 * SSD Enterprise Base Controller
 * Version: 2.1.0
 */

namespace SSD\Controllers;

use PDO;
use Exception;

abstract class BaseController {
    
    protected $auth;
    protected $db;
    protected $userId;
    protected $userRole;
    protected $userPermissions = [];
    protected $pageTitle = '';
    protected $pageDescription = '';
    protected $pageData = [];
    
    public function __construct() {
        // Start session if not already started
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        // Load application config
        $this->loadConfig();
        
        // Initialize authentication
        $this->auth = new \SSD\Config\Auth();
        
        // Check authentication
        if (!$this->auth->isLoggedIn()) {
            $this->redirectToLogin();
        }
        
        // Refresh user data
        $this->refreshUserData();
        
        // Get database connection
        $this->db = \SSD\Config\Database::getInstance()->getConnection();
        
        // Set user ID
        $this->userId = $_SESSION['user_id'] ?? 0;
        $this->userRole = $_SESSION['user_role'] ?? '';
        
        // Load user permissions
        $this->loadUserPermissions();
        
        // Generate CSRF token if not exists
        $this->ensureCSRFToken();
        
        // Set security headers
        $this->setSecurityHeaders();
    }
    
    protected function loadConfig() {
        $configPath = ROOT_PATH . '/config/app.php';
        if (file_exists($configPath)) {
            require_once $configPath;
        }
    }
    
    protected function refreshUserData() {
        // Extend to refresh from database
    }
    
    protected function loadUserPermissions() {
        if (isset($_SESSION['user_permissions'])) {
            $this->userPermissions = $_SESSION['user_permissions'];
        }
    }
    
    protected function hasPermission($permission) {
        return $this->auth->hasPermission($permission);
    }
    
    protected function checkPermission($permission) {
        if (!$this->hasPermission($permission)) {
            $this->accessDenied();
        }
    }
    
    protected function redirectToLogin() {
        header('Location: ' . BASE_URL . '/public/index.php');
        exit;
    }
    
    protected function accessDenied() {
        http_response_code(403);
        include PUBLIC_PATH . '/403.php';
        exit;
    }
    
    protected function ensureCSRFToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }
    
    protected function validateCSRF() {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        
        if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            $this->jsonResponse(['error' => 'Invalid CSRF token'], 403);
        }
    }
    
    protected function setSecurityHeaders() {
        if (headers_sent()) return;
        
        header("X-Frame-Options: DENY");
        header("X-Content-Type-Options: nosniff");
        header("X-XSS-Protection: 1; mode=block");
    }
    
    protected function validateInput($data, $rules) {
        $validated = [];
        
        foreach ($rules as $field => $rule) {
            $value = $data[$field] ?? null;
            $ruleSet = explode('|', $rule);
            
            foreach ($ruleSet as $singleRule) {
                if ($singleRule === 'required' && empty($value)) {
                    return false;
                }
                
                if (strpos($singleRule, 'max:') === 0) {
                    $max = (int) substr($singleRule, 4);
                    if (strlen($value) > $max) {
                        return false;
                    }
                }
                
                if ($singleRule === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    return false;
                }
            }
            
            $validated[$field] = $this->sanitizeInput($value);
        }
        
        return $validated;
    }
    
    protected function sanitizeInput($data) {
        if (is_array($data)) {
            return array_map([$this, 'sanitizeInput'], $data);
        }
        
        return htmlspecialchars(trim($data ?? ''), ENT_QUOTES, 'UTF-8');
    }
    
    protected function jsonResponse($data, $statusCode = 200) {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
    
    protected function redirectWithMessage($url, $message, $type = 'success') {
        $_SESSION["flash_{$type}"] = $message;
        header("Location: {$url}");
        exit;
    }
    
    protected function loadPageData() {
        // Override in child classes
    }
    
    protected function handlePost() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }
        
        $this->validateCSRF();
    }
    
    public function render() {
        $pageTitle = $this->pageTitle;
        $pageDescription = $this->pageDescription;
        $pageData = $this->pageData;
        $userId = $this->userId;
        
        include INCLUDES_PATH . '/header.php';
        include INCLUDES_PATH . '/sidebar.php';
        include INCLUDES_PATH . '/top-header.php';
        
        if (isset($_SESSION['flash_success'])): ?>
        <div class="mb-4 p-4 bg-green-100 border-l-4 border-green-500 text-green-700" role="alert">
            <p><?= htmlspecialchars($_SESSION['flash_success']) ?></p>
        </div>
        <?php unset($_SESSION['flash_success']); endif;
        
        if (isset($_SESSION['flash_error'])): ?>
        <div class="mb-4 p-4 bg-red-100 border-l-4 border-red-500 text-red-700" role="alert">
            <p><?= htmlspecialchars($_SESSION['flash_error']) ?></p>
        </div>
        <?php unset($_SESSION['flash_error']); endif;
        
        $this->renderContent();
        
        include INCLUDES_PATH . '/footer.php';
    }
    
    protected function renderContent() {
        echo '<p>Override renderContent() in child controller</p>';
    }
}

