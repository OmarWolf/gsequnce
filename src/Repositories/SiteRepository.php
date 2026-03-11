<?php
// src/Repositories/SiteRepository.php
namespace SSD\Repositories;

use PDO;
use Exception;

class SiteRepository {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Get all active sites
     */
    public function getAllActive() {
        try {
            $sql = "SELECT site_id, nom, code, ville, pays 
                    FROM sites 
                    WHERE active = 1 
                    ORDER BY nom ASC";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error in getAllActive: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get site by ID
     */
    public function getById($siteId) {
        try {
            $sql = "SELECT * FROM sites WHERE site_id = :site_id AND active = 1";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':site_id' => $siteId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error in getById: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Get machines for a site
     */
    public function getMachines($siteId) {
        try {
            $sql = "SELECT machine_id as id, machine_name as name, machine_code 
                    FROM machines 
                    WHERE site_id = :site_id AND active = 1 
                    ORDER BY machine_name ASC";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':site_id' => $siteId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error in getMachines: " . $e->getMessage());
            return [];
        }
    }
}