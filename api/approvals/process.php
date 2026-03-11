<?php
// api/approvals/process.php
header('Content-Type: application/json');
require_once '../../config/Database.php';
require_once '../../config/Auth.php';

session_start();

function jsonResponse($success, $message, $data = []) {
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}

// Check authentication
if (!isset($_SESSION['user_id'])) {
    jsonResponse(false, 'Not authenticated');
}

try {
    $db = SSD\Config\Database::getInstance()->getConnection();
    $auth = new SSD\Config\Auth();
    
    // Check if user has approval permission
    if (!$auth->hasPermission('APPROVAL_MANAGE')) {
        jsonResponse(false, 'Access denied');
    }
    
    // Get POST data
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        jsonResponse(false, 'Invalid input data');
    }
    
    $queue_id = $input['queue_id'] ?? 0;
    $action = $input['action'] ?? '';
    $notes = $input['notes'] ?? '';
    
    if (!$queue_id) {
        jsonResponse(false, 'Queue ID is required');
    }
    
    if ($action === 'approve') {
        // Call stored procedure
        $stmt = $db->prepare("CALL ApproveSequenceUpdate(?, ?, ?)");
        $stmt->execute([$queue_id, $_SESSION['user_id'], $notes]);
        
        // Get result
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor(); // Important for next queries
        
        // Get the approved sequence data
        if ($result && isset($result['sequence_id'])) {
            $seqStmt = $db->prepare("
                SELECT sequence_id, code_sequence, titre_ouvrage 
                FROM production_sequences 
                WHERE sequence_id = ?
            ");
            $seqStmt->execute([$result['sequence_id']]);
            $sequence = $seqStmt->fetch(PDO::FETCH_ASSOC);
            
            jsonResponse(true, 'Sequence approved successfully', [
                'sequence' => $sequence,
                'result' => $result
            ]);
        } else {
            jsonResponse(false, 'Approval failed - no sequence ID returned');
        }
        
    } elseif ($action === 'reject') {
        // Call reject procedure
        $stmt = $db->prepare("CALL RejectSequenceRequest(?, ?, ?)");
        $stmt->execute([$queue_id, $_SESSION['user_id'], $notes]);
        
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        
        jsonResponse(true, 'Request rejected successfully', $result);
        
    } else {
        jsonResponse(false, 'Invalid action. Must be "approve" or "reject"');
    }
    
} catch (Exception $e) {
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
?>