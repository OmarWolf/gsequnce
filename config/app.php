<?php
/**
 * SSD Enterprise Application Configuration
 * Version: 2.1.0
 */

// Prevent direct access
if (!defined('SSD_ACCESS')) {
    define('SSD_ACCESS', true);
}

// Application settings
define('APP_NAME', 'SSD Enterprise');
define('APP_VERSION', '2.1.0');
define('APP_ENV', 'production'); // development, staging, production
define('DEBUG_MODE', APP_ENV === 'development');

// Base URLs
define('BASE_URL', 'http://localhost:8000');
define('ASSET_URL', BASE_URL . '/public/assets');

// Paths
define('ROOT_PATH', dirname(__DIR__));
define('PUBLIC_PATH', ROOT_PATH . '/public');
define('INCLUDES_PATH', PUBLIC_PATH . '/includes');
define('UPLOAD_PATH', PUBLIC_PATH . '/uploads');

// Security
define('SESSION_NAME', 'ssd_enterprise_session');
define('SESSION_LIFETIME', 7200); // 2 hours
define('CSRF_TOKEN_NAME', 'csrf_token');

// Database settings (should be in separate file in production)
define('DB_HOST', 'localhost');
define('DB_NAME', 'ssd_enterprise');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Cache settings
define('CACHE_ENABLED', true);
define('CACHE_DIR', ROOT_PATH . '/cache');
define('CACHE_LIFETIME', 300); // 5 minutes

// File upload settings
define('MAX_UPLOAD_SIZE', 10 * 1024 * 1024); // 10MB
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx']);

// Pagination
define('ITEMS_PER_PAGE', 20);

// Timezone
date_default_timezone_set('Europe/Paris');

// Error reporting
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Session configuration
ini_set('session.name', SESSION_NAME);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', isset($_SERVER['HTTPS']));
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.gc_maxlifetime', SESSION_LIFETIME);

// Asset versioning for cache busting
define('ASSET_VERSION', '2.1.0');

// Security Headers (can be set in .htaccess or here)
$securityHeaders = [
    'X-Frame-Options' => 'DENY',
    'X-Content-Type-Options' => 'nosniff',
    'X-XSS-Protection' => '1; mode=block',
    'Referrer-Policy' => 'strict-origin-when-cross-origin',
    'Permissions-Policy' => 'geolocation=(), microphone=(), camera=()'
];

// Set security headers if not already set
foreach ($securityHeaders as $header => $value) {
    if (!headers_sent() && !isset($_SERVER[$header])) {
        header("{$header}: {$value}");
    }
}

