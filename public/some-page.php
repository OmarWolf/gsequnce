<!-- public/some-page.php -->
<?php
// Define access constant
define('SSD_ACCESS', true);

// Include required files
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Auth.php';

use SSD\Config\Auth;
use SSD\Config\Database;

// Start session
session_start();

// Check authentication
$auth = new Auth();
if (!$auth->isLoggedIn()) {
    header('Location: ../public/index.php');
    exit;
}

// Get database connection
$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'] ?? 0;

// Page specific variables
$pageTitle = 'Page Title';
$pageDescription = 'Page description goes here';

// Include header
include 'includes/header.php';
?>

<!-- Include sidebar -->
<?php include 'includes/sidebar.php'; ?>

<!-- Include top header (starts main content) -->
<?php include 'includes/top-header.php'; ?>

<!-- ========================================= -->
<!-- YOUR PAGE SPECIFIC CONTENT GOES HERE      -->
<!-- ========================================= -->

<div class="bg-white rounded-lg shadow-lg p-6">
    <h2 class="text-xl font-bold text-gray-900 mb-4">Page Content</h2>
    <p class="text-gray-600">Your content here...</p>
</div>

<!-- ========================================= -->
<!-- END OF PAGE SPECIFIC CONTENT               -->
<!-- ========================================= -->

<!-- Include footer (closes all tags) -->
<?php include 'includes/footer.php'; ?>