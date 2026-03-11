<?php
// public/create_test_approvals.php
// Script to create test approval data

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Auth.php';

use SSD\Config\Database;

session_start();

/*// Check if user is admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: login.php');
    exit;
}*/

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];

// Check if approval_status column exists
$columns = $db->query("SHOW COLUMNS FROM production_sequences")->fetchAll(PDO::FETCH_COLUMN);
$hasApprovalStatus = in_array('approval_status', $columns);

if (!$hasApprovalStatus) {
    die("Approval_status column doesn't exist. Please run the database migration first.");
}

// Get some existing sequences to update
$sequences = $db->query("SELECT sequence_id FROM production_sequences LIMIT 10")->fetchAll();

if (empty($sequences)) {
    // Create some test sequences first
    $sites = $db->query("SELECT site_id FROM sites LIMIT 1")->fetch();
    $clients = $db->query("SELECT client_id FROM clients LIMIT 1")->fetch();
    $users = $db->query("SELECT id FROM users LIMIT 1")->fetch();
    
    if (!$sites || !$clients || !$users) {
        die("Please ensure sites, clients, and users exist in the database first.");
    }
    
    // Insert test sequences
    for ($i = 1; $i <= 5; $i++) {
        $status = $i % 3 == 0 ? 'APPROVED' : ($i % 3 == 1 ? 'PENDING' : 'REJECTED');
        $stmt = $db->prepare("
            INSERT INTO production_sequences (
                sequence_num, num_squence, code_sequence, titre_ouvrage,
                site_id, client_id, created_by, approval_status, created_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, NOW()
            )
        ");
        $stmt->execute([
            1000 + $i,
            1000 + $i,
            'TEST-' . (1000 + $i),
            'Séquence de test ' . $i,
            $sites['site_id'],
            $clients['client_id'],
            $users['id'],
            $status
        ]);
    }
    
    echo "Test sequences created successfully!";
} else {
    // Update existing sequences with approval statuses
    $statuses = ['PENDING', 'APPROVED', 'REJECTED', 'DRAFT'];
    foreach ($sequences as $index => $seq) {
        $status = $statuses[$index % 4];
        $stmt = $db->prepare("UPDATE production_sequences SET approval_status = ? WHERE sequence_id = ?");
        $stmt->execute([$status, $seq['sequence_id']]);
    }
    echo "Existing sequences updated with approval statuses!";
}

echo "<br><br><a href='approvals.php'>Go to Approvals Page</a>";