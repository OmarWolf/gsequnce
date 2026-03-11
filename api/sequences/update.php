<?php
// api/sequences/update.php - WITH APPROVAL WORKFLOW AND FIXED PRODUCTION STATUS
header('Content-Type: application/json');

// Enable errors for debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();

// Simple response function
function jsonResponse($success, $message, $data = []) {
    $response = ['success' => $success, 'message' => $message];
    if (!empty($data)) $response['data'] = $data;
    echo json_encode($response, JSON_PRETTY_PRINT);
    exit;
}

// Check authentication
if (!isset($_SESSION['user_id'])) {
    jsonResponse(false, 'Not authenticated');
}

// Validate CSRF token
$csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($csrfToken) || !hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
    jsonResponse(false, 'Invalid CSRF token');
}

// Check if config exists
$configDir = dirname(dirname(dirname(__FILE__))) . '/config';
if (!file_exists($configDir . '/Database.php')) {
    jsonResponse(false, 'Database config not found');
}

// Include config
require_once $configDir . '/Database.php';
require_once $configDir . '/Auth.php';

// Check permissions
$auth = new SSD\Config\Auth();
if (!$auth->isLoggedIn() || !$auth->hasPermission('SEQUENCE_UPDATE')) {
    jsonResponse(false, 'Access denied');
}

try {
    // Get database
    $db = SSD\Config\Database::getInstance()->getConnection();
    $userId = $_SESSION['user_id'];
    
    // Get POST data
    $data = $_POST;
    
    // Debug: Log received data
    error_log("Received POST data: " . print_r($data, true));
    
    // Check required fields
    if (empty($data['sequence_id'])) {
        jsonResponse(false, 'Field sequence_id is required');
    }
    
    // Get user's role level to determine approval requirements
    $stmt = $db->prepare("
        SELECT COALESCE(MAX(r.level), 0) as level
        FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = ?
    ");
    $stmt->execute([$userId]);
    $result = $stmt->fetch();
    $userLevel = $result['level'] ?? 0;
    
    // Determine if user is admin (level >= 80)
    $isAdmin = $userLevel >= 80;
    $needsApproval = !$isAdmin;
    
    // Check if sequence exists and get current data
    $check = $db->prepare("
        SELECT ps.*, 
               CONCAT(u.first_name, ' ', u.last_name) as created_by_name
        FROM production_sequences ps
        LEFT JOIN users u ON ps.created_by = u.id
        WHERE ps.sequence_id = ?
    ");
    $check->execute([$data['sequence_id']]);
    $existingSequence = $check->fetch(PDO::FETCH_ASSOC);
    
    if (!$existingSequence) {
        jsonResponse(false, 'Sequence not found');
    }
    
    // Check if sequence is locked
    if (!empty($existingSequence['is_locked']) && $existingSequence['is_locked'] == 1) {
        jsonResponse(false, 'This sequence is locked and cannot be edited');
    }
    
    // Check if sequence is already approved and user is not admin
    if ($existingSequence['approval_status'] === 'APPROVED' && !$isAdmin) {
        jsonResponse(false, 'Approved sequences cannot be edited by consultants. Please contact an administrator.');
    }
    
    // Check if approval queue table exists
    $queueTableExists = false;
    try {
        $queueCheck = $db->query("SHOW TABLES LIKE 'sequence_approval_queue'");
        $queueTableExists = $queueCheck->rowCount() > 0;
    } catch (Exception $e) {
        $queueTableExists = false;
    }
    
    // ================ PREPARE BASE UPDATE DATA ================
    $updateData = [
        'site_id' => isset($data['site_id']) ? (int)$data['site_id'] : (int)$existingSequence['site_id'],
        'client_id' => isset($data['client_id']) ? (int)$data['client_id'] : (int)$existingSequence['client_id'],
        'decortiqueur_id' => isset($data['decortiqueur_id']) ? (int)$data['decortiqueur_id'] : (int)$existingSequence['decortiqueur_id'],
        'titre_ouvrage' => isset($data['titre_ouvrage']) ? trim($data['titre_ouvrage']) : $existingSequence['titre_ouvrage'],
        'type_ouvrage' => isset($data['type_ouvrage']) ? trim($data['type_ouvrage']) : ($existingSequence['type_ouvrage'] ?? ''),
        'assemblage' => isset($data['assemblage']) ? trim($data['assemblage']) : ($existingSequence['assemblage'] ?? ''),
        'production_date' => $data['production_date'] ?? $existingSequence['production_date'],
        'livraison_date' => $data['livraison_date'] ?? $existingSequence['livraison_date'],
        'point_date' => $data['point_date'] ?? $existingSequence['point_date'],
        'pds_fabrication' => isset($data['pds_fabrication']) ? (float)($data['pds_fabrication']) : (float)($existingSequence['pds_fabrication'] ?? 0),
        'pds_facturation' => isset($data['pds_facturation']) ? (float)($data['pds_facturation']) : (float)($existingSequence['pds_facturation'] ?? 0),
        'a_liver' => isset($data['a_liver']) ? trim($data['a_liver']) : ($existingSequence['a_liver'] ?? ''),
        'numero_pesage' => isset($data['numero_pesage']) ? trim($data['numero_pesage']) : ($existingSequence['numero_pesage'] ?? ''),
        'dossier_numro' => isset($data['dossier_numro']) ? trim($data['dossier_numro']) : ($existingSequence['dossier_numro'] ?? ''),
        'code_chantier' => isset($data['code_chantier']) ? trim($data['code_chantier']) : ($existingSequence['code_chantier'] ?? ''),
        'chantier' => isset($data['chantier']) ? trim($data['chantier']) : ($existingSequence['chantier'] ?? ''),
        'code_dcortiquer' => isset($data['code_dcortiquer']) ? trim($data['code_dcortiquer']) : ($existingSequence['code_dcortiquer'] ?? ''),
        'commentaire1' => isset($data['commentaire1']) ? trim($data['commentaire1']) : ($existingSequence['commentaire1'] ?? ''),
        'commentaire2' => isset($data['commentaire2']) ? trim($data['commentaire2']) : ($existingSequence['commentaire2'] ?? ''),
        'nature_arret' => isset($data['nature_arret']) ? trim($data['nature_arret']) : ($existingSequence['nature_arret'] ?? ''),
        'raison_arret' => isset($data['raison_arret']) ? trim($data['raison_arret']) : ($existingSequence['raison_arret'] ?? ''),
        'description_arret' => isset($data['description_arret']) ? trim($data['description_arret']) : ($existingSequence['description_arret'] ?? ''),
        'date_arret' => $data['date_arret'] ?? $existingSequence['date_arret'],
        'heure_debut_arret' => $data['heure_debut_arret'] ?? $existingSequence['heure_debut_arret'],
        'heure_fin_arret' => $data['heure_fin_arret'] ?? $existingSequence['heure_fin_arret'],
        'duree_arret_heures' => isset($data['duree_arret_heures']) ? (int)($data['duree_arret_heures']) : (int)($existingSequence['duree_arret_heures'] ?? 0),
        'duree_arret_minutes' => isset($data['duree_arret_minutes']) ? (int)($data['duree_arret_minutes']) : (int)($existingSequence['duree_arret_minutes'] ?? 0),
        'sequence_arret' => isset($data['sequence_arret']) ? 1 : ($existingSequence['sequence_arret'] ?? 0),
        'code_sequence' => isset($data['code_sequence']) ? trim($data['code_sequence']) : $existingSequence['code_sequence']
    ];
    
    // ================ FIXED PRODUCTION STATUS HANDLING ================
    // Get the selected production status from the form
    $productionStatus = $data['production_status'] ?? null;
    
    // Determine old production status for change tracking
    $oldProductionStatus = null;
    if ($existingSequence['encours_fabrication'] == 1) {
        $oldProductionStatus = 'fabrication';
    } elseif ($existingSequence['etat_sequence'] == 10 || $existingSequence['etat_sequence'] == 30) {
        $oldProductionStatus = 'production';
    } elseif ($existingSequence['etat_sequence'] == 99) {
        $oldProductionStatus = 'acheve';
    } else {
        $oldProductionStatus = 'fabrication'; // default
    }
    
    $newProductionStatus = $oldProductionStatus; // Default to old value
    
    // CRITICAL FIX: Properly set the database fields based on production_status
    // This ensures mutual exclusivity - only ONE field should have a value
    // Valid etat_sequence values: 0, 10, 20, 30, 99
    if ($productionStatus === 'fabrication') {
        // En Fabrication: encours_fabrication = 1, etat_sequence = 0 (valid)
        $updateData['encours_fabrication'] = 1;
        $updateData['etat_sequence'] = 0;
        $newProductionStatus = 'fabrication';
    } 
    elseif ($productionStatus === 'production') {
        // En Production: encours_fabrication = 0, etat_sequence = 10 (valid)
        $updateData['encours_fabrication'] = 0;
        $updateData['etat_sequence'] = 10;
        $newProductionStatus = 'production';
    } 
    elseif ($productionStatus === 'acheve') {
        // Production Achevé: encours_fabrication = 0, etat_sequence = 99 (valid - was 999)
        $updateData['encours_fabrication'] = 0;
        $updateData['etat_sequence'] = 99;
        $newProductionStatus = 'acheve';
    } 
    else {
        // If no status provided, keep existing values but ensure consistency
        // CRITICAL FIX: Clean up inconsistent state (both fields set)
        if ($existingSequence['encours_fabrication'] == 1 && !empty($existingSequence['etat_sequence'])) {
            // Inconsistent state - prioritize encours_fabrication (En Fabrication)
            $updateData['encours_fabrication'] = 1;
            $updateData['etat_sequence'] = 0;
            $newProductionStatus = 'fabrication';
            error_log("Fixed inconsistent state: had both encours_fab and etat_seq, set to fabrication");
        } elseif ($existingSequence['encours_fabrication'] == 0 && empty($existingSequence['etat_sequence'])) {
            // Default to fabrication if nothing is set
            $updateData['encours_fabrication'] = 1;
            $updateData['etat_sequence'] = 0;
            $newProductionStatus = 'fabrication';
        } else {
            // Use existing valid values
            $updateData['encours_fabrication'] = $existingSequence['encours_fabrication'] ?? 0;
            // Ensure etat_sequence is valid (0, 10, 20, 30, 99) - default to 10 if invalid
            $existingEtat = $existingSequence['etat_sequence'] ?? 10;
            $updateData['etat_sequence'] = in_array($existingEtat, [0, 10, 20, 30, 99]) ? $existingEtat : 10;
        }
    }
    // ================ END FIXED PRODUCTION STATUS HANDLING ================
    
    // For non-admin users, we need to identify what actually changed
    if ($needsApproval) {
        // Calculate what the user actually changed (only editable fields)
        $editableFields = ['sequence_arret', 'nature_arret', 'raison_arret', 'date_arret', 
                           'heure_debut_arret', 'heure_fin_arret', 'duree_arret_heures', 
                           'duree_arret_minutes', 'description_arret'];
        
        $hasEditableChanges = false;
        foreach ($editableFields as $field) {
            if (isset($data[$field]) && $data[$field] != $existingSequence[$field]) {
                $hasEditableChanges = true;
                break;
            }
        }
        
        // Check if production status changed
        if ($oldProductionStatus !== $newProductionStatus) {
            $hasEditableChanges = true;
        }
        
        // If no changes to editable fields, return early
        if (!$hasEditableChanges) {
            jsonResponse(false, 'No changes detected to editable fields');
        }
    }
    
    // CASE 1: ADMIN - Direct update
    if ($isAdmin) {
        error_log("Admin user - updating sequence directly");
        
        // Build SQL
        $setParts = [];
        $params = [];
        foreach ($updateData as $field => $value) {
            $setParts[] = "$field = ?";
            $params[] = $value;
        }
        
        // Add audit fields
        $setParts[] = "updated_by = ?";
        $params[] = $userId;
        $setParts[] = "updated_at = ?";
        $params[] = date('Y-m-d H:i:s');
        
        $params[] = $data['sequence_id']; // For WHERE clause
        
        $sql = "UPDATE production_sequences SET " . implode(', ', $setParts) . " WHERE sequence_id = ?";
        
        // Execute
        $stmt = $db->prepare($sql);
        $result = $stmt->execute($params);
        
        if ($result && $stmt->rowCount() > 0) {
            // Log to audit if table exists
            try {
                $auditStmt = $db->prepare("
                    INSERT INTO audit_logs (user_id, action_type, entity_type, entity_id, new_values, created_at)
                    VALUES (?, 'UPDATE', 'SEQUENCE', ?, ?, NOW())
                ");
                $auditStmt->execute([
                    $userId,
                    $data['sequence_id'],
                    json_encode(['updated_fields' => array_keys($updateData)], JSON_UNESCAPED_UNICODE)
                ]);
            } catch (Exception $e) {
                // Ignore audit errors
            }
            
            // Prepare response data with production status info
            $statusLabels = [
                'fabrication' => 'En Fabrication',
                'production' => 'En Production',
                'acheve' => 'Production Achevé'
            ];
            
            jsonResponse(true, 'Sequence updated successfully', [
                'sequence_id' => $data['sequence_id'],
                'affected_rows' => $stmt->rowCount(),
                'updated_by' => 'admin',
                'production_status' => [
                    'old' => $statusLabels[$oldProductionStatus] ?? $oldProductionStatus,
                    'new' => $statusLabels[$newProductionStatus] ?? $newProductionStatus,
                    'changed' => ($oldProductionStatus !== $newProductionStatus)
                ]
            ]);
        } else {
            jsonResponse(false, 'No changes made or update failed');
        }
    }
    
    // CASE 2: CONSULTANT - Create update request in approval queue
    if ($needsApproval) {
        error_log("Consultant user - creating update request in approval queue");
        
        if (!$queueTableExists) {
            jsonResponse(false, 'Approval queue system not configured. Please contact administrator.');
        }
        
        // Check if there's already a pending update for this sequence
        $pendingCheck = $db->prepare("
            SELECT COUNT(*) as count FROM sequence_approval_queue 
            WHERE JSON_EXTRACT(sequence_data, '$.sequence_id') = ? 
            AND status = 'PENDING'
            AND JSON_EXTRACT(sequence_data, '$.request_type') = 'UPDATE'
        ");
        $pendingCheck->execute([$data['sequence_id']]);
        $pendingResult = $pendingCheck->fetch();
        
        if ($pendingResult['count'] > 0) {
            jsonResponse(false, 'There is already a pending update request for this sequence');
        }
        
        // Prepare the update request data
        $requestData = [
            'request_type' => 'UPDATE',
            'sequence_id' => (int)$data['sequence_id'],
            'original_data' => [
                'sequence_num' => $existingSequence['sequence_num'],
                'code_sequence' => $existingSequence['code_sequence'],
                'site_id' => $existingSequence['site_id'],
                'client_id' => $existingSequence['client_id'],
                'decortiqueur_id' => $existingSequence['decortiqueur_id'],
                'titre_ouvrage' => $existingSequence['titre_ouvrage'],
                'pds_fabrication' => $existingSequence['pds_fabrication'],
                'pds_facturation' => $existingSequence['pds_facturation'],
                'approval_status' => $existingSequence['approval_status'],
                'encours_fabrication' => $existingSequence['encours_fabrication'],
                'etat_sequence' => $existingSequence['etat_sequence']
            ],
            'changes' => []
        ];
        
        // Define status labels for display
        $statusLabels = [
            'fabrication' => 'En Fabrication',
            'production' => 'En Production',
            'acheve' => 'Production Achevé'
        ];
        
        // Track production status change
        if ($oldProductionStatus !== $newProductionStatus) {
            $requestData['changes']['production_status'] = [
                'old' => $statusLabels[$oldProductionStatus] ?? $oldProductionStatus,
                'new' => $statusLabels[$newProductionStatus] ?? $newProductionStatus
            ];
        }
        
        // Only track changes to editable fields
        $editableFields = ['sequence_arret', 'nature_arret', 'raison_arret', 'date_arret', 
                           'heure_debut_arret', 'heure_fin_arret', 'duree_arret_heures', 
                           'duree_arret_minutes', 'description_arret'];
        
        foreach ($editableFields as $field) {
            if (isset($data[$field])) {
                $oldValue = $existingSequence[$field] ?? null;
                $newValue = $data[$field];
                
                // Handle different types for comparison
                if ($field === 'sequence_arret') {
                    if ((int)$oldValue !== (int)$newValue) {
                        $requestData['changes'][$field] = [
                            'old' => (int)$oldValue ? 'Oui' : 'Non',
                            'new' => (int)$newValue ? 'Oui' : 'Non'
                        ];
                    }
                } elseif ($field === 'date_arret' || $field === 'heure_debut_arret' || $field === 'heure_fin_arret') {
                    if ($oldValue !== $newValue) {
                        $requestData['changes'][$field] = [
                            'old' => $oldValue,
                            'new' => $newValue
                        ];
                    }
                } elseif ($field === 'duree_arret_heures' || $field === 'duree_arret_minutes') {
                    if ((int)$oldValue !== (int)$newValue) {
                        $requestData['changes'][$field] = [
                            'old' => (int)$oldValue,
                            'new' => (int)$newValue
                        ];
                    }
                } else {
                    if ((string)$oldValue !== (string)$newValue) {
                        $requestData['changes'][$field] = [
                            'old' => $oldValue,
                            'new' => $newValue
                        ];
                    }
                }
            }
        }
        
        $requestData['new_data'] = $updateData;
        
        // If no changes, return early
        if (empty($requestData['changes'])) {
            jsonResponse(false, 'No changes detected to editable fields');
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
            ':sequence_data' => json_encode($requestData, JSON_UNESCAPED_UNICODE)
        ]);
        
        $queueId = $db->lastInsertId();
        
        // Get request UUID
        $uuidStmt = $db->prepare("SELECT request_uuid FROM sequence_approval_queue WHERE queue_id = ?");
        $uuidStmt->execute([$queueId]);
        $uuidResult = $uuidStmt->fetch();
        $requestUuid = $uuidResult['request_uuid'] ?? null;
        
        // Send notifications to admins
        try {
            $notifTableCheck = $db->query("SHOW TABLES LIKE 'notifications'");
            $notificationsTableExists = $notifTableCheck->rowCount() > 0;
            
            if ($notificationsTableExists) {
                // Get admin users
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
                
                $changeCount = count($requestData['changes']);
                $changeDescription = [];
                foreach ($requestData['changes'] as $field => $change) {
                    $fieldName = str_replace('_', ' ', $field);
                    $changeDescription[] = "$fieldName: {$change['old']} → {$change['new']}";
                }
                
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
                        'Mise à jour de séquence en attente',
                        "$requesterName a demandé des modifications sur la séquence {$existingSequence['code_sequence']}.\nModifications: " . implode(', ', $changeDescription),
                        "../../public/approvals.php?queue_id=$queueId&type=update"
                    ]);
                }
            }
        } catch (Exception $e) {
            error_log("Notification error: " . $e->getMessage());
            // Continue even if notifications fail
        }
        
        // Optionally lock the sequence while update is pending
        $lockStmt = $db->prepare("UPDATE production_sequences SET is_locked = 1 WHERE sequence_id = ?");
        $lockStmt->execute([$data['sequence_id']]);
        
        jsonResponse(true, 'Update request submitted for approval', [
            'queue_id' => $queueId,
            'request_uuid' => $requestUuid,
            'sequence_id' => $data['sequence_id'],
            'sequence_code' => $existingSequence['code_sequence'],
            'changes_count' => count($requestData['changes']),
            'status' => 'PENDING',
            'needs_approval' => true,
            'production_status' => [
                'old' => $statusLabels[$oldProductionStatus] ?? $oldProductionStatus,
                'new' => $statusLabels[$newProductionStatus] ?? $newProductionStatus,
                'changed' => ($oldProductionStatus !== $newProductionStatus)
            ],
            'redirect' => '../../public/approvals.php?my_pending=1'
        ]);
    }
    
} catch (Exception $e) {
    error_log("Update error: " . $e->getMessage());
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
?>