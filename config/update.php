<?php
// api/sequences/update.php
// Enable error reporting
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Set JSON header first
header('Content-Type: application/json; charset=utf-8');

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
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

// Check permission
if (!$auth->hasPermission('SEQUENCE_UPDATE')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

// Get database connection
try {
    $db = Database::getInstance()->getConnection();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

// Get POST data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Get form data
        $data = $_POST;
        
        // Validate required fields
        $errors = [];
        $required = [
            'sequence_id' => 'Sequence ID',
            'site_id' => 'Site',
            'client_id' => 'Client',
            'decortiqueur_id' => 'Décortiqueur',
            'titre_ouvrage' => 'Titre Ouvrage',
            'pds_fabrication' => 'Poids Fabrication',
            'pds_facturation' => 'Poids Facturation',
            'type_ouvrage' => 'Type Ouvrage',
            'assemblage' => 'Assemblage',
            'etat_sequence' => 'État Sequence',
            'production_date' => 'Date Production',
            'livraison_date' => 'Date Livraison',
            'a_liver' => 'À Livrer',
            'point_date' => 'Point Date',
            'numero_pesage' => 'Numéro Pesage',
            'dossier_numro' => 'Dossier Numéro',
            'code_chantier' => 'Code Chantier',
            'chantier' => 'Chantier'
        ];
        
        foreach ($required as $field => $fieldName) {
            if (empty($data[$field])) {
                $errors[$field] = "$fieldName is required";
            }
        }
        
        // Validate dates
        if (!empty($data['production_date']) && !empty($data['livraison_date'])) {
            if (strtotime($data['livraison_date']) <= strtotime($data['production_date'])) {
                $errors['livraison_date'] = 'La date de livraison doit être après la date de production';
            }
        }
        
        if (!empty($data['production_date']) && !empty($data['point_date'])) {
            if (strtotime($data['point_date']) <= strtotime($data['production_date'])) {
                $errors['point_date'] = 'La date de point doit être après la date de production';
            }
        }
        
        if (!empty($errors)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Validation failed', 'errors' => $errors]);
            exit;
        }
        
        // Check if sequence exists and is not locked
        $stmt = $db->prepare("SELECT is_locked FROM production_sequences WHERE sequence_id = ?");
        $stmt->execute([$data['sequence_id']]);
        $sequence = $stmt->fetch();
        
        if (!$sequence) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Sequence not found']);
            exit;
        }
        
        if ($sequence['is_locked']) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Sequence is locked and cannot be edited']);
            exit;
        }
        
        // Get current user
        $user = $auth->getUser();
        $userId = $user['id'] ?? ($_SESSION['user_id'] ?? 1);
        
        // Check if sequence_arret should be set
        $sequenceArret = isset($data['sequence_arret']) && $data['sequence_arret'] == 1 ? 1 : 0;
        
        // Check if encours_fabrication should be set
        $encoursFabrication = isset($data['encours_fabrication']) && $data['encours_fabrication'] == 1 ? 1 : 0;
        
        // Update sequence
        $stmt = $db->prepare("
            UPDATE production_sequences SET 
                site_id = :site_id,
                client_id = :client_id,
                decortiqueur_id = :decortiqueur_id,
                code_dcortiquer = :code_dcortiquer,
                titre_ouvrage = :titre_ouvrage,
                pds_fabrication = :pds_fabrication,
                pds_facturation = :pds_facturation,
                encours_fabrication = :encours_fabrication,
                type_ouvrage = :type_ouvrage,
                assemblage = :assemblage,
                a_liver = :a_liver,
                etat_sequence = :etat_sequence,
                production_date = :production_date,
                livraison_date = :livraison_date,
                point_date = :point_date,
                numero_pesage = :numero_pesage,
                dossier_numro = :dossier_numro,
                code_chantier = :code_chantier,
                chantier = :chantier,
                commentaire1 = :commentaire1,
                commentaire2 = :commentaire2,
                sequence_arret = :sequence_arret,
                nature_arret = :nature_arret,
                date_arret = :date_arret,
                heure_arret = :heure_arret,
                updated_by = :updated_by,
                updated_at = NOW()
            WHERE sequence_id = :sequence_id
        ");
        
        // Prepare parameters
        $params = [
            ':sequence_id' => $data['sequence_id'],
            ':site_id' => $data['site_id'],
            ':client_id' => $data['client_id'],
            ':decortiqueur_id' => $data['decortiqueur_id'],
            ':code_dcortiquer' => $data['code_dcortiquer'] ?? '',
            ':titre_ouvrage' => $data['titre_ouvrage'],
            ':pds_fabrication' => $data['pds_fabrication'],
            ':pds_facturation' => $data['pds_facturation'],
            ':encours_fabrication' => $encoursFabrication,
            ':type_ouvrage' => $data['type_ouvrage'],
            ':assemblage' => $data['assemblage'],
            ':a_liver' => $data['a_liver'],
            ':etat_sequence' => $data['etat_sequence'],
            ':production_date' => $data['production_date'],
            ':livraison_date' => $data['livraison_date'],
            ':point_date' => $data['point_date'],
            ':numero_pesage' => $data['numero_pesage'],
            ':dossier_numro' => $data['dossier_numro'],
            ':code_chantier' => $data['code_chantier'],
            ':chantier' => $data['chantier'],
            ':commentaire1' => $data['commentaire1'] ?? '',
            ':commentaire2' => $data['commentaire2'] ?? '',
            ':sequence_arret' => $sequenceArret,
            ':nature_arret' => $data['nature_arret'] ?? '',
            ':date_arret' => !empty($data['date_arret']) ? $data['date_arret'] : null,
            ':heure_arret' => $data['heure_arret'] ?? '',
            ':updated_by' => $userId
        ];
        
        // Execute query
        $result = $stmt->execute($params);
        
        if (!$result) {
            $errorInfo = $stmt->errorInfo();
            throw new Exception("Database error: " . ($errorInfo[2] ?? 'Unknown error'));
        }
        
        // Return success
        echo json_encode([
            'success' => true,
            'message' => 'Sequence updated successfully',
            'sequence_id' => $data['sequence_id']
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Error updating sequence: ' . $e->getMessage()
        ]);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}