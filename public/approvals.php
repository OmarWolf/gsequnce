<?php
// public/approvals.php
// Sequence approvals management page

// Enable error reporting for debugging (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Simple autoloader
spl_autoload_register(function ($class) {
    $prefix = 'SSD\\';
    $base_dir = __DIR__ . '/../src/';
    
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

// Include config classes
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Auth.php';

use SSD\Config\Auth;
use SSD\Config\Database;

// Start session securely
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Regenerate session ID periodically for security
if (!isset($_SESSION['LAST_ACTIVITY']) || (time() - $_SESSION['LAST_ACTIVITY'] > 1800)) {
    session_regenerate_id(true);
}
$_SESSION['LAST_ACTIVITY'] = time();

// CSRF Protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Check authentication
$auth = new Auth();
if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit;
}

// Check permissions - require approval management permission
if (!$auth->hasPermission('APPROVAL_MANAGE') && !$auth->hasPermission('APPROVAL_VIEW')) {
    echo '<div class="p-8 text-center">
        <div class="text-red-600 text-xl">Access Denied</div>
        <p class="mt-2">You don\'t have permission to view approvals.</p>
        <a href="dashboard.php" class="mt-4 inline-block px-4 py-2 bg-blue-600 text-white rounded-lg">Return to Dashboard</a>
    </div>';
    exit;
}

// Initialize database connection
$db = Database::getInstance()->getConnection();
$userId = (int)($_SESSION['user_id'] ?? 0);
$userRole = $_SESSION['user_role'] ?? '';
$isConsultant = ($userRole === 'consultant' || !$auth->hasPermission('APPROVAL_MANAGE'));

// Cache for table columns
$columnCache = [];

/**
 * Get table columns with caching
 * @param PDO $db Database connection
 * @param string $table Table name
 * @return array Column names
 */
function getTableColumns($db, $table) {
    global $columnCache;
    
    // Whitelist allowed tables for security
    $allowedTables = ['production_sequences', 'users', 'sites', 'clients', 'sequence_approvals', 'notifications', 'sequence_approval_queue'];
    if (!in_array($table, $allowedTables)) {
        error_log("Attempted to access unauthorized table: $table");
        return [];
    }
    
    if (isset($columnCache[$table])) {
        return $columnCache[$table];
    }
    
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM `$table`");
        $stmt->execute();
        $columnCache[$table] = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return $columnCache[$table];
    } catch (Exception $e) {
        error_log("Error getting columns for $table: " . $e->getMessage());
        return [];
    }
}

// Get available columns in production_sequences (with caching)
$psColumns = getTableColumns($db, 'production_sequences');
$hasApprovalStatus = in_array('approval_status', $psColumns);
$hasIsLocked = in_array('is_locked', $psColumns);
$hasRequiresApproval = in_array('requires_approval', $psColumns);
$hasApprovedBy = in_array('approved_by', $psColumns);
$hasApprovedAt = in_array('approved_at', $psColumns);
$hasSequenceArret = in_array('sequence_arret', $psColumns);
$hasHeuresArret = in_array('heures_arret', $psColumns);
$hasStopCause = in_array('stop_cause', $psColumns);

// Check if approvals table exists
$approvalsTableExists = false;
try {
    $stmt = $db->query("SHOW TABLES LIKE 'sequence_approvals'");
    $approvalsTableExists = $stmt->rowCount() > 0;
} catch (Exception $e) {
    $approvalsTableExists = false;
}

// Check if notifications table exists
$notificationsTableExists = false;
try {
    $stmt = $db->query("SHOW TABLES LIKE 'notifications'");
    $notificationsTableExists = $stmt->rowCount() > 0;
} catch (Exception $e) {
    $notificationsTableExists = false;
}

// Check if approval queue table exists
$queueTableExists = false;
try {
    $stmt = $db->query("SHOW TABLES LIKE 'sequence_approval_queue'");
    $queueTableExists = $stmt->rowCount() > 0;
} catch (Exception $e) {
    $queueTableExists = false;
}

// Validate and sanitize filter parameters
$statusFilter = $_GET['status'] ?? ($isConsultant ? 'my_sequences' : 'pending');
$allowedStatuses = ['pending', 'approved', 'rejected', 'draft', 'my_sequences', 'my_pending'];
if (!in_array($statusFilter, $allowedStatuses)) {
    $statusFilter = $isConsultant ? 'my_sequences' : 'pending';
}

$siteFilter = isset($_GET['site_id']) ? (int)$_GET['site_id'] : 0;
$dateFrom = $_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days'));
$dateTo = $_GET['date_to'] ?? date('Y-m-d');
$searchQuery = trim($_GET['search'] ?? '');
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Validate dates
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = date('Y-m-d', strtotime('-30 days'));
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = date('Y-m-d');
}

// Get sites for filter
$sites = [];
try {
    $stmt = $db->query("SELECT site_id, nom FROM sites WHERE is_active = TRUE ORDER BY nom");
    $sites = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error getting sites: " . $e->getMessage());
}

// Approval status labels
$approvalStatusLabels = [
    'PENDING' => ['label' => 'En attente', 'color' => 'bg-yellow-100 text-yellow-800', 'icon' => 'fa-clock'],
    'APPROVED' => ['label' => 'Approuvé', 'color' => 'bg-green-100 text-green-800', 'icon' => 'fa-check-circle'],
    'REJECTED' => ['label' => 'Rejeté', 'color' => 'bg-red-100 text-red-800', 'icon' => 'fa-times-circle'],
    'DRAFT' => ['label' => 'Brouillon', 'color' => 'bg-gray-100 text-gray-800', 'icon' => 'fa-file']
];

// Handle approval actions
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$sequenceId = isset($_POST['sequence_id']) ? (int)$_POST['sequence_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
$rejectionReason = trim($_POST['rejection_reason'] ?? '');
$csrfToken = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';

$message = '';
$error = '';
$messageType = 'success';

// Process POST requests with CSRF validation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $auth->hasPermission('APPROVAL_MANAGE')) {
    
    // Validate CSRF token
    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Invalid CSRF token. Please try again.';
    } elseif ($sequenceId <= 0) {
        $error = 'Invalid sequence ID.';
    } else {
        try {
            $db->beginTransaction();
            
            // Get sequence details for notification
            $seqStmt = $db->prepare("
                SELECT created_by, code_sequence, titre_ouvrage, approval_status 
                FROM production_sequences 
                WHERE sequence_id = ?
            ");
            $seqStmt->execute([$sequenceId]);
            $sequence = $seqStmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$sequence) {
                throw new Exception("Sequence not found");
            }
            
            // Prevent re-approving already approved sequences
            if ($action === 'approve' && $sequence['approval_status'] === 'APPROVED') {
                throw new Exception("This sequence is already approved");
            }
            
            if ($action === 'approve') {
                // Update sequence approval status
                $updateFields = ['approval_status = :status'];
                $params = [
                    ':status' => 'APPROVED',
                    ':sequence_id' => $sequenceId
                ];
                
                if ($hasApprovedBy) {
                    $updateFields[] = 'approved_by = :approved_by';
                    $params[':approved_by'] = $userId;
                }
                
                if ($hasApprovedAt) {
                    $updateFields[] = 'approved_at = NOW()';
                }
                
                if ($hasIsLocked) {
                    $updateFields[] = 'is_locked = 1';
                }
                
                $updateQuery = "UPDATE production_sequences SET " . implode(', ', $updateFields) . " WHERE sequence_id = :sequence_id";
                $stmt = $db->prepare($updateQuery);
                $stmt->execute($params);
                
                // Log to approvals table
                if ($approvalsTableExists) {
                    $stmt = $db->prepare("
                        INSERT INTO sequence_approvals (
                            sequence_id, approver_id, action, created_at
                        ) VALUES (
                            :sequence_id, :approver_id, 'APPROVE', NOW()
                        )
                    ");
                    $stmt->execute([
                        ':sequence_id' => $sequenceId,
                        ':approver_id' => $userId
                    ]);
                }
                
                // Create notification
                if ($notificationsTableExists && $sequence['created_by'] != $userId) {
                    createNotification($db, $sequence['created_by'], 'Séquence approuvée', 
                        "Votre séquence {$sequence['code_sequence']} a été approuvée.", 
                        'SUCCESS', "detailed-sequence.php?id={$sequenceId}");
                }
                
                $message = "Séquence #$sequenceId a été approuvée avec succès.";
                
            } elseif ($action === 'reject') {
                if (empty($rejectionReason)) {
                    throw new Exception("La raison du rejet est requise");
                }
                
                // Update sequence rejection status
                $updateFields = ['approval_status = :status'];
                $params = [
                    ':status' => 'REJECTED',
                    ':sequence_id' => $sequenceId
                ];
                
                if ($hasIsLocked) {
                    $updateFields[] = 'is_locked = 0';
                }
                
                $updateQuery = "UPDATE production_sequences SET " . implode(', ', $updateFields) . " WHERE sequence_id = :sequence_id";
                $stmt = $db->prepare($updateQuery);
                $stmt->execute($params);
                
                // Log to approvals table
                if ($approvalsTableExists) {
                    $stmt = $db->prepare("
                        INSERT INTO sequence_approvals (
                            sequence_id, approver_id, action, notes, created_at
                        ) VALUES (
                            :sequence_id, :approver_id, 'REJECT', :notes, NOW()
                        )
                    ");
                    $stmt->execute([
                        ':sequence_id' => $sequenceId,
                        ':approver_id' => $userId,
                        ':notes' => $rejectionReason
                    ]);
                }
                
                // Create notification
                if ($notificationsTableExists && $sequence['created_by'] != $userId) {
                    createNotification($db, $sequence['created_by'], 'Séquence rejetée',
                        "Votre séquence {$sequence['code_sequence']} a été rejetée. Raison: {$rejectionReason}",
                        'WARNING', "edit-sequence.php?id={$sequenceId}");
                }
                
                $message = "Séquence #$sequenceId a été rejetée.";
                
            } elseif ($action === 'request_changes') {
                if (empty($rejectionReason)) {
                    throw new Exception("La description des modifications est requise");
                }
                
                if ($hasIsLocked) {
                    $updateStmt = $db->prepare("UPDATE production_sequences SET is_locked = 0 WHERE sequence_id = ?");
                    $updateStmt->execute([$sequenceId]);
                }
                
                // Log to approvals table
                if ($approvalsTableExists) {
                    $stmt = $db->prepare("
                        INSERT INTO sequence_approvals (
                            sequence_id, approver_id, action, notes, created_at
                        ) VALUES (
                            :sequence_id, :approver_id, 'CHANGES_REQUESTED', :notes, NOW()
                        )
                    ");
                    $stmt->execute([
                        ':sequence_id' => $sequenceId,
                        ':approver_id' => $userId,
                        ':notes' => $rejectionReason
                    ]);
                }
                
                // Create notification
                if ($notificationsTableExists && $sequence['created_by'] != $userId) {
                    createNotification($db, $sequence['created_by'], 'Modifications demandées',
                        "Des modifications sont demandées pour votre séquence {$sequence['code_sequence']}. Détails: {$rejectionReason}",
                        'INFO', "edit-sequence.php?id={$sequenceId}");
                }
                
                $message = "Modifications demandées pour la séquence #$sequenceId.";
                
            } elseif ($action === 'resubmit' && $isConsultant) {
                // Validate sequence ownership for consultants
                if ($sequence['created_by'] != $userId) {
                    throw new Exception("You can only resubmit your own sequences");
                }
                
                $updateStmt = $db->prepare("
                    UPDATE production_sequences 
                    SET approval_status = 'PENDING', 
                        updated_at = NOW()
                    WHERE sequence_id = ?
                ");
                $updateStmt->execute([$sequenceId]);
                
                // Log to approvals table
                if ($approvalsTableExists) {
                    $stmt = $db->prepare("
                        INSERT INTO sequence_approvals (
                            sequence_id, approver_id, action, notes, created_at
                        ) VALUES (
                            :sequence_id, :approver_id, 'RESUBMIT', :notes, NOW()
                        )
                    ");
                    $stmt->execute([
                        ':sequence_id' => $sequenceId,
                        ':approver_id' => $userId,
                        ':notes' => 'Séquence modifiée et soumise pour approbation'
                    ]);
                }
                
                // Notify admins
                if ($notificationsTableExists) {
                    notifyAdmins($db, 'Séquence soumise pour approbation',
                        "La séquence {$sequence['code_sequence']} a été soumise pour approbation.",
                        "approvals.php?id={$sequenceId}");
                }
                
                $message = "Séquence #$sequenceId a été soumise pour approbation.";
            }
            
            $db->commit();
            $messageType = 'success';
            
        } catch (Exception $e) {
            $db->rollBack();
            $error = 'Erreur: ' . htmlspecialchars($e->getMessage());
            $messageType = 'error';
            error_log("Approval action error: " . $e->getMessage());
        }
    }
}

/**
 * Create a notification
 */
function createNotification($db, $userId, $title, $message, $type, $actionUrl) {
    try {
        $notifStmt = $db->prepare("
            INSERT INTO notifications (user_id, title, message, type, action_url, created_at, is_read)
            VALUES (?, ?, ?, ?, NOW(), 0)
        ");
        $notifStmt->execute([$userId, $title, $message, $type, $actionUrl]);
    } catch (Exception $e) {
        error_log("Failed to create notification: " . $e->getMessage());
    }
}

/**
 * Notify all admin users
 */
function notifyAdmins($db, $title, $message, $actionUrl) {
    try {
        // Get admin users
        $adminStmt = $db->query("
            SELECT DISTINCT u.id 
            FROM users u
            JOIN user_roles ur ON u.id = ur.user_id
            JOIN roles r ON ur.role_id = r.id
            WHERE r.level >= 80
        ");
        $admins = $adminStmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($admins as $admin) {
            createNotification($db, $admin['id'], $title, $message, 'INFO', $actionUrl);
        }
    } catch (Exception $e) {
        error_log("Failed to notify admins: " . $e->getMessage());
    }
}

/**
 * Get user full name efficiently with caching
 */
$userNameCache = [];
function getUserFullName($db, $userId) {
    global $userNameCache;
    
    if (!$userId) return 'N/A';
    
    if (isset($userNameCache[$userId])) {
        return $userNameCache[$userId];
    }
    
    try {
        $userColumns = getTableColumns($db, 'users');
        
        // Try different column name combinations
        $nameQueries = [
            ['name'],
            ['full_name'],
            ['username'],
            ['first_name', 'last_name'],
            ['firstname', 'lastname'],
            ['prenom', 'nom'],
            ['email']
        ];
        
        foreach ($nameQueries as $columns) {
            if (count($columns) === 1 && in_array($columns[0], $userColumns)) {
                $stmt = $db->prepare("SELECT {$columns[0]} as name FROM users WHERE id = ?");
                $stmt->execute([$userId]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($result && !empty($result['name'])) {
                    $userNameCache[$userId] = $result['name'];
                    return $result['name'];
                }
            } elseif (count($columns) === 2 && in_array($columns[0], $userColumns) && in_array($columns[1], $userColumns)) {
                $stmt = $db->prepare("SELECT CONCAT({$columns[0]}, ' ', {$columns[1]}) as name FROM users WHERE id = ?");
                $stmt->execute([$userId]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($result && !empty($result['name'])) {
                    $userNameCache[$userId] = $result['name'];
                    return $result['name'];
                }
            }
        }
        
        $userNameCache[$userId] = 'User #' . $userId;
        return $userNameCache[$userId];
        
    } catch (Exception $e) {
        error_log("Error getting user name for ID $userId: " . $e->getMessage());
        $userNameCache[$userId] = 'User #' . $userId;
        return $userNameCache[$userId];
    }
}

// Get approval statistics
$stats = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'draft' => 0, 'total' => 0];

if ($hasApprovalStatus) {
    try {
        $statsQuery = "SELECT approval_status, COUNT(*) as count FROM production_sequences";
        $statsParams = [];
        
        if ($isConsultant) {
            $statsQuery .= " WHERE created_by = ?";
            $statsParams[] = $userId;
        }
        
        $statsQuery .= " GROUP BY approval_status";
        
        $stmt = $db->prepare($statsQuery);
        $stmt->execute($statsParams);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($results as $row) {
            $status = strtolower($row['approval_status']);
            if (isset($stats[$status])) {
                $stats[$status] = (int)$row['count'];
            }
            $stats['total'] += (int)$row['count'];
        }
        
    } catch (Exception $e) {
        error_log("Stats error: " . $e->getMessage());
    }
}

// Get sequences with pagination
$sequences = [];
$totalSequences = 0;
$totalPages = 1;

if ($hasApprovalStatus) {
    try {
        // Build base query
        $baseQuery = "
            FROM production_sequences ps
            LEFT JOIN sites s ON ps.site_id = s.site_id
            LEFT JOIN clients c ON ps.client_id = c.client_id
            WHERE 1=1
        ";
        
        $countParams = [];
        $queryParams = [];
        
        // Apply filters
        if ($isConsultant && $statusFilter === 'my_sequences') {
            $baseQuery .= " AND ps.created_by = ?";
            $countParams[] = $userId;
            $queryParams[] = $userId;
        }
        
        if ($statusFilter === 'pending') {
            $baseQuery .= " AND ps.approval_status = 'PENDING'";
        } elseif ($statusFilter === 'approved') {
            $baseQuery .= " AND ps.approval_status = 'APPROVED'";
        } elseif ($statusFilter === 'rejected') {
            $baseQuery .= " AND ps.approval_status = 'REJECTED'";
        } elseif ($statusFilter === 'draft') {
            $baseQuery .= " AND ps.approval_status = 'DRAFT'";
        }
        
        if ($siteFilter > 0) {
            $baseQuery .= " AND ps.site_id = ?";
            $countParams[] = $siteFilter;
            $queryParams[] = $siteFilter;
        }
        
        if (!empty($searchQuery)) {
            $baseQuery .= " AND (ps.code_sequence LIKE ? OR ps.titre_ouvrage LIKE ? OR ps.sequence_num LIKE ?)";
            $searchTerm = "%{$searchQuery}%";
            $countParams[] = $searchTerm;
            $countParams[] = $searchTerm;
            $countParams[] = $searchTerm;
            $queryParams[] = $searchTerm;
            $queryParams[] = $searchTerm;
            $queryParams[] = $searchTerm;
        }
        
        if (!empty($dateFrom) && !empty($dateTo)) {
            $baseQuery .= " AND DATE(ps.created_at) BETWEEN ? AND ?";
            $countParams[] = $dateFrom;
            $countParams[] = $dateTo;
            $queryParams[] = $dateFrom;
            $queryParams[] = $dateTo;
        }
        
        // Get total count for pagination
        $countStmt = $db->prepare("SELECT COUNT(*) as total " . $baseQuery);
        $countStmt->execute($countParams);
        $totalSequences = (int)$countStmt->fetch(PDO::FETCH_ASSOC)['total'];
        $totalPages = ceil($totalSequences / $perPage);
        
        // Get paginated results
        $query = "
            SELECT 
                ps.sequence_id,
                ps.sequence_num,
                ps.code_sequence,
                ps.titre_ouvrage,
                ps.approval_status,
                ps.is_locked,
                ps.requires_approval,
                ps.created_at,
                ps.updated_at,
                ps.approved_at,
                ps.sequence_arret,
                ps.heures_arret,
                ps.created_by,
                ps.approved_by,
                s.nom as site_name,
                c.company_name as client_name
            " . $baseQuery . "
            ORDER BY 
                CASE 
                    WHEN ps.approval_status = 'PENDING' THEN 1
                    WHEN ps.approval_status = 'DRAFT' THEN 2
                    WHEN ps.approval_status = 'APPROVED' THEN 3
                    WHEN ps.approval_status = 'REJECTED' THEN 4
                    ELSE 5
                END,
                ps.created_at DESC
            LIMIT ? OFFSET ?
        ";
        
        $queryParams[] = $perPage;
        $queryParams[] = $offset;
        
        $stmt = $db->prepare($query);
        $stmt->execute($queryParams);
        $sequences = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        $error = 'Erreur de chargement: ' . htmlspecialchars($e->getMessage());
        error_log("Sequence query error: " . $e->getMessage());
    }
}

// Get approval queue items for consultants
$pendingQueueItems = [];
if ($queueTableExists && $isConsultant && $statusFilter === 'my_pending') {
    try {
        $queueStmt = $db->prepare("
            SELECT 
                queue_id,
                request_uuid,
                sequence_data,
                status,
                created_at,
                rejection_reason,
                approval_notes
            FROM sequence_approval_queue 
            WHERE requester_id = ? AND status = 'PENDING'
            ORDER BY created_at DESC
            LIMIT 50
        ");
        $queueStmt->execute([$userId]);
        $pendingQueueItems = $queueStmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        error_log("Queue fetch error: " . $e->getMessage());
    }
}

// Get approval history
$approvalHistory = [];
if ($approvalsTableExists && !$isConsultant) {
    try {
        $historyQuery = "
            SELECT 
                sa.*,
                ps.code_sequence,
                ps.titre_ouvrage
            FROM sequence_approvals sa
            JOIN production_sequences ps ON sa.sequence_id = ps.sequence_id
            ORDER BY sa.created_at DESC
            LIMIT 50
        ";
        
        $stmt = $db->prepare($historyQuery);
        $stmt->execute();
        $approvalHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        error_log("Approval history error: " . $e->getMessage());
    }
}

// Get notification count
$notificationCount = 0;
if ($notificationsTableExists) {
    try {
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $notificationCount = $result['count'] ?? 0;
    } catch (Exception $e) {
        error_log("Notification count error: " . $e->getMessage());
    }
}

$canManageApprovals = $auth->hasPermission('APPROVAL_MANAGE');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Approbations - SSD Enterprise</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .sidebar {
            transition: all 0.3s ease;
        }
        .sidebar.collapsed {
            width: 70px;
        }
        .sidebar.collapsed .nav-text {
            display: none;
        }
        .sidebar.collapsed .logo-text {
            display: none;
        }
        .sidebar.collapsed .user-info {
            display: none;
        }
        .main-content {
            transition: margin-left 0.3s ease;
        }
        .status-badge {
            transition: all 0.2s;
        }
        .status-badge:hover {
            transform: scale(1.05);
        }
        .modal {
            transition: opacity 0.3s ease;
        }
        .action-button {
            transition: all 0.2s;
        }
        .action-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        .fade-in {
            animation: fadeIn 0.5s;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 0; transform: translateY(0); }
        }
        .pagination {
            display: flex;
            justify-content: center;
            gap: 0.5rem;
            margin-top: 1rem;
        }
        .pagination a, .pagination span {
            padding: 0.5rem 1rem;
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
            text-decoration: none;
            color: #374151;
            transition: all 0.2s;
        }
        .pagination a:hover {
            background-color: #f3f4f6;
            border-color: #9ca3af;
        }
        .pagination .active {
            background-color: #2563eb;
            color: white;
            border-color: #2563eb;
        }
        .pagination .disabled {
            opacity: 0.5;
            pointer-events: none;
        }
        .toast {
            position: fixed;
            top: 1rem;
            right: 1rem;
            z-index: 1000;
            animation: slideIn 0.3s ease;
        }
        @keyframes slideIn {
            from { transform: translateX(100%); }
            to { transform: translateX(0); }
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Navigation Sidebar -->
    <div class="sidebar fixed left-0 top-0 h-full bg-gray-900 text-white w-64 z-50 shadow-xl">
        <div class="p-6 border-b border-gray-800">
            <div class="flex items-center space-x-3">
                <div class="bg-blue-600 p-2 rounded-lg">
                    <i class="fas fa-industry text-xl"></i>
                </div>
                <div>
                    <h2 class="text-xl font-bold logo-text">SSD Enterprise</h2>
                    <p class="text-gray-400 text-sm logo-text">Production System</p>
                </div>
            </div>
        </div>
        
        <!-- User Profile -->
        <div class="p-6 border-b border-gray-800 user-info">
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center">
                    <i class="fas fa-user"></i>
                </div>
                <div class="flex-1">
                    <p class="font-medium"><?= htmlspecialchars($_SESSION['user_name'] ?? 'User') ?></p>
                    <p class="text-gray-400 text-sm"><?= htmlspecialchars($_SESSION['user_role'] ?? 'Role') ?></p>
                </div>
                <a href="my-profile.php" class="text-gray-400 hover:text-white">
                    <i class="fas fa-cog"></i>
                </a>
            </div>
        </div>
        
        <!-- Navigation Menu -->
        <div class="p-4">
            <ul class="space-y-2">
                <li>
                    <a href="dashboard.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-tachometer-alt w-6"></i>
                        <span class="nav-text">Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="sequences.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-list-ol w-6"></i>
                        <span class="nav-text">Production Sequences</span>
                    </a>
                </li>
                <li>
                    <a href="approvals.php" class="flex items-center space-x-3 p-3 rounded-lg bg-blue-900 hover:bg-blue-800 transition-colors">
                        <i class="fas fa-check-circle w-6"></i>
                        <span class="nav-text">Approbations</span>
                        <?php if ($stats['pending'] > 0 && !$isConsultant): ?>
                        <span class="ml-auto bg-red-500 text-white text-xs px-2 py-1 rounded-full nav-text animate-pulse">
                            <?= $stats['pending'] ?>
                        </span>
                        <?php endif; ?>
                    </a>
                </li>
                <li>
                    <a href="clients.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-users w-6"></i>
                        <span class="nav-text">Clients</span>
                    </a>
                </li>
                <li>
                    <a href="reports.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-chart-line w-6"></i>
                        <span class="nav-text">Reports & Analytics</span>
                    </a>
                </li>
                <li>
                    <a href="stop_analysis.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-chart-bar w-6"></i>
                        <span class="nav-text">Stop Analysis</span>
                    </a>
                </li>
                <?php if ($auth->hasPermission('USER_MANAGE')): ?>
                <li>
                    <a href="user-management.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors">
                        <i class="fas fa-user-cog w-6"></i>
                        <span class="nav-text">User Management</span>
                    </a>
                </li>
                <?php endif; ?>
                <li>
                    <a href="notifications.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-gray-800 transition-colors relative">
                        <i class="fas fa-bell w-6"></i>
                        <span class="nav-text">Notifications</span>
                        <?php if ($notificationCount > 0): ?>
                        <span class="ml-auto bg-red-500 text-white text-xs px-2 py-1 rounded-full nav-text">
                            <?= $notificationCount ?>
                        </span>
                        <?php endif; ?>
                    </a>
                </li>
                <li>
<a href="public/index.php" class="flex items-center space-x-3 p-3 rounded-lg hover:bg-red-900 transition-colors mt-4">
                        <i class="fas fa-sign-out-alt w-6"></i>
                        <span class="nav-text">Déconnexion</span>
                    </a>
                </li>
            </ul>
        </div>
        
        <!-- Collapse Toggle -->
        <div class="absolute -right-3 top-6">
            <button id="sidebarToggle" class="bg-gray-800 text-white p-2 rounded-full shadow-lg hover:bg-gray-700">
                <i class="fas fa-chevron-left text-sm"></i>
            </button>
        </div>
    </div>
    
    <!-- Main Content Area -->
    <div class="main-content ml-64 p-6 fade-in">
        <!-- Header -->
        <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-6">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">
                    <?= $isConsultant ? 'Mes soumissions' : 'Gestion des approbations' ?>
                </h1>
                <p class="text-gray-600 mt-1">
                    <?= $isConsultant 
                        ? 'Suivez l\'état de vos séquences soumises pour approbation' 
                        : 'Examinez et approuvez les séquences soumises par les consultants' 
                    ?>
                </p>
            </div>
            
            <!-- Quick Actions -->
            <div class="mt-4 md:mt-0 flex space-x-3">
                <?php if ($isConsultant): ?>
                <a href="new-sequence.php" 
                   class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 flex items-center action-button">
                    <i class="fas fa-plus-circle mr-2"></i>
                    Nouvelle séquence
                </a>
                <?php endif; ?>
                <a href="sequences.php" 
                   class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 flex items-center action-button">
                    <i class="fas fa-list mr-2"></i>
                    Toutes les séquences
                </a>
            </div>
        </div>

        <!-- Toast Messages -->
        <?php if ($message): ?>
        <div class="toast bg-green-50 border-l-4 border-green-500 text-green-700 p-4 rounded shadow-lg fade-in" id="successToast">
            <div class="flex items-center">
                <i class="fas fa-check-circle text-green-500 mr-3 text-xl"></i>
                <p class="font-medium"><?= htmlspecialchars($message) ?></p>
                <button onclick="this.parentElement.parentElement.remove()" class="ml-auto text-green-500 hover:text-green-700">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="toast bg-red-50 border-l-4 border-red-500 text-red-700 p-4 rounded shadow-lg fade-in" id="errorToast">
            <div class="flex items-center">
                <i class="fas fa-exclamation-circle text-red-500 mr-3 text-xl"></i>
                <p class="font-medium"><?= htmlspecialchars($error) ?></p>
                <button onclick="this.parentElement.parentElement.remove()" class="ml-auto text-red-500 hover:text-red-700">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!$hasApprovalStatus): ?>
        <div class="mb-6 bg-yellow-50 border-l-4 border-yellow-500 text-yellow-700 p-4 rounded shadow">
            <div class="flex items-center">
                <i class="fas fa-exclamation-triangle text-yellow-500 mr-3"></i>
                <div>
                    <p class="font-medium">Système d'approbation non configuré</p>
                    <p class="text-sm mt-1">La colonne 'approval_status' n'existe pas dans la table production_sequences.</p>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <!-- Pending Card -->
            <div class="bg-white rounded-lg p-6 shadow hover:shadow-lg transition-all cursor-pointer transform hover:-translate-y-1"
                 onclick="window.location.href='?status=pending'">
                <div class="flex items-center">
                    <div class="p-3 bg-yellow-100 rounded-lg mr-4">
                        <i class="fas fa-clock text-yellow-600 text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">En attente</p>
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['pending']) ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Approved Card -->
            <div class="bg-white rounded-lg p-6 shadow hover:shadow-lg transition-all cursor-pointer transform hover:-translate-y-1"
                 onclick="window.location.href='?status=approved'">
                <div class="flex items-center">
                    <div class="p-3 bg-green-100 rounded-lg mr-4">
                        <i class="fas fa-check-circle text-green-600 text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Approuvées</p>
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['approved']) ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Rejected Card -->
            <div class="bg-white rounded-lg p-6 shadow hover:shadow-lg transition-all cursor-pointer transform hover:-translate-y-1"
                 onclick="window.location.href='?status=rejected'">
                <div class="flex items-center">
                    <div class="p-3 bg-red-100 rounded-lg mr-4">
                        <i class="fas fa-times-circle text-red-600 text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Rejetées</p>
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['rejected']) ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Total Card -->
            <div class="bg-white rounded-lg p-6 shadow hover:shadow-lg transition-all">
                <div class="flex items-center">
                    <div class="p-3 bg-blue-100 rounded-lg mr-4">
                        <i class="fas fa-file text-blue-600 text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Total</p>
                        <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['total']) ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="bg-white rounded-xl shadow-lg p-6 mb-6">
            <form method="GET" action="approvals.php" class="flex flex-wrap gap-4">
                <input type="hidden" name="page" value="1">
                
                <!-- Search -->
                <div class="flex-1 min-w-[200px]">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Recherche</label>
                    <div class="relative">
                        <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                        <input type="text" 
                               name="search" 
                               value="<?= htmlspecialchars($searchQuery) ?>"
                               placeholder="Code, titre, numéro..."
                               class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                </div>
                
                <!-- Status Filter -->
                <div class="w-48">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Statut</label>
                    <select name="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <?php if ($isConsultant): ?>
                        <option value="my_sequences" <?= $statusFilter == 'my_sequences' ? 'selected' : '' ?>>Mes séquences</option>
                        <option value="my_pending" <?= $statusFilter == 'my_pending' ? 'selected' : '' ?>>Mes demandes en attente</option>
                        <?php endif; ?>
                        <option value="pending" <?= $statusFilter == 'pending' ? 'selected' : '' ?>>En attente</option>
                        <option value="approved" <?= $statusFilter == 'approved' ? 'selected' : '' ?>>Approuvées</option>
                        <option value="rejected" <?= $statusFilter == 'rejected' ? 'selected' : '' ?>>Rejetées</option>
                        <option value="draft" <?= $statusFilter == 'draft' ? 'selected' : '' ?>>Brouillons</option>
                    </select>
                </div>
                
                <!-- Site Filter -->
                <div class="w-48">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Site</label>
                    <select name="site_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        <option value="">Tous les sites</option>
                        <?php foreach ($sites as $site): ?>
                        <option value="<?= $site['site_id'] ?>" <?= $siteFilter == $site['site_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($site['nom']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <!-- Date Range -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Du</label>
                    <input type="date" 
                           name="date_from" 
                           value="<?= htmlspecialchars($dateFrom) ?>"
                           class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Au</label>
                    <input type="date" 
                           name="date_to" 
                           value="<?= htmlspecialchars($dateTo) ?>"
                           class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
                
                <!-- Buttons -->
                <div class="flex items-end space-x-2">
                    <button type="submit" 
                            class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 flex items-center action-button">
                        <i class="fas fa-filter mr-2"></i>Filtrer
                    </button>
                    <a href="approvals.php" 
                       class="px-6 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 flex items-center action-button">
                        <i class="fas fa-undo mr-2"></i>Réinitialiser
                    </a>
                </div>
            </form>
        </div>

        <!-- Approval Queue Items (for consultants) -->
        <?php if (!empty($pendingQueueItems)): ?>
        <div class="bg-white rounded-xl shadow-lg overflow-hidden mb-6">
            <div class="px-6 py-4 bg-orange-50 border-b border-orange-200">
                <h3 class="text-lg font-semibold text-gray-900 flex items-center">
                    <i class="fas fa-clock mr-2 text-orange-600"></i>
                    Demandes en attente (Queue)
                    <span class="ml-3 bg-orange-500 text-white text-xs px-2 py-1 rounded-full">
                        <?= count($pendingQueueItems) ?>
                    </span>
                </h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID Demande</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Statut</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Raison rejet</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($pendingQueueItems as $item): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4">
                                <span class="font-mono text-sm">
                                    <?= htmlspecialchars(substr($item['request_uuid'], 0, 8)) ?>...
                                </span>
                            </td>
                            <td class="px-6 py-4 text-sm">
                                <?= date('d/m/Y H:i', strtotime($item['created_at'])) ?>
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                    <i class="fas fa-clock mr-1"></i>
                                    En attente
                                </span>
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-600 max-w-xs truncate">
                                <?= htmlspecialchars($item['rejection_reason'] ?? '-') ?>
                            </td>
                            <td class="px-6 py-4">
                                <button onclick="viewQueueItem('<?= htmlspecialchars($item['request_uuid']) ?>')"
                                        class="text-blue-600 hover:text-blue-900 p-2 hover:bg-blue-50 rounded-lg transition-colors"
                                        title="Voir détails">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Sequences Table -->
        <div class="bg-white rounded-xl shadow-lg overflow-hidden mb-6">
            <div class="px-6 py-4 bg-gray-50 border-b flex justify-between items-center">
                <h3 class="text-lg font-semibold text-gray-900 flex items-center">
                    <i class="fas fa-list mr-2 text-blue-600"></i>
                    <?php 
                    $titles = [
                        'pending' => 'Séquences en attente d\'approbation',
                        'approved' => 'Séquences approuvées',
                        'rejected' => 'Séquences rejetées',
                        'draft' => 'Brouillons',
                        'my_sequences' => 'Mes séquences',
                        'my_pending' => 'Mes demandes en attente'
                    ];
                    echo $titles[$statusFilter] ?? 'Séquences';
                    ?>
                </h3>
                <span class="text-sm bg-gray-200 px-3 py-1 rounded-full">
                    <?= count($sequences) ?> séquence(s) (Total: <?= $totalSequences ?>)
                </span>
            </div>
            
            <?php if (empty($sequences)): ?>
            <div class="p-12 text-center text-gray-500">
                <i class="fas fa-inbox text-5xl mb-4 text-gray-300"></i>
                <p class="text-lg font-medium mb-2">Aucune séquence trouvée</p>
                <p class="text-sm">Aucune séquence ne correspond aux critères sélectionnés.</p>
                <?php if ($isConsultant): ?>
                <a href="new-sequence.php" class="mt-4 inline-block px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    <i class="fas fa-plus-circle mr-2"></i>Créer une nouvelle séquence
                </a>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Séquence</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Client/Site</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Statut</th>
                            <?php if (!$isConsultant): ?>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Créé par</th>
                            <?php endif; ?>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                            <?php if ($hasIsLocked): ?>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Verrou</th>
                            <?php endif; ?>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($sequences as $seq): ?>
                        <?php 
                            $createdByName = getUserFullName($db, $seq['created_by']);
                            $approvedByName = $seq['approved_by'] ? getUserFullName($db, $seq['approved_by']) : '';
                            $rowClass = ($seq['is_locked'] ?? false) ? 'bg-yellow-50' : '';
                            $rowClass .= ($seq['approval_status'] === 'REJECTED') ? ' bg-red-50' : '';
                        ?>
                        <tr class="hover:bg-gray-50 transition-colors <?= $rowClass ?>">
                            <td class="px-6 py-4">
                                <div class="font-medium text-blue-600">
                                    <a href="detailed-sequence.php?id=<?= $seq['sequence_id'] ?>" class="hover:underline">
                                        <?= htmlspecialchars($seq['code_sequence'] ?? 'N/A') ?>
                                    </a>
                                </div>
                                <div class="text-xs text-gray-500">
                                    #<?= htmlspecialchars($seq['sequence_num'] ?? 'N/A') ?>
                                </div>
                                <div class="text-sm text-gray-600 mt-1 max-w-xs truncate" title="<?= htmlspecialchars($seq['titre_ouvrage'] ?? '') ?>">
                                    <?= htmlspecialchars(substr($seq['titre_ouvrage'] ?? '', 0, 50)) ?>
                                    <?= strlen($seq['titre_ouvrage'] ?? '') > 50 ? '...' : '' ?>
                                </div>
                                <?php if ($seq['sequence_arret'] ?? false): ?>
                                <div class="text-xs text-red-600 mt-1">
                                    <i class="fas fa-pause-circle mr-1"></i> 
                                    En arrêt (<?= number_format($seq['heures_arret'] ?? 0, 1) ?>h)
                                </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium">
                                    <?= htmlspecialchars($seq['client_name'] ?? 'N/A') ?>
                                </div>
                                <div class="text-xs text-gray-500">
                                    <?= htmlspecialchars($seq['site_name'] ?? 'N/A') ?>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <?php
                                $status = $seq['approval_status'] ?? 'PENDING';
                                $statusInfo = $approvalStatusLabels[$status] ?? ['label' => $status, 'color' => 'bg-gray-100 text-gray-800', 'icon' => 'fa-question'];
                                ?>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $statusInfo['color'] ?> status-badge">
                                    <i class="fas <?= $statusInfo['icon'] ?> mr-1"></i>
                                    <?= htmlspecialchars($statusInfo['label']) ?>
                                </span>
                                <?php if ($seq['requires_approval'] ?? false): ?>
                                <div class="text-xs text-blue-600 mt-1">
                                    <i class="fas fa-shield-alt mr-1"></i> Requis
                                </div>
                                <?php endif; ?>
                            </td>
                            
                            <?php if (!$isConsultant): ?>
                            <td class="px-6 py-4 text-sm">
                                <div class="font-medium"><?= htmlspecialchars($createdByName) ?></div>
                                <?php if (!empty($approvedByName) && $status === 'APPROVED'): ?>
                                <div class="text-xs text-green-600">
                                    Approuvé par: <?= htmlspecialchars($approvedByName) ?>
                                </div>
                                <?php endif; ?>
                            </td>
                            <?php endif; ?>
                            
                            <td class="px-6 py-4 text-sm whitespace-nowrap">
                                <?= date('d/m/Y', strtotime($seq['created_at'] ?? 'now')) ?>
                                <?php if ($seq['approved_at'] ?? false): ?>
                                <div class="text-xs text-gray-500">
                                    Approuvé: <?= date('d/m/Y', strtotime($seq['approved_at'])) ?>
                                </div>
                                <?php endif; ?>
                            </td>
                            
                            <?php if ($hasIsLocked): ?>
                            <td class="px-6 py-4">
                                <?php if ($seq['is_locked'] ?? false): ?>
                                <span class="text-red-600" title="Verrouillé - En cours d'approbation">
                                    <i class="fas fa-lock"></i>
                                </span>
                                <?php else: ?>
                                <span class="text-gray-400" title="Libre - Modifiable">
                                    <i class="fas fa-unlock"></i>
                                </span>
                                <?php endif; ?>
                            </td>
                            <?php endif; ?>
                            
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <div class="flex space-x-1">
                                    <!-- View Details -->
                                    <a href="detailed-sequence.php?id=<?= $seq['sequence_id'] ?>" 
                                       class="text-blue-600 hover:text-blue-900 p-2 hover:bg-blue-50 rounded-lg transition-colors" 
                                       title="Voir détails">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    
                                    <?php if ($canManageApprovals && in_array($seq['approval_status'] ?? '', ['PENDING', 'DRAFT'])): ?>
                                    <!-- Approve Button -->
                                    <button onclick="openApproveModal(<?= $seq['sequence_id'] ?>, '<?= htmlspecialchars(addslashes($seq['code_sequence'] ?? '')) ?>')"
                                            class="text-green-600 hover:text-green-900 p-2 hover:bg-green-50 rounded-lg transition-colors" 
                                            title="Approuver">
                                        <i class="fas fa-check-circle"></i>
                                    </button>
                                    
                                    <!-- Reject Button -->
                                    <button onclick="openRejectModal(<?= $seq['sequence_id'] ?>, '<?= htmlspecialchars(addslashes($seq['code_sequence'] ?? '')) ?>')"
                                            class="text-red-600 hover:text-red-900 p-2 hover:bg-red-50 rounded-lg transition-colors" 
                                            title="Rejeter">
                                        <i class="fas fa-times-circle"></i>
                                    </button>
                                    
                                    <!-- Request Changes Button -->
                                    <button onclick="openChangesModal(<?= $seq['sequence_id'] ?>, '<?= htmlspecialchars(addslashes($seq['code_sequence'] ?? '')) ?>')"
                                            class="text-orange-600 hover:text-orange-900 p-2 hover:bg-orange-50 rounded-lg transition-colors" 
                                            title="Demander des modifications">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <?php endif; ?>
                                    
                                    <?php if ($isConsultant && $seq['approval_status'] === 'REJECTED' && $seq['created_by'] == $userId): ?>
                                    <!-- Resubmit Button for Consultants (only if rejected and owned by user) -->
                                    <button onclick="openResubmitModal(<?= $seq['sequence_id'] ?>, '<?= htmlspecialchars(addslashes($seq['code_sequence'] ?? '')) ?>')"
                                            class="text-blue-600 hover:text-blue-900 p-2 hover:bg-blue-50 rounded-lg transition-colors" 
                                            title="Soumettre à nouveau">
                                        <i class="fas fa-paper-plane"></i>
                                    </button>
                                    <?php endif; ?>
                                    
                                    <?php if ($auth->hasPermission('SEQUENCE_UPDATE') && !($seq['is_locked'] ?? false) && $seq['created_by'] == $userId): ?>
                                    <!-- Edit Button -->
                                    <a href="edit-sequence.php?id=<?= $seq['sequence_id'] ?>" 
                                       class="text-gray-600 hover:text-gray-900 p-2 hover:bg-gray-50 rounded-lg transition-colors" 
                                       title="Modifier">
                                        <i class="fas fa-pencil-alt"></i>
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="px-6 py-4 bg-gray-50 border-t">
                <div class="pagination">
                    <?php if ($page > 1): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                        <i class="fas fa-chevron-left"></i> Précédent
                    </a>
                    <?php else: ?>
                    <span class="disabled"><i class="fas fa-chevron-left"></i> Précédent</span>
                    <?php endif; ?>
                    
                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                        <?php if ($i == $page): ?>
                        <span class="active"><?= $i ?></span>
                        <?php else: ?>
                        <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if ($page < $totalPages): ?>
                    <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
                        Suivant <i class="fas fa-chevron-right"></i>
                    </a>
                    <?php else: ?>
                    <span class="disabled">Suivant <i class="fas fa-chevron-right"></i></span>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Approval History (for admins only) -->
        <?php if (!$isConsultant && !empty($approvalHistory)): ?>
        <div class="bg-white rounded-xl shadow-lg overflow-hidden fade-in">
            <div class="px-6 py-4 bg-gray-50 border-b">
                <h3 class="text-lg font-semibold text-gray-900 flex items-center">
                    <i class="fas fa-history mr-2 text-blue-600"></i>
                    Historique des approbations
                </h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Séquence</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Action</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Approbateur</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Notes</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($approvalHistory as $history): ?>
                        <?php 
                            $approverName = getUserFullName($db, $history['approver_id']);
                            $actionColors = [
                                'APPROVE' => 'text-green-600 bg-green-100',
                                'REJECT' => 'text-red-600 bg-red-100',
                                'CHANGES_REQUESTED' => 'text-orange-600 bg-orange-100',
                                'RESUBMIT' => 'text-blue-600 bg-blue-100'
                            ];
                            $actionIcons = [
                                'APPROVE' => 'fa-check-circle',
                                'REJECT' => 'fa-times-circle',
                                'CHANGES_REQUESTED' => 'fa-edit',
                                'RESUBMIT' => 'fa-paper-plane'
                            ];
                            $action = $history['action'] ?? '';
                            $actionClass = $actionColors[$action] ?? 'text-gray-600 bg-gray-100';
                            $actionIcon = $actionIcons[$action] ?? 'fa-clock';
                        ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <?= date('d/m/Y H:i', strtotime($history['created_at'])) ?>
                            </td>
                            <td class="px-6 py-4">
                                <a href="detailed-sequence.php?id=<?= $history['sequence_id'] ?>" class="text-blue-600 hover:underline font-medium">
                                    <?= htmlspecialchars($history['code_sequence'] ?? '') ?>
                                </a>
                                <div class="text-xs text-gray-500">
                                    <?= htmlspecialchars(substr($history['titre_ouvrage'] ?? '', 0, 30)) ?>
                                    <?= strlen($history['titre_ouvrage'] ?? '') > 30 ? '...' : '' ?>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $actionClass ?>">
                                    <i class="fas <?= $actionIcon ?> mr-1"></i>
                                    <?= htmlspecialchars($action) ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 text-sm">
                                <?= htmlspecialchars($approverName) ?>
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-600 max-w-xs">
                                <?php if (!empty($history['notes'])): ?>
                                <div class="truncate" title="<?= htmlspecialchars($history['notes']) ?>">
                                    <i class="fas fa-comment mr-1 text-gray-400"></i>
                                    <?= htmlspecialchars($history['notes']) ?>
                                </div>
                                <?php else: ?>
                                <span class="text-gray-400">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Approve Modal -->
    <div id="approveModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50 modal">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-gray-900">Approuver la séquence</h3>
                    <button onclick="closeModal('approveModal')" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <form method="POST" action="approvals.php">
                    <input type="hidden" name="action" value="approve">
                    <input type="hidden" name="sequence_id" id="approve_sequence_id">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    
                    <div class="mb-4 p-3 bg-blue-50 rounded-lg">
                        <p class="text-sm text-gray-600">
                            <span class="font-medium">Séquence:</span> 
                            <span id="approve_sequence_code" class="font-semibold text-blue-600"></span>
                        </p>
                    </div>
                    
                    <div class="mb-4 bg-yellow-50 p-3 rounded-lg">
                        <p class="text-sm text-yellow-700">
                            <i class="fas fa-info-circle mr-1"></i>
                            Êtes-vous sûr de vouloir approuver cette séquence ?
                        </p>
                    </div>
                    
                    <div class="flex items-center justify-end space-x-3">
                        <button type="button" onclick="closeModal('approveModal')" 
                                class="px-4 py-2 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 transition-colors">
                            Annuler
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors flex items-center">
                            <i class="fas fa-check-circle mr-2"></i>Approuver
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Reject Modal -->
    <div id="rejectModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50 modal">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-gray-900">Rejeter la séquence</h3>
                    <button onclick="closeModal('rejectModal')" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <form method="POST" action="approvals.php">
                    <input type="hidden" name="action" value="reject">
                    <input type="hidden" name="sequence_id" id="reject_sequence_id">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    
                    <div class="mb-4 p-3 bg-red-50 rounded-lg">
                        <p class="text-sm text-gray-600">
                            <span class="font-medium">Séquence:</span> 
                            <span id="reject_sequence_code" class="font-semibold text-red-600"></span>
                        </p>
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Raison du rejet <span class="text-red-500">*</span>
                        </label>
                        <textarea name="rejection_reason" rows="4" required
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                  placeholder="Expliquez pourquoi cette séquence est rejetée..."></textarea>
                        <p class="text-xs text-gray-500 mt-1">
                            Cette raison sera visible par le consultant.
                        </p>
                    </div>
                    
                    <div class="flex items-center justify-end space-x-3">
                        <button type="button" onclick="closeModal('rejectModal')" 
                                class="px-4 py-2 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 transition-colors">
                            Annuler
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors flex items-center">
                            <i class="fas fa-times-circle mr-2"></i>Rejeter
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Changes Request Modal -->
    <div id="changesModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50 modal">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-gray-900">Demander des modifications</h3>
                    <button onclick="closeModal('changesModal')" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <form method="POST" action="approvals.php">
                    <input type="hidden" name="action" value="request_changes">
                    <input type="hidden" name="sequence_id" id="changes_sequence_id">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    
                    <div class="mb-4 p-3 bg-orange-50 rounded-lg">
                        <p class="text-sm text-gray-600">
                            <span class="font-medium">Séquence:</span> 
                            <span id="changes_sequence_code" class="font-semibold text-orange-600"></span>
                        </p>
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Modifications requises <span class="text-red-500">*</span>
                        </label>
                        <textarea name="rejection_reason" rows="4" required
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                  placeholder="Décrivez les modifications nécessaires..."></textarea>
                        <p class="text-xs text-gray-500 mt-1">
                            Le consultant devra modifier la séquence selon ces instructions.
                        </p>
                    </div>
                    
                    <div class="flex items-center justify-end space-x-3">
                        <button type="button" onclick="closeModal('changesModal')" 
                                class="px-4 py-2 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 transition-colors">
                            Annuler
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 bg-orange-600 text-white rounded-lg hover:bg-orange-700 transition-colors flex items-center">
                            <i class="fas fa-edit mr-2"></i>Demander
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Resubmit Modal for Consultants -->
    <div id="resubmitModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50 modal">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
            <div class="mt-3">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-medium text-gray-900">Soumettre à nouveau</h3>
                    <button onclick="closeModal('resubmitModal')" class="text-gray-400 hover:text-gray-600">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <form method="POST" action="approvals.php">
                    <input type="hidden" name="action" value="resubmit">
                    <input type="hidden" name="sequence_id" id="resubmit_sequence_id">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    
                    <div class="mb-4 p-3 bg-blue-50 rounded-lg">
                        <p class="text-sm text-gray-600">
                            <span class="font-medium">Séquence:</span> 
                            <span id="resubmit_sequence_code" class="font-semibold text-blue-600"></span>
                        </p>
                    </div>
                    
                    <div class="mb-4">
                        <p class="text-sm text-gray-700 mb-3">
                            Avez-vous apporté les modifications demandées ?
                        </p>
                        <div class="bg-yellow-50 border-l-4 border-yellow-400 p-3">
                            <p class="text-xs text-yellow-700">
                                <i class="fas fa-info-circle mr-1"></i>
                                La séquence sera soumise pour approbation à nouveau.
                            </p>
                        </div>
                    </div>
                    
                    <div class="flex items-center justify-end space-x-3">
                        <button type="button" onclick="closeModal('resubmitModal')" 
                                class="px-4 py-2 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 transition-colors">
                            Annuler
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors flex items-center">
                            <i class="fas fa-paper-plane mr-2"></i>Soumettre
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    // Sidebar toggle
    let sidebarCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
    const sidebar = document.querySelector('.sidebar');
    const mainContent = document.querySelector('.main-content');
    const toggleIcon = document.querySelector('#sidebarToggle i');
    
    function applySidebarState() {
        if (sidebarCollapsed) {
            sidebar.classList.add('collapsed');
            mainContent.classList.remove('ml-64');
            mainContent.classList.add('ml-16');
            toggleIcon.classList.remove('fa-chevron-left');
            toggleIcon.classList.add('fa-chevron-right');
        } else {
            sidebar.classList.remove('collapsed');
            mainContent.classList.remove('ml-16');
            mainContent.classList.add('ml-64');
            toggleIcon.classList.remove('fa-chevron-right');
            toggleIcon.classList.add('fa-chevron-left');
        }
        localStorage.setItem('sidebarCollapsed', sidebarCollapsed);
    }
    
    applySidebarState();
    
    document.getElementById('sidebarToggle').addEventListener('click', function() {
        sidebarCollapsed = !sidebarCollapsed;
        applySidebarState();
    });

    // Modal functions
    function openApproveModal(sequenceId, sequenceCode) {
        document.getElementById('approve_sequence_id').value = sequenceId;
        document.getElementById('approve_sequence_code').textContent = sequenceCode;
        document.getElementById('approveModal').classList.remove('hidden');
    }

    function openRejectModal(sequenceId, sequenceCode) {
        document.getElementById('reject_sequence_id').value = sequenceId;
        document.getElementById('reject_sequence_code').textContent = sequenceCode;
        document.getElementById('rejectModal').classList.remove('hidden');
    }

    function openChangesModal(sequenceId, sequenceCode) {
        document.getElementById('changes_sequence_id').value = sequenceId;
        document.getElementById('changes_sequence_code').textContent = sequenceCode;
        document.getElementById('changesModal').classList.remove('hidden');
    }

    function openResubmitModal(sequenceId, sequenceCode) {
        document.getElementById('resubmit_sequence_id').value = sequenceId;
        document.getElementById('resubmit_sequence_code').textContent = sequenceCode;
        document.getElementById('resubmitModal').classList.remove('hidden');
    }
    
    function viewQueueItem(uuid) {
        // Implement queue item view modal or redirect
        alert('View queue item: ' + uuid);
    }

    function closeModal(modalId) {
        document.getElementById(modalId).classList.add('hidden');
    }

    // Close modals when clicking outside
    window.onclick = function(event) {
        const modals = ['approveModal', 'rejectModal', 'changesModal', 'resubmitModal'];
        modals.forEach(modalId => {
            const modal = document.getElementById(modalId);
            if (event.target == modal) {
                modal.classList.add('hidden');
            }
        });
    }

    // Close modals with Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const modals = ['approveModal', 'rejectModal', 'changesModal', 'resubmitModal'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (!modal.classList.contains('hidden')) {
                    modal.classList.add('hidden');
                }
            });
        }
    });

    // Auto-hide toasts after 5 seconds
    setTimeout(function() {
        const toasts = document.querySelectorAll('.toast');
        toasts.forEach(toast => {
            toast.style.transition = 'opacity 0.5s, transform 0.5s';
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(100%)';
            setTimeout(() => toast.remove(), 500);
        });
    }, 5000);

    // Form validation
    document.querySelectorAll('form[method="POST"]').forEach(form => {
        form.addEventListener('submit', function(e) {
            const textareas = this.querySelectorAll('textarea[required]');
            textareas.forEach(textarea => {
                if (!textarea.value.trim()) {
                    e.preventDefault();
                    alert('Veuillez remplir tous les champs obligatoires.');
                }
            });
        });
    });

    // Highlight rows on hover
    document.querySelectorAll('tbody tr').forEach(row => {
        row.addEventListener('mouseenter', function() {
            this.classList.add('bg-gray-50');
        });
        row.addEventListener('mouseleave', function() {
            this.classList.remove('bg-gray-50');
        });
    });
    </script>
</body>
</html>