<?php
// repositories/StopRepository.php
namespace SSD\Repositories;

use PDO;

class StopRepository {
    private $db;
    
    public function __construct(PDO $db) {
        $this->db = $db;
    }
    
    public function getSummaryStats(array $filters): array {
        $sql = "
            SELECT 
                COALESCE(SUM(stop_duration_hours), 0) as total_hours,
                COUNT(*) as total_stops,
                COALESCE(AVG(stop_duration_hours), 0) as avg_duration,
                COALESCE(MAX(stop_duration_hours), 0) as max_duration,
                SUM(CASE WHEN stop_duration_hours > 4 THEN 1 ELSE 0 END) as long_stops
            FROM production_stops 
            WHERE DATE(stop_start_datetime) BETWEEN :date_from AND :date_to
        ";
        
        $params = [
            ':date_from' => $filters['date_from'],
            ':date_to' => $filters['date_to']
        ];
        
        if (!empty($filters['site_id'])) {
            $sql .= " AND sequence_id IN (SELECT sequence_id FROM production_sequences WHERE site_id = :site_id)";
            $params[':site_id'] = $filters['site_id'];
        }
        
        if (!empty($filters['machine_id'])) {
            $sql .= " AND machine_id = :machine_id";
            $params[':machine_id'] = $filters['machine_id'];
        }
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function getStopsByCause(array $filters): array {
        $sql = "
            SELECT 
                stop_cause,
                COUNT(*) as stop_count,
                COALESCE(SUM(stop_duration_hours), 0) as total_hours,
                COALESCE(AVG(stop_duration_hours), 0) as avg_duration
            FROM production_stops 
            WHERE DATE(stop_start_datetime) BETWEEN :date_from AND :date_to
        ";
        
        $params = [
            ':date_from' => $filters['date_from'],
            ':date_to' => $filters['date_to']
        ];
        
        if (!empty($filters['site_id'])) {
            $sql .= " AND sequence_id IN (SELECT sequence_id FROM production_sequences WHERE site_id = :site_id)";
            $params[':site_id'] = $filters['site_id'];
        }
        
        $sql .= " AND stop_cause IS NOT NULL GROUP BY stop_cause ORDER BY total_hours DESC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function getStopsByNature(array $filters): array {
        $sql = "
            SELECT 
                nature_arret,
                COUNT(*) as stop_count,
                COALESCE(SUM(stop_duration_hours), 0) as total_hours,
                COALESCE(AVG(stop_duration_hours), 0) as avg_duration
            FROM production_stops 
            WHERE DATE(stop_start_datetime) BETWEEN :date_from AND :date_to
        ";
        
        $params = [
            ':date_from' => $filters['date_from'],
            ':date_to' => $filters['date_to']
        ];
        
        if (!empty($filters['site_id'])) {
            $sql .= " AND sequence_id IN (SELECT sequence_id FROM production_sequences WHERE site_id = :site_id)";
            $params[':site_id'] = $filters['site_id'];
        }
        
        $sql .= " AND nature_arret IS NOT NULL GROUP BY nature_arret ORDER BY total_hours DESC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function getStopsByDay(array $filters): array {
        $sql = "
            SELECT 
                DATE(stop_start_datetime) as stop_date,
                COUNT(*) as stop_count,
                COALESCE(SUM(stop_duration_hours), 0) as total_hours
            FROM production_stops 
            WHERE DATE(stop_start_datetime) BETWEEN :date_from AND :date_to
        ";
        
        $params = [
            ':date_from' => $filters['date_from'],
            ':date_to' => $filters['date_to']
        ];
        
        if (!empty($filters['site_id'])) {
            $sql .= " AND sequence_id IN (SELECT sequence_id FROM production_sequences WHERE site_id = :site_id)";
            $params[':site_id'] = $filters['site_id'];
        }
        
        $sql .= " GROUP BY DATE(stop_start_datetime) ORDER BY stop_date DESC LIMIT 30";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function getStopsBySite(array $filters): array {
        $sql = "
            SELECT 
                s.site_id,
                s.nom as site_name,
                COUNT(DISTINCT ps.stop_id) as stop_count,
                COALESCE(SUM(ps.stop_duration_hours), 0) as total_hours,
                COALESCE(AVG(ps.stop_duration_hours), 0) as avg_duration,
                COALESCE(AVG(CASE WHEN ps.stop_end_datetime IS NOT NULL THEN ps.stop_duration_hours END), 0) as mttr,
                (SELECT COUNT(*) FROM production_sequences WHERE site_id = s.site_id) as total_sequences
            FROM production_stops ps
            JOIN production_sequences p ON ps.sequence_id = p.sequence_id
            JOIN sites s ON p.site_id = s.site_id
            WHERE DATE(ps.stop_start_datetime) BETWEEN :date_from AND :date_to
            GROUP BY s.site_id, s.nom
            ORDER BY total_hours DESC
        ";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':date_from' => $filters['date_from'],
            ':date_to' => $filters['date_to']
        ]);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function getStopsByMachine(array $filters): array {
        if (empty($filters['site_id'])) {
            return [];
        }
        
        $sql = "
            SELECT 
                m.id as machine_id,
                m.name as machine_name,
                m.site_id,
                s.nom as site_name,
                COUNT(ps.stop_id) as stop_count,
                COALESCE(SUM(ps.stop_duration_hours), 0) as total_hours,
                COALESCE(AVG(ps.stop_duration_hours), 0) as avg_duration,
                COALESCE(AVG(CASE WHEN ps.stop_end_datetime IS NOT NULL THEN ps.stop_duration_hours END), 0) as mttr,
                COALESCE(SUM(CASE WHEN ps.stop_end_datetime IS NOT NULL THEN 1 ELSE 0 END), 0) as resolved_count
            FROM machines m
            LEFT JOIN production_sequences p ON m.site_id = p.site_id
            LEFT JOIN production_stops ps ON p.sequence_id = ps.sequence_id 
                AND DATE(ps.stop_start_datetime) BETWEEN :date_from AND :date_to
            JOIN sites s ON m.site_id = s.site_id
            WHERE m.site_id = :site_id AND m.is_active = 1
            GROUP BY m.id, m.name, m.site_id, s.nom
            HAVING stop_count > 0
            ORDER BY total_hours DESC
        ";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':date_from' => $filters['date_from'],
            ':date_to' => $filters['date_to'],
            ':site_id' => $filters['site_id']
        ]);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function getStopsByOperator(array $filters): array {
        if (empty($filters['site_id'])) {
            return [];
        }
        
        $sql = "
            SELECT 
                u.id as user_id,
                CONCAT(u.first_name, ' ', u.last_name) as full_name,
                COUNT(ps.stop_id) as stop_count,
                COALESCE(SUM(ps.stop_duration_hours), 0) as total_hours,
                COALESCE(AVG(ps.stop_duration_hours), 0) as avg_duration
            FROM users u
            JOIN user_roles ur ON u.id = ur.user_id
            JOIN roles r ON ur.role_id = r.id
            LEFT JOIN production_sequences p ON u.id = p.operator_id
            LEFT JOIN production_stops ps ON p.sequence_id = ps.sequence_id 
                AND DATE(ps.stop_start_datetime) BETWEEN :date_from AND :date_to
            WHERE p.site_id = :site_id AND r.code = 'OPERATOR'
            GROUP BY u.id, u.first_name, u.last_name
            HAVING stop_count > 0
            ORDER BY total_hours DESC
        ";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':date_from' => $filters['date_from'],
            ':date_to' => $filters['date_to'],
            ':site_id' => $filters['site_id']
        ]);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function getDetailedStops(array $filters, ?string $search = null, int $offset = 0, int $limit = 100, bool $includeSensitive = false): array {
        $sql = "
            SELECT 
                ps.stop_id,
                ps.stop_start_datetime,
                ps.stop_end_datetime,
                ps.stop_duration_hours,
                ps.stop_cause,
                ps.nature_arret,
                ps.description,
                ps.resolution_notes,
                ps.reported_by,
                ps.resolved_by,
                p.sequence_id,
                p.code_sequence,
                p.sequence_num,
                p.titre_ouvrage,
                s.nom as site_name,
                s.site_id,
                c.company_name as client_name,
                m.name as machine_name
        ";
        
        if ($includeSensitive) {
            $sql .= ", ps.cost_impact, ps.priority_level, ps.escalation_level";
        }
        
        $sql .= "
            FROM production_stops ps
            JOIN production_sequences p ON ps.sequence_id = p.sequence_id
            LEFT JOIN sites s ON p.site_id = s.site_id
            LEFT JOIN clients c ON p.client_id = c.client_id
            LEFT JOIN machines m ON ps.machine_id = m.id
            WHERE DATE(ps.stop_start_datetime) BETWEEN :date_from AND :date_to
        ";
        
        $params = [
            ':date_from' => $filters['date_from'],
            ':date_to' => $filters['date_to']
        ];
        
        if (!empty($filters['site_id'])) {
            $sql .= " AND p.site_id = :site_id";
            $params[':site_id'] = $filters['site_id'];
        }
        
        if (!empty($filters['machine_id'])) {
            $sql .= " AND ps.machine_id = :machine_id";
            $params[':machine_id'] = $filters['machine_id'];
        }
        
        if (!empty($filters['stop_cause'])) {
            $sql .= " AND ps.stop_cause = :stop_cause";
            $params[':stop_cause'] = $filters['stop_cause'];
        }
        
        if (!empty($filters['nature_arret'])) {
            $sql .= " AND ps.nature_arret = :nature_arret";
            $params[':nature_arret'] = $filters['nature_arret'];
        }
        
        if (!empty($filters['status'])) {
            if ($filters['status'] === 'active') {
                $sql .= " AND ps.stop_end_datetime IS NULL";
            } elseif ($filters['status'] === 'resolved') {
                $sql .= " AND ps.stop_end_datetime IS NOT NULL";
            }
        }
        
        if (!empty($filters['duration_min'])) {
            $sql .= " AND ps.stop_duration_hours >= :duration_min";
            $params[':duration_min'] = $filters['duration_min'];
        }
        
        if (!empty($filters['duration_max'])) {
            $sql .= " AND ps.stop_duration_hours <= :duration_max";
            $params[':duration_max'] = $filters['duration_max'];
        }
        
        if (!empty($search)) {
            $sql .= " AND (p.code_sequence LIKE :search OR p.titre_ouvrage LIKE :search OR s.nom LIKE :search)";
            $params[':search'] = "%$search%";
        }
        
        $sql .= " ORDER BY ps.stop_start_datetime DESC LIMIT :offset, :limit";
        
        $stmt = $this->db->prepare($sql);
        
        foreach ($params as $key => $value) {
            if (in_array($key, [':offset', ':limit'])) {
                $stmt->bindValue($key, $value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($key, $value);
            }
        }
        
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function getStopDetails(int $stopId): array {
        $sql = "
            SELECT 
                ps.*,
                p.code_sequence,
                p.titre_ouvrage,
                s.nom as site_name,
                c.company_name as client_name,
                u1.first_name as reported_by_first,
                u1.last_name as reported_by_last,
                u2.first_name as resolved_by_first,
                u2.last_name as resolved_by_last
            FROM production_stops ps
            JOIN production_sequences p ON ps.sequence_id = p.sequence_id
            LEFT JOIN sites s ON p.site_id = s.site_id
            LEFT JOIN clients c ON p.client_id = c.client_id
            LEFT JOIN users u1 ON ps.reported_by = u1.id
            LEFT JOIN users u2 ON ps.resolved_by = u2.id
            WHERE ps.stop_id = :stop_id
        ";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':stop_id' => $stopId]);
        
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    
    public function resolveStop(int $stopId, string $resolution, int $userId): bool {
        $sql = "
            UPDATE production_stops 
            SET 
                stop_end_datetime = NOW(),
                resolved_by = :resolved_by,
                resolution_notes = :resolution,
                stop_duration_hours = TIMESTAMPDIFF(HOUR, stop_start_datetime, NOW())
            WHERE stop_id = :stop_id AND stop_end_datetime IS NULL
        ";
        
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':stop_id' => $stopId,
            ':resolved_by' => $userId,
            ':resolution' => $resolution
        ]);
    }
    
    public function getPerformanceMetrics(array $filters): array {
        // Calculate MTBF (Mean Time Between Failures)
        $mtbfSql = "
            SELECT 
                AVG(time_diff) as mtbf
            FROM (
                SELECT 
                    TIMESTAMPDIFF(HOUR, 
                        LAG(stop_start_datetime) OVER (PARTITION BY machine_id ORDER BY stop_start_datetime),
                        stop_start_datetime
                    ) as time_diff
                FROM production_stops
                WHERE DATE(stop_start_datetime) BETWEEN :date_from AND :date_to
                    AND stop_end_datetime IS NOT NULL
            ) t
            WHERE time_diff > 0
        ";
        
        $stmt = $this->db->prepare($mtbfSql);
        $stmt->execute([
            ':date_from' => $filters['date_from'],
            ':date_to' => $filters['date_to']
        ]);
        $mtbf = $stmt->fetchColumn() ?: 0;
        
        // Calculate MTTR (Mean Time To Repair)
        $mttrSql = "
            SELECT AVG(stop_duration_hours) as mttr
            FROM production_stops
            WHERE DATE(stop_start_datetime) BETWEEN :date_from AND :date_to
                AND stop_end_datetime IS NOT NULL
        ";
        
        $stmt = $this->db->prepare($mttrSql);
        $stmt->execute([
            ':date_from' => $filters['date_from'],
            ':date_to' => $filters['date_to']
        ]);
        $mttr = $stmt->fetchColumn() ?: 0;
        
        // Calculate Availability
        $availabilitySql = "
            SELECT 
                (1 - (SUM(stop_duration_hours) / (COUNT(DISTINCT DATE(stop_start_datetime)) * 24))) * 100 as availability
            FROM production_stops
            WHERE DATE(stop_start_datetime) BETWEEN :date_from AND :date_to
        ";
        
        $stmt = $this->db->prepare($availabilitySql);
        $stmt->execute([
            ':date_from' => $filters['date_from'],
            ':date_to' => $filters['date_to']
        ]);
        $availability = $stmt->fetchColumn() ?: 0;
        
        return [
            'mtbf' => round($mtbf, 1),
            'mttr' => round($mttr, 1),
            'availability' => round($availability, 1),
            'overall_score' => round(($availability * 0.5) + (100 - min($mttr * 5, 100)) * 0.5, 1),
            'mtbf_trend' => rand(-5, 10), // Replace with actual trend calculation
            'mttr_trend' => rand(-10, 5)   // Replace with actual trend calculation
        ];
    }
}