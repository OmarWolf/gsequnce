<?php
// src/Repositories/SequenceRepository.php
namespace SSD\Repositories;

use PDO;
use Exception;

class SequenceRepository {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Get active sequences
     */
    public function getActiveSequences($siteId = null) {
        try {
            $sql = "SELECT 
                        pseq.sequence_id,
                        pseq.code_sequence,
                        pseq.titre_ouvrage,
                        pseq.client_name,
                        pseq.date_debut,
                        s.nom as site_name,
                        s.site_id
                    FROM production_sequences pseq
                    INNER JOIN sites s ON pseq.site_id = s.site_id
                    WHERE pseq.date_fin IS NULL";
            
            $params = [];
            
            if ($siteId) {
                $sql .= " AND pseq.site_id = :site_id";
                $params[':site_id'] = $siteId;
            }
            
            $sql .= " ORDER BY pseq.date_debut DESC LIMIT 100";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error in getActiveSequences: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get sequence by ID
     */
    public function getById($sequenceId) {
        try {
            $sql = "SELECT 
                        pseq.*,
                        s.nom as site_name,
                        m.machine_name
                    FROM production_sequences pseq
                    LEFT JOIN sites s ON pseq.site_id = s.site_id
                    LEFT JOIN machines m ON pseq.machine_id = m.machine_id
                    WHERE pseq.sequence_id = :sequence_id";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':sequence_id' => $sequenceId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error in getById: " . $e->getMessage());
            return null;
        }
    }
}