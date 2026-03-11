<?php
// Simple autoloader
spl_autoload_register(function ($class) {
    $prefix = 'SSD\\';
    $base_dir = __DIR__ . '/../config/';
    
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

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Auth.php';

use SSD\Config\Auth;

// Clear session and redirect to public/index.php
session_start();
session_unset();
session_destroy();

// Clear remember me cookie
if (isset($_COOKIE['remember_token'])) {
    setcookie('remember_token', '', time() - 3600, '/', '', true, true);
}

// Redirect to public/index.php (login page)
header('Location: public/index.php');
exit;
