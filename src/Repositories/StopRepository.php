<?php
// src/Repositories/StopRepository.php
namespace SSD\Repositories;

use PDO;
use Exception;

class StopRepository {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Get summary statistics for stops
     */
    public function getAnalysisSummary($filters) {
        try {
            $sql = "SELECT 
                        COALESCE(SUM(ps.stop_duration_hours), 0) as total_hours,
                        COUNT(DISTINCT ps.stop_id) as total_stops,
                        COALESCE(AVG(ps.stop_duration_hours), 0) as avg_duration,
                        COUNT(DISTINCT CASE WHEN ps.stop_end_datetime IS NULL THEN ps.stop_id END) as active_stops,
                        COUNT(DISTINCT CASE WHEN ps.stop_end_datetime IS NOT NULL THEN ps.stop_id END) as resolved_stops
                    FROM production_stops ps
                    INNER JOIN production_sequences pseq ON ps.sequence_id = pseq.sequence_id
                    WHERE 1=1";
            
            $params = [];
            $sql = $this->applyFilters($sql, $params, $filters, 'ps', 'pseq');
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Calculate MTBF and MTTR
            $totalStops = (int)($result['total_stops'] ?? 0);
            $totalHours = (float)($result['total_hours'] ?? 0);
            
            // Get total production time in the period
            $productionTime = $this->getTotalProductionTime($filters);
            
            // RETURN the array explicitly
            return [
                'total_hours' => round($totalHours, 2),
                'total_stops' => $totalStops,
                'avg_duration' => $totalStops > 0 ? round($totalHours / $totalStops, 2) : 0,
                'active_stops' => (int)($result['active_stops'] ?? 0),
                'resolved_stops' => (int)($result['resolved_stops'] ?? 0),
                'mtbf' => $totalStops > 0 ? round($productionTime / $totalStops, 2) : 0,
                'mttr' => $totalStops > 0 ? round($totalHours / $totalStops, 2) : 0
            ];
        } catch (Exception $e) {
            error_log("Error in getAnalysisSummary: " . $e->getMessage());
            // RETURN default values on error
            return [
                'total_hours' => 0,
                'total_stops' => 0,
                'avg_duration' => 0,
                'active_stops' => 0,
                'resolved_stops' => 0,
                'mtbf' => 0,
                'mttr' => 0
            ];
        }
    }
    
    /**
     * Get total production time in the period
     */
    private function getTotalProductionTime($filters) {
        try {
            $sql = "SELECT 
                        SUM(TIMESTAMPDIFF(HOUR, 
                            GREATEST(date_debut, :date_from),
                            LEAST(COALESCE(date_fin, NOW()), :date_to)
                        )) as total_hours
                    FROM production_sequences pseq
                    WHERE date_debut <= :date_to 
                    AND COALESCE(date_fin, NOW()) >= :date_from";
            
            $params = [
                ':date_from' => ($filters['date_from'] ?? date('Y-m-d', strtotime('-30 days'))) . ' 00:00:00',
                ':date_to' => ($filters['date_to'] ?? date('Y-m-d')) . ' 23:59:59'
            ];
            
            if (!empty($filters['site_id'])) {
                $sql .= " AND pseq.site_id = :site_id";
                $params[':site_id'] = $filters['site_id'];
            }
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $result = $stmt->fetchColumn();
            
            return (float)$result ?: 0;
        } catch (Exception $e) {
            error_log("Error in getTotalProductionTime: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Get stops grouped by cause
     */
    public function getStopsByCause($filters) {
        try {
            $sql = "SELECT 
                        ps.stop_cause,
                        COUNT(DISTINCT ps.stop_id) as stop_count,
                        COALESCE(SUM(ps.stop_duration_hours), 0) as total_hours,
                        COALESCE(AVG(ps.stop_duration_hours), 0) as avg_duration,
                        MAX(ps.stop_duration_hours) as max_duration
                    FROM production_stops ps
                    INNER JOIN production_sequences pseq ON ps.sequence_id = pseq.sequence_id
                    WHERE 1=1";
            
            $params = [];
            $sql = $this->applyFilters($sql, $params, $filters, 'ps', 'pseq');
            $sql .= " AND ps.stop_cause IS NOT NULL AND ps.stop_cause != ''";
            $sql .= " GROUP BY ps.stop_cause ORDER BY total_hours DESC";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error in getStopsByCause: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get stops grouped by nature
     */
    public function getStopsByNature($filters) {
        try {
            $sql = "SELECT 
                        ps.nature_arret,
                        COUNT(DISTINCT ps.stop_id) as stop_count,
                        COALESCE(SUM(ps.stop_duration_hours), 0) as total_hours,
                        COALESCE(AVG(ps.stop_duration_hours), 0) as avg_duration
                    FROM production_stops ps
                    INNER JOIN production_sequences pseq ON ps.sequence_id = pseq.sequence_id
                    WHERE 1=1";
            
            $params = [];
            $sql = $this->applyFilters($sql, $params, $filters, 'ps', 'pseq');
            $sql .= " AND ps.nature_arret IS NOT NULL AND ps.nature_arret != ''";
            $sql .= " GROUP BY ps.nature_arret ORDER BY total_hours DESC";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error in getStopsByNature: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get stops grouped by day
     */
    public function getStopsByDay($filters) {
        try {
            $sql = "SELECT 
                        DATE(ps.stop_start_datetime) as stop_date,
                        COUNT(DISTINCT ps.stop_id) as stop_count,
                        COALESCE(SUM(ps.stop_duration_hours), 0) as total_hours
                    FROM production_stops ps
                    INNER JOIN production_sequences pseq ON ps.sequence_id = pseq.sequence_id
                    WHERE 1=1";
            
            $params = [];
            $sql = $this->applyFilters($sql, $params, $filters, 'ps', 'pseq');
            $sql .= " GROUP BY DATE(ps.stop_start_datetime) 
                      ORDER BY stop_date DESC 
                      LIMIT 30";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error in getStopsByDay: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get stops grouped by site
     */
    public function getStopsBySite($filters) {
        try {
            $sql = "SELECT 
                        s.site_id,
                        s.nom as site_name,
                        COUNT(DISTINCT ps.stop_id) as stop_count,
                        COALESCE(SUM(ps.stop_duration_hours), 0) as total_hours,
                        COALESCE(AVG(ps.stop_duration_hours), 0) as avg_duration,
                        COALESCE(AVG(CASE WHEN ps.stop_end_datetime IS NOT NULL THEN ps.stop_duration_hours END), 0) as mttr
                    FROM sites s
                    INNER JOIN production_sequences pseq ON s.site_id = pseq.site_id
                    INNER JOIN production_stops ps ON pseq.sequence_id = ps.sequence_id
                    WHERE s.active = 1";
            
            $params = [];
            
            if (!empty($filters['date_from'])) {
                $sql .= " AND ps.stop_start_datetime >= :date_from";
                $params[':date_from'] = $filters['date_from'] . ' 00:00:00';
            }
            
            if (!empty($filters['date_to'])) {
                $sql .= " AND ps.stop_start_datetime <= :date_to";
                $params[':date_to'] = $filters['date_to'] . ' 23:59:59';
            }
            
            if (!empty($filters['stop_cause'])) {
                $sql .= " AND ps.stop_cause = :stop_cause";
                $params[':stop_cause'] = $filters['stop_cause'];
            }
            
            if (!empty($filters['nature_arret'])) {
                $sql .= " AND ps.nature_arret = :nature_arret";
                $params[':nature_arret'] = $filters['nature_arret'];
            }
            
            $sql .= " GROUP BY s.site_id, s.nom ORDER BY total_hours DESC";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error in getStopsBySite: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get stops grouped by machine
     */
    public function getStopsByMachine($filters) {
        try {
            $sql = "SELECT 
                        m.machine_id,
                        m.machine_name,
                        s.nom as site_name,
                        COUNT(DISTINCT ps.stop_id) as stop_count,
                        COALESCE(SUM(ps.stop_duration_hours), 0) as total_hours,
                        COALESCE(AVG(ps.stop_duration_hours), 0) as avg_duration,
                        COALESCE(AVG(CASE WHEN ps.stop_end_datetime IS NOT NULL THEN ps.stop_duration_hours END), 0) as mttr
                    FROM machines m
                    INNER JOIN sites s ON m.site_id = s.site_id
                    INNER JOIN production_sequences pseq ON m.machine_id = pseq.machine_id
                    INNER JOIN production_stops ps ON pseq.sequence_id = ps.sequence_id
                    WHERE m.active = 1";
            
            $params = [];
            $sql = $this->applyFilters($sql, $params, $filters, 'ps', 'pseq');
            $sql .= " GROUP BY m.machine_id, m.machine_name, s.nom 
                      ORDER BY total_hours DESC 
                      LIMIT 10";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error in getStopsByMachine: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get detailed stops list
     */
    public function getDetailedStops($filters, $sort = null, $limit = 100, $offset = 0) {
        try {
            $sql = "SELECT 
                        ps.stop_id,
                        ps.sequence_id,
                        ps.stop_start_datetime,
                        ps.stop_end_datetime,
                        COALESCE(ps.stop_duration_hours, 
                            CASE 
                                WHEN ps.stop_end_datetime IS NOT NULL 
                                THEN TIMESTAMPDIFF(HOUR, ps.stop_start_datetime, ps.stop_end_datetime)
                                ELSE TIMESTAMPDIFF(HOUR, ps.stop_start_datetime, NOW())
                            END
                        ) as stop_duration_hours,
                        ps.stop_cause,
                        ps.nature_arret,
                        ps.description,
                        ps.resolution_notes,
                        ps.reported_by,
                        ps.resolved_by,
                        ps.resolution_datetime,
                        pseq.code_sequence,
                        pseq.titre_ouvrage,
                        pseq.client_name,
                        pseq.date_debut as sequence_start,
                        s.nom as site_name,
                        s.site_id,
                        COALESCE(m.machine_name, 'Non assignée') as machine_name,
                        m.machine_id
                    FROM production_stops ps
                    INNER JOIN production_sequences pseq ON ps.sequence_id = pseq.sequence_id
                    INNER JOIN sites s ON pseq.site_id = s.site_id
                    LEFT JOIN machines m ON pseq.machine_id = m.machine_id
                    WHERE 1=1";
            
            $params = [];
            $sql = $this->applyFilters($sql, $params, $filters, 'ps', 'pseq');
            
            // Add status filter
            if (!empty($filters['status'])) {
                if ($filters['status'] === 'active') {
                    $sql .= " AND ps.stop_end_datetime IS NULL";
                } elseif ($filters['status'] === 'resolved') {
                    $sql .= " AND ps.stop_end_datetime IS NOT NULL";
                }
            }
            
            // Add duration filters
            if (!empty($filters['duration_min'])) {
                $sql .= " AND COALESCE(ps.stop_duration_hours, 
                            TIMESTAMPDIFF(HOUR, ps.stop_start_datetime, COALESCE(ps.stop_end_datetime, NOW()))) >= :duration_min";
                $params[':duration_min'] = $filters['duration_min'];
            }
            
            if (!empty($filters['duration_max'])) {
                $sql .= " AND COALESCE(ps.stop_duration_hours, 
                            TIMESTAMPDIFF(HOUR, ps.stop_start_datetime, COALESCE(ps.stop_end_datetime, NOW()))) <= :duration_max";
                $params[':duration_max'] = $filters['duration_max'];
            }
            
            // Add sorting
            if ($sort) {
                $sql .= " ORDER BY " . $sort;
            } else {
                $sql .= " ORDER BY ps.stop_start_datetime DESC";
            }
            
            $sql .= " LIMIT " . (int)$limit . " OFFSET " . (int)$offset;
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error in getDetailedStops: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get single stop details
     */
    public function getStopDetails($stopId) {
        try {
            $sql = "SELECT 
                        ps.*,
                        pseq.code_sequence,
                        pseq.titre_ouvrage,
                        pseq.client_name,
                        pseq.date_debut as sequence_start,
                        s.nom as site_name,
                        s.site_id,
                        COALESCE(m.machine_name, 'Non assignée') as machine_name,
                        m.machine_id,
                        u1.nom as reported_by_first,
                        u1.prenom as reported_by_last,
                        u2.nom as resolved_by_first,
                        u2.prenom as resolved_by_last
                    FROM production_stops ps
                    INNER JOIN production_sequences pseq ON ps.sequence_id = pseq.sequence_id
                    INNER JOIN sites s ON pseq.site_id = s.site_id
                    LEFT JOIN machines m ON pseq.machine_id = m.machine_id
                    LEFT JOIN utilisateurs u1 ON ps.reported_by = u1.id
                    LEFT JOIN utilisateurs u2 ON ps.resolved_by = u2.id
                    WHERE ps.stop_id = :stop_id";
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':stop_id' => $stopId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Error in getStopDetails: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Resolve a stop
     */
    public function resolveStop($stopId, $resolutionNotes, $userId) {
        try {
            $sql = "UPDATE production_stops 
                    SET stop_end_datetime = NOW(),
                        stop_duration_hours = ROUND(TIMESTAMPDIFF(MINUTE, stop_start_datetime, NOW()) / 60, 2),
                        resolution_notes = :resolution_notes,
                        resolved_by = :resolved_by,
                        resolution_datetime = NOW()
                    WHERE stop_id = :stop_id 
                    AND stop_end_datetime IS NULL";
            
            $stmt = $this->db->prepare($sql);
            $result = $stmt->execute([
                ':stop_id' => $stopId,
                ':resolution_notes' => $resolutionNotes,
                ':resolved_by' => $userId
            ]);
            
            if ($result) {
                // Create notification for resolution
                $this->createNotification($userId, "Stop #$stopId résolu", "L'arrêt a été résolu avec succès");
            }
            
            return $result;
        } catch (Exception $e) {
            error_log("Error in resolveStop: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Create notification
     */
    private function createNotification($userId, $title, $message) {
        try {
            $sql = "INSERT INTO notifications (user_id, title, message, created_at) VALUES (?, ?, ?, NOW())";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([$userId, $title, $message]);
        } catch (Exception $e) {
            error_log("Error creating notification: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Apply common filters to SQL query
     */
    private function applyFilters($sql, &$params, $filters, $stopAlias = 'ps', $seqAlias = 'pseq') {
        if (!empty($filters['date_from'])) {
            $sql .= " AND {$stopAlias}.stop_start_datetime >= :date_from";
            $params[':date_from'] = $filters['date_from'] . ' 00:00:00';
        }
        
        if (!empty($filters['date_to'])) {
            $sql .= " AND {$stopAlias}.stop_start_datetime <= :date_to";
            $params[':date_to'] = $filters['date_to'] . ' 23:59:59';
        }
        
        if (!empty($filters['site_id'])) {
            $sql .= " AND {$seqAlias}.site_id = :site_id";
            $params[':site_id'] = $filters['site_id'];
        }
        
        if (!empty($filters['machine_id'])) {
            $sql .= " AND {$seqAlias}.machine_id = :machine_id";
            $params[':machine_id'] = $filters['machine_id'];
        }
        
        if (!empty($filters['stop_cause'])) {
            $sql .= " AND {$stopAlias}.stop_cause = :stop_cause";
            $params[':stop_cause'] = $filters['stop_cause'];
        }
        
        if (!empty($filters['nature_arret'])) {
            $sql .= " AND {$stopAlias}.nature_arret = :nature_arret";
            $params[':nature_arret'] = $filters['nature_arret'];
        }
        
        if (!empty($filters['sequence_id'])) {
            $sql .= " AND {$seqAlias}.sequence_id = :sequence_id";
            $params[':sequence_id'] = $filters['sequence_id'];
        }
        
        return $sql;
    }
    
    /**
     * Get performance metrics
     */
    public function getPerformanceMetrics($filters) {
        try {
            $summary = $this->getAnalysisSummary($filters);
            
            return [
                'mtbf' => $summary['mtbf'] ?? 0,
                'mttr' => $summary['mttr'] ?? 0,
                'availability' => $this->calculateAvailability($filters),
                'stop_frequency' => $this->calculateStopFrequency($filters)
            ];
        } catch (Exception $e) {
            error_log("Error in getPerformanceMetrics: " . $e->getMessage());
            return [
                'mtbf' => 0,
                'mttr' => 0,
                'availability' => 100,
                'stop_frequency' => 0
            ];
        }
    }
    
    /**
     * Calculate availability
     */
    private function calculateAvailability($filters) {
        try {
            $productionTime = $this->getTotalProductionTime($filters);
            $summary = $this->getAnalysisSummary($filters);
            $stopTime = $summary['total_hours'] ?? 0;
            
            if ($productionTime > 0) {
                $availability = (($productionTime - $stopTime) / $productionTime) * 100;
                return round(max(0, min(100, $availability)), 2);
            }
            return 100;
        } catch (Exception $e) {
            error_log("Error in calculateAvailability: " . $e->getMessage());
            return 100;
        }
    }
    
    /**
     * Calculate stop frequency (stops per day)
     */
    private function calculateStopFrequency($filters) {
        try {
            $sql = "SELECT 
                        COUNT(DISTINCT ps.stop_id) as stop_count,
                        DATEDIFF(:date_to, :date_from) + 1 as day_count
                    FROM production_stops ps
                    INNER JOIN production_sequences pseq ON ps.sequence_id = pseq.sequence_id
                    WHERE 1=1";
            
            $params = [
                ':date_from' => ($filters['date_from'] ?? date('Y-m-d', strtotime('-30 days'))) . ' 00:00:00',
                ':date_to' => ($filters['date_to'] ?? date('Y-m-d')) . ' 23:59:59'
            ];
            
            $sql = $this->applyFilters($sql, $params, $filters, 'ps', 'pseq');
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $stopCount = (int)($result['stop_count'] ?? 0);
            $dayCount = (int)($result['day_count'] ?? 30);
            
            return $dayCount > 0 ? round($stopCount / $dayCount, 2) : 0;
        } catch (Exception $e) {
            error_log("Error in calculateStopFrequency: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Calculate cost impact
     */
    public function calculateCostImpact($filters) {
        try {
            $summary = $this->getAnalysisSummary($filters);
            $totalHours = $summary['total_hours'] ?? 0;
            
            // Cost per hour (you can make this configurable)
            $costPerHour = 125;
            
            // Calculate different cost scenarios
            $directCost = $totalHours * $costPerHour;
            $opportunityCost = $totalHours * ($costPerHour * 0.5); // 50% of direct cost
            $totalCost = $directCost + $opportunityCost;
            
            return [
                'direct_cost' => round($directCost, 2),
                'opportunity_cost' => round($opportunityCost, 2),
                'total_cost' => round($totalCost, 2),
                'cost_per_stop' => $summary['total_stops'] > 0 ? 
                    round($totalCost / $summary['total_stops'], 2) : 0,
                'cost_per_hour' => $costPerHour
            ];
        } catch (Exception $e) {
            error_log("Error in calculateCostImpact: " . $e->getMessage());
            return [
                'direct_cost' => 0,
                'opportunity_cost' => 0,
                'total_cost' => 0,
                'cost_per_stop' => 0,
                'cost_per_hour' => 125
            ];
        }
    }
}