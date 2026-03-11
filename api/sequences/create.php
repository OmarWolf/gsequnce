<?php
// api/sequences/create.php
// Create new production sequence - stores in approval queue for consultants, direct for admins

// Enable error reporting for development
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set JSON header
header('Content-Type: application/json; charset=utf-8');

// Allow CORS if needed
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Simple autoloader
spl_autoload_register(function ($class) {
    $prefix = 'SSD\\';
    $base_dir = __DIR__ . '/../../config/';
    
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
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../../config/Auth.php';

use SSD\Config\Auth;
use SSD\Config\Database;

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check authentication
$auth = new Auth();
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    echo json_encode([
        'success' => false, 
        'message' => 'Authentication required',
        'code' => 'AUTH_REQUIRED'
    ]);
    exit;
}

// Check permission
if (!$auth->hasPermission('SEQUENCE_CREATE')) {
    http_response_code(403);
    echo json_encode([
        'success' => false, 
        'message' => 'Insufficient permissions',
        'code' => 'PERMISSION_DENIED'
    ]);
    exit;
}

// Get database connection
try {
    $db = Database::getInstance()->getConnection();
    // Set PDO error mode to exception
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'message' => 'Database connection failed',
        'error' => $e->getMessage(),
        'code' => 'DB_CONNECTION_FAILED'
    ]);
    exit;
}

// Helper function to check if column exists in table
function columnExists($db, $table, $column) {
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM $table LIKE ?");
        $stmt->execute([$column]);
        return $stmt->rowCount() > 0;
    } catch (Exception $e) {
        return false;
    }
}

// Get user's role level
$userRoleLevel = 0;
$userId = $_SESSION['user_id'] ?? 0;

try {
    // Get user's highest role level
    $stmt = $db->prepare("
        SELECT COALESCE(MAX(r.level), 0) as level
        FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = ?
    ");
    $stmt->execute([$userId]);
    $result = $stmt->fetch();
    $userRoleLevel = $result['level'] ?? 0;
} catch (Exception $e) {
    error_log("Error getting user role level: " . $e->getMessage());
}

// Determine if user is admin (level >= 80) or consultant
$isAdmin = $userRoleLevel >= 80;
$needsApproval = !$isAdmin;

error_log("User role level: $userRoleLevel, Is Admin: " . ($isAdmin ? 'Yes' : 'No') . ", Needs Approval: " . ($needsApproval ? 'Yes' : 'No'));

// Check if approval queue table exists
$queueTableExists = false;
try {
    $stmt = $db->query("SHOW TABLES LIKE 'sequence_approval_queue'");
    $queueTableExists = $stmt->rowCount() > 0;
} catch (Exception $e) {
    $queueTableExists = false;
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false, 
        'message' => 'Method not allowed',
        'code' => 'METHOD_NOT_ALLOWED'
    ]);
    exit;
}

// Validate CSRF token for API requests
$csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
    http_response_code(403);
    echo json_encode([
        'success' => false, 
        'message' => 'Invalid CSRF token',
        'code' => 'CSRF_TOKEN_INVALID'
    ]);
    exit;
}

try {
    // Get POST data
    $data = $_POST;
    
    // Log received data for debugging
    error_log('=== SEQUENCE CREATE API CALL ===');
    error_log('Received data: ' . print_r($data, true));
    error_log('User ID: ' . ($_SESSION['user_id'] ?? 'N/A'));
    
    // Validate required fields
    $errors = [];
    $requiredFields = [
        'sequence_num' => 'Sequence Number',
        'num_squence' => 'Sequence Numéro',
        'code_sequence' => 'Code Sequence',
        'site_id' => 'Site',
        'client_id' => 'Client',
        'decortiqueur_id' => 'Décortiqueur',
        'titre_ouvrage' => 'Titre Ouvrage',
        'type_ouvrage' => 'Type Ouvrage',
        'assemblage' => 'Assemblage',
        'pds_fabrication' => 'Poids Fabrication',
        'pds_facturation' => 'Poids Facturation',
        'a_liver' => 'À Livrer',
        'production_date' => 'Date Production',
        'livraison_date' => 'Date Livraison',
        'point_date' => 'Point Date',
        'numero_pesage' => 'Numéro Pesage',
        'dossier_numro' => 'Dossier Numéro',
        'code_chantier' => 'Code Chantier',
        'chantier' => 'Chantier'
    ];
    
    foreach ($requiredFields as $field => $label) {
        if (empty($data[$field]) && $data[$field] !== '0') {
            $errors[] = "$label is required";
        }
    }
    
    // Validate dates
    if (!empty($data['production_date']) && !empty($data['livraison_date'])) {
        $productionDate = strtotime($data['production_date']);
        $livraisonDate = strtotime($data['livraison_date']);
        
        if ($livraisonDate < $productionDate) {
            $errors[] = "Delivery date cannot be before production date";
        }
    }
    
    // Validate numeric fields
    if (!empty($data['pds_fabrication']) && !is_numeric($data['pds_fabrication'])) {
        $errors[] = "Poids Fabrication must be a number";
    }
    
    if (!empty($data['pds_facturation']) && !is_numeric($data['pds_facturation'])) {
        $errors[] = "Poids Facturation must be a number";
    }
    
    if (!empty($errors)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Validation failed',
            'errors' => $errors,
            'code' => 'VALIDATION_FAILED'
        ]);
        exit;
    }
    
    // Check if sequence code already exists in main table
    $checkStmt = $db->prepare("SELECT COUNT(*) as count FROM production_sequences WHERE code_sequence = ?");
    $checkStmt->execute([$data['code_sequence']]);
    $result = $checkStmt->fetch(PDO::FETCH_ASSOC);
    
    if ($result['count'] > 0) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'Sequence code already exists',
            'code' => 'DUPLICATE_CODE'
        ]);
        exit;
    }
    
    // Check if already pending in queue
    if ($queueTableExists && $needsApproval) {
        $checkQueueStmt = $db->prepare("
            SELECT COUNT(*) as count FROM sequence_approval_queue 
            WHERE JSON_EXTRACT(sequence_data, '$.code_sequence') = ? 
            AND status = 'PENDING'
        ");
        $checkQueueStmt->execute([$data['code_sequence']]);
        $queueResult = $checkQueueStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($queueResult['count'] > 0) {
            http_response_code(409);
            echo json_encode([
                'success' => false,
                'message' => 'This sequence code is already pending approval',
                'code' => 'DUPLICATE_PENDING'
            ]);
            exit;
        }
    }
    
    // Get current user
    $user = $auth->getUser();
    $userId = $user['id'] ?? $_SESSION['user_id'] ?? 0;
    
    // Prepare sequence data as JSON for storage
    $sequenceData = [
        'sequence_num' => (int)$data['sequence_num'],
        'num_squence' => (int)$data['num_squence'],
        'site_id' => (int)$data['site_id'],
        'client_id' => (int)$data['client_id'],
        'decortiqueur_id' => (int)$data['decortiqueur_id'],
        'code_dcortiquer' => $data['code_dcortiquer'] ?? null,
        'code_sequence' => trim($data['code_sequence']),
        'titre_ouvrage' => trim($data['titre_ouvrage']),
        'pds_fabrication' => (float)$data['pds_fabrication'],
        'pds_facturation' => (float)$data['pds_facturation'],
        'type_ouvrage' => trim($data['type_ouvrage']),
        'assemblage' => trim($data['assemblage']),
        'a_liver' => trim($data['a_liver']),
        'production_date' => !empty($data['production_date']) ? $data['production_date'] : null,
        'livraison_date' => !empty($data['livraison_date']) ? $data['livraison_date'] : null,
        'point_date' => !empty($data['point_date']) ? $data['point_date'] : null,
        'numero_pesage' => !empty($data['numero_pesage']) ? trim($data['numero_pesage']) : null,
        'dossier_numro' => !empty($data['dossier_numro']) ? trim($data['dossier_numro']) : null,
        'code_chantier' => !empty($data['code_chantier']) ? trim($data['code_chantier']) : null,
        'chantier' => !empty($data['chantier']) ? trim($data['chantier']) : null,
        'commentaire1' => !empty($data['commentaire1']) ? trim($data['commentaire1']) : null,
        'commentaire2' => !empty($data['commentaire2']) ? trim($data['commentaire2']) : null,
        'encours_fabrication' => isset($data['encours_fabrication']) && $data['encours_fabrication'] == '1' ? 1 : 0,
        'created_by' => (int)$userId,
        'created_at' => date('Y-m-d H:i:s')
    ];
    
    // CASE 1: ADMIN - Direct insertion into production_sequences
    if ($isAdmin) {
        error_log("Admin user - inserting directly into production_sequences");
        
        // Build the SQL dynamically based on available columns
        $fields = array_keys($sequenceData);
        $placeholders = array_map(function($field) {
            return ':' . $field;
        }, $fields);
        
        // Add approval fields
        $fields[] = 'approval_status';
        $placeholders[] = ':approval_status';
        $sequenceData['approval_status'] = 'APPROVED';
        
        $fields[] = 'requires_approval';
        $placeholders[] = ':requires_approval';
        $sequenceData['requires_approval'] = 0;
        
        $fields[] = 'is_locked';
        $placeholders[] = ':is_locked';
        $sequenceData['is_locked'] = 0;
        
        $fields[] = 'etat_sequence';
        $placeholders[] = ':etat_sequence';
        $sequenceData['etat_sequence'] = 10; // Créée
        
        $fields[] = 'approved_by';
        $placeholders[] = ':approved_by';
        $sequenceData['approved_by'] = $userId;
        
        $fields[] = 'approved_at';
        $placeholders[] = ':approved_at';
        $sequenceData['approved_at'] = date('Y-m-d H:i:s');
        
        $sql = "INSERT INTO production_sequences (" . implode(', ', $fields) . ") 
                VALUES (" . implode(', ', $placeholders) . ")";
        
        // Prepare parameters for PDO
        $params = [];
        foreach ($sequenceData as $key => $value) {
            $params[':' . $key] = $value;
        }
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        
        $sequenceId = $db->lastInsertId();
        
        error_log("Sequence created by admin. ID: $sequenceId, Code: " . $sequenceData['code_sequence']);
        
        // Return success response
        http_response_code(201);
        echo json_encode([
            'success' => true,
            'message' => 'Sequence created successfully',
            'sequence_id' => $sequenceId,
            'sequence_code' => $sequenceData['code_sequence'],
            'approval_status' => 'APPROVED',
            'needs_approval' => false,
            'redirect' => '../../public/sequences.php',
            'data' => [
                'id' => $sequenceId,
                'code' => $sequenceData['code_sequence'],
                'title' => $sequenceData['titre_ouvrage'],
                'status' => 'APPROVED',
                'created_at' => date('Y-m-d H:i:s')
            ]
        ]);
        exit;
    }
    
    // CASE 2: CONSULTANT - Store in approval queue
    if ($needsApproval) {
        error_log("Consultant user - storing in approval queue");
        
        if (!$queueTableExists) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Approval queue table does not exist. Please contact administrator.',
                'code' => 'QUEUE_TABLE_MISSING'
            ]);
            exit;
        }
        
        // Store in approval queue
        $queueStmt = $db->prepare("
            INSERT INTO sequence_approval_queue (
                requester_id, sequence_data, status, created_at
            ) VALUES (
                :requester_id, :sequence_data, 'PENDING', NOW()
            )
        ");
        
        $queueStmt->execute([
            ':requester_id' => $userId,
            ':sequence_data' => json_encode($sequenceData, JSON_UNESCAPED_UNICODE)
        ]);
        
        $queueId = $db->lastInsertId();
        
        // Get request UUID
        $uuidStmt = $db->prepare("SELECT request_uuid FROM sequence_approval_queue WHERE queue_id = ?");
        $uuidStmt->execute([$queueId]);
        $uuidResult = $uuidStmt->fetch();
        $requestUuid = $uuidResult['request_uuid'] ?? null;
        
        // Send notifications to admins
        $notificationsTableExists = false;
        try {
            $stmt = $db->query("SHOW TABLES LIKE 'notifications'");
            $notificationsTableExists = $stmt->rowCount() > 0;
        } catch (Exception $e) {
            $notificationsTableExists = false;
        }
        
        if ($notificationsTableExists) {
            // Get admin users (role level >= 80)
            $adminStmt = $db->query("
                SELECT DISTINCT u.id 
                FROM users u
                JOIN user_roles ur ON u.id = ur.user_id
                JOIN roles r ON ur.role_id = r.id
                WHERE r.level >= 80
            ");
            $admins = $adminStmt->fetchAll();
            
            // Get requester name
            $userStmt = $db->prepare("SELECT CONCAT(first_name, ' ', last_name) as name FROM users WHERE id = ?");
            $userStmt->execute([$userId]);
            $userResult = $userStmt->fetch();
            $requesterName = $userResult['name'] ?? 'A consultant';
            
            foreach ($admins as $admin) {
                $notifStmt = $db->prepare("
                    INSERT INTO notifications (
                        user_id, sender_id, title, message, type, action_url, created_at, is_read
                    ) VALUES (
                        ?, ?, ?, ?, 'INFO', ?, NOW(), 0
                    )
                ");
                $notifStmt->execute([
                    $admin['id'],
                    $userId,
                    'Nouvelle séquence en attente',
                    "$requesterName a soumis une nouvelle séquence ({$sequenceData['code_sequence']}) pour approbation.",
                    "../../public/approvals.php?queue_id=$queueId&uuid=$requestUuid"
                ]);
            }
        }
        
        error_log("Sequence stored in approval queue. Queue ID: $queueId, Code: " . $sequenceData['code_sequence']);
        
        // Return success response for queued sequence
        http_response_code(202); // Accepted
        echo json_encode([
            'success' => true,
            'message' => 'Sequence submitted for approval successfully',
            'queue_id' => $queueId,
            'request_uuid' => $requestUuid,
            'sequence_code' => $sequenceData['code_sequence'],
            'approval_status' => 'PENDING',
            'needs_approval' => true,
            'redirect' => '../../public/approvals.php?my_pending=1',
            'data' => [
                'queue_id' => $queueId,
                'code' => $sequenceData['code_sequence'],
                'title' => $sequenceData['titre_ouvrage'],
                'status' => 'PENDING',
                'submitted_at' => date('Y-m-d H:i:s')
            ]
        ]);
        exit;
    }
    
} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    error_log("SQL: " . ($sql ?? 'N/A'));
    error_log("Params: " . print_r($params ?? [], true));
    
    // Check for duplicate entry
    if ($e->errorInfo[1] == 1062) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'Duplicate entry - sequence code or number already exists',
            'error' => $e->getMessage(),
            'code' => 'DUPLICATE_ENTRY'
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Database error occurred',
            'error' => $e->getMessage(),
            'code' => 'DATABASE_ERROR'
        ]);
    }
    
} catch (Exception $e) {
    error_log("General error: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'An unexpected error occurred',
        'error' => $e->getMessage(),
        'code' => 'INTERNAL_ERROR'
    ]);
}